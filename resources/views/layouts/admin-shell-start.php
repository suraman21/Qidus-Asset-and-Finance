<?php

declare(strict_types=1);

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
 * @var callable(string): string $assetUrl
 * @var string $iconSprite
 * @var string $overviewStylesheet
 * @var ?string $extraStylesheet
 * @var list<array{label:string,href:?string}> $breadcrumbs
 * @var callable(mixed): string $e
 */

$shellPlannedNavGroups = [
    [
        'title' => 'System management',
        'icon' => 'settings',
        'items' => [
            ['label' => 'System information', 'icon' => 'info'],
            ['label' => 'Environment & config', 'icon' => 'settings'],
            ['label' => 'System health', 'icon' => 'activity'],
            ['label' => 'Maintenance mode', 'icon' => 'pause'],
        ],
    ],
    [
        'title' => 'Integrations',
        'icon' => 'link',
        'items' => [
            ['label' => 'Integration registry', 'icon' => 'link'],
            ['label' => 'API clients & webhooks', 'icon' => 'key'],
            ['label' => 'SSMS & services', 'icon' => 'settings'],
        ],
    ],
    [
        'title' => 'System operations',
        'icon' => 'activity',
        'items' => [
            ['label' => 'Jobs & scheduled tasks', 'icon' => 'calendar'],
            ['label' => 'Application logs', 'icon' => 'history'],
            ['label' => 'Diagnostics & database', 'icon' => 'database'],
            ['label' => 'Storage management', 'icon' => 'folder'],
        ],
    ],
    [
        'title' => 'Backup & updates',
        'icon' => 'database',
        'items' => [
            ['label' => 'Backup & restore', 'icon' => 'database'],
            ['label' => 'Updates & migrations', 'icon' => 'check-circle'],
        ],
    ],
    [
        'title' => 'Security',
        'icon' => 'shield',
        'items' => [
            ['label' => 'Security dashboard', 'icon' => 'shield'],
            ['label' => 'Login history', 'icon' => 'history'],
            ['label' => 'Security audit', 'icon' => 'history'],
            ['label' => 'Access policies', 'icon' => 'key'],
        ],
    ],
    [
        'title' => 'Support',
        'icon' => 'info',
        'items' => [
            ['label' => 'Diagnostic reports', 'icon' => 'folder'],
            ['label' => 'Docs & notices', 'icon' => 'info'],
        ],
    ],
    [
        'title' => 'My account',
        'icon' => 'key',
        'items' => [
            ['label' => 'Security & MFA', 'icon' => 'key'],
            ['label' => 'Own sessions', 'icon' => 'users'],
        ],
    ],
];

$brandHref = $canViewOverview ? '/admin/overview' : '/admin/users';
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#0b1c2b">
    <meta name="description" content="<?= $e($pageDescription) ?>">
    <title><?= $e($pageTitle) ?> · Qidus Administration</title>
    <link rel="stylesheet" href="<?= $assetUrl('/assets/css/login.css') ?>">
    <link rel="stylesheet" href="<?= $overviewStylesheet ?>">
    <?php if (is_string($extraStylesheet ?? null) && $extraStylesheet !== ''): ?>
        <link rel="stylesheet" href="<?= $extraStylesheet ?>">
    <?php endif; ?>
