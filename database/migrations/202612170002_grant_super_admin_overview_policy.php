<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

/** Backfills the platform overview policy for installations created before commit 4cdc495. */
final class GrantSuperAdminOverviewPolicy extends AbstractMigration
{
    public function up(): void
    {
        $hashHex = self::ruleHashHex();
        $this->execute(
            "INSERT IGNORE INTO casbin_rule (ptype, v0, v1, v2, v3, v4, v5, rule_hash)
             SELECT 'p', 'super_admin', 'platform:system:overview', 'view', '', '', '', UNHEX('{$hashHex}')
               FROM DUAL
              WHERE EXISTS (SELECT 1 FROM installation_state WHERE id = 1)
                AND EXISTS (SELECT 1 FROM roles WHERE name = 'super_admin')"
        );
    }

    public function down(): void
    {
        $hashHex = self::ruleHashHex();
        $this->execute(
            "DELETE FROM casbin_rule
              WHERE ptype = 'p'
                AND v0 = 'super_admin'
                AND v1 = 'platform:system:overview'
                AND v2 = 'view'
                AND rule_hash = UNHEX('{$hashHex}')"
        );
    }

    private static function ruleHashHex(): string
    {
        $padded = ['super_admin', 'platform:system:overview', 'view', '', '', ''];
        return hash('sha256', json_encode(['p', $padded], JSON_THROW_ON_ERROR));
    }
}
