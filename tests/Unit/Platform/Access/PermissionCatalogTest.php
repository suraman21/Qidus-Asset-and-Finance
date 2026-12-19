<?php

declare(strict_types=1);

namespace App\Tests\Unit\Platform\Access;

use App\Platform\Access\PermissionCatalog;
use App\Platform\Access\PlatformPolicyUpgrader;
use PHPUnit\Framework\TestCase;

final class PermissionCatalogTest extends TestCase
{
    public function testDefinesAllFourteenPrdRolesWithValidPolicies(): void
    {
        self::assertCount(14, PermissionCatalog::BUILT_IN_ROLES);
        self::assertCount(12, PermissionCatalog::v150AddedRoleNames());

        foreach (PermissionCatalog::BUILT_IN_ROLES as $role => $meta) {
            self::assertContains($meta['scope'], ['technical', 'organization', 'business']);
            self::assertContains($meta['status'], ['active', 'planned']);
            self::assertNotSame('', trim($meta['description']));
            self::assertTrue(PermissionCatalog::isReservedRole($role));

            $policies = PermissionCatalog::defaultPoliciesForRole($role);
            foreach ($policies as [$resource, $action]) {
                self::assertTrue(
                    PermissionCatalog::isKnownPermission($resource, $action),
                    "Unknown default policy {$resource}:{$action} on role {$role}",
                );
                if ($role === 'super_admin') {
                    self::assertTrue(
                        PermissionCatalog::isTechnicalResource($resource),
                        "super_admin must never receive business permission {$resource}:{$action}",
                    );
                } else {
                    self::assertTrue(
                        PermissionCatalog::isBusinessResource($resource),
                        "Non-technical role {$role} must not default to technical permission {$resource}:{$action}",
                    );
                }
            }
        }
    }

    public function testPlannedFinanceAndOrgAdminStartDefaultDeny(): void
    {
        foreach (['org_admin', 'finance_manager', 'finance_officer', 'cashier', 'finance_approver'] as $role) {
            self::assertSame([], PermissionCatalog::defaultPoliciesForRole($role), "{$role} must start default-deny");
        }
    }

    public function testReadOnlyRolesHoldZeroWriteActions(): void
    {
        $writeActions = ['create', 'edit', 'update', 'deactivate', 'reset', 'assign', 'transition', 'dispose_request', 'acknowledge', 'approve', 'reject', 'cancel', 'receive', 'issue', 'return', 'count', 'submit', 'close', 'post', 'upload', 'delete'];
        foreach (['auditor', 'management_viewer'] as $role) {
            foreach (PermissionCatalog::defaultPoliciesForRole($role) as [$resource, $action]) {
                self::assertNotContains($action, $writeActions, "{$role} must not hold write action {$resource}:{$action}");
            }
        }
    }

