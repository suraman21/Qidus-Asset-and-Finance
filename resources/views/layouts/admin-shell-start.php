<?php

declare(strict_types=1);

use App\Platform\I18n\Locale;
use App\Platform\I18n\Translator;

/**
 * Shared Super Administrator technical console shell (opening markup).
 *
 * @var string $pageTitle
 * @var string $pageDescription
 * @var string $activeNav              'overview' | 'users'
 * @var string $actorDisplay
 * @var string $initials
 * @var string $csrfToken
 * @var string $environment
 * @var bool $isProduction
 * @var bool $canViewOverview
 * @var bool $canViewAccounts
 * @var bool $canManageSystemSettings
 * @var callable(string): string $assetUrl
 * @var string $iconSprite
 * @var string $overviewStylesheet
 * @var ?string $extraStylesheet
 * @var ?string $i18nStylesheet
 * @var list<array{label:string,href:?string}> $breadcrumbs
 * @var callable(mixed): string $e
 */

$t = static fn (string $k, array $p = []): string => Translator::text($k, $p);
$te = static fn (string $k, array $p = []): string => Translator::e($k, $p);
$resolvedI18nCss = (is_string($i18nStylesheet ?? null) && $i18nStylesheet !== '')
    ? $i18nStylesheet
    : $assetUrl('/assets/css/i18n.css');
$canManageSystemSettings = (bool) ($canManageSystemSettings ?? false);

$shellPlannedNavGroups = [
    [
        'title' => $t('admin.nav_sys_mgmt'),
        'icon' => 'settings',
        'items' => [
            ['label' => $t('admin.nav_sys_info'), 'icon' => 'info'],
            ['label' => $t('admin.nav_env_config'), 'icon' => 'settings'],
            ['label' => $t('admin.nav_sys_health'), 'icon' => 'activity'],
            ['label' => $t('admin.nav_maintenance'), 'icon' => 'pause'],
        ],
    ],
    [
        'title' => $t('admin.nav_integrations'),
        'icon' => 'link',
        'items' => [
            ['label' => $t('admin.nav_integration_registry'), 'icon' => 'link'],
            ['label' => $t('admin.nav_api_webhooks'), 'icon' => 'key'],
            ['label' => $t('admin.nav_ssms_services'), 'icon' => 'settings'],
        ],
    ],
    [
        'title' => $t('admin.nav_sys_ops'),
        'icon' => 'activity',
        'items' => [
            ['label' => $t('admin.nav_jobs'), 'icon' => 'calendar'],
            ['label' => $t('admin.nav_app_logs'), 'icon' => 'history'],
            ['label' => $t('admin.nav_diagnostics_db'), 'icon' => 'database'],
            ['label' => $t('admin.nav_storage_mgmt'), 'icon' => 'folder'],
        ],
    ],
    [
        'title' => $t('admin.nav_backup_updates'),
        'icon' => 'database',
        'items' => [
            ['label' => $t('admin.nav_backup_restore'), 'icon' => 'database'],
            ['label' => $t('admin.nav_updates_migrations'), 'icon' => 'check-circle'],
        ],
    ],
    [
        'title' => $t('admin.nav_security'),
        'icon' => 'shield',
        'items' => [
            ['label' => $t('admin.nav_security_dashboard'), 'icon' => 'shield'],
            ['label' => $t('admin.nav_login_history'), 'icon' => 'history'],
            ['label' => $t('admin.nav_security_audit'), 'icon' => 'history'],
            ['label' => $t('admin.nav_access_policies'), 'icon' => 'key'],
        ],
    ],
    [
        'title' => $t('admin.nav_support'),
        'icon' => 'info',
        'items' => [
            ['label' => $t('admin.nav_diag_reports'), 'icon' => 'folder'],
            ['label' => $t('admin.nav_docs_notices'), 'icon' => 'info'],
        ],
    ],
    [
        'title' => $t('admin.nav_my_account'),
        'icon' => 'key',
        'items' => [
            ['label' => $t('admin.nav_security_mfa'), 'icon' => 'key'],
            ['label' => $t('admin.nav_own_sessions'), 'icon' => 'users'],
        ],
    ],
];

$brandHref = $canViewOverview ? '/admin/overview' : '/admin/users';
?>
<!doctype html>
<html lang="<?= $e(Locale::current()) ?>">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#0b1c2b">
    <meta name="description" content="<?= $e($pageDescription) ?>">
    <title><?= $e($pageTitle) ?> · <?= $te('admin.title_suffix') ?></title>
    <link rel="stylesheet" href="<?= $assetUrl('/assets/css/login.css') ?>">
    <link rel="stylesheet" href="<?= $overviewStylesheet ?>">
    <?php if (is_string($extraStylesheet ?? null) && $extraStylesheet !== ''): ?>
        <link rel="stylesheet" href="<?= $extraStylesheet ?>">
    <?php endif; ?>
    <link rel="stylesheet" href="<?= $resolvedI18nCss ?>">
