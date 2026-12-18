<?php

declare(strict_types=1);

namespace App\Modules\Procurement\Application\UseCases;

use App\Modules\Inventory\Infrastructure\Repositories\InventoryCatalogRepository;
use App\Modules\Procurement\Domain\ProcurementRules;
use App\Modules\Procurement\Domain\ProcurementValidationException;
use App\Modules\Procurement\Infrastructure\Repositories\PurchaseOrderRepository;
use App\Modules\Procurement\Infrastructure\Repositories\PurchaseRequestRepository;
use App\Modules\Procurement\Infrastructure\Repositories\SupplierRepository;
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
 * Issues, links to Finance, closes, and cancels Purchase Orders (PO) created from
 * approved Purchase Requests (PRD §5.4, OD-15 PO required).
 */
final class ManagePurchaseOrderUseCase
{
    public function __construct(
        private readonly PDO $pdo,
        private readonly PurchaseOrderRepository $orders,
        private readonly PurchaseRequestRepository $requests,
        private readonly SupplierRepository $suppliers,
        private readonly InventoryCatalogRepository $inventory,
        private readonly SequenceNumberGenerator $sequences,
        private readonly BusinessAuditWriter $audit,
    ) {
    }

    /**
     * @param array<string, mixed> $input
     * @return array{id:int, po_number:string, total_cents:int}
     */
    public function createFromRequest(int $requestId, array $input, int $actorUserId, string $actorName): array
    {
        $errors = [];
        if ($requestId < 1) {
            throw new ProcurementValidationException(['request_id' => 'Select an approved purchase request.']);
        }

        $supId = (int) ($input['supplier_id'] ?? 0);
        $supName = trim((string) ($input['supplier_name'] ?? ''));
        $resolvedSupId = null;
        if ($supId > 0) {
            $sup = $this->suppliers->findById($supId);
            if ($sup === null || !$sup['is_active']) {
                $errors['supplier_id'] = 'Selected supplier is missing or inactive.';
            } else {
                $resolvedSupId = $supId;
                $supName = (string) $sup['name'];
            }
        }
        if ($supName === '' || mb_strlen($supName, 'UTF-8') > 180) {
            $errors['supplier_id'] = 'Select a supplier or enter the supplier name.';
        }

        $locId = (int) ($input['delivery_location_id'] ?? 0);
        if ($locId < 1 || !$this->inventory->locationExistsActive($locId)) {
            $errors['delivery_location_id'] = 'Select an active delivery location.';
        }

        $quotationId = (int) ($input['quotation_id'] ?? 0);
        $resolvedQtId = null;
        if ($quotationId > 0) {
            $qt = $this->requests->findQuotationById($quotationId, $requestId);
            if ($qt === null) {
                $errors['quotation_id'] = 'Selected quotation does not belong to this purchase request.';
            } else {
                $resolvedQtId = $quotationId;
            }
        }

        $orderDate = null;
        $rawOrderDate = trim((string) ($input['order_date_ec'] ?? ''));
        try {
            $orderDate = $rawOrderDate === '' ? EthiopianCalendar::today() : EthiopianDate::parse($rawOrderDate);
        } catch (InvalidArgumentException $e) {
            $errors['order_date_ec'] = $e->getMessage();
        }

        $expectedEc = null;
        $rawExpected = trim((string) ($input['expected_delivery_ec'] ?? ''));
        if ($rawExpected !== '') {
            try {
                $expectedEc = EthiopianDate::parse($rawExpected)->formatStorage();
            } catch (InvalidArgumentException $e) {
                $errors['expected_delivery_ec'] = $e->getMessage();
            }
        }

        $taxCents = 0;
        $rawTax = trim((string) ($input['tax_amount'] ?? '0'));
        if ($rawTax !== '') {
            try {
                $taxCents = EtbMoney::parse($rawTax, false)->minorUnits();
            } catch (InvalidArgumentException $e) {
                $errors['tax_amount'] = $e->getMessage();
            }
        }

        $paymentTerms = ProcurementRules::cleanOptional((string) ($input['payment_terms'] ?? ''), 160);
        $financeRef = ProcurementRules::cleanOptional((string) ($input['finance_reference'] ?? ''), 60);
        $notes = ProcurementRules::cleanOptional((string) ($input['notes'] ?? ''), 2000);
        $rawLines = is_array($input['lines'] ?? null) ? $input['lines'] : [];

        if ($errors !== [] || $orderDate === null) {
            throw new ProcurementValidationException($errors);
        }

        return $this->inTransaction(function () use (
            $requestId, $resolvedSupId, $supName, $resolvedQtId, $locId,
            $orderDate, $expectedEc, $taxCents, $paymentTerms, $financeRef, $notes,
            $rawLines, $actorUserId, $actorName
        ): array {
            $pr = $this->requests->lockById($requestId);
            if ($pr === null) {
                throw new ProcurementValidationException(['request_id' => 'Purchase request was not found.']);
            }
            if (!in_array((string) $pr['status'], ProcurementRules::ORDERABLE_REQUEST_STATUSES, true)) {
                throw new ProcurementValidationException(['request_id' => 'Purchase orders can only be issued from approved purchase requests.']);
            }

            $reqLines = $this->requests->lockLines($requestId);
            $lineErrors = [];
            $toOrder = [];
            $subtotalCents = 0;

            foreach ($reqLines as $rl) {
                $rlId = (int) $rl['id'];
                $entry = is_array($rawLines[$rlId] ?? null) ? $rawLines[$rlId] : [];
                $rawQty = trim((string) ($entry['qty'] ?? '0'));
                if ($rawQty === '' || $rawQty === '0' || $rawQty === '0.000') {
                    continue;
                }
                try {
                    $qty = UnitCatalog::parseQuantity($rawQty, true, false);
                } catch (InvalidArgumentException $e) {
                    $lineErrors["line_{$rlId}"] = sprintf('Line #%d: %s', (int) $rl['line_no'], $e->getMessage());
                    continue;
                }
                if (UnitCatalog::compare($qty, '0.000') === 0) {
                    continue;
                }
                $remaining = (string) $rl['remaining_qty'];
                if (UnitCatalog::compare($qty, $remaining) > 0) {
                    $lineErrors["line_{$rlId}"] = sprintf(
                        'Line #%d: Cannot order %s %s; only %s remaining.',
                        (int) $rl['line_no'],
                        UnitCatalog::format($qty),
                        UnitCatalog::symbol((string) $rl['unit']),
                        UnitCatalog::format($remaining),
                    );
                    continue;
                }
                if ((string) $rl['item_kind'] === 'asset' && !UnitCatalog::isWholeNumber($qty)) {
                    $lineErrors["line_{$rlId}"] = sprintf('Line #%d: Fixed asset order quantity must be a whole number.', (int) $rl['line_no']);
                    continue;
                }

                $rawCost = trim((string) ($entry['unit_cost'] ?? ''));
                $unitCostCents = (int) $rl['estimated_unit_cost_cents'];
                if ($rawCost !== '') {
                    try {
                        $unitCostCents = EtbMoney::parse($rawCost, false)->minorUnits();
                    } catch (InvalidArgumentException $e) {
                        $lineErrors["line_{$rlId}"] = sprintf('Line #%d unit cost: %s', (int) $rl['line_no'], $e->getMessage());
                        continue;
                    }
                }
                try {
                    $lineTotal = UnitCatalog::totalCostMinor($qty, $unitCostCents);
                } catch (InvalidArgumentException $e) {
                    $lineErrors["line_{$rlId}"] = sprintf('Line #%d: %s', (int) $rl['line_no'], $e->getMessage());
                    continue;
                }
                $subtotalCents += $lineTotal;
                $toOrder[] = [
                    'req_line' => $rl,
                    'qty' => $qty,
                    'unit_cost_cents' => $unitCostCents,
                    'line_total_cents' => $lineTotal,
                ];
            }

            if ($lineErrors !== []) {
                throw new ProcurementValidationException($lineErrors);
            }
            if ($toOrder === []) {
                throw new ProcurementValidationException(['lines' => 'Enter a quantity greater than zero for at least one line item.']);
            }

            $totalCents = $subtotalCents + $taxCents;
            if ($totalCents > EtbMoney::MAX_MINOR_UNITS) {
                throw new ProcurementValidationException(['tax_amount' => 'Total purchase order amount exceeds the supported maximum.']);
            }

            $poNumber = $this->sequences->reserve('PO', 1)[0];
            $payStatus = $financeRef !== null ? 'pending_payment' : 'unlinked';
            $orderId = $this->orders->insert([
                'po_number' => $poNumber,
                'request_id' => $requestId,
                'supplier_id' => $resolvedSupId,
                'supplier_name' => $supName,
                'quotation_id' => $resolvedQtId,
                'delivery_location_id' => $locId,
                'order_date_ec' => $orderDate->formatStorage(),
                'order_year' => $orderDate->year,
                'order_month' => $orderDate->month,
                'order_day' => $orderDate->day,
                'expected_delivery_ec' => $expectedEc,
                'subtotal_cents' => $subtotalCents,
                'tax_cents' => $taxCents,
                'total_cents' => $totalCents,
                'payment_terms' => $paymentTerms,
                'finance_reference' => $financeRef,
                'payment_status' => $payStatus,
                'notes' => $notes,
                'issued_by_user_id' => $actorUserId,
                'issued_by_name' => mb_substr($actorName, 0, 160, 'UTF-8'),
            ]);

            $lineNo = 1;
            foreach ($toOrder as $item) {
                $rl = $item['req_line'];
                $this->orders->insertLine([
                    'order_id' => $orderId,
                    'request_line_id' => (int) $rl['id'],
                    'line_no' => $lineNo++,
                    'item_kind' => (string) $rl['item_kind'],
                    'description' => (string) $rl['description'],
                    'asset_category_id' => $rl['asset_category_id'],
                    'inventory_item_id' => $rl['inventory_item_id'],
                    'unit' => (string) $rl['unit'],
                    'ordered_qty' => $item['qty'],
                    'unit_cost_cents' => $item['unit_cost_cents'],
                    'line_total_cents' => $item['line_total_cents'],
                ]);
                $newOrdered = UnitCatalog::add((string) $rl['ordered_qty'], $item['qty']);
                $this->requests->updateLineOrderedQty((int) $rl['id'], $newOrdered);
            }

            $this->requests->syncFulfillmentStatus($requestId);

            $this->audit->record(
                ProcurementRules::MODULE,
                $actorUserId,
                $actorName,
                'procurement.order.issued',
                'procurement_order',
                $orderId,
                $poNumber,
                sprintf('Issued PO %s to %s from %s (%s ETB)', $poNumber, $supName, (string) $pr['request_number'], EtbMoney::ofMinor($totalCents)->format()),
                null,
                ['request_id' => $requestId, 'request_number' => $pr['request_number'], 'total_cents' => $totalCents, 'line_count' => count($toOrder)],
            );
            $this->audit->record(
                ProcurementRules::MODULE,
                $actorUserId,
                $actorName,
                'procurement.request.po_issued',
                'procurement_request',
                $requestId,
                (string) $pr['request_number'],
                sprintf('Issued %s against %s (%s ETB)', $poNumber, (string) $pr['request_number'], EtbMoney::ofMinor($totalCents)->format()),
                null,
                ['order_id' => $orderId, 'po_number' => $poNumber],
            );

            return ['id' => $orderId, 'po_number' => $poNumber, 'total_cents' => $totalCents];
        });
    }

