<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Application\UseCases;

use App\Modules\Inventory\Domain\InventoryRules;
use App\Modules\Inventory\Domain\InventoryValidationException;
use App\Modules\Inventory\Infrastructure\Repositories\InventoryAdjustmentRepository;
use App\Modules\Inventory\Infrastructure\Repositories\InventoryCatalogRepository;
use App\Modules\Inventory\Infrastructure\Repositories\InventoryMovementRepository;
use App\Platform\Audit\BusinessAuditWriter;
use App\Platform\Calendar\EthiopianCalendar;
use App\Platform\Calendar\EthiopianDate;
use App\Platform\Numbering\SequenceNumberGenerator;
use App\Platform\Units\UnitCatalog;
use InvalidArgumentException;
use PDO;
use Throwable;

/**
 * Controlled stock adjustment workflow (PRD INV-03).
 *
 * Submitting an adjustment creates a `pending` record requiring explanation and
 * approval; stock balances only change when an authorized reviewer approves it
 * (inside a `FOR UPDATE` transaction with immutable ledger posting). Self-approval
 * is permitted per OD-08 and flagged `self_approved: true` in the audit trail.
 */
final class ManageStockAdjustmentUseCase
{
    public function __construct(
        private readonly PDO $pdo,
        private readonly InventoryCatalogRepository $catalog,
        private readonly InventoryMovementRepository $movements,
        private readonly InventoryAdjustmentRepository $adjustments,
        private readonly SequenceNumberGenerator $sequences,
        private readonly BusinessAuditWriter $audit,
    ) {
    }

