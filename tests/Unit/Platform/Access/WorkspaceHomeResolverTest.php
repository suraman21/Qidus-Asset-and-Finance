<?php

declare(strict_types=1);

namespace App\Tests\Unit\Platform\Access;

use App\Platform\Access\WorkspaceHomeResolver;
use PHPUnit\Framework\TestCase;

final class WorkspaceHomeResolverTest extends TestCase
{
    public function testResolvesDepartmentSpecificHomesAndFallbacks(): void
    {
        $sa = static fn(string $res, string $act): bool => $res === 'platform:system:overview' || $res === 'platform:identity:accounts';
        $accountsOnly = static fn(string $res, string $act): bool => $res === 'platform:identity:accounts';
        $assetManager = static fn(string $res, string $act): bool => $res === 'assets:dashboard' && $act === 'view';
        $unassigned = static fn(string $res, string $act): bool => false;

        self::assertSame('/admin/overview', WorkspaceHomeResolver::resolvePath($sa));
        self::assertSame('/admin/users', WorkspaceHomeResolver::resolvePath($accountsOnly));
        self::assertSame('/asset/dashboard', WorkspaceHomeResolver::resolvePath($assetManager));
        self::assertSame('/admin/overview', WorkspaceHomeResolver::resolvePath($unassigned));

        $rolesOnly = static fn(string $res, string $act): bool => $res === 'platform:identity:roles' && $act === 'view';
        $registerOnly = static fn(string $res, string $act): bool => $res === 'assets:register' && $act === 'view';
        $locationsOnly = static fn(string $res, string $act): bool => $res === 'assets:locations' && $act === 'view';
        $procOfficer = static fn(string $res, string $act): bool => ($res === 'inventory:items' && $act === 'view')
            || ($res === 'procurement:requests' && $act === 'view')
            || ($res === 'procurement:orders' && in_array($act, ['view', 'create'], true));
        $invMgr = static fn(string $res, string $act): bool => ($res === 'inventory:items' && $act === 'view')
            || ($res === 'procurement:orders' && $act === 'view');
        $receiptsOnly = static fn(string $res, string $act): bool => $res === 'procurement:receipts' && $act === 'view';
        $auditOnly = static fn(string $res, string $act): bool => $res === 'assets:audit' && $act === 'view';
        $settingsOnly = static fn(string $res, string $act): bool => $res === 'assets:settings' && $act === 'view';
        self::assertSame('/admin/roles', WorkspaceHomeResolver::resolvePath($rolesOnly));
        self::assertSame('/asset/register', WorkspaceHomeResolver::resolvePath($registerOnly));
        self::assertSame('/asset/locations', WorkspaceHomeResolver::resolvePath($locationsOnly));
        self::assertSame('/asset/procurement', WorkspaceHomeResolver::resolvePath($procOfficer));
        self::assertSame('/asset/inventory', WorkspaceHomeResolver::resolvePath($invMgr));
        self::assertSame('/asset/procurement/receipts', WorkspaceHomeResolver::resolvePath($receiptsOnly));
        self::assertSame('/asset/audit', WorkspaceHomeResolver::resolvePath($auditOnly));
        self::assertSame('/asset/settings', WorkspaceHomeResolver::resolvePath($settingsOnly));

        self::assertSame(['url' => '/admin/users', 'label' => 'Go to user accounts'], WorkspaceHomeResolver::resolveFallbackAction($sa));
        self::assertSame(['url' => '/asset/dashboard', 'label' => 'Go to asset dashboard'], WorkspaceHomeResolver::resolveFallbackAction($assetManager));
        self::assertSame(['url' => '/asset/register', 'label' => 'Go to asset register'], WorkspaceHomeResolver::resolveFallbackAction($registerOnly));
        self::assertSame(['url' => null, 'label' => null], WorkspaceHomeResolver::resolveFallbackAction($unassigned));
    }

    public function testHandlesNullAuthorizerSafely(): void
    {
        self::assertSame('/admin/overview', WorkspaceHomeResolver::homePath(null, 1));
        self::assertSame(['url' => null, 'label' => null], WorkspaceHomeResolver::fallbackAction(null, 1));
    }
}
