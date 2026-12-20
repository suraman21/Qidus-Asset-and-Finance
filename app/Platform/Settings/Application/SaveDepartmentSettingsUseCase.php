<?php

declare(strict_types=1);

namespace App\Platform\Settings\Application;

use App\Platform\Audit\BusinessAuditWriter;
use App\Platform\Settings\Domain\DepartmentSettingsCatalog;
use App\Platform\Settings\Infrastructure\PlatformSettingsRepository;
use PDO;
use Throwable;

/**
 * Validates, atomically persists, and audits changes to Asset & Inventory department settings.
 * Writes an append-only `settings.updated` business audit entry only when at least one value changes.
 */
final class SaveDepartmentSettingsUseCase
{
    public function __construct(
        private readonly PDO $pdo,
        private readonly PlatformSettingsRepository $repository,
        private readonly BusinessAuditWriter $audit,
    ) {
    }

    /**
     * @param array<string, mixed> $input Raw HTML POST fields.
     * @return array{ok:bool, changed:list<string>, errors:array<string, string>}
     */
    public function save(array $input, int $actorUserId, string $actorName): array
    {
        $validated = DepartmentSettingsCatalog::validateFormInput($input, DepartmentSettingsCatalog::departmentKeys());
        if ($validated['errors'] !== []) {
            return [
                'ok' => false,
                'changed' => [],
                'errors' => $validated['errors'],
            ];
        }

        $nextValues = $validated['values'];
        $startedTx = !$this->pdo->inTransaction();
        if ($startedTx) {
            $this->pdo->beginTransaction();
        }
        try {
            $current = $this->repository->load(true);
            $before = [];
            $after = [];
            $toPersist = [];

            foreach (DepartmentSettingsCatalog::departmentKeys() as $key) {
                $oldVal = $current->values[$key];
                $newVal = $nextValues[$key];
                if ($oldVal !== $newVal) {
                    $before[$key] = $oldVal;
                    $after[$key] = $newVal;
                    $toPersist[$key] = DepartmentSettingsCatalog::serialize($key, $newVal);
                }
            }

            if ($toPersist !== []) {
                $this->repository->saveMany($toPersist, $actorUserId, $actorName);
                $changedKeys = array_keys($toPersist);
                $count = count($changedKeys);
                $this->audit->record(
                    'assets',
                    $actorUserId,
                    $actorName,
                    'settings.updated',
                    'setting',
                    null,
                    'DEPT-SETTINGS',
                    sprintf('Updated %d department %s.', $count, $count === 1 ? 'setting' : 'settings'),
                    $before,
                    $after,
                );
            }

            if ($startedTx) {
                $this->pdo->commit();
            }

            return [
                'ok' => true,
                'changed' => array_keys($toPersist),
                'errors' => [],
            ];
        } catch (Throwable $e) {
            if ($startedTx && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }
}