    /**
     * @param array<string, mixed> $input
     * @return array{id:int, reference_code:string}
     */
    public function submit(array $input, int $actorUserId, string $actorName): array
    {
        $itemId = (int) ($input['item_id'] ?? 0);
        $locationId = (int) ($input['location_id'] ?? 0);
        $direction = strtolower(trim((string) ($input['direction'] ?? 'decrease')));
        $rawQty = (string) ($input['quantity'] ?? '');
        $enteredUnit = strtolower(trim((string) ($input['unit'] ?? '')));
        $reason = strtolower(trim((string) ($input['reason_code'] ?? '')));
        $explanation = trim((string) ($input['explanation'] ?? ''));
        $rawDate = trim((string) ($input['date_ec'] ?? ''));
        $errors = [];

        $item = $itemId > 0 ? $this->catalog->findItemById($itemId) : null;
        if ($item === null) {
            $errors['item_id'] = 'Select a valid inventory item.';
        }
        if ($locationId < 1 || $this->catalog->findLocationById($locationId) === null) {
            $errors['location_id'] = 'Select a valid location.';
        }
        if (!in_array($direction, InventoryRules::ADJUSTMENT_DIRECTIONS, true)) {
            $errors['direction'] = 'Choose increase or decrease.';
        }
        $enteredQty = '0.000';
        try {
            $enteredQty = UnitCatalog::parseQuantity($rawQty, false, false);
        } catch (InvalidArgumentException $e) {
            $errors['quantity'] = $e->getMessage();
        }
        if (!in_array($reason, InventoryRules::ADJUSTMENT_REASONS, true)) {
            $errors['reason_code'] = 'Select an adjustment reason.';
        }
        if (mb_strlen($explanation, 'UTF-8') < 5 || mb_strlen($explanation, 'UTF-8') > 1000) {
            $errors['explanation'] = 'Provide a clear explanation (at least 5 characters).';
        }
        $ecDate = null;
        if ($rawDate === '') {
            $ecDate = EthiopianCalendar::today();
        } else {
            try {
                $ecDate = EthiopianDate::parse($rawDate);
            } catch (InvalidArgumentException) {
                $errors['date_ec'] = 'Enter a valid Ethiopian date (DD/MM/YYYY).';
            }
        }

        $unit = '';
        $baseQty = '0.000';
        if ($item !== null && !isset($errors['quantity'])) {
            $baseUnit = (string) $item['base_unit'];
            $unit = $enteredUnit !== '' ? $enteredUnit : $baseUnit;
            $conversions = $this->catalog->conversionMapForItem($itemId);
            try {
                $baseQty = UnitCatalog::toBaseQuantity($enteredQty, $unit, $baseUnit, $conversions);
            } catch (InvalidArgumentException $e) {
                $errors['unit'] = $e->getMessage();
            }
        }

        if ($errors !== [] || $item === null || $ecDate === null) {
            throw new InventoryValidationException($errors);
        }

        $startedTx = !$this->pdo->inTransaction();
        if ($startedTx) {
            $this->pdo->beginTransaction();
        }
        try {
            $ref = $this->sequences->reserve('ADJ', 1)[0];
            $id = $this->adjustments->insert([
                'reference_code' => $ref,
                'item_id' => $itemId,
                'location_id' => $locationId,
                'direction' => $direction,
                'entered_qty' => $enteredQty,
                'entered_unit' => $unit,
                'base_qty' => $baseQty,
                'reason_code' => $reason,
                'explanation' => $explanation,
                'status' => 'pending',
                'adjustment_date_ec' => $ecDate->formatStorage(),
                'adjustment_year' => $ecDate->year,
                'adjustment_month' => $ecDate->month,
                'adjustment_day' => $ecDate->day,
                'requested_by_user_id' => $actorUserId,
                'requested_by_name' => $actorName,
            ]);

            $this->audit->record(
                InventoryRules::MODULE,
                $actorUserId,
                $actorName,
                'inventory.adjustment.submitted',
                'inventory_item',
                $itemId,
                (string) $item['item_code'],
                sprintf('Submitted %s adjustment %s (%s %s, %s)', $direction, $ref, UnitCatalog::format($baseQty), UnitCatalog::symbol((string) $item['base_unit']), $reason),
                null,
                ['reference_code' => $ref, 'direction' => $direction, 'base_qty' => $baseQty, 'reason_code' => $reason, 'status' => 'pending'],
            );

            if ($startedTx) {
                $this->pdo->commit();
            }
            return ['id' => $id, 'reference_code' => $ref];
        } catch (Throwable $e) {
            if ($startedTx && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    /**
     * @return array{reference_code:string, status:string, self_approved:bool}
     */
    public function decide(
        int $adjustmentId,
        string $decision,
        string $note,
        int $actorUserId,
        string $actorName,
    ): array {
        $decision = strtolower(trim($decision));
        if (!in_array($decision, InventoryRules::ADJUSTMENT_DECISIONS, true)) {
            throw new InventoryValidationException(['decision' => 'Invalid adjustment decision.']);
        }
        $cleanNote = trim($note);
        if ($decision === 'reject' && mb_strlen($cleanNote, 'UTF-8') < 3) {
            throw new InventoryValidationException(['decision_note' => 'Provide a short reason when rejecting an adjustment.']);
        }

        $startedTx = !$this->pdo->inTransaction();
        if ($startedTx) {
            $this->pdo->beginTransaction();
        }
        try {
            $adj = $this->adjustments->lockById($adjustmentId);
            if ($adj === null) {
                throw new InventoryValidationException(['adjustment' => 'Stock adjustment request was not found.']);
            }
            if ((string) $adj['status'] !== 'pending') {
                throw new InventoryValidationException(['adjustment' => 'This adjustment has already been decided.']);
            }

            $itemId = (int) $adj['item_id'];
            $locationId = (int) $adj['location_id'];
            $item = $this->catalog->lockItemById($itemId);
            $itemCode = $item !== null ? (string) $item['item_code'] : '#' . $itemId;
            $baseUnit = $item !== null ? (string) $item['base_unit'] : (string) $adj['entered_unit'];

            $requestedBy = (int) ($adj['requested_by_user_id'] ?? 0);
            $selfApproved = $decision === 'approve' && $requestedBy > 0 && $requestedBy === $actorUserId;
            $postedMovementId = null;

            if ($decision === 'approve') {
                $balance = $this->catalog->lockOrCreateBalance($itemId, $locationId);
                $baseQty = (string) $adj['base_qty'];
                $isIncrease = (string) $adj['direction'] === 'increase';
                if (!$isIncrease && UnitCatalog::compare($balance['on_hand_qty'], $baseQty) < 0) {
                    throw new InventoryValidationException([
                        'adjustment' => sprintf(
                            'Cannot approve decrease: current on-hand at this location is %s %s (below %s %s).',
                            UnitCatalog::format($balance['on_hand_qty']),
                            UnitCatalog::symbol($baseUnit),
                            UnitCatalog::format($baseQty),
                            UnitCatalog::symbol($baseUnit),
                        ),
                    ]);
                }

                $newOnHand = $isIncrease
                    ? UnitCatalog::add($balance['on_hand_qty'], $baseQty)
                    : UnitCatalog::sub($balance['on_hand_qty'], $baseQty);
                $delta = $isIncrease ? $baseQty : UnitCatalog::negate($baseQty);
                $this->catalog->updateBalance($balance['id'], $newOnHand, $balance['issued_qty']);

                $postedMovementId = $this->movements->insert([
                    'reference_code' => (string) $adj['reference_code'],
                    'movement_type' => $isIncrease ? 'adjustment_in' : 'adjustment_out',
                    'item_id' => $itemId,
                    'location_id' => $locationId,
                    'entered_qty' => (string) $adj['entered_qty'],
                    'entered_unit' => (string) $adj['entered_unit'],
                    'base_qty_delta' => $delta,
                    'balance_after' => $newOnHand,
                    'movement_date_ec' => (string) $adj['adjustment_date_ec'],
                    'movement_year' => (int) $adj['adjustment_year'],
                    'movement_month' => (int) $adj['adjustment_month'],
                    'movement_day' => (int) $adj['adjustment_day'],
                    'adjustment_id' => $adjustmentId,
                    'notes' => '[' . (string) $adj['reason_code'] . '] ' . (string) $adj['explanation'],
                    'actor_user_id' => $actorUserId,
                    'actor_name' => $actorName,
                ]);
                $newStatus = 'approved';
            } elseif ($decision === 'reject') {
                $newStatus = 'rejected';
            } else {
                $newStatus = 'cancelled';
            }

            $this->adjustments->recordDecision(
                $adjustmentId,
                $newStatus,
                $actorUserId,
                $actorName,
                $cleanNote !== '' ? $cleanNote : null,
                $selfApproved,
                $postedMovementId,
            );

            $this->audit->record(
                InventoryRules::MODULE,
                $actorUserId,
                $actorName,
                'inventory.adjustment.' . $newStatus,
                'inventory_item',
                $itemId,
                $itemCode,
                sprintf('%s stock adjustment %s', ucfirst($newStatus), (string) $adj['reference_code']),
                ['status' => 'pending'],
                [
                    'reference_code' => $adj['reference_code'],
                    'status' => $newStatus,
                    'self_approved' => $selfApproved,
                    'posted_movement_id' => $postedMovementId,
                    'decision_note' => $cleanNote !== '' ? $cleanNote : null,
                ],
            );

            if ($startedTx) {
                $this->pdo->commit();
            }
            return [
                'reference_code' => (string) $adj['reference_code'],
                'status' => $newStatus,
                'self_approved' => $selfApproved,
            ];
        } catch (Throwable $e) {
            if ($startedTx && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }
}