    public function updateFinanceLink(int $orderId, string $financeRef, string $paymentStatus, int $actorUserId, string $actorName): void
    {
        $cleanRef = ProcurementRules::cleanOptional($financeRef, 60);
        $cleanStatus = trim($paymentStatus);
        if (!in_array($cleanStatus, ProcurementRules::PAYMENT_STATUSES, true)) {
            throw new ProcurementValidationException(['payment_status' => 'Select a valid payment status.']);
        }
        $this->inTransaction(function () use ($orderId, $cleanRef, $cleanStatus, $actorUserId, $actorName): void {
            $po = $this->orders->lockById($orderId);
            if ($po === null) {
                throw new ProcurementValidationException(['order' => 'Purchase order was not found.']);
            }
            if ((string) $po['status'] === 'cancelled') {
                throw new ProcurementValidationException(['order' => 'Cannot update payment link on a cancelled purchase order.']);
            }
            $this->orders->updateFinanceLink($orderId, $cleanRef, $cleanStatus);
            $this->audit->record(
                ProcurementRules::MODULE,
                $actorUserId,
                $actorName,
                'procurement.order.finance_updated',
                'procurement_order',
                $orderId,
                (string) $po['po_number'],
                sprintf('Updated finance link on %s (%s)', (string) $po['po_number'], $cleanStatus),
                ['finance_reference' => $po['finance_reference'], 'payment_status' => $po['payment_status']],
                ['finance_reference' => $cleanRef, 'payment_status' => $cleanStatus],
            );
        });
    }

