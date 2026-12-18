<?php

declare(strict_types=1);

namespace App\Modules\Procurement\Application\UseCases;

use App\Modules\Assets\Infrastructure\Repositories\AssetCategoryRepository;
use App\Modules\Inventory\Infrastructure\Repositories\InventoryCatalogRepository;
use App\Modules\Procurement\Domain\ProcurementRules;
use App\Modules\Procurement\Domain\ProcurementValidationException;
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
 * Manages the full Purchase Request (PR) lifecycle: draft creation, header edits,
 * line items (asset/inventory/service), supplier quotations, submission, and
 * approval decisions synchronized with the shared asset_requests inbox (PRD §5.4).
 */
final class ManagePurchaseRequestUseCase
{
    public const int MAX_ASSET_QTY_PER_LINE = 50;

    public function __construct(
        private readonly PDO $pdo,
        private readonly PurchaseRequestRepository $requests,
        private readonly SupplierRepository $suppliers,
        private readonly InventoryCatalogRepository $inventory,
        private readonly AssetCategoryRepository $assetCategories,
        private readonly SequenceNumberGenerator $sequences,
        private readonly BusinessAuditWriter $audit,
    ) {
    }

    /**
     * @param array<string, mixed> $input
     * @return array{id:int, request_number:string, title:string}
     */
    public function create(array $input, int $actorUserId, string $actorName): array
    {
        $clean = $this->validateHeader($input, true);
        return $this->inTransaction(function () use ($clean, $actorUserId, $actorName): array {
            $num = $this->sequences->reserve('PR', 1)[0];
            /** @var EthiopianDate $reqDate */
            $reqDate = $clean['request_date'];
            $id = $this->requests->insert([
                'request_number' => $num,
                'title' => $clean['title'],
                'requesting_department' => $clean['requesting_department'],
                'priority' => $clean['priority'],
                'request_date_ec' => $reqDate->formatStorage(),
                'request_year' => $reqDate->year,
                'request_month' => $reqDate->month,
                'request_day' => $reqDate->day,
                'needed_by_date_ec' => $clean['needed_by_date_ec'],
                'preferred_supplier_id' => $clean['preferred_supplier_id'],
                'preferred_supplier_name' => $clean['preferred_supplier_name'],
                'target_location_id' => $clean['target_location_id'],
                'reason' => $clean['reason'],
                'budget_reference' => $clean['budget_reference'],
                'finance_reference' => $clean['finance_reference'],
                'notes' => $clean['notes'],
                'requested_by_user_id' => $actorUserId,
                'requested_by_name' => mb_substr($actorName, 0, 160, 'UTF-8'),
            ]);
            $this->audit->record(
                ProcurementRules::MODULE,
                $actorUserId,
                $actorName,
                'procurement.request.created',
                'procurement_request',
                $id,
                $num,
                sprintf('Created purchase request %s — %s', $num, $clean['title']),
                null,
                ['status' => 'draft', 'priority' => $clean['priority'], 'department' => $clean['requesting_department']],
            );
            return ['id' => $id, 'request_number' => $num, 'title' => $clean['title']];
        });
    }

    /** @param array<string, mixed> $input */
    public function updateHeader(int $requestId, array $input, int $actorUserId, string $actorName): void
    {
        $clean = $this->validateHeader($input, false);
        $this->inTransaction(function () use ($requestId, $clean, $actorUserId, $actorName): void {
            $pr = $this->requests->lockById($requestId);
            if ($pr === null) {
                throw new ProcurementValidationException(['request' => 'Purchase request was not found.']);
            }
            if (!in_array((string) $pr['status'], ProcurementRules::EDITABLE_REQUEST_STATUSES, true)) {
                throw new ProcurementValidationException(['request' => 'Only draft or returned purchase requests can be edited.']);
            }
            $this->requests->updateHeader($requestId, $clean);
            $this->audit->record(
                ProcurementRules::MODULE,
                $actorUserId,
                $actorName,
                'procurement.request.updated',
                'procurement_request',
                $requestId,
                (string) $pr['request_number'],
                sprintf('Updated header for %s', (string) $pr['request_number']),
                ['title' => $pr['title'], 'priority' => $pr['priority']],
                ['title' => $clean['title'], 'priority' => $clean['priority']],
            );
        });
    }

