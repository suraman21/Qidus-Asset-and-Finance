<?php

declare(strict_types=1);

namespace App\Platform\Access;

use App\Platform\Audit\SecurityAuditWriter;
use PDO;
use Throwable;

/**
 * Applies one-time, version-gated, audited platform policy upgrades for
 * installations bootstrapped before a required built-in technical policy existed.
 *
 * Never grants business/module permissions and never re-grants a policy once
 * installation_state.schema_version has been advanced past the source version.
 */
final class PlatformPolicyUpgrader
{
    public const CURRENT_SCHEMA_VERSION = '1.1.0';
    private const LOCK_NAME = 'qidus_identity_upgrade';

    public static function upgradeIfNeeded(PDO $pdo, string $currentVersion): string
    {
        if ($currentVersion !== '1.0.0') {
            return $currentVersion;
        }

        $locked = false;
        try {
            $lock = $pdo->query("SELECT GET_LOCK('" . self::LOCK_NAME . "', 5)")->fetchColumn();
            if ((int)$lock !== 1) {
                return $currentVersion;
            }
            $locked = true;

            $pdo->beginTransaction();
            $version = $pdo->query('SELECT schema_version FROM installation_state WHERE id = 1 FOR UPDATE')->fetchColumn();
            if ($version !== '1.0.0') {
                $pdo->commit();
                return is_string($version) ? $version : $currentVersion;
            }

            $padded = ['super_admin', 'platform:system:overview', 'view', '', '', ''];
            $hashHex = hash('sha256', json_encode(['p', $padded], JSON_THROW_ON_ERROR));
            $insert = $pdo->prepare(
                "INSERT IGNORE INTO casbin_rule (ptype, v0, v1, v2, v3, v4, v5, rule_hash)
                 SELECT 'p', 'super_admin', 'platform:system:overview', 'view', '', '', '', UNHEX('{$hashHex}')
                   FROM DUAL
                  WHERE EXISTS (SELECT 1 FROM roles WHERE name = 'super_admin')"
            );
            $insert->execute();
            $policiesAdded = $insert->rowCount();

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
                    'from' => '1.0.0',
                    'to' => self::CURRENT_SCHEMA_VERSION,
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
}
