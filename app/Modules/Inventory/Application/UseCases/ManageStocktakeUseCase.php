<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Application\UseCases;

use App\Modules\Inventory\Domain\InventoryRules;
use App\Modules\Inventory\Domain\InventoryValidationException;
use App\Modules\Inventory\Infrastructure\Repositories\InventoryAdjustmentRepository;
use App\Modules\Inventory\Infrastructure\Repositories\InventoryCatalogRepository;
use App\Modules\Inventory\Infrastructure\Repositories\InventoryMovementRepository;
use App\Modules\Inventory\Infrastructure\Repositories\InventoryStocktakeRepository;
use App\Platform\Audit\BusinessAuditWriter;
use App\Platform\Calendar\EthiopianCalendar;
use App\Platform\Calendar\EthiopianDate;
use App\Platform\Numbering\SequenceNumberGenerator;
use App\Platform\Units\UnitCatalog;
use InvalidArgumentException;
use PDO;
use Throwable;

/**
 * Location-based physical stocktaking lifecycle (PRD INV-03):
 * open (snapshot) -> save counts -> submit -> approve & post discrepancies (or cancel).
 *
 * Original system snapshot, physical counts, generated adjustment records, and
 * approval history (including OD-08 `self_approved` flag) are retained permanently.
 */
final class ManageStocktakeUseCase
{
    public function __construct(
        private readonly PDO $pdo,
        private readonly InventoryCatalogRepository $catalog,
        private readonly InventoryMovementRepository $movements,
        private readonly InventoryAdjustmentRepository $adjustments,
        private readonly InventoryStocktakeRepository $stocktakes,
        private readonly SequenceNumberGenerator $sequences,
        private readonly BusinessAuditWriter $audit,
    ) {
    }

