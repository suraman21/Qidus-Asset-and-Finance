<?php

declare(strict_types=1);

namespace App\Platform\Access;

/**
 * Resolves the default workspace route and actionable 403 fallback link
 * strictly from backend Casbin permissions so separate departments land on
 * their own dashboards without cross-department exposure.
 */
final class WorkspaceHomeResolver
{
    public const OVERVIEW_RESOURCE = 'platform:system:overview';
    public const ACCOUNTS_RESOURCE = 'platform:identity:accounts';
    public const ROLES_RESOURCE = 'platform:identity:roles';
    public const ASSETS_DASHBOARD_RESOURCE = 'assets:dashboard';

    /** @var list<array{resource:string, action?:string, path:string, label:string}> */
    private const HOME_CANDIDATES = [
        ['resource' => self::OVERVIEW_RESOURCE, 'path' => '/admin/overview', 'label' => 'Go to system overview'],
        ['resource' => self::ACCOUNTS_RESOURCE, 'path' => '/admin/users', 'label' => 'Go to user accounts'],
        ['resource' => self::ROLES_RESOURCE, 'path' => '/admin/roles', 'label' => 'Go to roles & permissions'],
        ['resource' => 'assets:dashboard', 'path' => '/asset/dashboard', 'label' => 'Go to asset dashboard'],
        ['resource' => 'assets:register', 'path' => '/asset/register', 'label' => 'Go to asset register'],
        ['resource' => 'procurement:orders', 'action' => 'create', 'path' => '/asset/procurement', 'label' => 'Go to procurement'],
        ['resource' => 'inventory:items', 'path' => '/asset/inventory', 'label' => 'Go to inventory & consumables'],
        ['resource' => 'inventory:movements', 'path' => '/asset/inventory/movements', 'label' => 'Go to stock movements'],
        ['resource' => 'inventory:adjustments', 'path' => '/asset/inventory/adjustments', 'label' => 'Go to stock adjustments'],
        ['resource' => 'inventory:stocktakes', 'path' => '/asset/inventory/stocktakes', 'label' => 'Go to stocktakes'],
        ['resource' => 'procurement:requests', 'path' => '/asset/procurement', 'label' => 'Go to procurement'],
        ['resource' => 'procurement:orders', 'path' => '/asset/procurement/orders', 'label' => 'Go to purchase orders'],
        ['resource' => 'procurement:receipts', 'path' => '/asset/procurement/receipts', 'label' => 'Go to goods receiving'],
        ['resource' => 'procurement:suppliers', 'path' => '/asset/procurement/suppliers', 'label' => 'Go to suppliers'],
        ['resource' => 'assets:custody', 'path' => '/asset/custody', 'label' => 'Go to custody & transfers'],
        ['resource' => 'assets:maintenance', 'path' => '/asset/maintenance', 'label' => 'Go to maintenance & repairs'],
        ['resource' => 'assets:approvals', 'path' => '/asset/approvals', 'label' => 'Go to approvals'],
        ['resource' => 'assets:locations', 'path' => '/asset/locations', 'label' => 'Go to locations'],
        ['resource' => 'assets:categories', 'path' => '/asset/categories', 'label' => 'Go to categories'],
        ['resource' => 'assets:numbering', 'path' => '/asset/numbering', 'label' => 'Go to numbering'],
        ['resource' => 'documents:files', 'path' => '/asset/documents', 'label' => 'Go to document centre'],
        ['resource' => 'assets:audit', 'path' => '/asset/audit', 'label' => 'Go to activity & audit'],
        ['resource' => 'assets:settings', 'path' => '/asset/settings', 'label' => 'Go to department settings'],
    ];

    public static function homePath(?CasbinAuthorizer $authorizer, int $userId): string
    {
        if (!$authorizer instanceof CasbinAuthorizer || $userId < 1) {
            return '/admin/overview';
        }
        return self::resolvePath(static fn(string $resource, string $action): bool => $authorizer->allows($userId, $resource, $action));
    }

    /** @param callable(string, string): bool $allows */
    public static function resolvePath(callable $allows): string
    {
        foreach (self::HOME_CANDIDATES as $candidate) {
            if ($allows($candidate['resource'], $candidate['action'] ?? 'view')) {
                return $candidate['path'];
            }
        }
        return '/admin/overview';
    }

    /** @return array{url:?string,label:?string} */
    public static function fallbackAction(?CasbinAuthorizer $authorizer, int $userId): array
    {
        if (!$authorizer instanceof CasbinAuthorizer || $userId < 1) {
            return ['url' => null, 'label' => null];
        }
        return self::resolveFallbackAction(static fn(string $resource, string $action): bool => $authorizer->allows($userId, $resource, $action));
    }

    /**
     * @param callable(string, string): bool $allows
     * @return array{url:?string,label:?string}
     */
    public static function resolveFallbackAction(callable $allows): array
    {
        if ($allows(self::ACCOUNTS_RESOURCE, 'view')) {
            return ['url' => '/admin/users', 'label' => 'Go to user accounts'];
        }
        foreach (self::HOME_CANDIDATES as $candidate) {
            if ($candidate['resource'] === self::ACCOUNTS_RESOURCE) {
                continue;
            }
            if ($allows($candidate['resource'], $candidate['action'] ?? 'view')) {
                return ['url' => $candidate['path'], 'label' => $candidate['label']];
            }
        }
        return ['url' => null, 'label' => null];
    }
}