    /** @param array<string, mixed> $input */
    public function addLine(int $requestId, array $input, int $actorUserId, string $actorName): int
    {
        $kind = trim((string) ($input['item_kind'] ?? ''));
        $description = trim((string) ($input['description'] ?? ''));
        $catId = (int) ($input['asset_category_id'] ?? 0);
        $invId = (int) ($input['inventory_item_id'] ?? 0);
        $unit = strtolower(trim((string) ($input['unit'] ?? '')));
        $rawQty = (string) ($input['requested_qty'] ?? '');
        $rawCost = trim((string) ($input['estimated_unit_cost'] ?? '0'));
        $specs = ProcurementRules::cleanOptional((string) ($input['specifications'] ?? ''), 255);
        $errors = [];

        if (!in_array($kind, ProcurementRules::ITEM_KINDS, true)) {
            $errors['item_kind'] = 'Choose a valid line type (fixed asset, inventory item, or service).';
        }

        $qty = '0.000';
        try {
            $qty = UnitCatalog::parseQuantity($rawQty, false, false);
        } catch (InvalidArgumentException $e) {
            $errors['requested_qty'] = $e->getMessage();
        }

        $unitCostCents = 0;
        if ($rawCost !== '') {
            try {
                $unitCostCents = EtbMoney::parse($rawCost, false)->minorUnits();
            } catch (InvalidArgumentException $e) {
                $errors['estimated_unit_cost'] = $e->getMessage();
            }
        }

        $resolvedCatId = null;
        $resolvedInvId = null;
        $resolvedUnit = $unit !== '' ? $unit : 'pcs';

        if ($kind === 'asset') {
            $resolvedUnit = 'pcs';
            if (!isset($errors['requested_qty'])) {
                if (!UnitCatalog::isWholeNumber($qty)) {
                    $errors['requested_qty'] = 'Fixed asset quantity must be a whole number.';
                } elseif ((int) $qty > self::MAX_ASSET_QTY_PER_LINE) {
                    $errors['requested_qty'] = 'Fixed asset lines allow up to 50 whole units per line (split larger orders across lines).';
                }
            }
            if ($catId < 1) {
                $errors['asset_category_id'] = 'Select an active asset category for fixed asset lines.';
            } else {
                $cat = $this->assetCategories->find($catId);
                if ($cat === null || !$cat['is_active']) {
                    $errors['asset_category_id'] = 'Selected asset category is missing or inactive.';
                } else {
                    $resolvedCatId = $catId;
                }
            }
            if ($description === '' || mb_strlen($description, 'UTF-8') > 220) {
                $errors['description'] = 'Enter a description for the fixed asset (max 220 characters).';
            }
        } elseif ($kind === 'inventory') {
            if ($invId < 1) {
                $errors['inventory_item_id'] = 'Select an active inventory catalogue item.';
            } else {
                $item = $this->inventory->findItemById($invId);
                if ($item === null || !(bool) $item['is_active']) {
                    $errors['inventory_item_id'] = 'Selected inventory item is missing or inactive.';
                } else {
                    $resolvedInvId = $invId;
                    $baseUnit = (string) $item['base_unit'];
                    $resolvedUnit = $unit !== '' ? $unit : $baseUnit;
                    if (!isset($errors['requested_qty'])) {
                        $conversions = $this->inventory->conversionMapForItem($invId);
                        try {
                            UnitCatalog::toBaseQuantity($qty, $resolvedUnit, $baseUnit, $conversions);
                        } catch (InvalidArgumentException $e) {
                            $errors['unit'] = $e->getMessage();
                        }
                    }
                    if ($description === '') {
                        $description = (string) $item['name'];
                    }
                }
            }
            if ($description === '' && !isset($errors['inventory_item_id'])) {
                $errors['description'] = 'Enter a line description.';
            } elseif (mb_strlen($description, 'UTF-8') > 220) {
                $errors['description'] = 'Description may not exceed 220 characters.';
            }
        } elseif ($kind === 'service') {
            if (!UnitCatalog::isValidUnit($resolvedUnit)) {
                $errors['unit'] = 'Select a valid unit of measure.';
            }
            if ($description === '' || mb_strlen($description, 'UTF-8') > 220) {
                $errors['description'] = 'Enter a service or expense description (max 220 characters).';
            }
        }

        if ($errors !== []) {
            throw new ProcurementValidationException($errors);
        }

        try {
            $lineTotalCents = UnitCatalog::totalCostMinor($qty, $unitCostCents);
        } catch (InvalidArgumentException $e) {
            throw new ProcurementValidationException(['estimated_unit_cost' => $e->getMessage()]);
        }

        return $this->inTransaction(function () use (
            $requestId, $kind, $description, $resolvedCatId, $resolvedInvId,
            $resolvedUnit, $qty, $unitCostCents, $lineTotalCents, $specs,
            $actorUserId, $actorName
        ): int {
            $pr = $this->requests->lockById($requestId);
            if ($pr === null) {
                throw new ProcurementValidationException(['request' => 'Purchase request was not found.']);
            }
            if (!in_array((string) $pr['status'], ProcurementRules::EDITABLE_REQUEST_STATUSES, true)) {
                throw new ProcurementValidationException(['request' => 'Lines can only be added to draft or returned purchase requests.']);
            }
            if (count($this->requests->listLines($requestId)) >= ProcurementRules::MAX_LINES_PER_REQUEST) {
                throw new ProcurementValidationException(['request' => 'A purchase request may contain at most 50 lines.']);
            }
            $lineNo = $this->requests->nextLineNo($requestId);
            $lineId = $this->requests->insertLine([
                'request_id' => $requestId,
                'line_no' => $lineNo,
                'item_kind' => $kind,
                'description' => $description,
                'asset_category_id' => $resolvedCatId,
                'inventory_item_id' => $resolvedInvId,
                'unit' => $resolvedUnit,
                'requested_qty' => $qty,
                'estimated_unit_cost_cents' => $unitCostCents,
                'estimated_total_cents' => $lineTotalCents,
                'specifications' => $specs,
            ]);
            $newTotal = $this->requests->recalculateEstimatedTotal($requestId);
            $this->audit->record(
                ProcurementRules::MODULE,
                $actorUserId,
                $actorName,
                'procurement.request.line_added',
                'procurement_request',
                $requestId,
                (string) $pr['request_number'],
                sprintf('Added %s line "%s" (%s %s)', $kind, $description, UnitCatalog::format($qty), UnitCatalog::symbol($resolvedUnit)),
                ['estimated_total_cents' => $pr['estimated_total_cents']],
                ['line_id' => $lineId, 'estimated_total_cents' => $newTotal],
            );
            return $lineId;
        });
    }