    /**
     * @param array<string, mixed> $input
     * @return array{id:int, reference_code:string, line_count:int}
     */
    public function create(array $input, int $actorUserId, string $actorName): array
    {
        $locationId = (int) ($input['location_id'] ?? 0);
        $title = trim((string) ($input['title'] ?? ''));
        $rawDate = trim((string) ($input['count_date_ec'] ?? ''));
        $scope = strtolower(trim((string) ($input['scope'] ?? 'location')));
        $notes = trim((string) ($input['notes'] ?? ''));
        $errors = [];

        $loc = $locationId > 0 ? $this->catalog->findLocationById($locationId) : null;
        if ($loc === null || !(bool) $loc['is_active']) {
            $errors['location_id'] = 'Select an active location or store.';
        }
        if ($title === '' || mb_strlen($title, 'UTF-8') > 180) {
            $errors['title'] = 'Enter a stocktake title (up to 180 characters).';
        }
        if (!in_array($scope, InventoryRules::STOCKTAKE_SCOPES, true)) {
            $scope = 'location';
        }
        $ecDate = null;
        if ($rawDate === '') {
            $ecDate = EthiopianCalendar::today();
        } else {
            try {
                $ecDate = EthiopianDate::parse($rawDate);
            } catch (InvalidArgumentException) {
                $errors['count_date_ec'] = 'Enter a valid Ethiopian date (DD/MM/YYYY).';
            }
        }
        if ($errors !== [] || $loc === null || $ecDate === null) {
            throw new InventoryValidationException($errors);
        }

        $startedTx = !$this->pdo->inTransaction();
        if ($startedTx) {
            $this->pdo->beginTransaction();
        }
        try {
            $ref = $this->sequences->reserve('STK', 1)[0];
            $id = $this->stocktakes->insert([
                'reference_code' => $ref,
                'location_id' => $locationId,
                'title' => $title,
                'count_date_ec' => $ecDate->formatStorage(),
                'count_year' => $ecDate->year,
                'count_month' => $ecDate->month,
                'count_day' => $ecDate->day,
                'notes' => $notes !== '' ? $notes : null,
                'created_by_user_id' => $actorUserId,
                'created_by_name' => $actorName,
            ]);
            $lineCount = $this->stocktakes->snapshotLines($id, $locationId, $scope);
            if ($lineCount === 0) {
                throw new InventoryValidationException([
                    'location_id' => 'No items matched this store and scope. Receive stock, assign a default location, or choose "All active items".',
                ]);
            }

            $this->audit->record(
                InventoryRules::MODULE,
                $actorUserId,
                $actorName,
                'inventory.stocktake.created',
                'inventory_stocktake',
                $id,
                $ref,
                sprintf('Opened stocktake %s at %s (%d items)', $ref, (string) $loc['name'], $lineCount),
                null,
                ['reference_code' => $ref, 'location_id' => $locationId, 'scope' => $scope, 'line_count' => $lineCount],
            );

            if ($startedTx) {
                $this->pdo->commit();
            }
            return ['id' => $id, 'reference_code' => $ref, 'line_count' => $lineCount];
        } catch (Throwable $e) {
            if ($startedTx && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    /**
     * @param array<int|string, string> $countedByLineId
     * @param array<int|string, string> $noteByLineId
     */
    public function saveCounts(
        int $stocktakeId,
        array $countedByLineId,
        array $noteByLineId,
        int $actorUserId,
        string $actorName,
    ): int {
        $startedTx = !$this->pdo->inTransaction();
        if ($startedTx) {
            $this->pdo->beginTransaction();
        }
        try {
            $stk = $this->stocktakes->lockById($stocktakeId);
            if ($stk === null) {
                throw new InventoryValidationException(['stocktake' => 'Stocktake was not found.']);
            }
            if ((string) $stk['status'] !== 'open') {
                throw new InventoryValidationException(['stocktake' => 'Counts can only be edited while the stocktake is open.']);
            }

            $lines = $this->stocktakes->listLines($stocktakeId, true);
            $errors = [];
            $parsed = [];
            foreach ($lines as $line) {
                $lid = (int) $line['id'];
                $raw = trim((string) ($countedByLineId[$lid] ?? $countedByLineId[(string) $lid] ?? ''));
                $note = trim((string) ($noteByLineId[$lid] ?? $noteByLineId[(string) $lid] ?? ''));
                if ($raw === '') {
                    $parsed[$lid] = [null, null, $note !== '' ? mb_substr($note, 0, 255, 'UTF-8') : null];
                    continue;
                }
                try {
                    $counted = UnitCatalog::parseQuantity($raw, true, false);
                    $variance = UnitCatalog::sub($counted, (string) $line['system_qty']);
                    $parsed[$lid] = [$counted, $variance, $note !== '' ? mb_substr($note, 0, 255, 'UTF-8') : null];
                } catch (InvalidArgumentException $e) {
                    $errors['line_' . $lid] = (string) $line['item_code'] . ': ' . $e->getMessage();
                }
            }
            if ($errors !== []) {
                throw new InventoryValidationException($errors);
            }

            $countedLines = 0;
            foreach ($parsed as $lid => [$counted, $variance, $note]) {
                $this->stocktakes->updateLineCount($lid, $stocktakeId, $counted, $variance, $note);
                if ($counted !== null) {
                    $countedLines++;
                }
            }

            $this->audit->record(
                InventoryRules::MODULE,
                $actorUserId,
                $actorName,
                'inventory.stocktake.counts_saved',
                'inventory_stocktake',
                $stocktakeId,
                (string) $stk['reference_code'],
                sprintf('Saved counts on %s (%d/%d lines counted)', (string) $stk['reference_code'], $countedLines, count($lines)),
                null,
                ['counted_lines' => $countedLines, 'total_lines' => count($lines)],
            );

            if ($startedTx) {
                $this->pdo->commit();
            }
            return $countedLines;
        } catch (Throwable $e) {
            if ($startedTx && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    public function submit(int $stocktakeId, int $actorUserId, string $actorName): void
    {
        $startedTx = !$this->pdo->inTransaction();
        if ($startedTx) {
            $this->pdo->beginTransaction();
        }
        try {
            $stk = $this->stocktakes->lockById($stocktakeId);
            if ($stk === null) {
                throw new InventoryValidationException(['stocktake' => 'Stocktake was not found.']);
            }
            if ((string) $stk['status'] !== 'open') {
                throw new InventoryValidationException(['stocktake' => 'Only an open stocktake can be submitted.']);
            }
            $lines = $this->stocktakes->listLines($stocktakeId, true);
            $uncounted = 0;
            $discrepancies = 0;
            foreach ($lines as $line) {
                if ($line['counted_qty'] === null) {
                    $uncounted++;
                } elseif (UnitCatalog::compare((string) $line['variance_qty'], '0.000') !== 0) {
                    $discrepancies++;
                }
            }
            if ($uncounted > 0) {
                throw new InventoryValidationException([
                    'stocktake' => sprintf('Enter counted quantities for all remaining %d item(s) before submitting.', $uncounted),
                ]);
            }

            $this->stocktakes->markSubmitted($stocktakeId);
            $this->audit->record(
                InventoryRules::MODULE,
                $actorUserId,
                $actorName,
                'inventory.stocktake.submitted',
                'inventory_stocktake',
                $stocktakeId,
                (string) $stk['reference_code'],
                sprintf('Submitted stocktake %s for approval (%d discrepancies)', (string) $stk['reference_code'], $discrepancies),
                ['status' => 'open'],
                ['status' => 'submitted', 'discrepancies' => $discrepancies],
            );

            if ($startedTx) {
                $this->pdo->commit();
            }
        } catch (Throwable $e) {
            if ($startedTx && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Approves a submitted stocktake and posts controlled adjustment + movement
     * rows for every non-zero variance (locking balances in ascending `item_id` order
     * to prevent InnoDB deadlocks). Retains original counts & approval history.
     *
     * @return array{reference_code:string, posted_adjustments:int, self_approved:bool}
     */
    public function approveAndPost(int $stocktakeId, string $note, int $actorUserId, string $actorName): array
    {
        $cleanNote = trim($note);
        $startedTx = !$this->pdo->inTransaction();
        if ($startedTx) {
            $this->pdo->beginTransaction();
        }
        try {
            $stk = $this->stocktakes->lockById($stocktakeId);
            if ($stk === null) {
                throw new InventoryValidationException(['stocktake' => 'Stocktake was not found.']);
            }
            if ((string) $stk['status'] !== 'submitted') {
                throw new InventoryValidationException(['stocktake' => 'Only a submitted stocktake can be approved and posted.']);
            }

            $locationId = (int) $stk['location_id'];
            $ref = (string) $stk['reference_code'];
            $createdBy = (int) ($stk['created_by_user_id'] ?? 0);
            $selfApproved = $createdBy > 0 && $createdBy === $actorUserId;
            $lines = $this->stocktakes->listLines($stocktakeId, true);

            $postedCount = 0;
            foreach ($lines as $line) {
                if ($line['counted_qty'] === null || $line['variance_qty'] === null) {
                    continue;
                }
                $variance = (string) $line['variance_qty'];
                $cmp = UnitCatalog::compare($variance, '0.000');
                if ($cmp === 0) {
                    continue;
                }
                $itemId = (int) $line['item_id'];
                $baseUnit = (string) $line['base_unit'];
                $isIncrease = $cmp > 0;
                $absQty = $isIncrease ? $variance : UnitCatalog::negate($variance);

                $balance = $this->catalog->lockOrCreateBalance($itemId, $locationId);
                if (!$isIncrease && UnitCatalog::compare($balance['on_hand_qty'], $absQty) < 0) {
                    throw new InventoryValidationException([
                        'stocktake' => sprintf(
                            'Cannot post %s: live on-hand is %s %s, smaller than variance -%s %s. Re-count or resolve concurrent issues first.',
                            (string) $line['item_code'],
                            UnitCatalog::format($balance['on_hand_qty']),
                            UnitCatalog::symbol($baseUnit),
                            UnitCatalog::format($absQty),
                            UnitCatalog::symbol($baseUnit),
                        ),
                    ]);
                }

                $newOnHand = $isIncrease
                    ? UnitCatalog::add($balance['on_hand_qty'], $absQty)
                    : UnitCatalog::sub($balance['on_hand_qty'], $absQty);
                $this->catalog->updateBalance($balance['id'], $newOnHand, $balance['issued_qty']);

                $adjRef = $this->sequences->reserve('ADJ', 1)[0];
                $explanation = sprintf(
                    'Stocktake %s: system %s vs counted %s %s',
                    $ref,
                    UnitCatalog::format((string) $line['system_qty']),
                    UnitCatalog::format((string) $line['counted_qty']),
                    UnitCatalog::symbol($baseUnit),
                );
                if (!empty($line['note'])) {
                    $explanation .= ' — ' . (string) $line['note'];
                }

                $adjId = $this->adjustments->insert([
                    'reference_code' => $adjRef,
                    'item_id' => $itemId,
                    'location_id' => $locationId,
                    'direction' => $isIncrease ? 'increase' : 'decrease',
                    'entered_qty' => $absQty,
                    'entered_unit' => $baseUnit,
                    'base_qty' => $absQty,
                    'reason_code' => 'count_correction',
                    'explanation' => $explanation,
                    'status' => 'approved',
                    'adjustment_date_ec' => (string) $stk['count_date_ec'],
                    'adjustment_year' => (int) $stk['count_year'],
                    'adjustment_month' => (int) $stk['count_month'],
                    'adjustment_day' => (int) $stk['count_day'],
                    'stocktake_id' => $stocktakeId,
                    'requested_by_user_id' => $createdBy > 0 ? $createdBy : $actorUserId,
                    'requested_by_name' => $stk['created_by_name'] ?? $actorName,
                    'decided_by_user_id' => $actorUserId,
                    'decided_by_name' => $actorName,
                    'decided_at' => gmdate('Y-m-d H:i:s.u'),
                    'decision_note' => $cleanNote !== '' ? $cleanNote : 'Approved via stocktake ' . $ref,
                    'self_approved' => $selfApproved,
                ]);

                $movId = $this->movements->insert([
                    'reference_code' => $adjRef,
                    'movement_type' => $isIncrease ? 'adjustment_in' : 'adjustment_out',
                    'item_id' => $itemId,
                    'location_id' => $locationId,
                    'entered_qty' => $absQty,
                    'entered_unit' => $baseUnit,
                    'base_qty_delta' => $variance,
                    'balance_after' => $newOnHand,
                    'movement_date_ec' => (string) $stk['count_date_ec'],
                    'movement_year' => (int) $stk['count_year'],
                    'movement_month' => (int) $stk['count_month'],
                    'movement_day' => (int) $stk['count_day'],
                    'adjustment_id' => $adjId,
                    'stocktake_id' => $stocktakeId,
                    'notes' => $explanation,
                    'actor_user_id' => $actorUserId,
                    'actor_name' => $actorName,
                ]);
                $this->adjustments->attachPostedMovement($adjId, $movId);
                $postedCount++;
            }

            $this->stocktakes->markPosted($stocktakeId, $actorUserId, $actorName, $selfApproved);
            $this->audit->record(
                InventoryRules::MODULE,
                $actorUserId,
                $actorName,
                'inventory.stocktake.posted',
                'inventory_stocktake',
                $stocktakeId,
                $ref,
                sprintf('Approved and posted stocktake %s (%d adjustments)', $ref, $postedCount),
                ['status' => 'submitted'],
                ['status' => 'posted', 'posted_adjustments' => $postedCount, 'self_approved' => $selfApproved],
            );

            if ($startedTx) {
                $this->pdo->commit();
            }
            return ['reference_code' => $ref, 'posted_adjustments' => $postedCount, 'self_approved' => $selfApproved];
        } catch (Throwable $e) {
            if ($startedTx && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    public function cancel(int $stocktakeId, int $actorUserId, string $actorName): void
    {
        $startedTx = !$this->pdo->inTransaction();
        if ($startedTx) {
            $this->pdo->beginTransaction();
        }
        try {
            $stk = $this->stocktakes->lockById($stocktakeId);
            if ($stk === null) {
                throw new InventoryValidationException(['stocktake' => 'Stocktake was not found.']);
            }
            if (!in_array((string) $stk['status'], ['open', 'submitted'], true)) {
                throw new InventoryValidationException(['stocktake' => 'Only open or submitted stocktakes can be cancelled.']);
            }
            $prev = (string) $stk['status'];
            $this->stocktakes->markCancelled($stocktakeId);
            $this->audit->record(
                InventoryRules::MODULE,
                $actorUserId,
                $actorName,
                'inventory.stocktake.cancelled',
                'inventory_stocktake',
                $stocktakeId,
                (string) $stk['reference_code'],
                'Cancelled stocktake ' . (string) $stk['reference_code'],
                ['status' => $prev],
                ['status' => 'cancelled'],
            );
            if ($startedTx) {
                $this->pdo->commit();
            }
        } catch (Throwable $e) {
            if ($startedTx && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }
}
