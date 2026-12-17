<?php

declare(strict_types=1);

/**
 * Shared Asset & Inventory department workspace shell (opening markup).
 * Strictly isolated from Finance and System Administration navigation.
 *
 * @var string $pageTitle
 * @var string $pageDescription
 * @var string $activeNav              'dashboard' | 'register' | 'inventory' | 'procurement' | 'locations' | 'approvals' | 'reports'
 * @var string $actorDisplay
 * @var string $roleLabel
 * @var string $initials
 * @var string $csrfToken
 * @var string $fiscalYearLabel
 * @var int $pendingApprovalsCount
 * @var string $iconSprite
 * @var string $stylesheet
 * @var ?string $extraStylesheet
 * @var list<array{label:string,href:?string}> $breadcrumbs
 * @var callable(mixed): string $e
 */
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#0a1626">
    <meta name="description" content="<?= $e($pageDescription) ?>">
    <title><?= $e($pageTitle) ?> · Qidus Asset Department</title>
    <link rel="stylesheet" href="<?= $stylesheet ?>">
    <?php if (is_string($extraStylesheet ?? null) && $extraStylesheet !== ''): ?>
        <link rel="stylesheet" href="<?= $extraStylesheet ?>">
    <?php endif; ?>
</head>
<body class="ad-page">
<a class="ad-skip-link" href="#main-content">Skip to main content</a>
<input type="checkbox" id="ad-nav-toggle" class="ad-nav-toggle" aria-hidden="true">

