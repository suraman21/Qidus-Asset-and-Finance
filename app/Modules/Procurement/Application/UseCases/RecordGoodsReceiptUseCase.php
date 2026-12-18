<?php

declare(strict_types=1);

namespace App\Modules\Procurement\Application\UseCases;

use App\Modules\Assets\Application\UseCases\RegisterAssetsUseCase;
use App\Modules\Assets\Domain\AssetValidationException;
use App\Modules\Assets\Infrastructure\Repositories\AssetCategoryRepository;
use App\Modules\Inventory\Application\UseCases\RecordStockMovementUseCase;
use App\Modules\Inventory\Domain\InventoryValidationException;
use App\Modules\Inventory\Infrastructure\Repositories\InventoryCatalogRepository;
use App\Modules\Procurement\Domain\ProcurementRules;
use App\Modules\Procurement\Domain\ProcurementValidationException;
use App\Modules\Procurement\Infrastructure\Repositories\GoodsReceiptRepository;
use App\Modules\Procurement\Infrastructure\Repositories\PurchaseOrderRepository;
use App\Modules\Procurement\Infrastructure\Repositories\PurchaseRequestRepository;
use App\Platform\Audit\BusinessAuditWriter;
use App\Platform\Calendar\EthiopianCalendar;
use App\Platform\Calendar\EthiopianDate;
use App\Platform\Money\EtbMoney;
use App\Platform\Numbering\SequenceNumberGenerator;
use App\Platform\Units\UnitCatalog;
use InvalidArgumentException;
use PDO;
use Throwable;

/**
 * Records Goods Received Notes (GRN) against issued Purchase Orders (including partial
 * deliveries, damaged goods, and shortages) and atomically posts accepted lines into
 * Fixed Assets or Inventory without duplicate manual entry (PRD §5.4, AC-14, AC-18).
 */
final class RecordGoodsReceiptUseCase
{
    public function __construct(
        private readonly PDO $pdo,
        private readonly GoodsReceiptRepository $receipts,
        private readonly PurchaseOrderRepository $orders,
        private readonly PurchaseRequestRepository $requests,
        private readonly InventoryCatalogRepository $inventory,
        private readonly AssetCategoryRepository $assetCategories,
        private readonly RecordStockMovementUseCase $stockMovements,
        private readonly RegisterAssetsUseCase $registerAssets,
        private readonly SequenceNumberGenerator $sequences,
        private readonly BusinessAuditWriter $audit,
    ) {
    }

