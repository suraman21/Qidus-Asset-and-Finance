<?php

declare(strict_types=1);

namespace App\Modules\Assets\Application\UseCases;

use App\Modules\Assets\Domain\AssetStatusWorkflow;
use App\Modules\Assets\Domain\AssetValidationException;
use App\Modules\Assets\Infrastructure\Repositories\AssetCategoryRepository;
use App\Modules\Assets\Infrastructure\Repositories\AssetLocationRepository;
use App\Modules\Assets\Infrastructure\Repositories\AssetRepository;
use App\Platform\Audit\BusinessAuditWriter;
use App\Platform\Calendar\EthiopianDate;
use App\Platform\Numbering\SequenceNumberGenerator;
use InvalidArgumentException;
use PDO;
use Throwable;

/**
 * Handles updates, Symfony Workflow status transitions, and disposal requests on A-04.
 */
final class ManageAssetUseCase
{
    public const array DISPOSAL_METHODS = [
        'Write-off / Scrap',
        'Public sale / Auction',
        'Donation',
        'Trade-in',
        'Lost / Stolen write-off',
    ];

    public function __construct(
        private readonly PDO $pdo,
        private readonly AssetRepository $assets,
        private readonly AssetCategoryRepository $categories,
        private readonly AssetLocationRepository $locations,
        private readonly SequenceNumberGenerator $sequences,
        private readonly BusinessAuditWriter $audit,
    ) {
    }