    public function removeLine(int $requestId, int $lineId, int $actorUserId, string $actorName): void
    {
        $this->inTransaction(function () use ($requestId, $lineId, $actorUserId, $actorName): void {
            $pr = $this->requests->lockById($requestId);
            if ($pr === null) {
                throw new ProcurementValidationException(['request' => 'Purchase request was not found.']);
            }
            if (!in_array((string) $pr['status'], ProcurementRules::EDITABLE_REQUEST_STATUSES, true)) {
                throw new ProcurementValidationException(['request' => 'Lines can only be removed from draft or returned purchase requests.']);
            }
            $line = $this->requests->findLineById($lineId, $requestId);
            if ($line === null) {
                throw new ProcurementValidationException(['line' => 'Line item was not found.']);
            }
            $this->requests->deleteLine($lineId, $requestId);
            $newTotal = $this->requests->recalculateEstimatedTotal($requestId);
            $this->audit->record(
                ProcurementRules::MODULE,
                $actorUserId,
                $actorName,
                'procurement.request.line_removed',
                'procurement_request',
                $requestId,
                (string) $pr['request_number'],
                sprintf('Removed line "%s" from %s', (string) $line['description'], (string) $pr['request_number']),
                ['estimated_total_cents' => $pr['estimated_total_cents']],
                ['estimated_total_cents' => $newTotal],
            );
        });
    }

