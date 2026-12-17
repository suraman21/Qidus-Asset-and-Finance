<?php

declare(strict_types=1);

namespace App\Tests\Unit\Platform\Identity;

use App\Platform\Identity\Presentation\Web\UserManagementController;
use PHPUnit\Framework\TestCase;

final class UserManagementViewTest extends TestCase
{
    public function testRendersSafeStrictCspDirectoryWithClampedPaginationAndGuards(): void
    {
        $html = UserManagementController::renderHtml(
            ['id' => 1, 'display_name' => 'Root <script>alert(1)</script>'],
            [
                [
                    'id' => 1,
                    'username' => 'root_admin',
                    'display_name' => 'Root <script>alert(1)</script>',
                    'email' => 'root@example.invalid',
                    'status' => 'active',
                    'last_login_at' => '2026-12-17 10:00 UTC',
                    'created_at' => '2026-12-01',
                    'roles' => ['super_admin'],
                ],
                [
                    'id' => 2,
                    'username' => 'locked_user',
                    'display_name' => 'Locked User',
                    'email' => null,
                    'status' => 'locked',
                    'last_login_at' => null,
                    'created_at' => '2026-12-10',
                    'roles' => ['staff'],
                ],
            ],
            ['super_admin', 'staff'],
            [
                ['name' => 'super_admin', 'description' => 'System role', 'is_system' => true, 'user_count' => 1],
                ['name' => 'staff', 'description' => '', 'is_system' => false, 'user_count' => 1],
            ],
            ['total' => 2, 'active' => 1, 'disabled' => 0, 'locked' => 1, 'super_admins_active' => 1, 'roles' => 2],
            ['overview' => true, 'create' => true, 'update' => true, 'deactivate' => true, 'reset' => true],
            ['q' => '', 'status' => '', 'role' => '', 'page' => 1, 'page_size' => 25, 'total_pages' => 1, 'filtered_total' => 2, 'open_panel' => 'roles', 'open_user_id' => 2],
            str_repeat('a', 64),
            ['message' => 'Account created.', 'error' => false],
            'production',
            true,
            dirname(__DIR__, 4) . '/public',
        );

        self::assertStringContainsString('User accounts', $html);
        self::assertStringContainsString('Disabled accounts', $html);
        self::assertStringContainsString('Locked accounts', $html);
        self::assertStringContainsString('Root &lt;script&gt;alert(1)&lt;/script&gt;', $html);
        self::assertStringNotContainsString('<script', $html);
        self::assertDoesNotMatchRegularExpression('/\sstyle\s*=|\son[a-z]+\s*=/i', $html);
        self::assertStringContainsString('href="/admin/overview"', $html);
        self::assertStringContainsString('id="account-2" open', $html);
        self::assertStringContainsString('You cannot deactivate your own active account', $html);
        self::assertStringContainsString('Unlock &amp; activate', $html);
        self::assertStringContainsString('Account created.', $html);
        self::assertStringNotContainsString('id="create-drawer"', $html);
        self::assertStringNotContainsString('id="roles-drawer"', $html);
        self::assertStringNotContainsString('id="roles-section"', $html);
        self::assertStringNotContainsString('Add role', $html);
        self::assertStringNotContainsString('Configured roles', $html);
        self::assertStringNotContainsString('Platform roles', $html);
        self::assertStringNotContainsString('value="create_role"', $html);
        self::assertStringContainsString('id="filter-role"', $html);
        self::assertStringContainsString('Page 1 of 1', $html);
        self::assertStringNotContainsString('page=2', $html);
        self::assertStringContainsString('/assets/css/admin-overview.css?v=', $html);
        self::assertStringContainsString('/assets/css/admin-users.css?v=', $html);
    }

    public function testHidesMutationControlsWhenPermissionsAreAbsentAndPreservesFiltersInPagination(): void
    {
        $html = UserManagementController::renderHtml(
            ['id' => 5, 'display_name' => 'Viewer'],
            [],
            ['staff'],
            [['name' => 'staff', 'description' => 'Default-deny', 'is_system' => false, 'user_count' => 30]],
            ['total' => 30, 'active' => 30, 'disabled' => 0, 'locked' => 0, 'super_admins_active' => 1, 'roles' => 1],
            ['overview' => false, 'create' => false, 'update' => false, 'deactivate' => false, 'reset' => false],
            ['q' => 'ali', 'status' => 'active', 'role' => 'staff', 'page' => 1, 'page_size' => 25, 'total_pages' => 2, 'filtered_total' => 30, 'open_panel' => 'create', 'open_user_id' => 0],
            str_repeat('b', 64),
            null,
            'staging',
            false,
            dirname(__DIR__, 4) . '/public',
        );

        self::assertStringNotContainsString('href="/admin/overview"', $html);
        self::assertStringContainsString('Restricted', $html);
        self::assertStringNotContainsString('id="create-drawer"', $html);
        self::assertStringNotContainsString('id="roles-drawer"', $html);
        self::assertStringNotContainsString('Create account', $html);
        self::assertStringNotContainsString('Add role', $html);
        self::assertStringContainsString('No matching accounts', $html);
        self::assertStringContainsString('href="/admin/users?q=ali&amp;status=active&amp;role=staff&amp;page=2"', $html);
    }
}
