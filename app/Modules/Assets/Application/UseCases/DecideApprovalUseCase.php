<?php

declare(strict_types=1);

namespace App\Modules\Assets\Application\UseCases;

use App\Modules\Assets\Domain\AssetStatusWorkflow;
use App\Modules\Assets\Domain\AssetValidationException;
use App\Modules\Assets\Domain\MaintenanceWorkflow;
use App\Platform\Audit\BusinessAuditWriter;
use App\Platform\Calendar\EthiopianCalendar;
use App\Platform\Calendar\EthiopianDate;
use InvalidArgumentException;
use PDO;
use Throwable;

/**
 * Decides pending approval requests (disposal, maintenance, custody, purchase) and
 * executes atomic, workflow-validated side effects without physically deleting assets.
 */
final class DecideApprovalUseCase
{
    public const array DECISIONS = ['approve', 'reject', 'cancel'];

    public function __construct(
        private readonly PDO $pdo,
        private readonly BusinessAuditWriter $audit,
    ) {
    }

    /**
     * @return array{reference_code:string, request_type:string, status:string, asset_id:?int}
     */
    public function decide(
        int $requestId,
        string $decision,
        string $note,
        ?string $finalDateEc,
        int $actorUserId,
        string $actorName,
    ): array {
        $cleanDecision = trim($decision);
        if (!in_array($cleanDecision, self::DECISIONS, true)) {
            throw new AssetValidationException(['decision' => 'Select a valid decision (approve, reject, or cancel).']);
        }
        $cleanNote = trim($note);
        if ($cleanDecision === 'reject' && (mb_strlen($cleanNote, 'UTF-8') < 5 || mb_strlen($cleanNote, 'UTF-8') > 2000)) {
            throw new AssetValidationException(['decision_note' => 'Provide a rejection reason (at least 5 characters).']);
        }
        if (mb_strlen($cleanNote, 'UTF-8') > 2000) {
            throw new AssetValidationException(['decision_note' => 'Decision note must be 2,000 characters or fewer.']);
        }
        $storedNote = $cleanNote !== '' ? $cleanNote : null;

        $startedTx = !$this->pdo->inTransaction();
        if ($startedTx) {
            $this->pdo->beginTransaction();
        }
        try {
            $stmt = $this->pdo->prepare(
                'SELECT * FROM asset_requests WHERE id = :id FOR UPDATE'
            );
            $stmt->execute([':id' => $requestId]);
            $req = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!is_array($req)) {
                throw new AssetValidationException(['request' => 'Approval request was not found.']);
            }
            if ((string) $req['status'] !== 'pending') {
                throw new AssetValidationException(['request' => 'This request has already been decided and cannot be changed.']);
            }

            $refCode = (string) $req['reference_code'];
            $reqType = (string) $req['request_type'];
            $assetId = $req['asset_id'] !== null ? (int) $req['asset_id'] : null;
            $requestedById = $req['requested_by_user_id'] !== null ? (int) $req['requested_by_user_id'] : null;
            $selfApproved = $cleanDecision === 'approve' && $requestedById !== null && $requestedById === $actorUserId;

            $resolvedFinalDate = null;
            if ($cleanDecision === 'approve' && $reqType === 'disposal') {
                $rawDate = trim((string) ($finalDateEc ?? ''));
                if ($rawDate === '') {
                    $resolvedFinalDate = EthiopianCalendar::today()->formatStorage();
                } else {
                    try {
                        $resolvedFinalDate = EthiopianDate::parse($rawDate)->formatStorage();
                    } catch (InvalidArgumentException $e) {
                        throw new AssetValidationException(['final_date_ec' => 'Final disposal date: ' . $e->getMessage()]);
                    }
                }
            }

            $newStatus = match ($cleanDecision) {
                'approve' => 'approved',
                'reject' => 'rejected',
                default => 'cancelled',
            };
            $stageLabel = match ($cleanDecision) {
                'approve' => 'Approved',
                'reject' => 'Rejected',
                default => 'Cancelled',
            };

            $assetNumber = null;
            $sideEffects = [];

            if ($cleanDecision === 'approve' && $reqType === 'disposal' && $assetId !== null) {
                $aStmt = $this->pdo->prepare(
                    'SELECT id, asset_number, status, custodian_name FROM assets WHERE id = :id FOR UPDATE'
                );
                $aStmt->execute([':id' => $assetId]);
                $asset = $aStmt->fetch(PDO::FETCH_ASSOC);
                if (!is_array($asset)) {
                    throw new AssetValidationException(['request' => 'Linked asset record was not found.']);
                }
                $assetNumber = (string) $asset['asset_number'];
                $curStatus = (string) $asset['status'];
                if ($curStatus === AssetStatusWorkflow::STATUS_DISPOSED) {
                    throw new AssetValidationException(['request' => 'The linked asset is already marked as disposed.']);
                }

                // Step through Symfony StateMachine (retire first if not yet retired, then dispose).
                $stepStatus = $curStatus;
                if (AssetStatusWorkflow::canTransition($stepStatus, 'retire')) {
                    $stepStatus = AssetStatusWorkflow::apply($stepStatus, 'retire');
                }
                if (!AssetStatusWorkflow::canTransition($stepStatus, 'dispose')) {
                    throw new AssetValidationException(['request' => 'The linked asset cannot be disposed from its current status.']);
                }
                $finalStatus = AssetStatusWorkflow::apply($stepStatus, 'dispose');

                // Retain the historical asset row; clear active custodian and close open custody records.
                $this->pdo->prepare(
                    'UPDATE assets SET status = :status, custodian_name = NULL WHERE id = :id'
                )->execute([':status' => $finalStatus, ':id' => $assetId]);

                $this->pdo->prepare(
                    'UPDATE asset_custody_records SET is_current = 0 WHERE asset_id = :asset_id AND is_current = 1'
                )->execute([':asset_id' => $assetId]);

                $sideEffects = [
                    'asset_status_from' => $curStatus,
                    'asset_status_to' => $finalStatus,
                    'previous_custodian' => $asset['custodian_name'],
                    'final_date_ec' => $resolvedFinalDate,
                ];
            } elseif ($reqType === 'maintenance' && ($cleanDecision === 'approve' || $cleanDecision === 'cancel')) {
                $mStmt = $this->pdo->prepare(
                    'SELECT id, asset_id, status FROM asset_maintenance_records WHERE reference_code = :ref FOR UPDATE'
                );
                $mStmt->execute([':ref' => $refCode]);
                $mnt = $mStmt->fetch(PDO::FETCH_ASSOC);
                if (is_array($mnt)) {
                    $mCur = (string) $mnt['status'];
                    $mTransition = $cleanDecision === 'approve' ? 'approve' : 'cancel';
                    if (MaintenanceWorkflow::canTransition($mCur, $mTransition)) {
                        $mNext = MaintenanceWorkflow::apply($mCur, $mTransition);
                        $this->pdo->prepare(
                            'UPDATE asset_maintenance_records
                                SET status = :status,
                                    updated_by_user_id = :actor_id,
                                    updated_by_name = :actor_name
                              WHERE id = :id'
                        )->execute([
                            ':status' => $mNext,
                            ':actor_id' => $actorUserId,
                            ':actor_name' => mb_substr($actorName, 0, 160, 'UTF-8'),
                            ':id' => (int) $mnt['id'],
                        ]);
                        $sideEffects = ['maintenance_status_from' => $mCur, 'maintenance_status_to' => $mNext];
                    }
                }
            } elseif ($reqType === 'purchase' && is_string($req['payload_json'] ?? null) && str_contains((string) $req['payload_json'], 'purchase_request_id')) {
                $prStmt = $this->pdo->prepare(
                    'SELECT id, status FROM procurement_requests WHERE request_number = :ref FOR UPDATE'
                );
                $prStmt->execute([':ref' => $refCode]);
                $pr = $prStmt->fetch(PDO::FETCH_ASSOC);
                if (is_array($pr) && (string) $pr['status'] === 'submitted') {
                    $this->pdo->prepare(
                        'UPDATE procurement_requests
                            SET status = :status,
                                decided_by_user_id = :actor_id,
                                decided_by_name = :actor_name,
                                decided_at = UTC_TIMESTAMP(6),
                                decision_note = :note,
                                self_approved = :self_approved
                          WHERE id = :id'
                    )->execute([
                        ':status' => $newStatus,
                        ':actor_id' => $actorUserId,
                        ':actor_name' => mb_substr($actorName, 0, 160, 'UTF-8'),
                        ':note' => $storedNote,
                        ':self_approved' => $selfApproved ? 1 : 0,
                        ':id' => (int) $pr['id'],
                    ]);
                    $sideEffects = [
                        'purchase_request_id' => (int) $pr['id'],
                        'purchase_status_from' => 'submitted',
                        'purchase_status_to' => $newStatus,
                    ];
                }
            }

            if ($assetId !== null && $assetNumber === null) {
                $nStmt = $this->pdo->prepare('SELECT asset_number FROM assets WHERE id = :id LIMIT 1');
                $nStmt->execute([':id' => $assetId]);
                $val = $nStmt->fetchColumn();
                $assetNumber = is_string($val) ? $val : null;
            }

            $updReq = $this->pdo->prepare(
                'UPDATE asset_requests
                    SET status = :status,
                        stage_label = :stage,
                        decided_at = UTC_TIMESTAMP(6),
                        decided_by_user_id = :actor_id,
                        decided_by_name = :actor_name,
                        decision_note = :note,
                        final_date_ec = COALESCE(:final_date, final_date_ec)
                  WHERE id = :id'
            );
            $updReq->execute([
                ':status' => $newStatus,
                ':stage' => $stageLabel,
                ':actor_id' => $actorUserId,
                ':actor_name' => mb_substr($actorName, 0, 160, 'UTF-8'),
                ':note' => $storedNote,
                ':final_date' => $resolvedFinalDate,
                ':id' => $requestId,
            ]);

            $eventTitle = match ($cleanDecision) {
                'approve' => sprintf('Request approved (%s) — %s', $refCode, ucfirst($reqType)),
                'reject' => sprintf('Request rejected (%s) — %s', $refCode, ucfirst($reqType)),
                default => sprintf('Request cancelled (%s) — %s', $refCode, ucfirst($reqType)),
            };
            if ($assetId !== null) {
                $eventType = match ($reqType) {
                    'disposal' => 'disposal',
                    'custody' => 'custody',
                    'maintenance' => 'repair',
                    default => 'update',
                };
                $this->pdo->prepare(
                    'INSERT INTO asset_events (
                        asset_id, asset_number, event_type, title, reference_code,
                        actor_user_id, actor_name, amount_cents, occurred_at
                     ) VALUES (
                        :asset_id, :asset_number, :event_type, :title, :ref,
                        :actor_id, :actor_name, :amount_cents, UTC_TIMESTAMP(6)
                     )'
                )->execute([
                    ':asset_id' => $assetId,
                    ':asset_number' => $assetNumber,
                    ':event_type' => $eventType,
                    ':title' => mb_substr($eventTitle, 0, 200, 'UTF-8'),
                    ':ref' => $refCode,
                    ':actor_id' => $actorUserId,
                    ':actor_name' => $actorName,
                    ':amount_cents' => $req['amount_cents'] !== null ? (int) $req['amount_cents'] : null,
                ]);
            }

            $this->audit->record(
                'assets',
                $actorUserId,
                $actorName,
                'asset.request_' . $newStatus,
                $assetId !== null ? 'asset' : 'asset_request',
                $assetId ?? $requestId,
                $assetNumber ?? $refCode,
                $eventTitle,
                ['status' => 'pending', 'reference_code' => $refCode],
                [
                    'status' => $newStatus,
                    'reference_code' => $refCode,
                    'request_type' => $reqType,
                    'decision_note' => $storedNote,
                    'self_approved' => $selfApproved,
                    ...$sideEffects,
                ],
                $cleanDecision === 'reject' ? 'rejected' : 'success',
            );

            if ($startedTx) {
                $this->pdo->commit();
            }
            return [
                'reference_code' => $refCode,
                'request_type' => $reqType,
                'status' => $newStatus,
                'asset_id' => $assetId,
            ];
        } catch (Throwable $e) {
            if ($startedTx && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }
}