</head>
<body class="sa-page">
<a class="sa-skip-link" href="#main-content">Skip to main content</a>
<div class="sa-shell">
    <aside class="sa-sidebar" aria-label="Super Administrator navigation">
        <a class="sa-brand" href="<?= $e($brandHref) ?>">
            <span class="sa-brand-mark" aria-hidden="true"><svg aria-hidden="true"><use href="<?= $iconSprite ?>#shield"></use></svg></span>
            <span class="sa-brand-copy">
                <strong>Qidus Administration</strong>
                <small>Technical control plane</small>
            </span>
        </a>

        <nav class="sa-nav" aria-label="Primary administration">
            <p class="sa-group-label">Overview</p>
            <?php if ($canViewOverview): ?>
                <a class="sa-nav-link<?= $activeNav === 'overview' ? ' active' : '' ?>" href="/admin/overview"<?= $activeNav === 'overview' ? ' aria-current="page"' : '' ?>>
                    <svg aria-hidden="true"><use href="<?= $iconSprite ?>#dashboard"></use></svg>
                    <span>System overview</span>
                </a>
            <?php else: ?>
                <span class="sa-nav-link unavailable" aria-disabled="true">
                    <svg aria-hidden="true"><use href="<?= $iconSprite ?>#dashboard"></use></svg>
                    <span>System overview</span>
                    <small>Restricted</small>
                </span>
            <?php endif; ?>

            <p class="sa-group-label">Identity &amp; access</p>
            <?php if ($canViewAccounts): ?>
                <a class="sa-nav-link<?= $activeNav === 'users' ? ' active' : '' ?>" href="/admin/users"<?= $activeNav === 'users' ? ' aria-current="page"' : '' ?>>
                    <svg aria-hidden="true"><use href="<?= $iconSprite ?>#users"></use></svg>
                    <span>User accounts</span>
                </a>
            <?php else: ?>
                <span class="sa-nav-link unavailable" aria-disabled="true">
                    <svg aria-hidden="true"><use href="<?= $iconSprite ?>#users"></use></svg>
                    <span>User accounts</span>
                    <small>Restricted</small>
                </span>
            <?php endif; ?>

            <p class="sa-group-label sa-group-divider">Planned sections</p>
            <div class="sa-planned-groups">
                <details class="sa-nav-group">
                    <summary class="sa-nav-summary">
                        <svg aria-hidden="true"><use href="<?= $iconSprite ?>#key"></use></svg>
                        <span>More identity &amp; access</span>
                        <small>4</small>
                        <svg class="sa-chevron" aria-hidden="true"><use href="<?= $iconSprite ?>#chevron"></use></svg>
                    </summary>
                    <div class="sa-nav-sublist">
                        <span class="sa-nav-subitem" aria-disabled="true"><svg aria-hidden="true"><use href="<?= $iconSprite ?>#users"></use></svg><span>Sessions &amp; devices</span><small>Planned</small></span>
                        <span class="sa-nav-subitem" aria-disabled="true"><svg aria-hidden="true"><use href="<?= $iconSprite ?>#tag"></use></svg><span>Platform roles</span><small>Planned</small></span>
                        <span class="sa-nav-subitem" aria-disabled="true"><svg aria-hidden="true"><use href="<?= $iconSprite ?>#shield"></use></svg><span>Permission catalogue</span><small>Planned</small></span>
                        <span class="sa-nav-subitem" aria-disabled="true"><svg aria-hidden="true"><use href="<?= $iconSprite ?>#key"></use></svg><span>Authentication policies</span><small>Planned</small></span>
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
                                    <small>Planned</small>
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
                <p><strong>Technical console</strong><br>Business records and operational activity are not displayed here.</p>
            </div>
            <div class="sa-sidebar-user">
                <span class="sa-avatar" aria-hidden="true"><?= $e($initials) ?></span>
                <span class="sa-sidebar-user-copy">
                    <strong><?= $e($actorDisplay) ?></strong>
                    <small>Technical administrator</small>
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
                    <i aria-hidden="true"></i><?= $e($environment) ?>
                </span>
                <span class="sa-scope">
                    <i aria-hidden="true"></i>Technical only
                </span>
                <span class="sa-avatar sa-top-avatar" aria-hidden="true"><?= $e($initials) ?></span>
                <span class="sa-top-name"><?= $e($actorDisplay) ?></span>
                <form method="post" action="/logout">
                    <input type="hidden" name="_csrf" value="<?= $e($csrfToken) ?>">
                    <button type="submit" class="sa-signout" aria-label="Sign out">
                        <svg aria-hidden="true"><use href="<?= $iconSprite ?>#logout"></use></svg>
                        <span>Sign out</span>
                    </button>
                </form>
            </div>
        </header>

        <main id="main-content" class="sa-content">
