<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Application\UseCases;

use App\Modules\Inventory\Domain\InventoryRules;
use App\Modules\Inventory\Domain\InventoryValidationException;
use App\Modules\Inventory\Infrastructure\Repositories\InventoryCatalogRepository;
use App\Modules\Inventory\Infrastructure\Repositories\InventoryMovementRepository;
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
 * Concurrency-safe stock receive, issue, reusable-item return, and acknowledgment
 * use cases (PRD INV-02, Architecture Baseline §8).
 *
 * Every quantity mutation executes inside an InnoDB transaction using
 * `SELECT ... FOR UPDATE` on `inventory_stock_balances` and appends an immutable
 * ledger row in `inventory_movements`.
 */
final class RecordStockMovementUseCase
{
    public function __construct(
        private readonly PDO $pdo,
        private readonly InventoryCatalogRepository $catalog,
        private readonly InventoryMovementRepository $movements,
        private readonly SequenceNumberGenerator $sequences,
        private readonly BusinessAuditWriter $audit,
    ) {
    }

    /**
     * @param array<string, mixed> $input
     * @return array{id:int, reference_code:string, base_qty:string, balance_after:string}
     */
    public function receive(array $input, int $actorUserId, string $actorName): array
    {
        $itemId = (int) ($input['item_id'] ?? 0);
        $locationId = (int) ($input['location_id'] ?? 0);
        $rawQty = (string) ($input['quantity'] ?? '');
        $enteredUnit = strtolower(trim((string) ($input['unit'] ?? '')));
        $rawDate = trim((string) ($input['date_ec'] ?? ''));
        $supplier = trim((string) ($input['supplier_name'] ?? ''));
        $poRef = trim((string) ($input['purchase_reference'] ?? ''));
        $condition = trim((string) ($input['condition_label'] ?? 'New'));
        $rawUnitCost = trim((string) ($input['unit_cost'] ?? ''));
        $notes = trim((string) ($input['notes'] ?? ''));
        $errors = [];

        if ($itemId < 1) {
            $errors['item_id'] = 'Select an inventory item.';
        }
        if ($locationId < 1 || !$this->catalog->locationExistsActive($locationId)) {
            $errors['location_id'] = 'Select an active receiving location.';
        }
        $enteredQty = '0.000';
        try {
            $enteredQty = UnitCatalog::parseQuantity($rawQty, false, false);
        } catch (InvalidArgumentException $e) {
            $errors['quantity'] = $e->getMessage();
        }
        $ecDate = $this->parseDateOrError($rawDate, $errors);
        if (!in_array($condition, ['New', 'Good', 'Fair', 'Damaged'], true)) {
            $errors['condition_label'] = 'Choose a valid received condition.';
        }
        if (mb_strlen($supplier, 'UTF-8') > 160) {
            $errors['supplier_name'] = 'Supplier name may not exceed 160 characters.';
        }
        if (mb_strlen($poRef, 'UTF-8') > 40) {
            $errors['purchase_reference'] = 'Purchase reference may not exceed 40 characters.';
        }
        $unitCostCents = null;
        $totalCostCents = null;
        if ($rawUnitCost !== '') {
            try {
                $unitCostCents = EtbMoney::parse($rawUnitCost, false)->minorUnits();
                if (!isset($errors['quantity'])) {
                    $totalCostCents = UnitCatalog::totalCostMinor($enteredQty, $unitCostCents);
                }
            } catch (InvalidArgumentException $e) {
                $errors['unit_cost'] = $e->getMessage();
            }
        }
        if ($errors !== [] || $ecDate === null) {
            throw new InventoryValidationException($errors);
        }

        return $this->inTransaction(function () use (
            $itemId, $locationId, $enteredQty, $enteredUnit, $ecDate,
            $supplier, $poRef, $condition, $unitCostCents, $totalCostCents,
            $notes, $actorUserId, $actorName
        ): array {
            $item = $this->catalog->lockItemById($itemId);
            if ($item === null || !(bool) $item['is_active']) {
                throw new InventoryValidationException(['item_id' => 'Selected inventory item is missing or inactive.']);
            }
            $baseUnit = (string) $item['base_unit'];
            $unit = $enteredUnit !== '' ? $enteredUnit : $baseUnit;
            $conversions = $this->catalog->conversionMapForItem($itemId);
            try {
                $baseQty = UnitCatalog::toBaseQuantity($enteredQty, $unit, $baseUnit, $conversions);
            } catch (InvalidArgumentException $e) {
                throw new InventoryValidationException(['unit' => $e->getMessage()]);
            }

            $balance = $this->catalog->lockOrCreateBalance($itemId, $locationId);
            $newOnHand = UnitCatalog::add($balance['on_hand_qty'], $baseQty);
            $this->catalog->updateBalance($balance['id'], $newOnHand, $balance['issued_qty']);

            $ref = $this->sequences->reserve('RCV', 1)[0];
            $movId = $this->movements->insert([
                'reference_code' => $ref,
                'movement_type' => 'receive',
                'item_id' => $itemId,
                'location_id' => $locationId,
                'entered_qty' => $enteredQty,
                'entered_unit' => $unit,
                'base_qty_delta' => $baseQty,
                'balance_after' => $newOnHand,
                'unit_cost_cents' => $unitCostCents,
                'total_cost_cents' => $totalCostCents,
                'movement_date_ec' => $ecDate->formatStorage(),
                'movement_year' => $ecDate->year,
                'movement_month' => $ecDate->month,
                'movement_day' => $ecDate->day,
                'supplier_name' => $supplier !== '' ? $supplier : null,
                'purchase_reference' => $poRef !== '' ? $poRef : null,
                'condition_label' => $condition,
                'notes' => $notes !== '' ? $notes : null,
                'actor_user_id' => $actorUserId,
                'actor_name' => $actorName,
            ]);

            $this->audit->record(
                InventoryRules::MODULE,
                $actorUserId,
                $actorName,
                'inventory.stock.received',
                'inventory_item',
                $itemId,
                (string) $item['item_code'],
                sprintf('Received %s %s (%s %s) via %s', UnitCatalog::format($enteredQty), UnitCatalog::symbol($unit), UnitCatalog::format($baseQty), UnitCatalog::symbol($baseUnit), $ref),
                ['location_id' => $locationId, 'on_hand_qty' => $balance['on_hand_qty']],
                ['reference_code' => $ref, 'location_id' => $locationId, 'on_hand_qty' => $newOnHand, 'unit_cost_cents' => $unitCostCents],
            );

            return ['id' => $movId, 'reference_code' => $ref, 'base_qty' => $baseQty, 'balance_after' => $newOnHand];
        });
    }