</head>
<body class="sa-page">
<a class="sa-skip-link" href="#main-content"><?= $te('common.skip_to_main') ?></a>
<div class="sa-shell">
    <aside class="sa-sidebar" aria-label="<?= $te('admin.nav_aria') ?>">
        <a class="sa-brand" href="<?= $e($brandHref) ?>">
            <span class="sa-brand-mark" aria-hidden="true"><svg aria-hidden="true"><use href="<?= $iconSprite ?>#shield"></use></svg></span>
            <span class="sa-brand-copy">
                <strong><?= $te('common.brand_admin') ?></strong>
                <small><?= $te('admin.control_plane') ?></small>
            </span>
        </a>

        <nav class="sa-nav" aria-label="<?= $te('admin.nav_primary_aria') ?>">
            <p class="sa-group-label"><?= $te('admin.group_overview') ?></p>
            <?php if ($canViewOverview): ?>
                <a class="sa-nav-link<?= $activeNav === 'overview' ? ' active' : '' ?>" href="/admin/overview"<?= $activeNav === 'overview' ? ' aria-current="page"' : '' ?>>
                    <svg aria-hidden="true"><use href="<?= $iconSprite ?>#dashboard"></use></svg>
                    <span><?= $te('admin.nav_overview') ?></span>
                </a>
            <?php else: ?>
                <span class="sa-nav-link unavailable" aria-disabled="true">
                    <svg aria-hidden="true"><use href="<?= $iconSprite ?>#dashboard"></use></svg>
                    <span><?= $te('admin.nav_overview') ?></span>
                    <small><?= $te('common.restricted') ?></small>
                </span>
            <?php endif; ?>

            <p class="sa-group-label"><?= $te('admin.group_identity') ?></p>
            <?php if ($canViewAccounts): ?>
                <a class="sa-nav-link<?= $activeNav === 'users' ? ' active' : '' ?>" href="/admin/users"<?= $activeNav === 'users' ? ' aria-current="page"' : '' ?>>
                    <svg aria-hidden="true"><use href="<?= $iconSprite ?>#users"></use></svg>
                    <span><?= $te('admin.nav_users') ?></span>
                </a>
            <?php else: ?>
                <span class="sa-nav-link unavailable" aria-disabled="true">
                    <svg aria-hidden="true"><use href="<?= $iconSprite ?>#users"></use></svg>
                    <span><?= $te('admin.nav_users') ?></span>
                    <small><?= $te('common.restricted') ?></small>
                </span>
            <?php endif; ?>
            <?php $showRolesLink = (bool) ($canViewRoles ?? false); ?>
            <?php if ($showRolesLink): ?>
                <a class="sa-nav-link<?= $activeNav === 'roles' ? ' active' : '' ?>" href="/admin/roles"<?= $activeNav === 'roles' ? ' aria-current="page"' : '' ?>>
                    <svg aria-hidden="true"><use href="<?= $iconSprite ?>#shield"></use></svg>
                    <span><?= $te('admin.nav_roles') ?></span>
                </a>
            <?php else: ?>
                <span class="sa-nav-link unavailable" aria-disabled="true">
                    <svg aria-hidden="true"><use href="<?= $iconSprite ?>#shield"></use></svg>
                    <span><?= $te('admin.nav_roles') ?></span>
                    <small><?= $te('common.restricted') ?></small>
                </span>
            <?php endif; ?>
            <?php if ($canManageSystemSettings): ?>
                <a class="sa-nav-link<?= $activeNav === 'settings' ? ' active' : '' ?>" href="/admin/settings"<?= $activeNav === 'settings' ? ' aria-current="page"' : '' ?>>
                    <svg aria-hidden="true"><use href="<?= $iconSprite ?>#settings"></use></svg>
                    <span><?= $te('admin.nav_organization_settings') ?></span>
                </a>
            <?php endif; ?>

            <p class="sa-group-label sa-group-divider"><?= $te('admin.group_planned') ?></p>
            <div class="sa-planned-groups">
                <details class="sa-nav-group">
                    <summary class="sa-nav-summary">
                        <svg aria-hidden="true"><use href="<?= $iconSprite ?>#key"></use></svg>
                        <span><?= $te('admin.nav_more_identity') ?></span>
                        <small>2</small>
                        <svg class="sa-chevron" aria-hidden="true"><use href="<?= $iconSprite ?>#chevron"></use></svg>
                    </summary>
                    <div class="sa-nav-sublist">
                        <span class="sa-nav-subitem" aria-disabled="true"><svg aria-hidden="true"><use href="<?= $iconSprite ?>#users"></use></svg><span><?= $te('admin.nav_sessions_devices') ?></span><small><?= $te('common.planned') ?></small></span>
                        <span class="sa-nav-subitem" aria-disabled="true"><svg aria-hidden="true"><use href="<?= $iconSprite ?>#key"></use></svg><span><?= $te('admin.nav_auth_policies') ?></span><small><?= $te('common.planned') ?></small></span>
                    </div>
                </details>
                <?php foreach ($shellPlannedNavGroups as $group): ?>
                    <details class="sa-nav-group">
                        <summary class="sa-nav-summary">
                            <svg aria-hidden="true"><use href="<?= $iconSprite ?>#<?= $e($group['icon']) ?>"></use></svg>
                            <span><?= $e($group['title']) ?></span>
                            <small><?= count($group['items']) ?></small>
                            <svg class="sa-chevron" aria-hidden="true"><use href="<?= $iconSprite ?>#chevron"></use></svg>
                        </summary>
                        <div class="sa-nav-sublist">
                            <?php foreach ($group['items'] as $item): ?>
                                <span class="sa-nav-subitem" aria-disabled="true">
                                    <svg aria-hidden="true"><use href="<?= $iconSprite ?>#<?= $e($item['icon']) ?>"></use></svg>
                                    <span><?= $e($item['label']) ?></span>
                                    <small><?= $te('common.planned') ?></small>
                                </span>
                            <?php endforeach; ?>
                        </div>
                    </details>
                <?php endforeach; ?>
            </div>
        </nav>

        <div class="sa-sidebar-footer">
            <div class="sa-sidebar-note">
                <svg aria-hidden="true"><use href="<?= $iconSprite ?>#shield"></use></svg>
                <p><strong><?= $te('admin.technical_console') ?></strong><br><?= $te('admin.sidebar_note') ?></p>
            </div>
            <div class="sa-sidebar-user">
                <span class="sa-avatar" aria-hidden="true"><?= $e($initials) ?></span>
                <span class="sa-sidebar-user-copy">
                    <strong><?= $e($actorDisplay) ?></strong>
                    <small><?= $e(isset($adminRoleLabel) && is_string($adminRoleLabel) && $adminRoleLabel !== '' ? $adminRoleLabel : $t('admin.role_tech_admin')) ?></small>
                </span>
            </div>
        </div>
    </aside>

    <div class="sa-main">
        <header class="sa-topbar">
            <div class="sa-breadcrumb">
                <svg aria-hidden="true"><use href="<?= $iconSprite ?>#home"></use></svg>
                <?php $lastIndex = count($breadcrumbs) - 1; ?>
                <?php foreach ($breadcrumbs as $index => $crumb): ?>
                    <?php if ($index > 0): ?><b aria-hidden="true">/</b><?php endif; ?>
                    <?php if ($index === $lastIndex): ?>
                        <strong><?= $e($crumb['label']) ?></strong>
                    <?php elseif (is_string($crumb['href'] ?? null) && $crumb['href'] !== ''): ?>
                        <a href="<?= $e($crumb['href']) ?>"><?= $e($crumb['label']) ?></a>
                    <?php else: ?>
                        <span><?= $e($crumb['label']) ?></span>
                    <?php endif; ?>
                <?php endforeach; ?>
            </div>
            <div class="sa-top-actions">
                <span class="sa-env-pill <?= $isProduction ? 'is-prod' : 'is-nonprod' ?>">
                    <i aria-hidden="true"></i><?= $e(Translator::message($environment)) ?>
                </span>
                <span class="sa-scope">
                    <i aria-hidden="true"></i><?= $te('admin.technical_only') ?>
                </span>
                <?php
                $langToggleCsrf = $csrfToken;
                $langToggleVariant = 'compact';
                $langToggleNext = Locale::currentRequestPath(match ($activeNav) {
                    'users' => '/admin/users',
                    'settings' => '/admin/settings',
                    default => '/admin/overview',
                });
                require dirname(__DIR__) . '/components/language-toggle.php';
                ?>
                <span class="sa-avatar sa-top-avatar" aria-hidden="true"><?= $e($initials) ?></span>
                <span class="sa-top-name"><?= $e($actorDisplay) ?></span>
                <form method="post" action="/logout">
                    <input type="hidden" name="_csrf" value="<?= $e($csrfToken) ?>">
                    <button type="submit" class="sa-signout" aria-label="<?= $te('common.sign_out') ?>">
                        <svg aria-hidden="true"><use href="<?= $iconSprite ?>#logout"></use></svg>
                        <span><?= $te('common.sign_out') ?></span>
                    </button>
                </form>
            </div>
        </header>

        <main id="main-content" class="sa-content">