    public function close(int $orderId, string $note, int $actorUserId, string $actorName): string
    {
        $cleanNote = trim($note);
        if (mb_strlen($cleanNote, 'UTF-8') > 500) {
            throw new ProcurementValidationException(['close_note' => 'Closing note may not exceed 500 characters.']);
        }
        return $this->inTransaction(function () use ($orderId, $cleanNote, $actorUserId, $actorName): string {
            $po = $this->orders->lockById($orderId);
            if ($po === null) {
                throw new ProcurementValidationException(['order' => 'Purchase order was not found.']);
            }
            $prev = (string) $po['status'];
            if (!in_array($prev, ['issued', 'partially_received', 'received'], true)) {
                throw new ProcurementValidationException(['order' => 'This purchase order cannot be closed in its current status.']);
            }
            if ($prev !== 'received' && mb_strlen($cleanNote, 'UTF-8') < 5) {
                throw new ProcurementValidationException(['close_note' => 'Provide a short reason (at least 5 characters) when closing an unreceived or partially received PO.']);
            }
            $storedNote = $cleanNote !== '' ? $cleanNote : null;
            $this->orders->updateStatus($orderId, 'closed', $storedNote, true);
            $this->requests->syncFulfillmentStatus((int) $po['request_id']);

            $poNum = (string) $po['po_number'];
            $this->audit->record(
                ProcurementRules::MODULE,
                $actorUserId,
                $actorName,
                'procurement.order.closed',
                'procurement_order',
                $orderId,
                $poNum,
                sprintf('Closed PO %s (was %s)', $poNum, $prev),
                ['status' => $prev],
                ['status' => 'closed', 'close_note' => $storedNote],
            );
            return $poNum;
        });
    }

