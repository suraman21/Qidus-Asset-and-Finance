<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

/**
 * Repairs installations that deployed the Asset lifecycle routes without the
 * two Asset Manager read policies required to open their workspace tabs.
 *
 * This is deliberately role-scoped and additive: it does not grant any policy
 * to super_admin, does not add role mappings, and does not broaden mutations.
 */
final class GrantAssetManagerLifecycleViews extends AbstractMigration
{
    private const array POLICIES = [
        ['asset_manager', 'assets:custody', 'view'],
        ['asset_manager', 'assets:maintenance', 'view'],
    ];

    public function up(): void
    {
        foreach (self::POLICIES as [$role, $resource, $action]) {
            $values = array_pad([$role, $resource, $action], 6, '');
            $hash = hash('sha256', json_encode(['p', $values], JSON_THROW_ON_ERROR), true);
            $this->execute(
                'INSERT IGNORE INTO casbin_rule (ptype,v0,v1,v2,v3,v4,v5,rule_hash)
                 VALUES (:ptype,:v0,:v1,:v2,:v3,:v4,:v5,:rule_hash)',
                [
                    'ptype' => 'p',
                    'v0' => $values[0], 'v1' => $values[1], 'v2' => $values[2],
                    'v3' => $values[3], 'v4' => $values[4], 'v5' => $values[5],
                    'rule_hash' => $hash,
                ],
            );
        }
    }

    public function down(): void
    {
        throw new RuntimeException('Authorization policy repair is intentionally irreversible.');
    }
}