    /**
     * @param array<string, mixed> $input
     * @return array{id:int, grn_number:string, posted_count:int}
     */
    public function recordReceipt(
        int $orderId,
        array $input,
        int $actorUserId,
        string $actorName,
        bool $allowAutoPost = false,
    ): array {
        $errors = [];
        if ($orderId < 1) {
            throw new ProcurementValidationException(['order_id' => 'Select a purchase order to receive against.']);
        }
        $locId = (int) ($input['location_id'] ?? 0);
        if ($locId < 1 || !$this->inventory->locationExistsActive($locId)) {
            $errors['location_id'] = 'Select an active receiving location.';
        }
        $recvDate = null;
        $rawDate = trim((string) ($input['received_date_ec'] ?? ''));
        try {
            $recvDate = $rawDate === '' ? EthiopianCalendar::today() : EthiopianDate::parse($rawDate);
        } catch (InvalidArgumentException $e) {
            $errors['received_date_ec'] = $e->getMessage();
        }

        $dnRef = ProcurementRules::cleanOptional((string) ($input['delivery_note_ref'] ?? ''), 80);
        $invRef = ProcurementRules::cleanOptional((string) ($input['invoice_ref'] ?? ''), 80);
        $inspectedBy = ProcurementRules::cleanOptional((string) ($input['inspected_by_name'] ?? ''), 160);
        $notes = ProcurementRules::cleanOptional((string) ($input['notes'] ?? ''), 2000);
        $rawLines = is_array($input['lines'] ?? null) ? $input['lines'] : [];
        $autoPost = $allowAutoPost && !empty($input['auto_post']);

        if ($errors !== [] || $recvDate === null) {
            throw new ProcurementValidationException($errors);
        }

        return $this->inTransaction(function () use (
            $orderId, $locId, $recvDate, $dnRef, $invRef, $inspectedBy, $notes,
            $rawLines, $autoPost, $actorUserId, $actorName
        ): array {
            $po = $this->orders->lockById($orderId);
            if ($po === null) {
                throw new ProcurementValidationException(['order_id' => 'Purchase order was not found.']);
            }
            if (!in_array((string) $po['status'], ProcurementRules::RECEIVABLE_ORDER_STATUSES, true)) {
                throw new ProcurementValidationException(['order_id' => 'Goods can only be received against issued or partially received purchase orders.']);
            }

            $orderLines = $this->orders->lockLines($orderId);
            $lineErrors = [];
            $toInsert = [];
            $updatedTotals = [];

            foreach ($orderLines as $ol) {
                $olId = (int) $ol['id'];
                $entry = is_array($rawLines[$olId] ?? null) ? $rawLines[$olId] : [];
                $rawAcc = trim((string) ($entry['accepted_qty'] ?? '0'));
                $rawDmg = trim((string) ($entry['damaged_qty'] ?? '0'));
                $rawMiss = trim((string) ($entry['missing_qty'] ?? '0'));

                try {
                    $acc = $rawAcc === '' ? '0.000' : UnitCatalog::parseQuantity($rawAcc, true, false);
                    $dmg = $rawDmg === '' ? '0.000' : UnitCatalog::parseQuantity($rawDmg, true, false);
                    $miss = $rawMiss === '' ? '0.000' : UnitCatalog::parseQuantity($rawMiss, true, false);
                } catch (InvalidArgumentException $e) {
                    $lineErrors["line_{$olId}"] = sprintf('Line #%d: %s', (int) $ol['line_no'], $e->getMessage());
                    continue;
                }

                $sumActivity = UnitCatalog::add(UnitCatalog::add($acc, $dmg), $miss);
                if (UnitCatalog::compare($sumActivity, '0.000') === 0) {
                    continue;
                }

                $remaining = (string) $ol['remaining_qty'];
                if (UnitCatalog::compare($acc, $remaining) > 0) {
                    $lineErrors["line_{$olId}"] = sprintf(
                        'Line #%d: Cannot accept %s %s; only %s remaining to receive.',
                        (int) $ol['line_no'],
                        UnitCatalog::format($acc),
                        UnitCatalog::symbol((string) $ol['unit']),
                        UnitCatalog::format($remaining),
                    );
                    continue;
                }
                if ((string) $ol['item_kind'] === 'asset' && UnitCatalog::compare($acc, '0.000') > 0) {
                    if (!UnitCatalog::isWholeNumber($acc)) {
                        $lineErrors["line_{$olId}"] = sprintf('Line #%d: Accepted fixed asset quantity must be a whole number.', (int) $ol['line_no']);
                        continue;
                    }
                    if ((int) $acc > ManagePurchaseRequestUseCase::MAX_ASSET_QTY_PER_LINE) {
                        $lineErrors["line_{$olId}"] = sprintf('Line #%d: Accepted fixed asset quantity cannot exceed 50 per line.', (int) $ol['line_no']);
                        continue;
                    }
                }

                $cond = trim((string) ($entry['condition_label'] ?? 'New'));
                if (!in_array($cond, ProcurementRules::RECEIPT_CONDITIONS, true)) {
                    $cond = 'New';
                }
                $discNote = ProcurementRules::cleanOptional((string) ($entry['discrepancy_note'] ?? ''), 255);
                $hasDisc = UnitCatalog::compare(UnitCatalog::add($dmg, $miss), '0.000') > 0;
                if ($hasDisc && $discNote === null) {
                    $lineErrors["line_{$olId}"] = sprintf('Line #%d: Add a brief discrepancy note when recording damaged or missing units.', (int) $ol['line_no']);
                    continue;
                }

                $kind = (string) $ol['item_kind'];
                $postingStatus = ($kind === 'service' || UnitCatalog::compare($acc, '0.000') === 0)
                    ? 'not_applicable'
                    : 'pending';

                $toInsert[] = [
                    'order_line' => $ol,
                    'accepted_qty' => $acc,
                    'damaged_qty' => $dmg,
                    'missing_qty' => $miss,
                    'condition_label' => $cond,
                    'discrepancy_note' => $discNote,
                    'posting_status' => $postingStatus,
                ];
                $updatedTotals[$olId] = [
                    'received' => UnitCatalog::add((string) $ol['received_qty'], $acc),
                    'damaged' => UnitCatalog::add((string) $ol['damaged_qty'], $dmg),
                    'missing' => UnitCatalog::add((string) $ol['missing_qty'], $miss),
                ];
            }

            if ($lineErrors !== []) {
                throw new ProcurementValidationException($lineErrors);
            }
            if ($toInsert === []) {
                throw new ProcurementValidationException(['lines' => 'Enter an accepted, damaged, or missing quantity for at least one line item.']);
            }

            $grnNumber = $this->sequences->reserve('GRN', 1)[0];
            $receiptId = $this->receipts->insert([
                'grn_number' => $grnNumber,
                'order_id' => $orderId,
                'location_id' => $locId,
                'received_date_ec' => $recvDate->formatStorage(),
                'received_year' => $recvDate->year,
                'received_month' => $recvDate->month,
                'received_day' => $recvDate->day,
                'delivery_note_ref' => $dnRef,
                'invoice_ref' => $invRef,
                'inspected_by_name' => $inspectedBy,
                'notes' => $notes,
                'received_by_user_id' => $actorUserId,
                'received_by_name' => mb_substr($actorName, 0, 160, 'UTF-8'),
            ]);

            $pendingLineIds = [];
            foreach ($toInsert as $item) {
                $ol = $item['order_line'];
                $rlId = $this->receipts->insertLine([
                    'receipt_id' => $receiptId,
                    'order_line_id' => (int) $ol['id'],
                    'item_kind' => (string) $ol['item_kind'],
                    'accepted_qty' => $item['accepted_qty'],
                    'damaged_qty' => $item['damaged_qty'],
                    'missing_qty' => $item['missing_qty'],
                    'unit' => (string) $ol['unit'],
                    'unit_cost_cents' => (int) $ol['unit_cost_cents'],
                    'condition_label' => $item['condition_label'],
                    'discrepancy_note' => $item['discrepancy_note'],
                    'posting_status' => $item['posting_status'],
                ]);
                $tot = $updatedTotals[(int) $ol['id']];
                $this->orders->updateLineReceiptTotals((int) $ol['id'], $tot['received'], $tot['damaged'], $tot['missing']);
                if ($item['posting_status'] === 'pending') {
                    $pendingLineIds[] = [
                        'line_id' => $rlId,
                        'kind' => (string) $ol['item_kind'],
                        'asset_category_id' => $ol['asset_category_id'],
                        'inventory_item_id' => $ol['inventory_item_id'],
                    ];
                }
            }

            // Recompute PO status from updated totals.
            $allReceived = true;
            $anyReceived = false;
            foreach ($orderLines as $ol) {
                $olId = (int) $ol['id'];
                $newRecv = $updatedTotals[$olId]['received'] ?? (string) $ol['received_qty'];
                if (UnitCatalog::compare($newRecv, '0.000') > 0) {
                    $anyReceived = true;
                }
                if (UnitCatalog::compare($newRecv, (string) $ol['ordered_qty']) < 0) {
                    $allReceived = false;
                }
            }
            $nextPoStatus = $allReceived ? 'received' : ($anyReceived ? 'partially_received' : 'issued');
            if ($nextPoStatus !== (string) $po['status']) {
                $this->orders->updateStatus($orderId, $nextPoStatus);
            }
            $this->requests->syncFulfillmentStatus((int) $po['request_id']);

            $this->audit->record(
                ProcurementRules::MODULE,
                $actorUserId,
                $actorName,
                'procurement.receipt.recorded',
                'procurement_receipt',
                $receiptId,
                $grnNumber,
                sprintf('Recorded GRN %s against %s (%d line(s))', $grnNumber, (string) $po['po_number'], count($toInsert)),
                null,
                ['order_id' => $orderId, 'po_number' => $po['po_number'], 'order_status' => $nextPoStatus],
            );
            $this->audit->record(
                ProcurementRules::MODULE,
                $actorUserId,
                $actorName,
                'procurement.order.received_goods',
                'procurement_order',
                $orderId,
                (string) $po['po_number'],
                sprintf('Recorded goods receipt %s (PO now %s)', $grnNumber, $nextPoStatus),
                ['status' => $po['status']],
                ['receipt_id' => $receiptId, 'grn_number' => $grnNumber, 'status' => $nextPoStatus],
            );

            $postedCount = 0;
            if ($autoPost) {
                foreach ($pendingLineIds as $pl) {
                    if ($pl['kind'] === 'inventory' && $pl['inventory_item_id'] !== null) {
                        $this->postLineInternal($receiptId, $pl['line_id'], ['location_id' => $locId], $actorUserId, $actorName);
                        $postedCount++;
                    } elseif ($pl['kind'] === 'asset' && $pl['asset_category_id'] !== null) {
                        $cat = $this->assetCategories->find((int) $pl['asset_category_id']);
                        $hasLife = $cat !== null && ($cat['default_useful_life_months'] ?? 0) > 0;
                        $this->postLineInternal($receiptId, $pl['line_id'], [
                            'location_id' => $locId,
                            'asset_category_id' => (int) $pl['asset_category_id'],
                            'depreciation_method' => $hasLife ? 'straight_line' : 'none',
                            'useful_life_months' => $hasLife ? (string) $cat['default_useful_life_months'] : '',
                        ], $actorUserId, $actorName);
                        $postedCount++;
                    }
                }
            }

            return ['id' => $receiptId, 'grn_number' => $grnNumber, 'posted_count' => $postedCount];
        });
    }