    /** @param array<string, mixed> $input */
    public function addQuotation(int $requestId, array $input, int $actorUserId, string $actorName): int
    {
        $supId = (int) ($input['supplier_id'] ?? 0);
        $supName = trim((string) ($input['supplier_name'] ?? ''));
        $ref = trim((string) ($input['quotation_ref'] ?? ''));
        $rawDate = trim((string) ($input['quote_date_ec'] ?? ''));
        $rawValid = trim((string) ($input['valid_until_ec'] ?? ''));
        $rawTotal = trim((string) ($input['total_amount'] ?? ''));
        $notes = ProcurementRules::cleanOptional((string) ($input['notes'] ?? ''), 500);
        $errors = [];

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
            $errors['supplier_name'] = 'Select a supplier or enter the supplier name.';
        }
        if ($ref === '' || mb_strlen($ref, 'UTF-8') > 80) {
            $errors['quotation_ref'] = 'Quotation reference number is required (max 80 characters).';
        }
        $quoteDate = null;
        try {
            $quoteDate = $rawDate === '' ? EthiopianCalendar::today() : EthiopianDate::parse($rawDate);
        } catch (InvalidArgumentException $e) {
            $errors['quote_date_ec'] = $e->getMessage();
        }
        $validUntil = null;
        if ($rawValid !== '') {
            try {
                $validUntil = EthiopianDate::parse($rawValid)->formatStorage();
            } catch (InvalidArgumentException $e) {
                $errors['valid_until_ec'] = $e->getMessage();
            }
        }
        $totalCents = 0;
        try {
            $totalCents = EtbMoney::parse($rawTotal, false)->minorUnits();
        } catch (InvalidArgumentException $e) {
            $errors['total_amount'] = $e->getMessage();
        }
        if ($errors !== [] || $quoteDate === null) {
            throw new ProcurementValidationException($errors);
        }

