<?php

declare(strict_types=1);

use App\Platform\Access\PlatformPolicyUpgrader;
use Phinx\Migration\AbstractMigration;

/**
 * Schema v1.12.0 — Shared Amharic-normalized Global Search Index (PRD §7.1, §10.2, AC-16, AC-22).
 *
 * Adds `search_documents` and `search_index_state` tables. Does not alter or add any
 * Casbin RBAC policies: search visibility is derived strictly from each caller's existing
 * entity `*:view` permissions (plus linked parent-entity permission on documents, AC-19).
 */
final class CreateSearchIndex extends AbstractMigration
{
    public function up(): void
    {
        require_once dirname(__DIR__, 2) . '/app/Platform/Access/PermissionCatalog.php';
        require_once dirname(__DIR__, 2) . '/app/Platform/Access/PlatformPolicyUpgrader.php';

        /** @var PDO $pdo */
        $pdo = $this->getAdapter()->getConnection();

        PlatformPolicyUpgrader::ensureSearchSchema($pdo);

        if ($this->hasTable('installation_state')) {
            $pdo->exec("UPDATE installation_state SET schema_version = '1.12.0' WHERE id = 1");
        }
    }

    public function down(): void
    {
        /** @var PDO $pdo */
        $pdo = $this->getAdapter()->getConnection();

        if ($this->hasTable('search_documents')) {
            $this->table('search_documents')->drop()->save();
        }
        if ($this->hasTable('search_index_state')) {
            $this->table('search_index_state')->drop()->save();
        }
        if ($this->hasTable('installation_state')) {
            $pdo->exec("UPDATE installation_state SET schema_version = '1.11.0' WHERE id = 1");
        }
    }
}
