<?php

declare(strict_types=1);

namespace App\Modules\Assets\Application\UseCases;

use App\Modules\Assets\Domain\AssetStatusWorkflow;
use App\Modules\Assets\Domain\AssetValidationException;
use App\Modules\Assets\Domain\MaintenanceWorkflow;
use App\Modules\Assets\Infrastructure\Repositories\AssetMaintenanceRepository;
use App\Platform\Audit\BusinessAuditWriter;
use App\Platform\Calendar\EthiopianCalendar;
use App\Platform\Calendar\EthiopianDate;
use App\Platform\Money\EtbMoney;
use App\Platform\Numbering\SequenceNumberGenerator;
use App\Platform\Settings\Infrastructure\PlatformSettingsRepository;
use InvalidArgumentException;
use PDO;
use Throwable;

/**
 * Manages maintenance and repair work orders backed by MaintenanceWorkflow (PRD AST-04),
 * with optional approval inbox linkage and controlled AssetStatusWorkflow synchronization.
 */
final class ManageMaintenanceUseCase
{
    public function __construct(
        private readonly PDO $pdo,
        private readonly AssetMaintenanceRepository $maintenance,
        private readonly SequenceNumberGenerator $sequences,
        private readonly BusinessAuditWriter $audit,
        private readonly ?PlatformSettingsRepository $settings = null,
    ) {
    }

    /**
     * @param array<string, mixed> $input
     * @return array{id:int, reference_code:string, asset_number:string}
     */
    public function create(array $input, int $actorUserId, string $actorName): array
    {
        $errors = [];

        $assetId = (int) ($input['asset_id'] ?? 0);
        if ($assetId < 1) {
            $errors['asset_id'] = 'Select an asset for this maintenance record.';
        }

        $title = trim((string) ($input['title'] ?? ''));
        if (mb_strlen($title, 'UTF-8') < 3 || mb_strlen($title, 'UTF-8') > 180) {
            $errors['title'] = 'Enter a short maintenance title (3 to 180 characters).';
        }

        $problem = trim((string) ($input['problem_description'] ?? ''));
        if (mb_strlen($problem, 'UTF-8') < 5 || mb_strlen($problem, 'UTF-8') > 2000) {
            $errors['problem_description'] = 'Describe the issue or service scope (at least 5 characters).';
        }

        $priority = trim((string) ($input['priority'] ?? 'medium'));
        if (!in_array($priority, MaintenanceWorkflow::PRIORITIES, true)) {
            $errors['priority'] = 'Select a valid priority level.';
        }

        $provider = self::cleanOptional((string) ($input['provider_name'] ?? ''), 160);
        $financeRef = self::cleanOptional((string) ($input['finance_reference'] ?? ''), 40);

        $estimatedCents = null;
        $estimatedRaw = trim((string) ($input['estimated_cost'] ?? ''));
        if ($estimatedRaw !== '') {
            try {
                $estimatedCents = EtbMoney::parse($estimatedRaw)->minorUnits();
            } catch (InvalidArgumentException $e) {
                $errors['estimated_cost'] = 'Estimated cost: ' . $e->getMessage();
            }
        }

        $reportedRaw = trim((string) ($input['reported_date_ec'] ?? ''));
        $reportedDate = null;
        if ($reportedRaw === '') {
            $errors['reported_date_ec'] = 'Reported date (Ethiopian calendar, DD/MM/YYYY) is required.';
        } else {
            try {
                $reportedDate = EthiopianDate::parse($reportedRaw);
            } catch (InvalidArgumentException $e) {
                $errors['reported_date_ec'] = $e->getMessage();
            }
        }

        $enforceApproval = $this->settings !== null && $this->settings->load()->enforceMaintenanceApproval();
        $requestApproval = $enforceApproval || !empty($input['request_approval']);

        if ($errors !== []) {
            throw new AssetValidationException($errors);
        }

        $startedTx = !$this->pdo->inTransaction();
        if ($startedTx) {
            $this->pdo->beginTransaction();
        }
        try {
            $stmt = $this->pdo->prepare(
                'SELECT id, asset_number, name, status FROM assets WHERE id = :id FOR UPDATE'
            );
            $stmt->execute([':id' => $assetId]);
            $asset = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!is_array($asset)) {
                throw new AssetValidationException(['asset_id' => 'Asset record was not found.']);
            }
            if ((string) $asset['status'] === AssetStatusWorkflow::STATUS_DISPOSED) {
                throw new AssetValidationException(['asset_id' => 'Maintenance cannot be logged for a disposed asset.']);
            }

            $refCode = $this->sequences->reserve('MNT', 1)[0];
            assert($reportedDate instanceof EthiopianDate);

            $insert = $this->pdo->prepare(
                "INSERT INTO asset_maintenance_records (
                    reference_code, asset_id, status, priority, title, problem_description,
                    provider_name, finance_reference, estimated_cost_cents,
                    reported_date_ec, reported_year, reported_month, reported_day,
                    reported_by_user_id, reported_by_name, created_at
                 ) VALUES (
                    :ref, :asset_id, 'reported', :priority, :title, :problem,
                    :provider, :fin_ref, :est_cents,
                    :r_date, :r_year, :r_month, :r_day,
                    :actor_id, :actor_name, UTC_TIMESTAMP(6)
                 )"
            );
            $insert->execute([
                ':ref' => $refCode,
                ':asset_id' => $assetId,
                ':priority' => $priority,
                ':title' => $title,
                ':problem' => $problem,
                ':provider' => $provider,
                ':fin_ref' => $financeRef,
                ':est_cents' => $estimatedCents,
                ':r_date' => $reportedDate->formatStorage(),
                ':r_year' => $reportedDate->year,
                ':r_month' => $reportedDate->month,
                ':r_day' => $reportedDate->day,
                ':actor_id' => $actorUserId,
                ':actor_name' => mb_substr($actorName, 0, 160, 'UTF-8'),
            ]);
            $recordId = (int) $this->pdo->lastInsertId();

