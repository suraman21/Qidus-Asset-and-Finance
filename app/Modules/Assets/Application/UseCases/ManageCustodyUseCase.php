<?php

declare(strict_types=1);

namespace App\Modules\Assets\Application\UseCases;

use App\Modules\Assets\Domain\AssetStatusWorkflow;
use App\Modules\Assets\Domain\AssetValidationException;
use App\Modules\Assets\Domain\MaintenanceWorkflow;
use App\Modules\Assets\Infrastructure\Repositories\AssetCustodyRepository;
use App\Modules\Assets\Infrastructure\Repositories\AssetLocationRepository;
use App\Platform\Audit\BusinessAuditWriter;
use App\Platform\Calendar\EthiopianDate;
use App\Platform\Numbering\SequenceNumberGenerator;
use App\Platform\Settings\Infrastructure\PlatformSettingsRepository;
use InvalidArgumentException;
use PDO;
use Throwable;

/**
 * Records immutable asset custody assignments, transfers, returns, and one-way
 * recipient acknowledgments (PRD AST-02 & AST-03). Never overwrites prior rows.
 */
final class ManageCustodyUseCase
{
    public function __construct(
        private readonly PDO $pdo,
        private readonly AssetLocationRepository $locations,
        private readonly SequenceNumberGenerator $sequences,
        private readonly BusinessAuditWriter $audit,
        private readonly ?PlatformSettingsRepository $settings = null,
    ) {
    }