        return $this->inTransaction(function () use (
            $requestId, $resolvedSupId, $supName, $ref, $quoteDate, $validUntil, $totalCents, $notes,
            $actorUserId, $actorName
        ): int {
            $pr = $this->requests->lockById($requestId);
            if ($pr === null) {
                throw new ProcurementValidationException(['request' => 'Purchase request was not found.']);
            }
            if (!in_array((string) $pr['status'], ProcurementRules::QUOTATION_REQUEST_STATUSES, true)) {
                throw new ProcurementValidationException(['request' => 'Quotations cannot be added in the current request status.']);
            }
            $qid = $this->requests->insertQuotation([
                'request_id' => $requestId,
                'supplier_id' => $resolvedSupId,
                'supplier_name' => $supName,
                'quotation_ref' => $ref,
                'quote_date_ec' => $quoteDate->formatStorage(),
                'valid_until_ec' => $validUntil,
                'total_amount_cents' => $totalCents,
                'notes' => $notes,
                'recorded_by_user_id' => $actorUserId,
                'recorded_by_name' => mb_substr($actorName, 0, 160, 'UTF-8'),
            ]);
            $this->audit->record(
                ProcurementRules::MODULE,
                $actorUserId,
                $actorName,
                'procurement.quotation.added',
                'procurement_request',
                $requestId,
                (string) $pr['request_number'],
                sprintf('Recorded quotation %s from %s (%s ETB)', $ref, $supName, EtbMoney::ofMinor($totalCents)->format()),
                null,
                ['quotation_id' => $qid, 'supplier_name' => $supName, 'total_amount_cents' => $totalCents],
            );
            return $qid;
        });
    }

    public function selectQuotation(int $requestId, int $quotationId, int $actorUserId, string $actorName): void
    {
        $this->inTransaction(function () use ($requestId, $quotationId, $actorUserId, $actorName): void {
            $pr = $this->requests->lockById($requestId);
            if ($pr === null) {
                throw new ProcurementValidationException(['request' => 'Purchase request was not found.']);
            }
            if (!in_array((string) $pr['status'], ProcurementRules::QUOTATION_REQUEST_STATUSES, true)) {
                throw new ProcurementValidationException(['request' => 'Quotations cannot be changed in the current request status.']);
            }
            $qt = $this->requests->findQuotationById($quotationId, $requestId);
            if ($qt === null) {
                throw new ProcurementValidationException(['quotation' => 'Quotation was not found.']);
            }
            $this->requests->selectQuotation($requestId, $quotationId);
            $this->audit->record(
                ProcurementRules::MODULE,
                $actorUserId,
                $actorName,
                'procurement.quotation.selected',
                'procurement_request',
                $requestId,
                (string) $pr['request_number'],
                sprintf('Selected quotation %s (%s)', (string) $qt['quotation_ref'], (string) $qt['supplier_name']),
                null,
                ['quotation_id' => $quotationId],
            );
        });
    }

    public function removeQuotation(int $requestId, int $quotationId, int $actorUserId, string $actorName): void
    {
        $this->inTransaction(function () use ($requestId, $quotationId, $actorUserId, $actorName): void {
            $pr = $this->requests->lockById($requestId);
            if ($pr === null) {
                throw new ProcurementValidationException(['request' => 'Purchase request was not found.']);
            }
            if (!in_array((string) $pr['status'], ProcurementRules::QUOTATION_REQUEST_STATUSES, true)) {
                throw new ProcurementValidationException(['request' => 'Quotations cannot be removed in the current request status.']);
            }
            $qt = $this->requests->findQuotationById($quotationId, $requestId);
            if ($qt === null) {
                throw new ProcurementValidationException(['quotation' => 'Quotation was not found.']);
            }
            $this->requests->deleteQuotation($quotationId, $requestId);
            $this->audit->record(
                ProcurementRules::MODULE,
                $actorUserId,
                $actorName,
                'procurement.quotation.removed',
                'procurement_request',
                $requestId,
                (string) $pr['request_number'],
                sprintf('Removed quotation %s', (string) $qt['quotation_ref']),
                null,
                ['quotation_id' => $quotationId],
            );
        });
    }

    /** Submits a draft or returned PR for approval and mirrors it into asset_requests. */
    public function submit(int $requestId, int $actorUserId, string $actorName): string
    {
        return $this->inTransaction(function () use ($requestId, $actorUserId, $actorName): string {
            $pr = $this->requests->lockById($requestId);
            if ($pr === null) {
                throw new ProcurementValidationException(['request' => 'Purchase request was not found.']);
            }
            $prevStatus = (string) $pr['status'];
            if (!in_array($prevStatus, ProcurementRules::EDITABLE_REQUEST_STATUSES, true)) {
                throw new ProcurementValidationException(['request' => 'Only draft or returned purchase requests can be submitted.']);
            }
            $lines = $this->requests->listLines($requestId);
            if ($lines === []) {
                throw new ProcurementValidationException(['request' => 'Add at least one item line before submitting for approval.']);
            }
            $totalCents = $this->requests->recalculateEstimatedTotal($requestId);
            $this->requests->markSubmitted($requestId);

            $num = (string) $pr['request_number'];
            $summary = sprintf(
                '%s · %d line(s) · %s priority',
                (string) $pr['requesting_department'],
                count($lines),
                ucfirst((string) $pr['priority']),
            );
            $payload = json_encode(['purchase_request_id' => $requestId], JSON_THROW_ON_ERROR);
            $isUrgent = (string) $pr['priority'] === 'urgent' ? 1 : 0;

            $existingReq = $this->pdo->prepare(
                "SELECT id FROM asset_requests WHERE reference_code = :ref AND request_type = 'purchase' LIMIT 1"
            );
            $existingReq->execute([':ref' => $num]);
            $mirrorId = $existingReq->fetchColumn();
            if ($mirrorId !== false) {
                $this->pdo->prepare(
                    "UPDATE asset_requests
                        SET title = :title,
                            summary = :summary,
                            reason = :reason,
                            status = 'pending',
                            stage_label = 'Awaiting approval',
                            amount_cents = :amount,
                            is_urgent = :urgent,
                            submitted_at = UTC_TIMESTAMP(6),
                            decided_at = NULL,
                            decided_by_user_id = NULL,
                            decided_by_name = NULL,
                            decision_note = NULL,
                            payload_json = :payload
                      WHERE id = :id"
                )->execute([
                    ':title' => mb_substr((string) $pr['title'], 0, 200, 'UTF-8'),
                    ':summary' => mb_substr($summary, 0, 255, 'UTF-8'),
                    ':reason' => (string) $pr['reason'],
                    ':amount' => $totalCents,
                    ':urgent' => $isUrgent,
                    ':payload' => $payload,
                    ':id' => (int) $mirrorId,
                ]);
            } else {
                $this->pdo->prepare(
                    "INSERT INTO asset_requests (
                        request_type, reference_code, asset_id, title, summary, reason,
                        status, stage_label, amount_cents, is_urgent,
                        requested_by_user_id, requested_by_name, payload_json, submitted_at
                     ) VALUES (
                        'purchase', :ref, NULL, :title, :summary, :reason,
                        'pending', 'Awaiting approval', :amount, :urgent,
                        :req_by_id, :req_by_name, :payload, UTC_TIMESTAMP(6)
                     )"
                )->execute([
                    ':ref' => $num,
                    ':title' => mb_substr((string) $pr['title'], 0, 200, 'UTF-8'),
                    ':summary' => mb_substr($summary, 0, 255, 'UTF-8'),
                    ':reason' => (string) $pr['reason'],
                    ':amount' => $totalCents,
                    ':urgent' => $isUrgent,
                    ':req_by_id' => $pr['requested_by_user_id'] ?? $actorUserId,
                    ':req_by_name' => (string) $pr['requested_by_name'],
                    ':payload' => $payload,
                ]);
            }

            $this->audit->record(
                ProcurementRules::MODULE,
                $actorUserId,
                $actorName,
                'procurement.request.submitted',
                'procurement_request',
                $requestId,
                $num,
                sprintf('Submitted purchase request %s (%s ETB)', $num, EtbMoney::ofMinor($totalCents)->format()),
                ['status' => $prevStatus],
                ['status' => 'submitted', 'estimated_total_cents' => $totalCents, 'line_count' => count($lines)],
            );
            return $num;
        });
    }

    /**
     * Approves, rejects, returns for revision, or cancels a PR.
     *
     * @return array{request_number:string, status:string, self_approved:bool}
     */
    public function decide(int $requestId, string $decision, string $note, int $actorUserId, string $actorName): array
    {
        $cleanDecision = trim($decision);
        if (!in_array($cleanDecision, ProcurementRules::REQUEST_DECISIONS, true)) {
            throw new ProcurementValidationException(['decision' => 'Choose a valid decision (approve, reject, return, or cancel).']);
        }
        $cleanNote = trim($note);
        if (in_array($cleanDecision, ['reject', 'return'], true) && mb_strlen($cleanNote, 'UTF-8') < 5) {
            throw new ProcurementValidationException(['decision_note' => 'Provide a reason (at least 5 characters) when rejecting or returning a request.']);
        }
        if (mb_strlen($cleanNote, 'UTF-8') > 2000) {
            throw new ProcurementValidationException(['decision_note' => 'Decision note may not exceed 2,000 characters.']);
        }
        $storedNote = $cleanNote !== '' ? $cleanNote : null;

        return $this->inTransaction(function () use ($requestId, $cleanDecision, $storedNote, $actorUserId, $actorName): array {
            $pr = $this->requests->lockById($requestId);
            if ($pr === null) {
                throw new ProcurementValidationException(['request' => 'Purchase request was not found.']);
            }
            $prevStatus = (string) $pr['status'];
            if ($cleanDecision === 'cancel') {
                if (!in_array($prevStatus, ['draft', 'returned', 'submitted', 'approved'], true)) {
                    throw new ProcurementValidationException(['request' => 'This purchase request cannot be cancelled in its current status.']);
                }
                if ($prevStatus === 'approved') {
                    $poStmt = $this->pdo->prepare(
                        "SELECT COUNT(*) FROM procurement_orders WHERE request_id = :id AND status <> 'cancelled'"
                    );
                    $poStmt->execute([':id' => $requestId]);
                    if ((int) $poStmt->fetchColumn() > 0) {
                        throw new ProcurementValidationException(['request' => 'Cancel all linked purchase orders before cancelling this request.']);
                    }
                }
            } elseif ($prevStatus !== 'submitted') {
                throw new ProcurementValidationException(['request' => 'Only submitted purchase requests can be approved, rejected, or returned.']);
            }

            $newStatus = match ($cleanDecision) {
                'approve' => 'approved',
                'reject' => 'rejected',
                'return' => 'returned',
                default => 'cancelled',
            };
            $selfApproved = $cleanDecision === 'approve'
                && $pr['requested_by_user_id'] !== null
                && (int) $pr['requested_by_user_id'] === $actorUserId;

            $this->requests->markDecided($requestId, $newStatus, $actorUserId, $actorName, $storedNote, $selfApproved);

            $num = (string) $pr['request_number'];
            // Sync shared asset_requests inbox mirror when pending.
            $mirrorStatus = match ($cleanDecision) {
                'approve' => 'approved',
                'reject' => 'rejected',
                default => 'cancelled',
            };
            $mirrorStage = match ($cleanDecision) {
                'approve' => 'Approved',
                'reject' => 'Rejected',
                'return' => 'Returned for revision',
                default => 'Cancelled',
            };
            $this->pdo->prepare(
                "UPDATE asset_requests
                    SET status = :st,
                        stage_label = :stage,
                        decided_at = UTC_TIMESTAMP(6),
                        decided_by_user_id = :actor_id,
                        decided_by_name = :actor_name,
                        decision_note = COALESCE(:note, decision_note)
                  WHERE request_type = 'purchase' AND reference_code = :ref AND status = 'pending'"
            )->execute([
                ':st' => $mirrorStatus,
                ':stage' => $mirrorStage,
                ':actor_id' => $actorUserId,
                ':actor_name' => mb_substr($actorName, 0, 160, 'UTF-8'),
                ':note' => $storedNote,
                ':ref' => $num,
            ]);

            $this->audit->record(
                ProcurementRules::MODULE,
                $actorUserId,
                $actorName,
                'procurement.request.' . $newStatus,
                'procurement_request',
                $requestId,
                $num,
                sprintf('Purchase request %s %s', $num, $newStatus),
                ['status' => $prevStatus],
                ['status' => $newStatus, 'self_approved' => $selfApproved, 'decision_note' => $storedNote],
                $cleanDecision === 'reject' ? 'rejected' : 'success',
            );

            return ['request_number' => $num, 'status' => $newStatus, 'self_approved' => $selfApproved];
        });
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    private function validateHeader(array $input, bool $isCreate): array
    {
        $errors = [];
        $title = trim((string) ($input['title'] ?? ''));
        if ($title === '' || mb_strlen($title, 'UTF-8') < 3 || mb_strlen($title, 'UTF-8') > 180) {
            $errors['title'] = 'Request title must be between 3 and 180 characters.';
        }
        $dept = trim((string) ($input['requesting_department'] ?? ''));
        if ($dept === '' || mb_strlen($dept, 'UTF-8') > 140) {
            $errors['requesting_department'] = 'Requesting department is required (max 140 characters).';
        }
        $priority = trim((string) ($input['priority'] ?? 'medium'));
        if (!in_array($priority, ProcurementRules::PRIORITIES, true)) {
            $errors['priority'] = 'Select a valid priority level.';
        }
        $reason = trim((string) ($input['reason'] ?? ''));
        if ($reason === '' || mb_strlen($reason, 'UTF-8') < 5 || mb_strlen($reason, 'UTF-8') > 2000) {
            $errors['reason'] = 'Provide a justification or reason (5 to 2,000 characters).';
        }

        $reqDate = null;
        if ($isCreate) {
            $rawReqDate = trim((string) ($input['request_date_ec'] ?? ''));
            try {
                $reqDate = $rawReqDate === '' ? EthiopianCalendar::today() : EthiopianDate::parse($rawReqDate);
            } catch (InvalidArgumentException $e) {
                $errors['request_date_ec'] = $e->getMessage();
            }
        }

        $neededEc = null;
        $rawNeeded = trim((string) ($input['needed_by_date_ec'] ?? ''));
        if ($rawNeeded !== '') {
            try {
                $neededEc = EthiopianDate::parse($rawNeeded)->formatStorage();
            } catch (InvalidArgumentException $e) {
                $errors['needed_by_date_ec'] = $e->getMessage();
            }
        }

        $supId = (int) ($input['preferred_supplier_id'] ?? 0);
        $supName = ProcurementRules::cleanOptional((string) ($input['preferred_supplier_name'] ?? ''), 180);
        $resolvedSupId = null;
        if ($supId > 0) {
            $sup = $this->suppliers->findById($supId);
            if ($sup === null || !$sup['is_active']) {
                $errors['preferred_supplier_id'] = 'Selected preferred supplier is missing or inactive.';
            } else {
                $resolvedSupId = $supId;
                $supName = (string) $sup['name'];
            }
        }

        $locId = (int) ($input['target_location_id'] ?? 0);
        $resolvedLocId = null;
        if ($locId > 0) {
            if (!$this->inventory->locationExistsActive($locId)) {
                $errors['target_location_id'] = 'Selected delivery location is missing or inactive.';
            } else {
                $resolvedLocId = $locId;
            }
        }

        if ($errors !== []) {
            throw new ProcurementValidationException($errors);
        }

        return [
            'title' => $title,
            'requesting_department' => $dept,
            'priority' => $priority,
            'request_date' => $reqDate,
            'needed_by_date_ec' => $neededEc,
            'preferred_supplier_id' => $resolvedSupId,
            'preferred_supplier_name' => $supName,
            'target_location_id' => $resolvedLocId,
            'reason' => $reason,
            'budget_reference' => ProcurementRules::cleanOptional((string) ($input['budget_reference'] ?? ''), 60),
            'finance_reference' => ProcurementRules::cleanOptional((string) ($input['finance_reference'] ?? ''), 60),
            'notes' => ProcurementRules::cleanOptional((string) ($input['notes'] ?? ''), 2000),
        ];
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
