<?php

declare(strict_types=1);

use App\Platform\Access\PlatformPolicyUpgrader;
use Phinx\Migration\AbstractMigration;

/**
 * Schema v1.11.0 — Editable Numbering Configuration permission (S-04, PRD §5.6, §12.3).
 *
 * Grants `assets:numbering:edit` solely to `asset_manager` (least privilege; matches
 * `assets:settings:edit`). Existing read-only viewers (`auditor`, `procurement_officer`)
 * keep `assets:numbering:view` only. Never grants business permissions to `super_admin`,
 * `org_admin`, or planned Finance roles.
 */
final class GrantNumberingEditPermission extends AbstractMigration
{
    public function up(): void
    {
        require_once dirname(__DIR__, 2) . '/app/Platform/Access/PermissionCatalog.php';
        require_once dirname(__DIR__, 2) . '/app/Platform/Access/PlatformPolicyUpgrader.php';

        /** @var PDO $pdo */
        $pdo = $this->getAdapter()->getConnection();

        PlatformPolicyUpgrader::applyV1110NumberingExpansion($pdo);

        if ($this->hasTable('installation_state')) {
            $pdo->exec("UPDATE installation_state SET schema_version = '1.11.0' WHERE id = 1");
        }
    }

    public function down(): void
    {
        /** @var PDO $pdo */
        $pdo = $this->getAdapter()->getConnection();

        if ($this->hasTable('casbin_rule')) {
            $pdo->exec("DELETE FROM casbin_rule WHERE ptype = 'p' AND v1 = 'assets:numbering' AND v2 = 'edit'");
        }
        if ($this->hasTable('installation_state')) {
            $pdo->exec("UPDATE installation_state SET schema_version = '1.10.0' WHERE id = 1");
        }
    }
}