            if ($requestApproval) {
                $reqTitle = sprintf('Maintenance %s · %s', (string) $asset['asset_number'], $title);
                $reqSummary = sprintf('%s priority — %s', ucfirst($priority), mb_substr($problem, 0, 140, 'UTF-8'));
                $reqStmt = $this->pdo->prepare(
                    "INSERT INTO asset_requests (
                        request_type, reference_code, asset_id, title, summary, reason,
                        status, stage_label, amount_cents, is_urgent,
                        requested_by_user_id, requested_by_name, payload_json, submitted_at
                     ) VALUES (
                        'maintenance', :ref, :asset_id, :title, :summary, :reason,
                        'pending', 'Awaiting approval', :amount_cents, :is_urgent,
                        :actor_id, :actor_name, :payload, UTC_TIMESTAMP(6)
                     )"
                );
                $reqStmt->execute([
                    ':ref' => $refCode,
                    ':asset_id' => $assetId,
                    ':title' => mb_substr($reqTitle, 0, 200, 'UTF-8'),
                    ':summary' => mb_substr($reqSummary, 0, 255, 'UTF-8'),
                    ':reason' => $problem,
                    ':amount_cents' => $estimatedCents,
                    ':is_urgent' => $priority === 'critical' ? 1 : 0,
                    ':actor_id' => $actorUserId,
                    ':actor_name' => mb_substr($actorName, 0, 160, 'UTF-8'),
                    ':payload' => json_encode(['maintenance_id' => $recordId], JSON_THROW_ON_ERROR),
                ]);
            }

            $eventTitle = sprintf('Maintenance reported (%s) — %s', $refCode, $title);
            $this->recordEvent($assetId, (string) $asset['asset_number'], 'repair', $eventTitle, $refCode, $actorUserId, $actorName, $estimatedCents);
            $this->audit->record(
                'assets',
                $actorUserId,
                $actorName,
                'asset.maintenance_reported',
                'asset',
                $assetId,
                (string) $asset['asset_number'],
                $eventTitle,
                null,
                [
                    'reference_code' => $refCode,
                    'priority' => $priority,
                    'estimated_cost_cents' => $estimatedCents,
                    'provider_name' => $provider,
                    'finance_reference' => $financeRef,
                    'request_approval' => $requestApproval,
                ],
            );

            if ($startedTx) {
                $this->pdo->commit();
            }
            return [
                'id' => $recordId,
                'reference_code' => $refCode,
                'asset_number' => (string) $asset['asset_number'],
            ];
        } catch (Throwable $e) {
            if ($startedTx && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    /**
     * @param array<string, mixed> $input
     * @return array{reference_code:string, status:string, asset_number:string}
     */
    public function transition(int $recordId, string $transition, array $input, int $actorUserId, string $actorName): array
    {
        $startedTx = !$this->pdo->inTransaction();
        if ($startedTx) {
            $this->pdo->beginTransaction();
        }
        try {
            $stmt = $this->pdo->prepare(
                'SELECT m.*, a.asset_number, a.status AS asset_status
                   FROM asset_maintenance_records m
                   JOIN assets a ON a.id = m.asset_id
                  WHERE m.id = :id
                  FOR UPDATE'
            );
            $stmt->execute([':id' => $recordId]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!is_array($row)) {
                throw new AssetValidationException(['record' => 'Maintenance record was not found.']);
            }

            $current = (string) $row['status'];
            if (!MaintenanceWorkflow::canTransition($current, $transition)) {
                throw new AssetValidationException(['transition' => 'That maintenance status change is not allowed from the current state.']);
            }

            $meta = MaintenanceWorkflow::TRANSITION_META[$transition];
            $errors = [];

            $note = self::cleanOptional((string) ($input['resolution_notes'] ?? $input['note'] ?? ''), 2000);
            if ($meta['requires_note'] && ($note === null || mb_strlen($note, 'UTF-8') < 3)) {
                $errors['resolution_notes'] = 'Please enter a brief note for this maintenance update (at least 3 characters).';
            }

            $provider = array_key_exists('provider_name', $input)
                ? self::cleanOptional((string) $input['provider_name'], 160)
                : ($row['provider_name'] !== null ? (string) $row['provider_name'] : null);
            $financeRef = array_key_exists('finance_reference', $input)
                ? self::cleanOptional((string) $input['finance_reference'], 40)
                : ($row['finance_reference'] !== null ? (string) $row['finance_reference'] : null);

            $estimatedCents = $row['estimated_cost_cents'] !== null ? (int) $row['estimated_cost_cents'] : null;
            if (array_key_exists('estimated_cost', $input)) {
                $rawEst = trim((string) $input['estimated_cost']);
                if ($rawEst === '') {
                    $estimatedCents = null;
                } else {
                    try {
                        $estimatedCents = EtbMoney::parse($rawEst)->minorUnits();
                    } catch (InvalidArgumentException $e) {
                        $errors['estimated_cost'] = 'Estimated cost: ' . $e->getMessage();
                    }
                }
            }

            $actualCents = $row['actual_cost_cents'] !== null ? (int) $row['actual_cost_cents'] : null;
            if (array_key_exists('actual_cost', $input)) {
                $rawAct = trim((string) $input['actual_cost']);
                if ($rawAct === '') {
                    $actualCents = null;
                } else {
                    try {
                        $actualCents = EtbMoney::parse($rawAct)->minorUnits();
                    } catch (InvalidArgumentException $e) {
                        $errors['actual_cost'] = 'Actual cost: ' . $e->getMessage();
                    }
                }
            }

            $completedDateEc = $row['completed_date_ec'] !== null ? (string) $row['completed_date_ec'] : null;
            if ($transition === 'complete') {
                $rawComp = trim((string) ($input['completed_date_ec'] ?? ''));
                if ($rawComp === '') {
                    $compDate = EthiopianCalendar::today();
                    $reportedTuple = [(int) $row['reported_year'], (int) $row['reported_month'], (int) $row['reported_day']];
                    if ([$compDate->year, $compDate->month, $compDate->day] < $reportedTuple) {
                        $completedDateEc = (string) $row['reported_date_ec'];
                    } else {
                        $completedDateEc = $compDate->formatStorage();
                    }
                } else {
                    try {
                        $compDate = EthiopianDate::parse($rawComp);
                        $reportedTuple = [(int) $row['reported_year'], (int) $row['reported_month'], (int) $row['reported_day']];
                        if ([$compDate->year, $compDate->month, $compDate->day] < $reportedTuple) {
                            $errors['completed_date_ec'] = 'Completion date cannot be earlier than the reported date.';
                        } else {
                            $completedDateEc = $compDate->formatStorage();
                        }
                    } catch (InvalidArgumentException $e) {
                        $errors['completed_date_ec'] = 'Completion date: ' . $e->getMessage();
                    }
                }
            }

            if ($errors !== []) {
                throw new AssetValidationException($errors);
            }

            $next = MaintenanceWorkflow::apply($current, $transition);
            $mergedNotes = $note;
            if ($note !== null && !empty($row['resolution_notes']) && trim((string) $row['resolution_notes']) !== '' && empty($input['replace_notes'])) {
                $prev = trim((string) $row['resolution_notes']);
                if ($prev !== $note) {
                    $mergedNotes = mb_substr($prev . "\n—\n" . $note, 0, 2000, 'UTF-8');
                }
            } elseif ($note === null && !empty($row['resolution_notes'])) {
                $mergedNotes = (string) $row['resolution_notes'];
            }

            $upd = $this->pdo->prepare(
                'UPDATE asset_maintenance_records
                    SET status = :status,
                        provider_name = :provider,
                        finance_reference = :fin_ref,
                        estimated_cost_cents = :est_cents,
                        actual_cost_cents = :act_cents,
                        completed_date_ec = :comp_date,
                        resolution_notes = :notes,
                        updated_by_user_id = :actor_id,
                        updated_by_name = :actor_name
                  WHERE id = :id'
            );
            $upd->execute([
                ':status' => $next,
                ':provider' => $provider,
                ':fin_ref' => $financeRef,
                ':est_cents' => $estimatedCents,
                ':act_cents' => $actualCents,
                ':comp_date' => $completedDateEc,
                ':notes' => $mergedNotes,
                ':actor_id' => $actorUserId,
                ':actor_name' => mb_substr($actorName, 0, 160, 'UTF-8'),
                ':id' => $recordId,
            ]);

            $assetId = (int) $row['asset_id'];
            $assetNumber = (string) $row['asset_number'];
            $assetStatus = (string) $row['asset_status'];
            $refCode = (string) $row['reference_code'];
            $syncAsset = !isset($input['sync_asset_status']) || !empty($input['sync_asset_status']);

            if ($syncAsset && $transition === 'start_work' && AssetStatusWorkflow::canTransition($assetStatus, 'mark_under_repair')) {
                $newAssetStatus = AssetStatusWorkflow::apply($assetStatus, 'mark_under_repair');
                $this->pdo->prepare('UPDATE assets SET status = :st WHERE id = :id')
                    ->execute([':st' => $newAssetStatus, ':id' => $assetId]);
            } elseif (
                $syncAsset
                && in_array($transition, ['complete', 'cancel'], true)
                && AssetStatusWorkflow::canTransition($assetStatus, 'return_to_service')
                && !$this->maintenance->hasActiveWork($assetId, $recordId)
            ) {
                $newAssetStatus = AssetStatusWorkflow::apply($assetStatus, 'return_to_service');
                $this->pdo->prepare('UPDATE assets SET status = :st WHERE id = :id')
                    ->execute([':st' => $newAssetStatus, ':id' => $assetId]);
            }

            // Keep any pending linked approval request in sync when approved/cancelled directly.
            if ($transition === 'approve' || $transition === 'cancel') {
                $reqStatus = $transition === 'approve' ? 'approved' : 'cancelled';
                $stage = $transition === 'approve' ? 'Approved' : 'Cancelled';
                $syncReq = $this->pdo->prepare(
                    "UPDATE asset_requests
                        SET status = :req_status,
                            stage_label = :stage,
                            decided_at = UTC_TIMESTAMP(6),
                            decided_by_user_id = :actor_id,
                            decided_by_name = :actor_name,
                            decision_note = COALESCE(:note, decision_note)
                      WHERE request_type = 'maintenance' AND reference_code = :ref AND status = 'pending'"
                );
                $syncReq->execute([
                    ':req_status' => $reqStatus,
                    ':stage' => $stage,
                    ':actor_id' => $actorUserId,
                    ':actor_name' => mb_substr($actorName, 0, 160, 'UTF-8'),
                    ':note' => $note,
                    ':ref' => $refCode,
                ]);
            }

            $eventType = $next === MaintenanceWorkflow::STATUS_COMPLETED ? 'service' : 'repair';
            $eventTitle = sprintf(
                'Maintenance %s (%s): %s → %s',
                $refCode,
                (string) $row['title'],
                MaintenanceWorkflow::statusMeta($current)['label'],
                MaintenanceWorkflow::statusMeta($next)['label'],
            );
            $eventAmount = $next === MaintenanceWorkflow::STATUS_COMPLETED ? $actualCents : $estimatedCents;
            $this->recordEvent($assetId, $assetNumber, $eventType, $eventTitle, $refCode, $actorUserId, $actorName, $eventAmount);
            $this->audit->record(
                'assets',
                $actorUserId,
                $actorName,
                'asset.maintenance_updated',
                'asset',
                $assetId,
                $assetNumber,
                $eventTitle,
                ['status' => $current],
                [
                    'reference_code' => $refCode,
                    'status' => $next,
                    'actual_cost_cents' => $actualCents,
                    'completed_date_ec' => $completedDateEc,
                    'finance_reference' => $financeRef,
                    'note' => $note,
                ],
            );

            if ($startedTx) {
                $this->pdo->commit();
            }
            return [
                'reference_code' => $refCode,
                'status' => $next,
                'asset_number' => $assetNumber,
            ];
        } catch (Throwable $e) {
            if ($startedTx && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    private function recordEvent(
        int $assetId,
        string $assetNumber,
        string $eventType,
        string $title,
        string $referenceCode,
        int $actorUserId,
        string $actorName,
        ?int $amountCents,
    ): void {
        $stmt = $this->pdo->prepare(
            'INSERT INTO asset_events (
                asset_id, asset_number, event_type, title, reference_code,
                actor_user_id, actor_name, amount_cents, occurred_at
             ) VALUES (
                :asset_id, :asset_number, :event_type, :title, :ref,
                :actor_id, :actor_name, :amount_cents, UTC_TIMESTAMP(6)
             )'
        );
        $stmt->execute([
            ':asset_id' => $assetId,
            ':asset_number' => $assetNumber,
            ':event_type' => $eventType,
            ':title' => mb_substr($title, 0, 200, 'UTF-8'),
            ':ref' => $referenceCode,
            ':actor_id' => $actorUserId,
            ':actor_name' => $actorName,
            ':amount_cents' => $amountCents,
        ]);
    }

    private static function cleanOptional(string $raw, int $maxLen): ?string
    {
        $trimmed = trim($raw);
        return $trimmed === '' ? null : mb_substr($trimmed, 0, $maxLen, 'UTF-8');
    }
}