    public function cancel(int $orderId, string $note, int $actorUserId, string $actorName): string
    {
        $cleanNote = trim($note);
        if (mb_strlen($cleanNote, 'UTF-8') < 5 || mb_strlen($cleanNote, 'UTF-8') > 500) {
            throw new ProcurementValidationException(['close_note' => 'Provide a cancellation reason (5 to 500 characters).']);
        }
        return $this->inTransaction(function () use ($orderId, $cleanNote, $actorUserId, $actorName): string {
            $po = $this->orders->lockById($orderId);
            if ($po === null) {
                throw new ProcurementValidationException(['order' => 'Purchase order was not found.']);
            }
            $prev = (string) $po['status'];
            if ($prev !== 'issued') {
                throw new ProcurementValidationException(['order' => 'Only newly issued purchase orders without receipts can be cancelled.']);
            }
            if ($this->orders->hasReceipts($orderId)) {
                throw new ProcurementValidationException(['order' => 'Cannot cancel a purchase order that already has goods receipts; close it short instead.']);
            }

            $requestId = (int) $po['request_id'];
            $this->requests->lockById($requestId);
            $reqLinesById = [];
            foreach ($this->requests->lockLines($requestId) as $rl) {
                $reqLinesById[(int) $rl['id']] = $rl;
            }
            foreach ($this->orders->lockLines($orderId) as $ol) {
                $rlId = (int) $ol['request_line_id'];
                if (isset($reqLinesById[$rlId])) {
                    $updated = UnitCatalog::sub((string) $reqLinesById[$rlId]['ordered_qty'], (string) $ol['ordered_qty']);
                    if (UnitCatalog::compare($updated, '0.000') < 0) {
                        $updated = '0.000';
                    }
                    $this->requests->updateLineOrderedQty($rlId, $updated);
                }
            }

            $this->orders->updateStatus($orderId, 'cancelled', $cleanNote, true);
            $this->requests->syncFulfillmentStatus($requestId);

            $poNum = (string) $po['po_number'];
            $this->audit->record(
                ProcurementRules::MODULE,
                $actorUserId,
                $actorName,
                'procurement.order.cancelled',
                'procurement_order',
                $orderId,
                $poNum,
                sprintf('Cancelled PO %s', $poNum),
                ['status' => $prev],
                ['status' => 'cancelled', 'close_note' => $cleanNote],
            );
            return $poNum;
        });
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