    /**
     * @param array<string, mixed> $input
     * @return array{id:int, reference_code:string, asset_number:string, action_type:string, pending_approval?:bool}
     */
    public function recordMovement(array $input, int $actorUserId, string $actorName): array
    {
        $errors = [];

        $actionType = trim((string) ($input['action_type'] ?? 'assign'));
        if (!in_array($actionType, AssetCustodyRepository::ACTION_TYPES, true)) {
            $errors['action_type'] = 'Select a valid custody movement type (assign, transfer, or return).';
        }

        $assetId = (int) ($input['asset_id'] ?? 0);
        if ($assetId < 1) {
            $errors['asset_id'] = 'Select an asset for this custody movement.';
        }

        $toCustodian = self::cleanOptional((string) ($input['to_custodian_name'] ?? ''), 160);
        $toDepartment = self::cleanOptional((string) ($input['to_department'] ?? ''), 140);
        $toLocationIdRaw = (int) ($input['to_location_id'] ?? 0);
        $toLocationId = $toLocationIdRaw > 0 ? $toLocationIdRaw : null;
        $condition = trim((string) ($input['condition_label'] ?? 'Good'));
        if (!in_array($condition, MaintenanceWorkflow::CONDITIONS, true)) {
            $errors['condition_label'] = 'Select a valid condition at handover.';
        }

        $reason = self::cleanOptional((string) ($input['reason'] ?? ''), 255);
        $notes = self::cleanOptional((string) ($input['notes'] ?? ''), 2000);
        $acknowledgedBy = self::cleanOptional((string) ($input['acknowledged_by'] ?? ''), 160);

        $handoverRaw = trim((string) ($input['handover_date_ec'] ?? ''));
        $handoverDate = null;
        if ($handoverRaw === '') {
            $errors['handover_date_ec'] = 'Handover date (Ethiopian calendar, DD/MM/YYYY) is required.';
        } else {
            try {
                $handoverDate = EthiopianDate::parse($handoverRaw);
            } catch (InvalidArgumentException $e) {
                $errors['handover_date_ec'] = $e->getMessage();
            }
        }

        $expectedRaw = trim((string) ($input['expected_return_date_ec'] ?? ''));
        $expectedDate = null;
        if ($actionType !== 'return' && $expectedRaw !== '') {
            try {
                $expectedDate = EthiopianDate::parse($expectedRaw);
                if ($handoverDate !== null && self::compareEc($expectedDate, $handoverDate) < 0) {
                    $errors['expected_return_date_ec'] = 'Expected return date cannot be earlier than the handover date.';
                }
            } catch (InvalidArgumentException $e) {
                $errors['expected_return_date_ec'] = 'Expected return date: ' . $e->getMessage();
            }
        }

        if ($actionType === 'assign' && $toCustodian === null) {
            $errors['to_custodian_name'] = 'Enter the recipient custodian or department contact name.';
        }
        if ($actionType === 'transfer') {
            if ($toCustodian === null && $toLocationId === null) {
                $errors['to_custodian_name'] = 'Specify a destination custodian or location for the transfer.';
            }
            if ($reason === null || mb_strlen($reason, 'UTF-8') < 3) {
                $errors['reason'] = 'Provide a brief transfer reason (at least 3 characters).';
            }
        }
        if ($actionType === 'return') {
            $toCustodian = null;
            $toDepartment = null;
            $expectedDate = null;
        }

        $toLocationRow = null;
        if ($toLocationId !== null) {
            $toLocationRow = $this->locations->find($toLocationId);
            if ($toLocationRow === null || !(bool) $toLocationRow['is_active']) {
                $errors['to_location_id'] = 'Select an active destination location.';
            }
        }

        if ($errors !== []) {
            throw new AssetValidationException($errors);
        }

        $startedTx = !$this->pdo->inTransaction();
        if ($startedTx) {
            $this->pdo->beginTransaction();
        }
        try {
            $stmt = $this->pdo->prepare(
                'SELECT id, asset_number, name, status, custodian_name, location_id, condition_label
                   FROM assets
                  WHERE id = :id
                  FOR UPDATE'
            );
            $stmt->execute([':id' => $assetId]);
            $asset = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!is_array($asset)) {
                throw new AssetValidationException(['asset_id' => 'Asset record was not found.']);
            }

            $status = (string) $asset['status'];
            if ($status === AssetStatusWorkflow::STATUS_DISPOSED) {
                throw new AssetValidationException(['asset_id' => 'Disposed assets cannot be assigned, transferred, or returned.']);
            }
            if ($actionType !== 'return' && $status === AssetStatusWorkflow::STATUS_RETIRED) {
                throw new AssetValidationException(['asset_id' => 'Retired assets cannot be assigned or transferred.']);
            }

            $fromCustodian = $asset['custodian_name'] !== null ? (string) $asset['custodian_name'] : null;
            $fromLocationId = $asset['location_id'] !== null ? (int) $asset['location_id'] : null;

            // Resolve final destination custodian/location stored on the asset.
            if ($actionType === 'assign') {
                $finalCustodian = $toCustodian;
                $finalLocationId = $toLocationId ?? $fromLocationId;
            } elseif ($actionType === 'transfer') {
                $finalCustodian = $toCustodian ?? $fromCustodian;
                $finalLocationId = $toLocationId ?? $fromLocationId;
                if ($finalCustodian === $fromCustodian && $finalLocationId === $fromLocationId) {
                    throw new AssetValidationException(['to_custodian_name' => 'Transfer must change the custodian or the location.']);
                }
            } else {
                // Return to store / unassigned.
                if ($fromCustodian === null && ($toLocationId === null || $toLocationId === $fromLocationId)) {
                    throw new AssetValidationException(['asset_id' => 'This asset is already unassigned. Choose a destination store location to record a return.']);
                }
                $finalCustodian = null;
                $finalLocationId = $toLocationId ?? $fromLocationId;
            }

            $refCode = $this->sequences->reserve('CST', 1)[0];
            assert($handoverDate instanceof EthiopianDate);

            // AST-03: when department settings require approval before transfers take effect,
            // enqueue a pending custody approval request without mutating the live asset record.
            if ($actionType === 'transfer' && ($this->settings?->load()->requireTransferApproval() ?? false)) {
                $dupStmt = $this->pdo->prepare(
                    "SELECT reference_code FROM asset_requests
                      WHERE asset_id = :asset_id AND request_type = 'custody' AND status = 'pending'
                      LIMIT 1 FOR UPDATE"
                );
                $dupStmt->execute([':asset_id' => $assetId]);
                $dupRef = $dupStmt->fetchColumn();
                if (is_string($dupRef) && $dupRef !== '') {
                    throw new AssetValidationException([
                        'asset_id' => sprintf('This asset already has a pending transfer request (%s).', $dupRef),
                    ]);
                }

                $fromLocName = null;
                if ($fromLocationId !== null) {
                    $fl = $this->locations->find($fromLocationId);
                    $fromLocName = is_array($fl) ? (string) $fl['name'] : null;
                }
                $destLocName = is_array($toLocationRow) ? (string) $toLocationRow['name'] : $fromLocName;
                $targetLabel = $finalCustodian ?? ($destLocName ?? 'Unassigned');
                $reqTitle = sprintf('Transfer %s (%s) to %s', (string) $asset['asset_number'], (string) $asset['name'], $targetLabel);
                $summaryParts = [];
                if ($finalCustodian !== $fromCustodian) {
                    $summaryParts[] = sprintf('Custodian: %s → %s', $fromCustodian ?? 'Unassigned', $finalCustodian ?? 'Unassigned');
                }
                if ($finalLocationId !== $fromLocationId) {
                    $summaryParts[] = sprintf('Location: %s → %s', $fromLocName ?? 'None', $destLocName ?? 'None');
                }
                $payload = [
                    'kind' => 'transfer_approval',
                    'from_custodian_name' => $fromCustodian,
                    'to_custodian_name' => $finalCustodian,
                    'to_department' => $toDepartment,
                    'from_location_id' => $fromLocationId,
                    'from_location_name' => $fromLocName,
                    'to_location_id' => $finalLocationId,
                    'to_location_name' => $destLocName,
                    'handover_date_ec' => $handoverDate->formatStorage(),
                    'expected_return_date_ec' => $expectedDate?->formatStorage(),
                    'condition_label' => $condition,
                    'acknowledged_by' => $acknowledgedBy,
                    'reason' => $reason,
                    'notes' => $notes,
                    'issuing_user_id' => $actorUserId,
                    'issuing_user_name' => mb_substr($actorName, 0, 160, 'UTF-8'),
                ];
                $insReq = $this->pdo->prepare(
                    "INSERT INTO asset_requests (
                        request_type, reference_code, asset_id, title, summary, reason,
                        status, stage_label, is_urgent,
                        requested_by_user_id, requested_by_name, submitted_at, payload_json
                     ) VALUES (
                        'custody', :ref, :asset_id, :title, :summary, :reason,
                        'pending', 'Transfer approval', 0,
                        :req_uid, :req_name, UTC_TIMESTAMP(6), :payload
                     )"
                );
                $insReq->execute([
                    ':ref' => $refCode,
                    ':asset_id' => $assetId,
                    ':title' => mb_substr($reqTitle, 0, 200, 'UTF-8'),
                    ':summary' => mb_substr(implode(' · ', $summaryParts), 0, 500, 'UTF-8'),
                    ':reason' => $reason !== null ? mb_substr($reason, 0, 255, 'UTF-8') : null,
                    ':req_uid' => $actorUserId > 0 ? $actorUserId : null,
                    ':req_name' => mb_substr($actorName, 0, 160, 'UTF-8'),
                    ':payload' => json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR),
                ]);
                $requestId = (int) $this->pdo->lastInsertId();

