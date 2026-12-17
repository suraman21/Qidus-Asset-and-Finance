<?php

declare(strict_types=1);

namespace App\Platform\Access;

use App\Platform\Audit\SecurityAuditWriter;
use PDO;
use RuntimeException;
use Throwable;

/**
 * Applies one-time, version-gated, audited platform schema and built-in role
 * upgrades for installations bootstrapped on an earlier schema_version.
 *
 * DDL runs outside the transaction (MariaDB implicitly commits on CREATE TABLE)
 * while holding the advisory lock. Never grants business permissions to
 * super_admin and never re-grants policies once upgraded.
 */
final class PlatformPolicyUpgrader
{
    public const CURRENT_SCHEMA_VERSION = '1.2.0';
    public const ASSET_MANAGER_ROLE = 'asset_manager';
    public const ASSET_MANAGER_DESCRIPTION = 'Asset & Inventory department manager — dedicated Asset workspace only (no Finance or System Administration access)';
    public const ASSETS_DASHBOARD_RESOURCE = 'assets:dashboard';

    private const LOCK_NAME = 'qidus_identity_upgrade';

    public static function upgradeIfNeeded(PDO $pdo, string $currentVersion): string
    {
        if (!in_array($currentVersion, ['1.0.0', '1.1.0'], true)) {
            return $currentVersion;
        }

        $locked = false;
        try {
            $lock = $pdo->query("SELECT GET_LOCK('" . self::LOCK_NAME . "', 5)")->fetchColumn();
            if ((int)$lock !== 1) {
                return $currentVersion;
            }
            $locked = true;

            $observed = $pdo->query('SELECT schema_version FROM installation_state WHERE id = 1 LIMIT 1')->fetchColumn();
            if (!is_string($observed) || !in_array($observed, ['1.0.0', '1.1.0'], true)) {
                return is_string($observed) ? $observed : $currentVersion;
            }

            // Ensure base Asset department tables exist before opening the transaction
            // because MariaDB executes an implicit commit on CREATE TABLE.
            self::ensureAssetSchema($pdo);

            $pdo->beginTransaction();
            $version = $pdo->query('SELECT schema_version FROM installation_state WHERE id = 1 FOR UPDATE')->fetchColumn();
            if (!is_string($version) || !in_array($version, ['1.0.0', '1.1.0'], true)) {
                $pdo->commit();
                return is_string($version) ? $version : $currentVersion;
            }

            $policiesAdded = 0;
            $rolesAdded = 0;

            if ($version === '1.0.0') {
                $policiesAdded += self::insertPolicyIfRoleExists($pdo, 'super_admin', 'platform:system:overview', 'view');
            }

            if (in_array($version, ['1.0.0', '1.1.0'], true)) {
                $roleInsert = $pdo->prepare(
                    'INSERT IGNORE INTO roles (name, description, is_system) VALUES (:name, :description, 1)'
                );
                $roleInsert->execute([
                    'name' => self::ASSET_MANAGER_ROLE,
                    'description' => self::ASSET_MANAGER_DESCRIPTION,
                ]);
                $rolesAdded += $roleInsert->rowCount();

                $policiesAdded += self::insertPolicyIfRoleExists(
                    $pdo,
                    self::ASSET_MANAGER_ROLE,
                    self::ASSETS_DASHBOARD_RESOURCE,
                    'view',
                );

                self::seedDefaultAssetSequences($pdo);
            }

            $update = $pdo->prepare('UPDATE installation_state SET schema_version = :version WHERE id = 1');
            $update->execute(['version' => self::CURRENT_SCHEMA_VERSION]);

            $requestId = sprintf(
                '%08x-%04x-4%03x-%04x-%012x',
                random_int(0, 0xffffffff),
                random_int(0, 0xffff),
                random_int(0, 0xfff),
                random_int(0, 0x3fff) | 0x8000,
                random_int(0, 0xffffffffffff),
            );
            (new SecurityAuditWriter($pdo))->record(
                null,
                'identity.schema.upgraded',
                'installation',
                '1',
                'success',
                $requestId,
                null,
                [
                    'from' => $version,
                    'to' => self::CURRENT_SCHEMA_VERSION,
                    'roles_added' => $rolesAdded,
                    'policies_added' => $policiesAdded,
                ],
            );

            $pdo->commit();
            return self::CURRENT_SCHEMA_VERSION;
        } catch (Throwable $error) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('QIDUS policy upgrade failed ' . json_encode([
                'from' => $currentVersion,
                'to' => self::CURRENT_SCHEMA_VERSION,
                'exception' => get_class($error),
                'file' => basename($error->getFile()),
                'line' => $error->getLine(),
            ], JSON_INVALID_UTF8_SUBSTITUTE | JSON_UNESCAPED_SLASHES));
            return $currentVersion;
        } finally {
            if ($locked) {
                try {
                    $pdo->query("SELECT RELEASE_LOCK('" . self::LOCK_NAME . "')");
                } catch (Throwable) {
                }
            }
        }
    }

    public static function ensureAssetSchema(PDO $pdo): void
    {
        $path = dirname(__DIR__, 3) . '/database/schema/assets.sql';
        if (!is_readable($path)) {
            throw new RuntimeException('Asset schema source is unavailable.');
        }
        $sql = file_get_contents($path);
        if (!is_string($sql)) {
            throw new RuntimeException('Asset schema source could not be read.');
        }
        $sql = preg_replace('/^\s*--.*$/m', '', $sql) ?? $sql;
        foreach (preg_split('/;\s*(?:\r?\n|$)/', $sql, -1, PREG_SPLIT_NO_EMPTY) as $statement) {
            $statement = trim($statement);
            if ($statement !== '') {
                $pdo->exec($statement);
            }
        }
    }

    public static function seedDefaultAssetSequences(PDO $pdo): void
    {
        $pdo->exec(
            "INSERT IGNORE INTO asset_sequences (series_key, prefix, digits, next_number)
             VALUES ('AST', 'AST', 6, 1), ('CST', 'CST', 6, 1), ('DSP', 'DSP', 6, 1), ('MNT', 'MNT', 6, 1)"
        );
    }

    private static function insertPolicyIfRoleExists(PDO $pdo, string $role, string $resource, string $action): int
    {
        $padded = [$role, $resource, $action, '', '', ''];
        $hashBin = hash('sha256', json_encode(['p', $padded], JSON_THROW_ON_ERROR), true);
        $insert = $pdo->prepare(
            "INSERT IGNORE INTO casbin_rule (ptype, v0, v1, v2, v3, v4, v5, rule_hash)
             SELECT 'p', :v0, :v1, :v2, '', '', '', :hash
               FROM DUAL
              WHERE EXISTS (SELECT 1 FROM roles WHERE name = :role_check)"
        );
        $insert->execute([
            'v0' => $role,
            'v1' => $resource,
            'v2' => $action,
            'hash' => $hashBin,
            'role_check' => $role,
        ]);
        return $insert->rowCount();
    }
}
