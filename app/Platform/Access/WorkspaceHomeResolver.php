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
    public const ASSETS_DASHBOARD_RESOURCE = 'assets:dashboard';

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
        if ($allows(self::OVERVIEW_RESOURCE, 'view')) {
            return '/admin/overview';
        }
        if ($allows(self::ACCOUNTS_RESOURCE, 'view')) {
            return '/admin/users';
        }
        if ($allows(self::ASSETS_DASHBOARD_RESOURCE, 'view')) {
            return '/assets/dashboard';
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
        if ($allows(self::OVERVIEW_RESOURCE, 'view')) {
            return ['url' => '/admin/overview', 'label' => 'Go to system overview'];
        }
        if ($allows(self::ASSETS_DASHBOARD_RESOURCE, 'view')) {
            return ['url' => '/assets/dashboard', 'label' => 'Go to asset dashboard'];
        }
        return ['url' => null, 'label' => null];
    }
}