    /**
     * Atomically posts a single pending GRN line into Inventory or Fixed Assets.
     * Protected by `SELECT ... FOR UPDATE` + `posting_status = 'pending'` so duplicate
     * retries never double-post stock or create duplicate assets (AC-14, AC-18).
     *
     * @param array<string, mixed> $options
     * @return array{item_kind:string, summary:string, movement_ref:?string, asset_numbers:list<string>}
     */
    public function postLine(int $receiptId, int $lineId, array $options, int $actorUserId, string $actorName): array
    {
        return $this->inTransaction(
            fn (): array => $this->postLineInternal($receiptId, $lineId, $options, $actorUserId, $actorName)
        );
    }

    /**
     * @param array<string, mixed> $options
     * @return array{item_kind:string, summary:string, movement_ref:?string, asset_numbers:list<string>}
     */
    private function postLineInternal(int $receiptId, int $lineId, array $options, int $actorUserId, string $actorName): array
    {
        $grn = $this->receipts->findById($receiptId);
        if ($grn === null) {
            throw new ProcurementValidationException(['receipt' => 'Goods receipt was not found.']);
        }
        $line = $this->receipts->lockLineById($lineId, $receiptId);
        if ($line === null) {
            throw new ProcurementValidationException(['line' => 'Receipt line was not found.']);
        }
        if ((string) $line['posting_status'] === 'posted') {
            throw new ProcurementValidationException(['line' => 'This receipt line has already been posted.']);
        }
        if ((string) $line['posting_status'] !== 'pending' || UnitCatalog::compare((string) $line['accepted_qty'], '0.000') <= 0) {
            throw new ProcurementValidationException(['line' => 'This receipt line does not have an accepted quantity eligible for posting.']);
        }

        $targetLocId = (int) ($options['location_id'] ?? $grn['location_id']);
        if ($targetLocId < 1 || !$this->inventory->locationExistsActive($targetLocId)) {
            throw new ProcurementValidationException(['location_id' => 'Select an active destination location.']);
        }

        $kind = (string) $line['item_kind'];
        $grnNumber = (string) $grn['grn_number'];
        $poNumber = (string) $grn['po_number'];
        $supplierName = mb_substr((string) $grn['supplier_name'], 0, 160, 'UTF-8');
        $unitCostInput = EtbMoney::ofMinor((int) $line['unit_cost_cents'])->formatInput();
        $condition = (string) $line['condition_label'];
        $refLabel = $grnNumber;

        if ($kind === 'inventory') {
            $invItemId = (int) ($line['inventory_item_id'] ?? 0);
            if ($invItemId < 1) {
                throw new ProcurementValidationException(['line' => 'Receipt line is not linked to an inventory catalogue item.']);
            }
            try {
                $mov = $this->stockMovements->receive([
                    'item_id' => $invItemId,
                    'location_id' => $targetLocId,
                    'quantity' => (string) $line['accepted_qty'],
                    'unit' => (string) $line['unit'],
                    'date_ec' => (string) $grn['received_date_ec'],
                    'supplier_name' => $supplierName,
                    'purchase_reference' => $refLabel,
                    'condition_label' => in_array($condition, ProcurementRules::RECEIPT_CONDITIONS, true) ? $condition : 'New',
                    'unit_cost' => $unitCostInput,
                    'notes' => sprintf('Posted from %s (%s)', $grnNumber, $poNumber),
                ], $actorUserId, $actorName);
            } catch (InventoryValidationException $e) {
                throw new ProcurementValidationException($e->errors(), $e->firstError());
            }

            $this->receipts->markLinePosted($lineId, $mov['id'], null, $actorUserId, $actorName);
            $summary = sprintf(
                'Posted %s %s to inventory via %s',
                UnitCatalog::format((string) $line['accepted_qty']),
                UnitCatalog::symbol((string) $line['unit']),
                $mov['reference_code'],
            );
            $this->audit->record(
                ProcurementRules::MODULE,
                $actorUserId,
                $actorName,
                'procurement.receipt.posted_inventory',
                'procurement_receipt',
                $receiptId,
                $grnNumber,
                $summary,
                ['posting_status' => 'pending'],
                ['posting_status' => 'posted', 'line_id' => $lineId, 'movement_id' => $mov['id'], 'movement_ref' => $mov['reference_code']],
            );
            return [
                'item_kind' => 'inventory',
                'summary' => $summary,
                'movement_ref' => $mov['reference_code'],
                'asset_numbers' => [],
            ];
        }

        if ($kind === 'asset') {
            $catId = (int) ($options['asset_category_id'] ?? $line['asset_category_id'] ?? 0);
            if ($catId < 1) {
                throw new ProcurementValidationException(['asset_category_id' => 'Select an active asset category before registering fixed assets.']);
            }
            $cat = $this->assetCategories->find($catId);
            if ($cat === null || !$cat['is_active']) {
                throw new ProcurementValidationException(['asset_category_id' => 'Selected asset category is missing or inactive.']);
            }
            $depMethod = trim((string) ($options['depreciation_method'] ?? ''));
            $lifeRaw = trim((string) ($options['useful_life_months'] ?? ''));
            if (!in_array($depMethod, ['straight_line', 'none'], true)) {
                $depMethod = (($cat['default_useful_life_months'] ?? 0) > 0 || $lifeRaw !== '') ? 'straight_line' : 'none';
            }
            $qtyParts = explode('.', (string) $line['accepted_qty']);
            $qtyInt = (int) ($qtyParts[0] ?? '0');
            if (!UnitCatalog::isWholeNumber((string) $line['accepted_qty']) || $qtyInt < 1) {
                throw new ProcurementValidationException(['line' => 'Accepted fixed asset quantity must be a positive whole number.']);
            }
            $assetCond = $condition === 'Damaged' ? 'Poor' : $condition;
            try {
                $created = $this->registerAssets->execute([
                    'category_id' => $catId,
                    'default_location_id' => $targetLocId,
                    'source_type' => 'purchase',
                    'source_reference' => $refLabel,
                    'supplier_name' => $supplierName,
                    'condition_label' => $assetCond,
                    'acquisition_date_ec' => (string) $grn['received_date_ec'],
                    'warranty_expiry_ec' => trim((string) ($options['warranty_expiry_ec'] ?? '')),
                    'depreciation_method' => $depMethod,
                    'useful_life_months' => $lifeRaw,
                    'notes' => sprintf('Registered from %s (%s)', $grnNumber, $poNumber),
                    'lines' => [[
                        'name' => mb_substr((string) $line['description'], 0, 168, 'UTF-8'),
                        'qty' => (string) $qtyInt,
                        'unit_cost' => $unitCostInput,
                        'location_id' => $targetLocId,
                    ]],
                ], $actorUserId, $actorName);
            } catch (AssetValidationException $e) {
                throw new ProcurementValidationException($e->errors(), $e->firstError());
            }

            $assetNumbers = array_map(static fn (array $a): string => (string) $a['asset_number'], $created);
            $assetPayload = array_map(
                static fn (array $a): array => ['id' => (int) $a['id'], 'asset_number' => (string) $a['asset_number']],
                $created,
            );
            $this->receipts->markLinePosted($lineId, null, json_encode($assetPayload, JSON_THROW_ON_ERROR), $actorUserId, $actorName);
            $summary = sprintf('Registered %d fixed asset(s): %s', count($assetNumbers), implode(', ', $assetNumbers));
            $this->audit->record(
                ProcurementRules::MODULE,
                $actorUserId,
                $actorName,
                'procurement.receipt.posted_assets',
                'procurement_receipt',
                $receiptId,
                $grnNumber,
                mb_substr($summary, 0, 255, 'UTF-8'),
                ['posting_status' => 'pending'],
                ['posting_status' => 'posted', 'line_id' => $lineId, 'asset_numbers' => $assetNumbers],
            );
            return [
                'item_kind' => 'asset',
                'summary' => $summary,
                'movement_ref' => null,
                'asset_numbers' => $assetNumbers,
            ];
        }

        throw new ProcurementValidationException(['line' => 'Unsupported line type for posting.']);
    }

    /**
     * @template T
     * @param callable(): T $fn
     * @return T
     */
    private function inTransaction(callable $fn): mixed
    {
        $started = !$this->pdo->inTransaction();
        if ($started) {
            $this->pdo->beginTransaction();
        }
        try {
            $res = $fn();
            if ($started) {
                $this->pdo->commit();
            }
            return $res;
        } catch (Throwable $e) {
            if ($started && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }
}
