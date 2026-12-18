<?php

declare(strict_types=1);

use App\Platform\Access\PlatformPolicyUpgrader;
use Phinx\Migration\AbstractMigration;

/**
 * Schema v1.10.0 — Department Settings & AST-03 Policy Store (PRD §5.6, §7.2, §14, AST-03).
 *
 * Adds the shared `platform_settings` table (reusable by Assets, Inventory, Procurement,
 * and future Finance) and seeds least-privilege `assets:settings` (`view`, `edit`) Casbin
 * policies across active operational roles.
 * Never grants business permissions to super_admin, org_admin, or planned Finance roles.
 */
final class CreateDepartmentSettings extends AbstractMigration
{
    public function up(): void
    {
        require_once dirname(__DIR__, 2) . '/app/Platform/Access/PermissionCatalog.php';
        require_once dirname(__DIR__, 2) . '/app/Platform/Access/PlatformPolicyUpgrader.php';

        /** @var PDO $pdo */
        $pdo = $this->getAdapter()->getConnection();

        PlatformPolicyUpgrader::ensureSettingsSchema($pdo);
        PlatformPolicyUpgrader::applyV1100SettingsExpansion($pdo);

        if ($this->hasTable('installation_state')) {
            $pdo->exec("UPDATE installation_state SET schema_version = '1.10.0' WHERE id = 1");
        }
    }

    public function down(): void
    {
        /** @var PDO $pdo */
        $pdo = $this->getAdapter()->getConnection();

        if ($this->hasTable('casbin_rule')) {
            $pdo->exec("DELETE FROM casbin_rule WHERE ptype = 'p' AND v1 = 'assets:settings'");
        }
        if ($this->hasTable('platform_settings')) {
            $this->table('platform_settings')->drop()->save();
        }
        if ($this->hasTable('installation_state')) {
            $pdo->exec("UPDATE installation_state SET schema_version = '1.9.0' WHERE id = 1");
        }
    }
}