    public function testInventoryAndProcurementRolesAreActiveWithLeastPrivilege(): void
    {
        self::assertSame('active', PermissionCatalog::roleStatus('inventory_manager'));
        self::assertSame('active', PermissionCatalog::roleStatus('procurement_officer'));
        self::assertCount(22, PermissionCatalog::RESOURCES);
        self::assertContains(['inventory:adjustments', 'approve'], PermissionCatalog::defaultPoliciesForRole('inventory_manager'));
        self::assertContains(['inventory:stocktakes', 'approve'], PermissionCatalog::defaultPoliciesForRole('inventory_manager'));
        self::assertNotContains(['inventory:adjustments', 'approve'], PermissionCatalog::defaultPoliciesForRole('storekeeper'));
        self::assertNotContains(['inventory:stocktakes', 'approve'], PermissionCatalog::defaultPoliciesForRole('storekeeper'));
        self::assertNotContains(['inventory:items', 'deactivate'], PermissionCatalog::defaultPoliciesForRole('storekeeper'));
        self::assertContains(['inventory:items', 'view'], PermissionCatalog::defaultPoliciesForRole('department_staff'));
        self::assertNotContains(['inventory:movements', 'issue'], PermissionCatalog::defaultPoliciesForRole('department_staff'));

        $procOfficer = PermissionCatalog::defaultPoliciesForRole('procurement_officer');
        self::assertCount(25, $procOfficer);
        self::assertContains(['procurement:orders', 'create'], $procOfficer);
        self::assertContains(['procurement:receipts', 'post'], $procOfficer);
        self::assertContains(['documents:files', 'delete'], $procOfficer);
        self::assertNotContains(['procurement:requests', 'approve'], $procOfficer);
        self::assertNotContains(['procurement:requests', 'reject'], $procOfficer);
        self::assertNotContains(['procurement:requests', 'return'], $procOfficer);
        self::assertContains(['procurement:requests', 'approve'], PermissionCatalog::defaultPoliciesForRole('department_head'));
        self::assertContains(['procurement:requests', 'edit'], PermissionCatalog::defaultPoliciesForRole('storekeeper'));
        self::assertNotContains(['procurement:orders', 'create'], PermissionCatalog::defaultPoliciesForRole('storekeeper'));
        self::assertCount(77, PermissionCatalog::defaultPoliciesForRole('asset_manager'));

        $v190 = PermissionCatalog::v190DocumentPoliciesByRole();
        self::assertSame(17, array_sum(array_map('count', $v190)));
        self::assertArrayNotHasKey('super_admin', $v190);
        self::assertArrayNotHasKey('org_admin', $v190);
        self::assertArrayNotHasKey('finance_manager', $v190);
        self::assertSame([['documents:files', 'view']], $v190['auditor']);
        self::assertSame([['documents:files', 'view']], $v190['management_viewer']);
        self::assertCount(2, $v190['storekeeper']);
        self::assertCount(2, $v190['department_head']);
        self::assertCount(2, $v190['department_staff']);
        self::assertCount(3, $v190['asset_manager']);
        self::assertCount(3, $v190['inventory_manager']);
        self::assertCount(3, $v190['procurement_officer']);
        self::assertCount(22, PermissionCatalog::v170ProcurementPoliciesByRole()['procurement_officer']);

        $v1100 = PermissionCatalog::v1100SettingsPoliciesByRole();
        self::assertSame(6, array_sum(array_map('count', $v1100)));
        self::assertCount(2, $v1100['asset_manager']);
        self::assertSame([['assets:settings', 'view']], $v1100['inventory_manager']);
        self::assertSame([['assets:settings', 'view']], $v1100['department_head']);
        self::assertSame([['assets:settings', 'view']], $v1100['auditor']);
        self::assertSame([['assets:settings', 'view']], $v1100['management_viewer']);
        self::assertArrayNotHasKey('super_admin', $v1100);
        self::assertArrayNotHasKey('org_admin', $v1100);
        self::assertArrayNotHasKey('finance_manager', $v1100);
        self::assertArrayNotHasKey('storekeeper', $v1100);
        self::assertArrayNotHasKey('procurement_officer', $v1100);

        $v1110 = PermissionCatalog::v1110NumberingPoliciesByRole();
        self::assertSame(1, array_sum(array_map('count', $v1110)));
        self::assertSame([['assets:numbering', 'edit']], $v1110['asset_manager']);
        self::assertArrayNotHasKey('auditor', $v1110);
        self::assertArrayNotHasKey('procurement_officer', $v1110);
        self::assertArrayNotHasKey('super_admin', $v1110);
        self::assertArrayNotHasKey('org_admin', $v1110);
        self::assertArrayNotHasKey('finance_manager', $v1110);
    }

    public function testAssetManagerPoliciesMatchUpgraderConstant(): void
    {
        $catalog = PermissionCatalog::defaultPoliciesForRole('asset_manager');
        $upgrader = PlatformPolicyUpgrader::ASSET_MANAGER_POLICIES;
        sort($catalog);
        sort($upgrader);
        self::assertSame($catalog, $upgrader);
    }

    public function testNeedsUpgradeCoversAllPriorVersionsIncluding160(): void
    {
        foreach (['1.0.0', '1.1.0', '1.2.0', '1.3.0', '1.4.0', '1.5.0', '1.6.0', '1.7.0', '1.8.0', '1.9.0', '1.10.0', '1.11.0', '1.12.0'] as $old) {
            self::assertTrue(PlatformPolicyUpgrader::needsUpgrade($old), "{$old} must need upgrade");
        }
        self::assertFalse(PlatformPolicyUpgrader::needsUpgrade(PlatformPolicyUpgrader::CURRENT_SCHEMA_VERSION));
        self::assertFalse(PlatformPolicyUpgrader::needsUpgrade(null));
        self::assertFalse(PlatformPolicyUpgrader::needsUpgrade('9.9.9'));
    }
}