    /**
     * @param array<string, mixed> $input
     * @return array{id:int, reference_code:string, base_qty:string, balance_after:string}
     */
    public function issue(array $input, int $actorUserId, string $actorName): array
    {
        $itemId = (int) ($input['item_id'] ?? 0);
        $locationId = (int) ($input['location_id'] ?? 0);
        $rawQty = (string) ($input['quantity'] ?? '');
        $enteredUnit = strtolower(trim((string) ($input['unit'] ?? '')));
        $rawDate = trim((string) ($input['date_ec'] ?? ''));
        $recipient = trim((string) ($input['recipient_name'] ?? ''));
        $department = trim((string) ($input['recipient_department'] ?? ''));
        $purpose = trim((string) ($input['purpose'] ?? ''));
        $notes = trim((string) ($input['notes'] ?? ''));
        $errors = [];

        if ($itemId < 1) {
            $errors['item_id'] = 'Select an inventory item.';
        }
        if ($locationId < 1 || !$this->catalog->locationExistsActive($locationId)) {
            $errors['location_id'] = 'Select an active issuing location.';
        }
        $enteredQty = '0.000';
        try {
            $enteredQty = UnitCatalog::parseQuantity($rawQty, false, false);
        } catch (InvalidArgumentException $e) {
            $errors['quantity'] = $e->getMessage();
        }
        $ecDate = $this->parseDateOrError($rawDate, $errors);
        if ($recipient === '' || mb_strlen($recipient, 'UTF-8') > 160) {
            $errors['recipient_name'] = 'Enter the recipient name (staff, class, or approved person).';
        }
        if (mb_strlen($department, 'UTF-8') > 140) {
            $errors['recipient_department'] = 'Department may not exceed 140 characters.';
        }
        if ($purpose === '' || mb_strlen($purpose, 'UTF-8') > 255) {
            $errors['purpose'] = 'Enter the purpose for issuing this stock.';
        }
        if ($errors !== [] || $ecDate === null) {
            throw new InventoryValidationException($errors);
        }

        return $this->inTransaction(function () use (
            $itemId, $locationId, $enteredQty, $enteredUnit, $ecDate,
            $recipient, $department, $purpose, $notes, $actorUserId, $actorName
        ): array {
            $item = $this->catalog->lockItemById($itemId);
            if ($item === null || !(bool) $item['is_active']) {
                throw new InventoryValidationException(['item_id' => 'Selected inventory item is missing or inactive.']);
            }
            $baseUnit = (string) $item['base_unit'];
            $unit = $enteredUnit !== '' ? $enteredUnit : $baseUnit;
            $conversions = $this->catalog->conversionMapForItem($itemId);
            try {
                $baseQty = UnitCatalog::toBaseQuantity($enteredQty, $unit, $baseUnit, $conversions);
            } catch (InvalidArgumentException $e) {
                throw new InventoryValidationException(['unit' => $e->getMessage()]);
            }

            $balance = $this->catalog->lockOrCreateBalance($itemId, $locationId);
            if (UnitCatalog::compare($balance['on_hand_qty'], $baseQty) < 0) {
                throw new InventoryValidationException([
                    'quantity' => sprintf(
                        'Insufficient stock at this location. Available: %s %s, requested: %s %s.',
                        UnitCatalog::format($balance['on_hand_qty']),
                        UnitCatalog::symbol($baseUnit),
                        UnitCatalog::format($baseQty),
                        UnitCatalog::symbol($baseUnit),
                    ),
                ]);
            }

            $newOnHand = UnitCatalog::sub($balance['on_hand_qty'], $baseQty);
            $newIssued = (string) $item['item_type'] === 'reusable'
                ? UnitCatalog::add($balance['issued_qty'], $baseQty)
                : $balance['issued_qty'];
            $this->catalog->updateBalance($balance['id'], $newOnHand, $newIssued);

            $ref = $this->sequences->reserve('ISS', 1)[0];
            $movId = $this->movements->insert([
                'reference_code' => $ref,
                'movement_type' => 'issue',
                'item_id' => $itemId,
                'location_id' => $locationId,
                'entered_qty' => $enteredQty,
                'entered_unit' => $unit,
                'base_qty_delta' => UnitCatalog::negate($baseQty),
                'balance_after' => $newOnHand,
                'movement_date_ec' => $ecDate->formatStorage(),
                'movement_year' => $ecDate->year,
                'movement_month' => $ecDate->month,
                'movement_day' => $ecDate->day,
                'recipient_name' => $recipient,
                'recipient_department' => $department !== '' ? $department : null,
                'purpose' => $purpose,
                'notes' => $notes !== '' ? $notes : null,
                'actor_user_id' => $actorUserId,
                'actor_name' => $actorName,
            ]);

            $this->audit->record(
                InventoryRules::MODULE,
                $actorUserId,
                $actorName,
                'inventory.stock.issued',
                'inventory_item',
                $itemId,
                (string) $item['item_code'],
                sprintf('Issued %s %s to %s via %s', UnitCatalog::format($baseQty), UnitCatalog::symbol($baseUnit), $recipient, $ref),
                ['location_id' => $locationId, 'on_hand_qty' => $balance['on_hand_qty'], 'issued_qty' => $balance['issued_qty']],
                ['reference_code' => $ref, 'location_id' => $locationId, 'on_hand_qty' => $newOnHand, 'issued_qty' => $newIssued, 'recipient_name' => $recipient],
            );

            return ['id' => $movId, 'reference_code' => $ref, 'base_qty' => $baseQty, 'balance_after' => $newOnHand];
        });
    }

