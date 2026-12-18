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

    public function testPlannedFinanceProcurementAndOrgAdminStartDefaultDeny(): void
    {
        foreach (['org_admin', 'finance_manager', 'finance_officer', 'cashier', 'finance_approver', 'procurement_officer'] as $role) {
            self::assertSame([], PermissionCatalog::defaultPoliciesForRole($role), "{$role} must start default-deny");
        }
    }

    public function testReadOnlyRolesHoldZeroWriteActions(): void
    {
        $writeActions = ['create', 'edit', 'update', 'deactivate', 'reset', 'assign', 'transition', 'dispose_request', 'acknowledge', 'approve', 'reject', 'cancel', 'receive', 'issue', 'return', 'count', 'submit'];
        foreach (['auditor', 'management_viewer'] as $role) {
            foreach (PermissionCatalog::defaultPoliciesForRole($role) as [$resource, $action]) {
                self::assertNotContains($action, $writeActions, "{$role} must not hold write action {$resource}:{$action}");
            }
        }
    }

    public function testInventoryManagerIsActiveAndStorekeeperCannotApprove(): void
    {
        self::assertSame('active', PermissionCatalog::roleStatus('inventory_manager'));
        self::assertCount(16, PermissionCatalog::RESOURCES);
        self::assertContains(['inventory:adjustments', 'approve'], PermissionCatalog::defaultPoliciesForRole('inventory_manager'));
        self::assertContains(['inventory:stocktakes', 'approve'], PermissionCatalog::defaultPoliciesForRole('inventory_manager'));
        self::assertNotContains(['inventory:adjustments', 'approve'], PermissionCatalog::defaultPoliciesForRole('storekeeper'));
        self::assertNotContains(['inventory:stocktakes', 'approve'], PermissionCatalog::defaultPoliciesForRole('storekeeper'));
        self::assertNotContains(['inventory:items', 'deactivate'], PermissionCatalog::defaultPoliciesForRole('storekeeper'));
        self::assertContains(['inventory:items', 'view'], PermissionCatalog::defaultPoliciesForRole('department_staff'));
        self::assertNotContains(['inventory:movements', 'issue'], PermissionCatalog::defaultPoliciesForRole('department_staff'));
    }

    public function testAssetManagerPoliciesMatchUpgraderConstant(): void
    {
        $catalog = PermissionCatalog::defaultPoliciesForRole('asset_manager');
        $upgrader = PlatformPolicyUpgrader::ASSET_MANAGER_POLICIES;
        sort($catalog);
        sort($upgrader);
        self::assertSame($catalog, $upgrader);
    }

    public function testNeedsUpgradeCoversAllPriorVersionsIncluding130(): void
    {
        foreach (['1.0.0', '1.1.0', '1.2.0', '1.3.0', '1.4.0', '1.5.0'] as $old) {
            self::assertTrue(PlatformPolicyUpgrader::needsUpgrade($old), "{$old} must need upgrade");
        }
        self::assertFalse(PlatformPolicyUpgrader::needsUpgrade(PlatformPolicyUpgrader::CURRENT_SCHEMA_VERSION));
        self::assertFalse(PlatformPolicyUpgrader::needsUpgrade(null));
        self::assertFalse(PlatformPolicyUpgrader::needsUpgrade('9.9.9'));
    }
}
