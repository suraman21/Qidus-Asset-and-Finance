<?php

declare(strict_types=1);

namespace App\Platform\Settings\Infrastructure;

use App\Platform\Settings\Domain\DepartmentSettingsCatalog;
use App\Platform\Settings\Domain\SettingsSnapshot;
use PDO;
use PDOException;

/**
 * Persistence adapter for `platform_settings`.
 * Degrades cleanly to defaults when `platform_settings` is absent (e.g. minimal
 * pre-v1.10.0 fixtures in module-scoped integration tests).
 */
final class PlatformSettingsRepository
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    public function load(bool $forUpdate = false): SettingsSnapshot
    {
        $values = DepartmentSettingsCatalog::defaults();
        $meta = [];
        $lastAt = null;
        $lastBy = null;

        if (!$this->tableExists('platform_settings')) {
            return new SettingsSnapshot($values);
        }

        $keys = DepartmentSettingsCatalog::keys();
        $placeholders = [];
        $params = [];
        foreach ($keys as $i => $key) {
            $ph = ':k' . $i;
            $placeholders[] = $ph;
            $params[$ph] = $key;
        }

        $sql = 'SELECT setting_key, setting_value, updated_by_name, updated_at
                  FROM platform_settings
                 WHERE setting_key IN (' . implode(', ', $placeholders) . ')'
            . ($forUpdate ? ' FOR UPDATE' : '');

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);

        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $k = (string) $row['setting_key'];
            if (!isset(DepartmentSettingsCatalog::DEFINITIONS[$k])) {
                continue;
            }
            $raw = is_string($row['setting_value'] ?? null) ? $row['setting_value'] : null;
            $values[$k] = DepartmentSettingsCatalog::deserialize($k, $raw);
            $updAt = is_string($row['updated_at'] ?? null) ? $row['updated_at'] : null;
            $updBy = is_string($row['updated_by_name'] ?? null) ? $row['updated_by_name'] : null;
            $meta[$k] = ['updated_at' => $updAt, 'updated_by_name' => $updBy];
            if ($updAt !== null && ($lastAt === null || $updAt > $lastAt)) {
                $lastAt = $updAt;
                $lastBy = $updBy;
            }
        }

        return new SettingsSnapshot($values, $meta, $lastAt, $lastBy);
    }

    /**
     * Upserts only the supplied whitelisted keys with serialized string|null values.
     *
     * @param array<string, ?string> $serialized
     */
    public function saveMany(array $serialized, int $actorUserId, string $actorName): void
    {
        if ($serialized === []) {
            return;
        }

        $stmt = $this->pdo->prepare(
            'INSERT INTO platform_settings (
                setting_key, module, setting_value, updated_by_user_id, updated_by_name, updated_at
             ) VALUES (
                :s_key, :s_mod, :s_val, :s_uid, :s_uname, UTC_TIMESTAMP(6)
             )
             ON DUPLICATE KEY UPDATE
                module = VALUES(module),
                setting_value = VALUES(setting_value),
                updated_by_user_id = VALUES(updated_by_user_id),
                updated_by_name = VALUES(updated_by_name),
                updated_at = UTC_TIMESTAMP(6)'
        );

        $safeName = mb_substr(trim($actorName), 0, 160, 'UTF-8');
        foreach ($serialized as $key => $value) {
            if (!isset(DepartmentSettingsCatalog::DEFINITIONS[$key])) {
                continue;
            }
            $stmt->bindValue(':s_key', $key, PDO::PARAM_STR);
            $stmt->bindValue(':s_mod', DepartmentSettingsCatalog::moduleFor($key), PDO::PARAM_STR);
            if ($value === null) {
                $stmt->bindValue(':s_val', null, PDO::PARAM_NULL);
            } else {
                $stmt->bindValue(':s_val', $value, PDO::PARAM_STR);
            }
            if ($actorUserId > 0) {
                $stmt->bindValue(':s_uid', $actorUserId, PDO::PARAM_INT);
            } else {
                $stmt->bindValue(':s_uid', null, PDO::PARAM_NULL);
            }
            $stmt->bindValue(':s_uname', $safeName !== '' ? $safeName : null, $safeName !== '' ? PDO::PARAM_STR : PDO::PARAM_NULL);
            $stmt->execute();
        }
    }

    /**
     * Live counts for the related configuration shortcuts shown on `/asset/settings`.
     *
     * @return array{categories:int, locations:int, sequences:int, suppliers:int}
     */
    public function relatedCounts(): array
    {
        return [
            'categories' => $this->countActive('asset_categories', 'is_active = 1'),
            'locations' => $this->countActive('asset_locations', 'is_active = 1'),
            'sequences' => $this->countActive('asset_sequences', '1 = 1'),
            'suppliers' => $this->countActive('procurement_suppliers', 'is_active = 1'),
        ];
    }

    private function countActive(string $table, string $where): int
    {
        if (!$this->tableExists($table)) {
            return 0;
        }
        try {
            return (int) $this->pdo->query("SELECT COUNT(*) FROM `{$table}` WHERE {$where}")->fetchColumn();
        } catch (PDOException) {
            return 0;
        }
    }

    private function tableExists(string $table): bool
    {
        try {
            $stmt = $this->pdo->prepare(
                'SELECT 1 FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :t LIMIT 1'
            );
            $stmt->execute([':t' => $table]);
            return $stmt->fetchColumn() !== false;
        } catch (PDOException) {
            return false;
        }
    }
}