<div class="ad-shell">
    <label for="ad-nav-toggle" class="ad-nav-backdrop" aria-hidden="true"></label>

    <aside class="ad-sidebar" aria-label="Asset Department navigation">
        <div class="ad-brand-row">
            <a class="ad-brand" href="/asset/dashboard">
                <span class="ad-brand-mark" aria-hidden="true">
                    <svg aria-hidden="true"><use href="<?= $iconSprite ?>#brand"></use></svg>
                </span>
                <span class="ad-brand-copy">
                    <strong>QIDUS</strong>
                    <small>Asset &amp; Inventory</small>
                </span>
            </a>
            <label for="ad-nav-toggle" class="ad-sidebar-close" aria-label="Close navigation menu">
                <svg aria-hidden="true"><use href="<?= $iconSprite ?>#x"></use></svg>
            </label>
        </div>

        <nav class="ad-nav" aria-label="Asset workspace">
            <p class="ad-group-label">Asset department</p>

            <a class="ad-nav-link<?= $activeNav === 'dashboard' ? ' is-active' : '' ?>" href="/asset/dashboard"<?= $activeNav === 'dashboard' ? ' aria-current="page"' : '' ?>>
                <svg aria-hidden="true"><use href="<?= $iconSprite ?>#dashboard"></use></svg>
                <span>Dashboard</span>
            </a>

            <div class="ad-nav-section">
                <div class="ad-nav-parent is-open">
                    <svg aria-hidden="true"><use href="<?= $iconSprite ?>#box"></use></svg>
                    <span>Assets &amp; Inventory</span>
                    <svg class="ad-nav-caret" aria-hidden="true"><use href="<?= $iconSprite ?>#chevron"></use></svg>
                </div>
                <div class="ad-nav-tree">
                    <a class="ad-tree-link<?= $activeNav === 'dashboard' ? ' is-active' : '' ?>" href="/asset/dashboard">
                        <span>Fixed assets</span>
                    </a>
                    <a class="ad-tree-link<?= $activeNav === 'register' ? ' is-active' : '' ?>" href="/asset/register"<?= $activeNav === 'register' ? ' aria-current="page"' : '' ?>>
                        <span>Asset register</span>
                    </a>
                    <a class="ad-tree-link<?= $activeNav === 'categories' ? ' is-active' : '' ?>" href="/asset/categories"<?= $activeNav === 'categories' ? ' aria-current="page"' : '' ?>>
                        <span>Categories</span>
                    </a>
                    <span class="ad-tree-link is-planned" aria-disabled="true">
                        <span>Custody transfers</span>
                        <small>Soon</small>
                    </span>
                    <span class="ad-tree-link is-planned" aria-disabled="true">
                        <span>Inventory</span>
                        <small>Soon</small>
                    </span>
                    <span class="ad-tree-link is-planned" aria-disabled="true">
                        <span>Procurement</span>
                        <small>Soon</small>
                    </span>
                    <a class="ad-tree-link<?= $activeNav === 'locations' ? ' is-active' : '' ?>" href="/asset/locations"<?= $activeNav === 'locations' ? ' aria-current="page"' : '' ?>>
                        <span>Locations</span>
                    </a>
                    <span class="ad-tree-link is-planned" aria-disabled="true">
                        <span>Asset reports</span>
                        <small>Soon</small>
                    </span>
                </div>
            </div>

            <span class="ad-nav-link is-planned" aria-disabled="true">
                <svg aria-hidden="true"><use href="<?= $iconSprite ?>#check-square"></use></svg>
                <span>Approvals</span>
                <?php if ($pendingApprovalsCount > 0): ?>
                    <span class="ad-nav-badge" aria-label="<?= (int)$pendingApprovalsCount ?> pending approvals"><?= number_format($pendingApprovalsCount) ?></span>
                <?php else: ?>
                    <small>Soon</small>
                <?php endif; ?>
            </span>

            <span class="ad-nav-link is-planned" aria-disabled="true">
                <svg aria-hidden="true"><use href="<?= $iconSprite ?>#chart"></use></svg>
                <span>Reports</span>
                <small>Soon</small>
            </span>

            <p class="ad-group-label ad-group-divider">Workspace</p>

            <span class="ad-nav-link is-planned" aria-disabled="true">
                <svg aria-hidden="true"><use href="<?= $iconSprite ?>#history"></use></svg>
                <span>Activity &amp; audit</span>
                <small>Soon</small>
            </span>

            <span class="ad-nav-link is-planned" aria-disabled="true">
                <svg aria-hidden="true"><use href="<?= $iconSprite ?>#folder"></use></svg>
                <span>Document centre</span>
                <small>Soon</small>
            </span>

            <a class="ad-nav-link<?= $activeNav === 'numbering' ? ' is-active' : '' ?>" href="/asset/numbering"<?= $activeNav === 'numbering' ? ' aria-current="page"' : '' ?>>
                <svg aria-hidden="true"><use href="<?= $iconSprite ?>#hash"></use></svg>
                <span>Numbering series</span>
            </a>

            <span class="ad-nav-link is-planned" aria-disabled="true">
                <svg aria-hidden="true"><use href="<?= $iconSprite ?>#settings"></use></svg>
                <span>Department settings</span>
                <small>Soon</small>
            </span>
        </nav>

        <div class="ad-sidebar-footer">
            <div class="ad-dept-card">
                <span class="ad-dept-icon" aria-hidden="true">
                    <svg aria-hidden="true"><use href="<?= $iconSprite ?>#box"></use></svg>
                </span>
                <span class="ad-dept-copy">
                    <small>DEPARTMENT</small>
                    <strong>Asset &amp; Inventory</strong>
                </span>
                <span class="ad-dept-dot" aria-hidden="true"></span>
            </div>
            <div class="ad-sidebar-user">
                <span class="ad-avatar" aria-hidden="true"><?= $e($initials) ?></span>
                <span class="ad-sidebar-user-copy">
                    <strong><?= $e($actorDisplay) ?></strong>
                    <small><?= $e($roleLabel) ?></small>
                </span>
            </div>
        </div>
    </aside>

    <div class="ad-main">
        <header class="ad-topbar">
            <div class="ad-topbar-left">
                <label for="ad-nav-toggle" class="ad-menu-btn" aria-label="Open navigation menu">
                    <svg aria-hidden="true"><use href="<?= $iconSprite ?>#menu"></use></svg>
                </label>
                <nav class="ad-breadcrumb" aria-label="Breadcrumb">
                    <svg class="ad-crumb-home" aria-hidden="true"><use href="<?= $iconSprite ?>#home"></use></svg>
                    <?php $lastIndex = count($breadcrumbs) - 1; ?>
                    <?php foreach ($breadcrumbs as $index => $crumb): ?>
                        <?php if ($index > 0): ?><span class="ad-crumb-sep" aria-hidden="true">/</span><?php endif; ?>
                        <?php if ($index === $lastIndex): ?>
                            <strong aria-current="page"><?= $e($crumb['label']) ?></strong>
                        <?php elseif (is_string($crumb['href'] ?? null) && $crumb['href'] !== ''): ?>
                            <a href="<?= $e($crumb['href']) ?>"><?= $e($crumb['label']) ?></a>
                        <?php else: ?>
                            <span><?= $e($crumb['label']) ?></span>
                        <?php endif; ?>
                    <?php endforeach; ?>
                </nav>
            </div>

            <div class="ad-topbar-right">
                <form method="get" action="/asset/register" class="ad-search-box" role="search" aria-label="Search asset register">
                    <svg aria-hidden="true"><use href="<?= $iconSprite ?>#search"></use></svg>
                    <input type="search" name="q" placeholder="Search assets, serials, custodians…" aria-label="Search assets" maxlength="100">
                </form>

                <div class="ad-period-chip" title="Current Ethiopian calendar year">
                    <svg aria-hidden="true"><use href="<?= $iconSprite ?>#calendar"></use></svg>
                    <strong><?= $e($fiscalYearLabel) ?></strong>
                    <span aria-hidden="true">·</span>
                    <span>Active</span>
                </div>

                <div class="ad-top-user">
                    <span class="ad-avatar ad-avatar-sm" aria-hidden="true"><?= $e($initials) ?></span>
                    <span class="ad-top-user-copy">
                        <strong><?= $e($actorDisplay) ?></strong>
                        <small><?= $e($roleLabel) ?></small>
                    </span>
                </div>

                <form method="post" action="/logout" class="ad-logout-form">
                    <input type="hidden" name="_csrf" value="<?= $e($csrfToken) ?>">
                    <button type="submit" class="ad-signout" aria-label="Sign out">
                        <svg aria-hidden="true"><use href="<?= $iconSprite ?>#logout"></use></svg>
                        <span>Sign out</span>
                    </button>
                </form>
            </div>
        </header>

        <main id="main-content" class="ad-content">