    /**
     * Records a return ONLY for a previously issued `reusable` item, linked to
     * its original issue movement (PRD INV-02). Captures OK, damaged, or lost outcome.
     *
     * @param array<string, mixed> $input
     * @return array{id:int, reference_code:string, base_qty:string, balance_after:string}
     */
    public function returnReusable(array $input, int $actorUserId, string $actorName): array
    {
        $issueId = (int) ($input['issue_movement_id'] ?? 0);
        $rawQty = (string) ($input['quantity'] ?? '');
        $enteredUnit = strtolower(trim((string) ($input['unit'] ?? '')));
        $outcome = strtolower(trim((string) ($input['return_outcome'] ?? 'returned_ok')));
        $rawDate = trim((string) ($input['date_ec'] ?? ''));
        $notes = trim((string) ($input['notes'] ?? ''));
        $errors = [];

        if ($issueId < 1) {
            $errors['issue_movement_id'] = 'Select the original reusable issue record.';
        }
        $enteredQty = '0.000';
        try {
            $enteredQty = UnitCatalog::parseQuantity($rawQty, false, false);
        } catch (InvalidArgumentException $e) {
            $errors['quantity'] = $e->getMessage();
        }
        if (!in_array($outcome, InventoryRules::RETURN_OUTCOMES, true)) {
            $errors['return_outcome'] = 'Choose a valid return outcome (good, damaged, or lost).';
        }
        $ecDate = $this->parseDateOrError($rawDate, $errors);
        if ($errors !== [] || $ecDate === null) {
            throw new InventoryValidationException($errors);
        }

        return $this->inTransaction(function () use (
            $issueId, $enteredQty, $enteredUnit, $outcome, $ecDate,
            $notes, $actorUserId, $actorName
        ): array {
            $orig = $this->movements->lockById($issueId);
            if ($orig === null || (string) $orig['movement_type'] !== 'issue') {
                throw new InventoryValidationException(['issue_movement_id' => 'Original stock issue record was not found.']);
            }
            $itemId = (int) $orig['item_id'];
            $locationId = (int) $orig['location_id'];
            $item = $this->catalog->lockItemById($itemId);
            if ($item === null) {
                throw new InventoryValidationException(['issue_movement_id' => 'Associated inventory item was not found.']);
            }
            if ((string) $item['item_type'] !== 'reusable') {
                throw new InventoryValidationException(['issue_movement_id' => 'Only reusable items can be returned; consumables cannot be returned.']);
            }

            $baseUnit = (string) $item['base_unit'];
            $unit = $enteredUnit !== '' ? $enteredUnit : $baseUnit;
            $conversions = $this->catalog->conversionMapForItem($itemId);
            try {
                $baseQty = UnitCatalog::toBaseQuantity($enteredQty, $unit, $baseUnit, $conversions);
            } catch (InvalidArgumentException $e) {
                throw new InventoryValidationException(['unit' => $e->getMessage()]);
            }

            $issuedBase = UnitCatalog::negate((string) $orig['base_qty_delta']);
            $alreadyReturned = (string) $orig['returned_qty'];
            $remaining = UnitCatalog::sub($issuedBase, $alreadyReturned);
            if (UnitCatalog::compare($remaining, $baseQty) < 0) {
                throw new InventoryValidationException([
                    'quantity' => sprintf(
                        'Return exceeds outstanding issued quantity (%s %s remaining on %s).',
                        UnitCatalog::format($remaining),
                        UnitCatalog::symbol($baseUnit),
                        (string) $orig['reference_code'],
                    ),
                ]);
            }

            $balance = $this->catalog->lockOrCreateBalance($itemId, $locationId);
            $newIssued = UnitCatalog::sub($balance['issued_qty'], $baseQty);
            if (UnitCatalog::compare($newIssued, '0.000') < 0) {
                $newIssued = '0.000';
            }
            if ($outcome === 'lost') {
                $newOnHand = $balance['on_hand_qty'];
                $baseDelta = '0.000';
                $condLabel = 'Lost';
            } else {
                $newOnHand = UnitCatalog::add($balance['on_hand_qty'], $baseQty);
                $baseDelta = $baseQty;
                $condLabel = $outcome === 'returned_damaged' ? 'Damaged' : 'Good';
            }

            $this->catalog->updateBalance($balance['id'], $newOnHand, $newIssued);
            $this->movements->updateReturnedQty($issueId, UnitCatalog::add($alreadyReturned, $baseQty));

            $ref = $this->sequences->reserve('RTN', 1)[0];
            $movId = $this->movements->insert([
                'reference_code' => $ref,
                'movement_type' => 'return',
                'item_id' => $itemId,
                'location_id' => $locationId,
                'entered_qty' => $enteredQty,
                'entered_unit' => $unit,
                'base_qty_delta' => $baseDelta,
                'balance_after' => $newOnHand,
                'movement_date_ec' => $ecDate->formatStorage(),
                'movement_year' => $ecDate->year,
                'movement_month' => $ecDate->month,
                'movement_day' => $ecDate->day,
                'recipient_name' => $orig['recipient_name'],
                'recipient_department' => $orig['recipient_department'],
                'condition_label' => $condLabel,
                'return_outcome' => $outcome,
                'related_movement_id' => $issueId,
                'notes' => $notes !== '' ? $notes : null,
                'actor_user_id' => $actorUserId,
                'actor_name' => $actorName,
            ]);

            $this->audit->record(
                InventoryRules::MODULE,
                $actorUserId,
                $actorName,
                'inventory.stock.returned',
                'inventory_item',
                $itemId,
                (string) $item['item_code'],
                sprintf('Recorded %s (%s %s) against %s via %s', $outcome, UnitCatalog::format($baseQty), UnitCatalog::symbol($baseUnit), (string) $orig['reference_code'], $ref),
                ['location_id' => $locationId, 'on_hand_qty' => $balance['on_hand_qty'], 'issued_qty' => $balance['issued_qty']],
                ['reference_code' => $ref, 'related_issue' => $orig['reference_code'], 'outcome' => $outcome, 'on_hand_qty' => $newOnHand, 'issued_qty' => $newIssued],
            );

            return ['id' => $movId, 'reference_code' => $ref, 'base_qty' => $baseQty, 'balance_after' => $newOnHand];
        });
    }