                $evStmt = $this->pdo->prepare(
                    "INSERT INTO asset_events (
                        asset_id, asset_number, event_type, title, reference_code,
                        actor_user_id, actor_name, occurred_at
                     ) VALUES (
                        :asset_id, :asset_number, 'custody', :title, :ref,
                        :actor_id, :actor_name, UTC_TIMESTAMP(6)
                     )"
                );
                $evStmt->execute([
                    ':asset_id' => $assetId,
                    ':asset_number' => (string) $asset['asset_number'],
                    ':title' => mb_substr(sprintf('Transfer requested (%s) to %s — awaiting approval', $refCode, $targetLabel), 0, 200, 'UTF-8'),
                    ':ref' => $refCode,
                    ':actor_id' => $actorUserId > 0 ? $actorUserId : null,
                    ':actor_name' => mb_substr($actorName, 0, 160, 'UTF-8'),
                ]);

                $this->audit->record(
                    'assets',
                    $actorUserId,
                    $actorName,
                    'asset.transfer_requested',
                    'asset_request',
                    $requestId,
                    $refCode,
                    sprintf('Requested transfer of %s (%s) to %s pending approval.', (string) $asset['asset_number'], $refCode, $targetLabel),
                    [
                        'custodian_name' => $fromCustodian,
                        'location_id' => $fromLocationId,
                        'condition_label' => $asset['condition_label'],
                    ],
                    [
                        'to_custodian_name' => $finalCustodian,
                        'to_location_id' => $finalLocationId,
                        'condition_label' => $condition,
                        'handover_date_ec' => $handoverDate->formatStorage(),
                        'status' => 'pending',
                    ],
                );

                if ($startedTx) {
                    $this->pdo->commit();
                }

                return [
                    'id' => $requestId,
                    'reference_code' => $refCode,
                    'asset_number' => (string) $asset['asset_number'],
                    'action_type' => 'transfer',
                    'pending_approval' => true,
                ];
            }

            // Mark any prior active custody record as superseded without modifying its historical fields.
            $closePrior = $this->pdo->prepare(
                'UPDATE asset_custody_records SET is_current = 0 WHERE asset_id = :asset_id AND is_current = 1'
            );
            $closePrior->execute([':asset_id' => $assetId]);

            $isCurrent = $actionType === 'return' ? 0 : 1;

            $insert = $this->pdo->prepare(
                'INSERT INTO asset_custody_records (
                    reference_code, asset_id, action_type,
                    from_custodian_name, to_custodian_name, to_department,
                    from_location_id, to_location_id,
                    handover_date_ec, handover_year, handover_month, handover_day,
                    expected_return_date_ec, condition_label,
                    acknowledged_by, acknowledged_at,
                    issuing_user_id, issuing_user_name, reason, notes, is_current, created_at
                 ) VALUES (
                    :ref, :asset_id, :action_type,
                    :from_cust, :to_cust, :to_dept,
                    :from_loc, :to_loc,
                    :h_date, :h_year, :h_month, :h_day,
                    :exp_date, :cond,
                    :ack_by, ' . ($acknowledgedBy !== null ? 'UTC_TIMESTAMP(6)' : 'NULL') . ',
                    :issuer_id, :issuer_name, :reason, :notes, :is_current, UTC_TIMESTAMP(6)
                 )'
            );
            $insert->execute([
                ':ref' => $refCode,
                ':asset_id' => $assetId,
                ':action_type' => $actionType,
                ':from_cust' => $fromCustodian,
                ':to_cust' => $finalCustodian,
                ':to_dept' => $toDepartment,
                ':from_loc' => $fromLocationId,
                ':to_loc' => $finalLocationId,
                ':h_date' => $handoverDate->formatStorage(),
                ':h_year' => $handoverDate->year,
                ':h_month' => $handoverDate->month,
                ':h_day' => $handoverDate->day,
                ':exp_date' => $expectedDate?->formatStorage(),
                ':cond' => $condition,
                ':ack_by' => $acknowledgedBy,
                ':issuer_id' => $actorUserId,
                ':issuer_name' => mb_substr($actorName, 0, 160, 'UTF-8'),
                ':reason' => $reason,
                ':notes' => $notes,
                ':is_current' => $isCurrent,
            ]);
            $recordId = (int) $this->pdo->lastInsertId();

            $updAsset = $this->pdo->prepare(
                'UPDATE assets
                    SET custodian_name = :custodian,
                        location_id = :location_id,
                        condition_label = :cond
                  WHERE id = :id'
            );
            $updAsset->execute([
                ':custodian' => $finalCustodian,
                ':location_id' => $finalLocationId,
                ':cond' => $condition,
                ':id' => $assetId,
            ]);

            $destLocName = is_array($toLocationRow) ? (string) $toLocationRow['name'] : null;
            $eventTitle = match ($actionType) {
                'assign' => sprintf('Custody assigned (%s) to %s', $refCode, $finalCustodian ?? 'Unassigned'),
                'transfer' => sprintf(
                    'Custody transferred (%s) to %s',
                    $refCode,
                    $finalCustodian ?? ($destLocName ?? 'Unassigned'),
                ),
                default => sprintf(
                    'Custody returned (%s) from %s',
                    $refCode,
                    $fromCustodian ?? 'custody',
                ),
            };

            $evStmt = $this->pdo->prepare(
                "INSERT INTO asset_events (
                    asset_id, asset_number, event_type, title, reference_code,
                    actor_user_id, actor_name, occurred_at
                 ) VALUES (
                    :asset_id, :asset_number, 'custody', :title, :ref,
                    :actor_id, :actor_name, UTC_TIMESTAMP(6)
                 )"
            );
            $evStmt->execute([
                ':asset_id' => $assetId,
                ':asset_number' => (string) $asset['asset_number'],
                ':title' => mb_substr($eventTitle, 0, 200, 'UTF-8'),
                ':ref' => $refCode,
                ':actor_id' => $actorUserId,
                ':actor_name' => $actorName,
            ]);

            $operation = match ($actionType) {
                'assign' => 'asset.custody_assigned',
                'transfer' => 'asset.custody_transferred',
                default => 'asset.custody_returned',
            };
            $this->audit->record(
                'assets',
                $actorUserId,
                $actorName,
                $operation,
                'asset',
                $assetId,
                (string) $asset['asset_number'],
                $eventTitle,
                [
                    'custodian_name' => $fromCustodian,
                    'location_id' => $fromLocationId,
                    'condition_label' => $asset['condition_label'],
                ],
                [
                    'reference_code' => $refCode,
                    'action_type' => $actionType,
                    'custodian_name' => $finalCustodian,
                    'location_id' => $finalLocationId,
                    'condition_label' => $condition,
                    'handover_date_ec' => $handoverDate->formatStorage(),
                    'expected_return_date_ec' => $expectedDate?->formatStorage(),
                    'acknowledged_by' => $acknowledgedBy,
                ],
            );

            if ($startedTx) {
                $this->pdo->commit();
            }
            return [
                'id' => $recordId,
                'reference_code' => $refCode,
                'asset_number' => (string) $asset['asset_number'],
                'action_type' => $actionType,
            ];
        } catch (Throwable $e) {
            if ($startedTx && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    /** Records a one-way recipient acknowledgment on an unacknowledged custody handover. */
    public function acknowledge(int $recordId, string $acknowledgedBy, int $actorUserId, string $actorName): string
    {
        $cleanName = self::cleanOptional($acknowledgedBy, 160);
        if ($cleanName === null || mb_strlen($cleanName, 'UTF-8') < 2) {
            throw new AssetValidationException(['acknowledged_by' => 'Enter the name of the person acknowledging the handover.']);
        }

        $startedTx = !$this->pdo->inTransaction();
        if ($startedTx) {
            $this->pdo->beginTransaction();
        }
        try {
            $stmt = $this->pdo->prepare(
                'SELECT r.id, r.reference_code, r.asset_id, r.acknowledged_at, a.asset_number
                   FROM asset_custody_records r
                   JOIN assets a ON a.id = r.asset_id
                  WHERE r.id = :id
                  FOR UPDATE'
            );
            $stmt->execute([':id' => $recordId]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!is_array($row)) {
                throw new AssetValidationException(['record' => 'Custody record was not found.']);
            }
            if ($row['acknowledged_at'] !== null) {
                throw new AssetValidationException(['record' => 'This custody handover has already been acknowledged and cannot be modified.']);
            }

            $upd = $this->pdo->prepare(
                'UPDATE asset_custody_records
                    SET acknowledged_by = :ack_by,
                        acknowledged_at = UTC_TIMESTAMP(6)
                  WHERE id = :id AND acknowledged_at IS NULL'
            );
            $upd->execute([':ack_by' => $cleanName, ':id' => $recordId]);

            $ref = (string) $row['reference_code'];
            $summary = sprintf('Custody acknowledged (%s) by %s', $ref, $cleanName);
            $this->audit->record(
                'assets',
                $actorUserId,
                $actorName,
                'asset.custody_acknowledged',
                'asset',
                (int) $row['asset_id'],
                (string) $row['asset_number'],
                $summary,
                ['acknowledged_by' => null],
                ['reference_code' => $ref, 'acknowledged_by' => $cleanName],
            );

            if ($startedTx) {
                $this->pdo->commit();
            }
            return $ref;
        } catch (Throwable $e) {
            if ($startedTx && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    private static function compareEc(EthiopianDate $a, EthiopianDate $b): int
    {
        return [$a->year, $a->month, $a->day] <=> [$b->year, $b->month, $b->day];
    }

    private static function cleanOptional(string $raw, int $maxLen): ?string
    {
        $trimmed = trim($raw);
        return $trimmed === '' ? null : mb_substr($trimmed, 0, $maxLen, 'UTF-8');
    }
}
