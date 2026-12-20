<?php

declare(strict_types=1);

use App\Platform\Access\PlatformPolicyUpgrader;
use Phinx\Migration\AbstractMigration;

/** Additive, backward-compatible Asset stock-profile store (Phase 2). */
final class CreateAssetStockProfiles extends AbstractMigration
{
    public function up(): void
    {
        require_once dirname(__DIR__, 2) . '/app/Platform/Access/PlatformPolicyUpgrader.php';
        /** @var PDO $pdo */
        $pdo = $this->getAdapter()->getConnection();
        PlatformPolicyUpgrader::ensureAssetStockProfilesSchema($pdo);

        $seed = $pdo->prepare(
            "INSERT IGNORE INTO asset_stock_profiles
                (profile_name, status, media_type, label_width_mm, label_height_mm)
             VALUES (:name, 'draft', NULL, :width, :height)"
        );
        foreach ([
            ['Standard adhesive', '100.00', '50.00'],
            ['Compact adhesive', '50.00', '30.00'],
        ] as [$name, $width, $height]) {
            $seed->execute([':name' => $name, ':width' => $width, ':height' => $height]);
        }

        if ($this->hasTable('installation_state')) {
            $pdo->exec("UPDATE installation_state SET schema_version = '1.14.0' WHERE id = 1");
        }
    }

    /**
     * Deliberately retains the table and any administrator-authored profiles on rollback.
     * Older application code ignores this additive table; dropping it would destroy saved
     * stock configurations and contradict the profile-retention requirement.
     */
    public function down(): void
    {
        if ($this->hasTable('installation_state')) {
            $this->getAdapter()->getConnection()->exec("UPDATE installation_state SET schema_version = '1.13.0' WHERE id = 1");
        }
    }
}
