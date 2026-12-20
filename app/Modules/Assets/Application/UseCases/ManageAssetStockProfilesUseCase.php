<?php

declare(strict_types=1);

namespace App\Modules\Assets\Application\UseCases;

use App\Modules\Assets\Domain\AssetStockProfileGeometry;
use App\Modules\Assets\Domain\AssetValidationException;
use App\Modules\Assets\Infrastructure\Repositories\AssetStockProfileRepository;
use App\Platform\Audit\BusinessAuditWriter;
use PDO;
use PDOException;
use Throwable;

/** Transactional, audited lifecycle for printable stock profiles. */
final class ManageAssetStockProfilesUseCase
{
    public function __construct(
        private readonly PDO $pdo,
        private readonly AssetStockProfileRepository $profiles,
        private readonly BusinessAuditWriter $audit,
    ) {
    }

    /** @param array<string, mixed> $input */
    public function createDraft(array $input, int $actorId, string $actorName): int
    {
        $validated = AssetStockProfileGeometry::normalize($input);
        if ($validated['errors'] !== []) {
            throw new AssetValidationException($validated['errors']);
        }
        $profile = $validated['profile'];
        if ($this->profiles->nameExists((string) $profile['profile_name'])) {
            throw new AssetValidationException(['profile_name' => 'A stock profile with that name already exists.']);
        }

        return $this->transaction(function () use ($profile, $actorId, $actorName): int {
            try {
                $id = $this->profiles->create($profile, $actorId);
            } catch (PDOException $e) {
                if ((string) $e->getCode() === '23000') {
                    throw new AssetValidationException(['profile_name' => 'A stock profile with that name already exists.']);
                }
                throw $e;
            }
            $this->audit->record(
                'assets', $actorId, $actorName, 'asset.stock_profile.created', 'asset_stock_profile', $id,
                'STOCK-' . $id, sprintf('Created stock profile %s as a draft.', $profile['profile_name']), null, $profile,
            );
            return $id;
        });
    }

    /** @param array<string, mixed> $input */
    public function update(int $id, array $input, int $actorId, string $actorName): void
    {
        $this->transaction(function () use ($id, $input, $actorId, $actorName): void {
            $before = $this->profiles->find($id, true);
            if ($before === null || $before['status'] === 'retired') {
                throw new AssetValidationException(['profile' => 'Editable stock profile was not found.']);
            }
            $validated = AssetStockProfileGeometry::normalize($input, $before['status'] === 'active');
            if ($validated['errors'] !== []) {
                throw new AssetValidationException($validated['errors']);
            }
            $after = $validated['profile'];
            if ($this->profiles->nameExists((string) $after['profile_name'], $id)) {
                throw new AssetValidationException(['profile_name' => 'A stock profile with that name already exists.']);
            }
            $after['status'] = (string) $before['status'];
            $this->profiles->update($id, $after, $actorId);
            $this->audit->record(
                'assets', $actorId, $actorName, 'asset.stock_profile.updated', 'asset_stock_profile', $id,
                'STOCK-' . $id, sprintf('Updated stock profile %s.', $after['profile_name']), $before, $after,
            );
        });
    }

    public function activate(int $id, int $actorId, string $actorName): void
    {
        $this->transaction(function () use ($id, $actorId, $actorName): void {
            $before = $this->profiles->find($id, true);
            if ($before === null || $before['status'] === 'retired') {
                throw new AssetValidationException(['profile' => 'Only a non-retired stock profile can be activated.']);
            }
            if ($before['status'] === 'active') {
                throw new AssetValidationException(['profile' => 'This stock profile is already active.']);
            }
            $validated = AssetStockProfileGeometry::normalize($before, true);
            if ($validated['errors'] !== []) {
                throw new AssetValidationException($validated['errors']);
            }
            $after = $validated['profile'];
            $after['status'] = 'active';
            $this->profiles->update($id, $after, $actorId);
            $this->profiles->setStatus($id, 'active', $actorId);
            $this->audit->record(
                'assets', $actorId, $actorName, 'asset.stock_profile.activated', 'asset_stock_profile', $id,
                'STOCK-' . $id, sprintf('Activated stock profile %s.', $after['profile_name']),
                ['status' => 'draft'], ['status' => 'active', 'media_type' => $after['media_type']],
            );
        });
    }

    public function retire(int $id, int $actorId, string $actorName): void
    {
        $this->transaction(function () use ($id, $actorId, $actorName): void {
            $before = $this->profiles->find($id, true);
            if ($before === null || $before['status'] === 'retired') {
                throw new AssetValidationException(['profile' => 'A non-retired stock profile was not found.']);
            }
            $this->profiles->setStatus($id, 'retired', $actorId);
            $this->audit->record(
                'assets', $actorId, $actorName, 'asset.stock_profile.retired', 'asset_stock_profile', $id,
                'STOCK-' . $id, sprintf('Retired stock profile %s.', $before['profile_name']),
                ['status' => $before['status']], ['status' => 'retired'],
            );
        });
    }

    private function transaction(callable $operation): mixed
    {
        $started = !$this->pdo->inTransaction();
        if ($started) {
            $this->pdo->beginTransaction();
        }
        try {
            $result = $operation();
            if ($started) {
                $this->pdo->commit();
            }
            return $result;
        } catch (Throwable $e) {
            if ($started && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }
}
