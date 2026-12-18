<?php

declare(strict_types=1);

use App\Platform\Access\PlatformPolicyUpgrader;
use Phinx\Migration\AbstractMigration;

/**
 * Schema v1.8.0 — Locations hierarchy (PRD §5.5).
 *
 * Adds optional self-referencing parent_id to asset_locations with
 * ON DELETE RESTRICT (locations are deactivated, never deleted while in use),
 * plus a stored parent_scope_id generated column so sibling names stay unique
 * per parent while different buildings/floors may share names such as "Room 101".
 * No RBAC policies are added because assets:locations:{view,create,edit,deactivate}
 * already exists across all active Asset/Inventory/Procurement roles.
 */
final class AddLocationHierarchy extends AbstractMigration
{
    public function up(): void
    {
        require_once dirname(__DIR__, 2) . '/app/Platform/Access/PlatformPolicyUpgrader.php';

        /** @var PDO $pdo */
        $pdo = $this->getAdapter()->getConnection();

        if ($this->hasTable('asset_locations')) {
            PlatformPolicyUpgrader::ensureAssetV180Columns($pdo);
        }

        if ($this->hasTable('installation_state')) {
            $pdo->exec("UPDATE installation_state SET schema_version = '1.8.0' WHERE id = 1");
        }
    }

    public function down(): void
    {
        /** @var PDO $pdo */
        $pdo = $this->getAdapter()->getConnection();

        if ($this->hasTable('asset_locations')) {
            if (self::constraintExists($pdo, 'asset_locations', 'fk_asset_locations_parent')) {
                $pdo->exec('ALTER TABLE asset_locations DROP FOREIGN KEY fk_asset_locations_parent');
            }
            if (self::indexExists($pdo, 'asset_locations', 'uq_asset_locations_parent_name')) {
                $pdo->exec('ALTER TABLE asset_locations DROP INDEX uq_asset_locations_parent_name');
            }
            if (self::indexExists($pdo, 'asset_locations', 'ix_asset_locations_parent')) {
                $pdo->exec('ALTER TABLE asset_locations DROP INDEX ix_asset_locations_parent');
            }
            if (self::columnExists($pdo, 'asset_locations', 'parent_scope_id')) {
                $pdo->exec('ALTER TABLE asset_locations DROP COLUMN parent_scope_id');
            }
            if (self::columnExists($pdo, 'asset_locations', 'parent_id')) {
                $pdo->exec('ALTER TABLE asset_locations DROP COLUMN parent_id');
            }
            if (!self::indexExists($pdo, 'asset_locations', 'uq_asset_locations_name')) {
                $counts = $pdo->query('SELECT COUNT(*) AS total, COUNT(DISTINCT name) AS uniq FROM asset_locations')->fetch(PDO::FETCH_ASSOC);
                if (is_array($counts) && (int) ($counts['total'] ?? 0) === (int) ($counts['uniq'] ?? 0)) {
                    $pdo->exec('ALTER TABLE asset_locations ADD UNIQUE KEY uq_asset_locations_name (name)');
                }
            }
        }

        if ($this->hasTable('installation_state')) {
            $pdo->exec("UPDATE installation_state SET schema_version = '1.7.0' WHERE id = 1");
        }
    }

    private static function columnExists(PDO $pdo, string $table, string $column): bool
    {
        $stmt = $pdo->prepare(
            'SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
              WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :tbl AND COLUMN_NAME = :col'
        );
        $stmt->execute([':tbl' => $table, ':col' => $column]);
        return (int) $stmt->fetchColumn() > 0;
    }

    private static function indexExists(PDO $pdo, string $table, string $index): bool
    {
        $stmt = $pdo->prepare(
            'SELECT COUNT(*) FROM INFORMATION_SCHEMA.STATISTICS
              WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :tbl AND INDEX_NAME = :idx'
        );
        $stmt->execute([':tbl' => $table, ':idx' => $index]);
        return (int) $stmt->fetchColumn() > 0;
    }

    private static function constraintExists(PDO $pdo, string $table, string $constraint): bool
    {
        $stmt = $pdo->prepare(
            'SELECT COUNT(*) FROM INFORMATION_SCHEMA.TABLE_CONSTRAINTS
              WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :tbl AND CONSTRAINT_NAME = :cst'
        );
        $stmt->execute([':tbl' => $table, ':cst' => $constraint]);
        return (int) $stmt->fetchColumn() > 0;
    }
}