    public function acknowledge(int $movementId, string $acknowledgedBy, int $actorUserId, string $actorName): void
    {
        $by = trim($acknowledgedBy);
        if ($by === '') {
            $by = $actorName;
        }
        if (mb_strlen($by, 'UTF-8') > 160) {
            throw new InventoryValidationException(['acknowledged_by' => 'Name may not exceed 160 characters.']);
        }
        $mov = $this->movements->findById($movementId);
        if ($mov === null || (string) $mov['movement_type'] !== 'issue') {
            throw new InventoryValidationException(['movement' => 'Stock issue record was not found.']);
        }
        if ($mov['acknowledged_at'] !== null) {
            return;
        }
        $this->movements->markAcknowledged($movementId, $by);
        $this->audit->record(
            InventoryRules::MODULE,
            $actorUserId,
            $actorName,
            'inventory.stock.acknowledged',
            'inventory_item',
            (int) $mov['item_id'],
            (string) $mov['item_code'],
            sprintf('Acknowledged issue %s by %s', (string) $mov['reference_code'], $by),
            null,
            ['reference_code' => $mov['reference_code'], 'acknowledged_by' => $by],
        );
    }

    /** @param array<string, string> $errors */
    private function parseDateOrError(string $rawDate, array &$errors): ?EthiopianDate
    {
        if ($rawDate === '') {
            return EthiopianCalendar::today();
        }
        try {
            return EthiopianDate::parse($rawDate);
        } catch (InvalidArgumentException) {
            $errors['date_ec'] = 'Enter a valid Ethiopian date (DD/MM/YYYY).';
            return null;
        }
    }

    /**
     * @template T
     * @param callable(): T $fn
     * @return T
     */
    private function inTransaction(callable $fn): mixed
    {
        $startedTx = !$this->pdo->inTransaction();
        if ($startedTx) {
            $this->pdo->beginTransaction();
        }
        try {
            $result = $fn();
            if ($startedTx) {
                $this->pdo->commit();
            }
            return $result;
        } catch (Throwable $e) {
            if ($startedTx && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }
}
