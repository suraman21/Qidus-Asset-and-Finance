<?php

declare(strict_types=1);

namespace App\Platform\Settings\Application;

use App\Platform\Audit\BusinessAuditWriter;
use App\Platform\Settings\Domain\DepartmentSettingsCatalog;
use App\Platform\Settings\Infrastructure\PlatformSettingsRepository;
use PDO;
use Throwable;

/** Persists organization/printout identity fields independently from department operations. */
final class SaveOrganizationIdentityUseCase
{
    public function __construct(
        private readonly PDO $pdo,
        private readonly PlatformSettingsRepository $repository,
        private readonly BusinessAuditWriter $audit,
    ) {
    }

    /**
     * @param array<string,mixed> $input
     * @return array{ok:bool,changed:list<string>,errors:array<string,string>}
     */
    public function save(array $input, int $actorUserId, string $actorName): array
    {
        $identityKeys = DepartmentSettingsCatalog::organizationIdentityKeys();
        $validated = DepartmentSettingsCatalog::validateFormInput($input, $identityKeys);
        if (trim((string) ($validated['values'][DepartmentSettingsCatalog::KEY_ORG_NAME] ?? '')) === '') {
            $validated['errors']['org_name'] = 'Organization name is required.';
        }
        if ($validated['errors'] !== []) {
            return ['ok' => false, 'changed' => [], 'errors' => $validated['errors']];
        }

        $startedTransaction = !$this->pdo->inTransaction();
        if ($startedTransaction) {
            $this->pdo->beginTransaction();
        }
        try {
            $current = $this->repository->load(true);
            $before = [];
            $after = [];
            $toPersist = [];
            foreach ($identityKeys as $key) {
                $oldValue = $current->values[$key];
                $newValue = $validated['values'][$key];
                if ($oldValue !== $newValue) {
                    $before[$key] = $oldValue;
                    $after[$key] = $newValue;
                    $toPersist[$key] = DepartmentSettingsCatalog::serialize($key, $newValue);
                }
            }

            if ($toPersist !== []) {
                $this->repository->saveMany($toPersist, $actorUserId, $actorName);
                $count = count($toPersist);
                $this->audit->record(
                    'platform',
                    $actorUserId,
                    $actorName,
                    'organization_identity.updated',
                    'organization_identity',
                    null,
                    'ORG-IDENTITY',
                    sprintf('Updated %d organization identity %s.', $count, $count === 1 ? 'setting' : 'settings'),
                    $before,
                    $after,
                );
            }

            if ($startedTransaction) {
                $this->pdo->commit();
            }
            return ['ok' => true, 'changed' => array_keys($toPersist), 'errors' => []];
        } catch (Throwable $error) {
            if ($startedTransaction && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $error;
        }
    }
}
