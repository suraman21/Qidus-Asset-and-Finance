<?php

declare(strict_types=1);

use App\Platform\Access\PlatformPolicyUpgrader;
use Phinx\Migration\AbstractMigration;

/** Schema v1.13.0 — dependency-free job queue and private in-app notification inbox. */
final class CreateJobsNotifications extends AbstractMigration
{
    public function up(): void
    {
        require_once dirname(__DIR__, 2) . '/app/Platform/Access/PermissionCatalog.php';
        require_once dirname(__DIR__, 2) . '/app/Platform/Access/PlatformPolicyUpgrader.php';

        /** @var PDO $pdo */
        $pdo = $this->getAdapter()->getConnection();
        PlatformPolicyUpgrader::ensureJobsNotificationsSchema($pdo);
        if ($this->hasTable('installation_state')) {
            $pdo->exec("UPDATE installation_state SET schema_version = '1.13.0' WHERE id = 1");
        }
    }

    public function down(): void
    {
        if ($this->hasTable('user_notifications')) {
            $this->table('user_notifications')->drop()->save();
        }
        if ($this->hasTable('platform_jobs')) {
            $this->table('platform_jobs')->drop()->save();
        }
        if ($this->hasTable('installation_state')) {
            $this->getAdapter()->getConnection()->exec("UPDATE installation_state SET schema_version = '1.12.0' WHERE id = 1");
        }
    }
}