    /** @param array<string, mixed> $input */
    public function updateDetails(int $assetId, array $input, int $actorUserId, string $actorName): void
    {
        $asset = $this->assets->findById($assetId);
        if ($asset === null) {
            throw new AssetValidationException(['asset' => 'Asset record was not found.']);
        }
        if ($asset['status'] === AssetStatusWorkflow::STATUS_DISPOSED) {
            throw new AssetValidationException(['asset' => 'Disposed assets are archived and cannot be edited.']);
        }

        $errors = [];
        $name = trim((string) ($input['name'] ?? ''));
        if ($name === '' || mb_strlen($name, 'UTF-8') > 180) {
            $errors['name'] = 'Asset name is required (max 180 characters).';
        }

        $categoryId = (int) ($input['category_id'] ?? $asset['category_id']);
        $category = $this->categories->find($categoryId);
        if ($category === null || (!$category['is_active'] && $categoryId !== (int) $asset['category_id'])) {
            $errors['category_id'] = 'Select a valid active asset category.';
        }

        $locationIdRaw = (int) ($input['location_id'] ?? 0);
        $locationId = null;
        if ($locationIdRaw > 0) {
            $loc = $this->locations->find($locationIdRaw);
            if ($loc === null || (!$loc['is_active'] && $locationIdRaw !== (int) ($asset['location_id'] ?? 0))) {
                $errors['location_id'] = 'Selected location is invalid or inactive.';
            } else {
                $locationId = $locationIdRaw;
            }
        }

        $warrantyRaw = trim((string) ($input['warranty_expiry_ec'] ?? ''));
        $warrantyStored = null;
        if ($warrantyRaw !== '') {
            try {
                $warrantyStored = EthiopianDate::parse($warrantyRaw)->formatStorage();
            } catch (InvalidArgumentException $e) {
                $errors['warranty_expiry_ec'] = $e->getMessage();
            }
        }

        $usefulLifeMonths = $asset['useful_life_months'];
        $lifeRaw = trim((string) ($input['useful_life_months'] ?? ''));
        if ($lifeRaw !== '') {
            if (preg_match('/^\d+$/', $lifeRaw) !== 1 || (int) $lifeRaw < 1 || (int) $lifeRaw > 1200) {
                $errors['useful_life_months'] = 'Useful life must be between 1 and 1,200 months.';
            } else {
                $usefulLifeMonths = (int) $lifeRaw;
            }
        } elseif (($asset['depreciation_method'] ?? 'straight_line') === 'none') {
            $usefulLifeMonths = null;
        }

        if ($errors !== []) {
            throw new AssetValidationException($errors);
        }

        $custodian = self::cleanOptional((string) ($input['custodian_name'] ?? ''), 160);
        $serial = self::cleanOptional((string) ($input['serial_number'] ?? ''), 120);
        $brand = self::cleanOptional((string) ($input['brand'] ?? ''), 120);
        $model = self::cleanOptional((string) ($input['model'] ?? ''), 120);
        $supplier = self::cleanOptional((string) ($input['supplier_name'] ?? ''), 160);
        $condition = self::cleanOptional((string) ($input['condition_label'] ?? ''), 60);
        $description = self::cleanOptional((string) ($input['description'] ?? ''), 500);
        $notes = self::cleanOptional((string) ($input['notes'] ?? ''), 2000);

        $before = [
            'name' => $asset['name'],
            'category_id' => $asset['category_id'],
            'location_id' => $asset['location_id'],
            'custodian_name' => $asset['custodian_name'],
            'serial_number' => $asset['serial_number'],
            'condition_label' => $asset['condition_label'],
        ];
        $after = [
            'name' => $name,
            'category_id' => $categoryId,
            'location_id' => $locationId,
            'custodian_name' => $custodian,
            'serial_number' => $serial,
            'condition_label' => $condition,
        ];

        $startedTx = !$this->pdo->inTransaction();
        if ($startedTx) {
            $this->pdo->beginTransaction();
        }
        try {
            $stmt = $this->pdo->prepare(
                'UPDATE assets
                    SET name = :name,
                        description = :description,
                        category_id = :category_id,
                        location_id = :location_id,
                        custodian_name = :custodian_name,
                        serial_number = :serial_number,
                        brand = :brand,
                        model = :model,
                        supplier_name = :supplier_name,
                        condition_label = :condition_label,
                        warranty_expiry_ec = :warranty_ec,
                        useful_life_months = :life_months,
                        notes = :notes
                  WHERE id = :id'
            );
            $stmt->execute([
                ':name' => $name,
                ':description' => $description,
                ':category_id' => $categoryId,
                ':location_id' => $locationId,
                ':custodian_name' => $custodian,
                ':serial_number' => $serial,
                ':brand' => $brand,
                ':model' => $model,
                ':supplier_name' => $supplier,
                ':condition_label' => $condition,
                ':warranty_ec' => $warrantyStored,
                ':life_months' => $usefulLifeMonths,
                ':notes' => $notes,
                ':id' => $assetId,
            ]);

            $changedFields = [];
            foreach ($before as $k => $v) {
                if ($v !== $after[$k]) {
                    $changedFields[] = str_replace('_', ' ', $k);
                }
            }
            $summary = $changedFields !== []
                ? 'Updated ' . implode(', ', $changedFields)
                : 'Updated asset descriptive details';

            $this->recordEvent($assetId, (string) $asset['asset_number'], 'update', $summary, null, $actorUserId, $actorName);
            $this->audit->record('assets', $actorUserId, $actorName, 'asset.updated', 'asset', $assetId, (string) $asset['asset_number'], $summary, $before, $after);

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

    public function transitionStatus(int $assetId, string $transition, string $note, int $actorUserId, string $actorName): string
    {
        $asset = $this->assets->findById($assetId);
        if ($asset === null) {
            throw new AssetValidationException(['asset' => 'Asset record was not found.']);
        }
        $current = (string) $asset['status'];
        if (!AssetStatusWorkflow::canTransition($current, $transition)) {
            throw new AssetValidationException(['transition' => 'That status change is not allowed from the current asset status.']);
        }
        $meta = AssetStatusWorkflow::TRANSITION_META[$transition];
        $cleanNote = trim($note);
        if ($meta['requires_note'] && $cleanNote === '') {
            throw new AssetValidationException(['note' => 'Please enter a brief reason for this status change.']);
        }

        $next = AssetStatusWorkflow::apply($current, $transition);
        $summary = sprintf(
            'Status changed: %s → %s%s',
            AssetStatusWorkflow::meta($current)['label'],
            AssetStatusWorkflow::meta($next)['label'],
            $cleanNote !== '' ? ' (' . mb_substr($cleanNote, 0, 120, 'UTF-8') . ')' : '',
        );

        $startedTx = !$this->pdo->inTransaction();
        if ($startedTx) {
            $this->pdo->beginTransaction();
        }
        try {
            $stmt = $this->pdo->prepare('UPDATE assets SET status = :status WHERE id = :id');
            $stmt->execute([':status' => $next, ':id' => $assetId]);

            $this->recordEvent($assetId, (string) $asset['asset_number'], $meta['event_type'], $summary, null, $actorUserId, $actorName);
            $this->audit->record(
                'assets',
                $actorUserId,
                $actorName,
                'asset.status_changed',
                'asset',
                $assetId,
                (string) $asset['asset_number'],
                $summary,
                ['status' => $current],
                ['status' => $next, 'note' => $cleanNote !== '' ? $cleanNote : null],
            );

            if ($startedTx) {
                $this->pdo->commit();
            }
            return $next;
        } catch (Throwable $e) {
            if ($startedTx && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    public function requestDisposal(int $assetId, string $method, string $reason, int $actorUserId, string $actorName): string
    {
        $asset = $this->assets->findById($assetId);
        if ($asset === null) {
            throw new AssetValidationException(['asset' => 'Asset record was not found.']);
        }
        if ($asset['status'] === AssetStatusWorkflow::STATUS_DISPOSED) {
            throw new AssetValidationException(['asset' => 'This asset is already marked as disposed.']);
        }
        if ($this->assets->hasPendingDisposal($assetId)) {
            throw new AssetValidationException(['asset' => 'A pending disposal request already exists for this asset.']);
        }

        $errors = [];
        $cleanMethod = trim($method);
        if (!in_array($cleanMethod, self::DISPOSAL_METHODS, true)) {
            $errors['disposal_method'] = 'Select a valid disposal method.';
        }
        $cleanReason = trim($reason);
        if (mb_strlen($cleanReason, 'UTF-8') < 10 || mb_strlen($cleanReason, 'UTF-8') > 2000) {
            $errors['reason'] = 'Provide a clear disposal justification (at least 10 characters).';
        }
        if ($errors !== []) {
            throw new AssetValidationException($errors);
        }

        $startedTx = !$this->pdo->inTransaction();
        if ($startedTx) {
            $this->pdo->beginTransaction();
        }
        try {
            $refCode = $this->sequences->reserve('DSP', 1)[0];
            $title = sprintf('Dispose %s · %s', (string) $asset['asset_number'], (string) $asset['name']);
            $summary = sprintf('%s — %s', $cleanMethod, mb_substr($cleanReason, 0, 140, 'UTF-8'));

            $stmt = $this->pdo->prepare(
                "INSERT INTO asset_requests (
                    request_type, reference_code, asset_id, title, summary, reason, disposal_method,
                    status, stage_label, amount_cents, is_urgent, requested_by_user_id, requested_by_name, submitted_at
                 ) VALUES (
                    'disposal', :ref, :asset_id, :title, :summary, :reason, :method,
                    'pending', 'Awaiting approval', :amount_cents, 0, :actor_id, :actor_name, UTC_TIMESTAMP(6)
                 )"
            );
            $stmt->execute([
                ':ref' => $refCode,
                ':asset_id' => $assetId,
                ':title' => mb_substr($title, 0, 200, 'UTF-8'),
                ':summary' => mb_substr($summary, 0, 255, 'UTF-8'),
                ':reason' => $cleanReason,
                ':method' => $cleanMethod,
                ':amount_cents' => (int) $asset['nbv_cents'],
                ':actor_id' => $actorUserId,
                ':actor_name' => $actorName,
            ]);

            $eventTitle = sprintf('Disposal requested (%s) — %s', $refCode, $cleanMethod);
            $this->recordEvent($assetId, (string) $asset['asset_number'], 'disposal', $eventTitle, $refCode, $actorUserId, $actorName, (int) $asset['nbv_cents']);
            $this->audit->record(
                'assets',
                $actorUserId,
                $actorName,
                'asset.disposal_requested',
                'asset',
                $assetId,
                (string) $asset['asset_number'],
                $eventTitle,
                null,
                ['reference_code' => $refCode, 'disposal_method' => $cleanMethod, 'nbv_cents' => (int) $asset['nbv_cents']],
            );

            if ($startedTx) {
                $this->pdo->commit();
            }
            return $refCode;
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
        ?string $referenceCode,
        int $actorUserId,
        string $actorName,
        ?int $amountCents = null,
    ): void {
        $stmt = $this->pdo->prepare(
            'INSERT INTO asset_events (
                asset_id, asset_number, event_type, title, reference_code,
                actor_user_id, actor_name, amount_cents, occurred_at
             ) VALUES (
                :asset_id, :asset_number, :event_type, :title, :reference_code,
                :actor_user_id, :actor_name, :amount_cents, UTC_TIMESTAMP(6)
             )'
        );
        $stmt->execute([
            ':asset_id' => $assetId,
            ':asset_number' => $assetNumber,
            ':event_type' => $eventType,
            ':title' => mb_substr($title, 0, 200, 'UTF-8'),
            ':reference_code' => $referenceCode,
            ':actor_user_id' => $actorUserId,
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
