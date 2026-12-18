<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

/**
 * Repairs installations that deployed the Asset lifecycle routes without the
 * two Asset Manager read policies required to open their workspace tabs.
 *
 * This is deliberately role-scoped and additive: it checks that the target
 * role exists, does not grant any policy to super_admin, does not add role
 * mappings, and does not broaden mutations.
 */
final class GrantAssetManagerLifecycleViews extends AbstractMigration
{
    private const array POLICIES = [
        ['asset_manager', 'assets:custody', 'view'],
        ['asset_manager', 'assets:maintenance', 'view'],
    ];

    public function up(): void
    {
        if (!$this->hasTable('casbin_rule') || !$this->hasTable('roles')) {
            return;
        }

        /** @var PDO $pdo */
        $pdo = $this->getAdapter()->getConnection();
        $stmt = $pdo->prepare(
            "INSERT IGNORE INTO casbin_rule (ptype, v0, v1, v2, v3, v4, v5, rule_hash)
             SELECT 'p', :v0, :v1, :v2, '', '', '', :rule_hash
               FROM DUAL
              WHERE EXISTS (SELECT 1 FROM roles WHERE name = :role_check)"
        );

        foreach (self::POLICIES as [$role, $resource, $action]) {
            $values = [$role, $resource, $action, '', '', ''];
            $hash = hash('sha256', json_encode(['p', $values], JSON_THROW_ON_ERROR), true);
            $stmt->execute([
                'v0' => $role,
                'v1' => $resource,
                'v2' => $action,
                'rule_hash' => $hash,
                'role_check' => $role,
            ]);
        }
    }

    public function down(): void
    {
        // Intentional no-op: this additive repair cannot distinguish rows it
        // inserted from policies already seeded by 20261217000005. Rolling back
        // past 20261217000005 removes the lifecycle policies cleanly there.
    }
}
