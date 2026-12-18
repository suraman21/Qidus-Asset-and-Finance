<?php

declare(strict_types=1);

use App\Platform\Access\PlatformPolicyUpgrader;
use Phinx\Migration\AbstractMigration;

/**
 * Schema v1.9.0 — Shared Documents & Document Centre (PRD §5.6, §9.2, §12.4, AC-19).
 *
 * Adds the shared polymorphic `documents` table (backing files stored privately outside
 * public/), seeds the permanent `DOC` numbering series, and seeds least-privilege
 * `documents:files` Casbin policies across active operational roles.
 * Never grants business permissions to super_admin, org_admin, or planned Finance roles.
 */
final class CreateDocumentsModule extends AbstractMigration
{
    public function up(): void
    {
        require_once dirname(__DIR__, 2) . '/app/Platform/Access/PermissionCatalog.php';
        require_once dirname(__DIR__, 2) . '/app/Platform/Access/PlatformPolicyUpgrader.php';

        /** @var PDO $pdo */
        $pdo = $this->getAdapter()->getConnection();

        PlatformPolicyUpgrader::ensureDocumentsSchema($pdo);
        if ($this->hasTable('asset_sequences')) {
            PlatformPolicyUpgrader::seedDefaultAssetSequences($pdo);
        }
        PlatformPolicyUpgrader::applyV190DocumentsExpansion($pdo);

        if ($this->hasTable('installation_state')) {
            $pdo->exec("UPDATE installation_state SET schema_version = '1.9.0' WHERE id = 1");
        }
    }

    public function down(): void
    {
        /** @var PDO $pdo */
        $pdo = $this->getAdapter()->getConnection();

        if ($this->hasTable('casbin_rule')) {
            $pdo->exec("DELETE FROM casbin_rule WHERE ptype = 'p' AND v1 LIKE 'documents:%'");
        }
        if ($this->hasTable('asset_sequences')) {
            $pdo->exec("DELETE FROM asset_sequences WHERE series_key = 'DOC'");
        }
        if ($this->hasTable('documents')) {
            $this->table('documents')->drop()->save();
        }
        if ($this->hasTable('installation_state')) {
            $pdo->exec("UPDATE installation_state SET schema_version = '1.8.0' WHERE id = 1");
        }
    }
}
