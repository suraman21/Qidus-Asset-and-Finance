<?php

declare(strict_types=1);

use App\Core\Http\AssetUrl;
use App\Platform\I18n\Locale;
use App\Platform\I18n\Translator;

/**
 * Shared Asset & Inventory department workspace shell (opening markup).
 * Strictly isolated from Finance and System Administration navigation.
 *
 * @var string $pageTitle
 * @var string $pageDescription
 * @var string $activeNav              'dashboard' | 'register' | 'categories' | 'inventory' | 'procurement' | 'locations' | 'approvals' | 'reports' | 'numbering'
 * @var string $actorDisplay
 * @var string $roleLabel
 * @var string $initials
 * @var string $csrfToken
 * @var string $fiscalYearLabel
 * @var int $pendingApprovalsCount
 * @var string $iconSprite
 * @var string $stylesheet
 * @var ?string $extraStylesheet
 * @var ?string $i18nStylesheet
 * @var ?string $datepickerStylesheet
 * @var list<array{label:string,href:?string}> $breadcrumbs
 * @var callable(mixed): string $e
 */

$GLOBALS['__qdp_config_emitted'] = false;
$te = static fn (string $k, array $p = []): string => Translator::e($k, $p);
$resolvedI18nCss = (is_string($i18nStylesheet ?? null) && $i18nStylesheet !== '')
    ? $i18nStylesheet
    : htmlspecialchars(AssetUrl::versioned('/assets/css/i18n.css', dirname(__DIR__, 3) . '/public'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
?>
<!doctype html>
<html lang="<?= $e(Locale::current()) ?>">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#0a1626">
    <meta name="description" content="<?= $e($pageDescription) ?>">
    <title><?= $e($pageTitle) ?> · <?= $te('assets.title_suffix') ?></title>
    <link rel="stylesheet" href="<?= $stylesheet ?>">
    <?php if (is_string($extraStylesheet ?? null) && $extraStylesheet !== ''): ?>
        <link rel="stylesheet" href="<?= $extraStylesheet ?>">
    <?php endif; ?>
    <link rel="stylesheet" href="<?= $resolvedI18nCss ?>">
    <?php if (is_string($datepickerStylesheet ?? null) && $datepickerStylesheet !== ''): ?>
        <link rel="stylesheet" href="<?= $datepickerStylesheet ?>">
    <?php endif; ?>
</head>
<body class="ad-page">
<a class="ad-skip-link" href="#main-content"><?= $te('common.skip_to_main') ?></a>
<input type="checkbox" id="ad-nav-toggle" class="ad-nav-toggle" aria-hidden="true">

<div class="ad-shell">
    <label for="ad-nav-toggle" class="ad-nav-backdrop" aria-hidden="true"></label>

    <aside class="ad-sidebar" aria-label="<?= $te('assets.nav_aria') ?>">
        <?php $canNav = static fn (string $k): bool => !isset($navPerms) || !is_array($navPerms) || !empty($navPerms[$k]); ?>
        <div class="ad-brand-row">
            <a class="ad-brand" href="<?= $canNav('dashboard') ? '/asset/dashboard' : '/asset' ?>">
                <span class="ad-brand-mark" aria-hidden="true">
                    <svg aria-hidden="true"><use href="<?= $iconSprite ?>#brand"></use></svg>
                </span>
                <span class="ad-brand-copy">
                    <strong><?= $te('common.brand_short') ?></strong>
                    <small><?= $te('common.brand_asset_inventory') ?></small>
                </span>
            </a>
            <label for="ad-nav-toggle" class="ad-sidebar-close" aria-label="<?= $te('common.close_nav') ?>">
                <svg aria-hidden="true"><use href="<?= $iconSprite ?>#x"></use></svg>
            </label>
        </div>

        <nav class="ad-nav" aria-label="<?= $te('assets.workspace_nav_aria') ?>">
            <p class="ad-group-label"><?= $te('assets.group_department') ?></p>

            <?php if ($canNav('dashboard')): ?>
            <a class="ad-nav-link<?= $activeNav === 'dashboard' ? ' is-active' : '' ?>" href="/asset/dashboard"<?= $activeNav === 'dashboard' ? ' aria-current="page"' : '' ?>>
                <svg aria-hidden="true"><use href="<?= $iconSprite ?>#dashboard"></use></svg>
                <span><?= $te('assets.nav_dashboard') ?></span>
            </a>
            <?php endif; ?>

            <div class="ad-nav-section">
                <div class="ad-nav-parent is-open">
                    <svg aria-hidden="true"><use href="<?= $iconSprite ?>#box"></use></svg>
                    <span><?= $te('assets.nav_assets_inventory') ?></span>
                    <svg class="ad-nav-caret" aria-hidden="true"><use href="<?= $iconSprite ?>#chevron"></use></svg>
                </div>
                <div class="ad-nav-tree">
                    <?php if ($canNav('dashboard')): ?>
                    <a class="ad-tree-link<?= $activeNav === 'dashboard' ? ' is-active' : '' ?>" href="/asset/dashboard">
                        <span><?= $te('assets.nav_fixed_assets') ?></span>
                    </a>
                    <?php endif; ?>
                    <?php if ($canNav('register')): ?>
                    <a class="ad-tree-link<?= $activeNav === 'register' ? ' is-active' : '' ?>" href="/asset/register"<?= $activeNav === 'register' ? ' aria-current="page"' : '' ?>>
                        <span><?= $te('assets.nav_register') ?></span>
                    </a>
                    <?php endif; ?>
                    <?php if ($canNav('categories')): ?>
                    <a class="ad-tree-link<?= $activeNav === 'categories' ? ' is-active' : '' ?>" href="/asset/categories"<?= $activeNav === 'categories' ? ' aria-current="page"' : '' ?>>
                        <span><?= $te('assets.nav_categories') ?></span>
                    </a>
                    <?php endif; ?>
                    <?php if ($canNav('custody')): ?>
                    <a class="ad-tree-link<?= $activeNav === 'custody' ? ' is-active' : '' ?>" href="/asset/custody"<?= $activeNav === 'custody' ? ' aria-current="page"' : '' ?>>
                        <span><?= $te('assets.nav_custody') ?></span>
                    </a>
                    <?php endif; ?>
                    <?php if ($canNav('maintenance')): ?>
                    <a class="ad-tree-link<?= $activeNav === 'maintenance' ? ' is-active' : '' ?>" href="/asset/maintenance"<?= $activeNav === 'maintenance' ? ' aria-current="page"' : '' ?>>
                        <span><?= $te('assets.nav_maintenance') ?></span>
                    </a>
                    <?php endif; ?>
                    <?php if ($canNav('inventory')): ?>
                    <?php
                    $invHref = '/asset/inventory';
                    if (!$canNav('inventory_items')) {
                        if ($canNav('inventory_movements')) {
                            $invHref = '/asset/inventory/movements';
                        } elseif ($canNav('inventory_adjustments')) {
                            $invHref = '/asset/inventory/adjustments';
                        } elseif ($canNav('inventory_stocktakes')) {
                            $invHref = '/asset/inventory/stocktakes';
                        }
                    }
                    $isInvActive = str_starts_with($activeNav, 'inventory');
                    ?>
                    <a class="ad-tree-link<?= $isInvActive ? ' is-active' : '' ?>" href="<?= $e($invHref) ?>"<?= $isInvActive ? ' aria-current="page"' : '' ?>>
                        <span><?= $te('assets.nav_inventory') ?></span>
                    </a>
                    <?php endif; ?>
                    <?php if ($canNav('procurement')): ?>
                    <?php
                    $procHref = '/asset/procurement';
                    if (!$canNav('procurement_requests')) {
                        if ($canNav('procurement_orders')) {
                            $procHref = '/asset/procurement/orders';
                        } elseif ($canNav('procurement_receipts')) {
                            $procHref = '/asset/procurement/receipts';
                        } elseif ($canNav('procurement_suppliers')) {
                            $procHref = '/asset/procurement/suppliers';
                        }
                    }
                    $isProcActive = str_starts_with($activeNav, 'procurement');
                    ?>
                    <a class="ad-tree-link<?= $isProcActive ? ' is-active' : '' ?>" href="<?= $e($procHref) ?>"<?= $isProcActive ? ' aria-current="page"' : '' ?>>
                        <span><?= $te('assets.nav_procurement') ?></span>
                    </a>
                    <?php endif; ?>
                    <?php if ($canNav('locations')): ?>
                    <a class="ad-tree-link<?= $activeNav === 'locations' ? ' is-active' : '' ?>" href="/asset/locations"<?= $activeNav === 'locations' ? ' aria-current="page"' : '' ?>>
                        <span><?= $te('assets.nav_locations') ?></span>
                    </a>
                    <?php endif; ?>
                    <?php if ($canNav('asset_reports')): ?>
                    <a class="ad-tree-link<?= $activeNav === 'asset_reports' ? ' is-active' : '' ?>" href="/asset/reports?group=assets"<?= $activeNav === 'asset_reports' ? ' aria-current="page"' : '' ?>>
                        <span><?= $te('assets.nav_asset_reports') ?></span>
                    </a>
                    <?php endif; ?>
                </div>
            </div>

            <?php if ($canNav('approvals')): ?>
            <a class="ad-nav-link<?= $activeNav === 'approvals' ? ' is-active' : '' ?>" href="/asset/approvals"<?= $activeNav === 'approvals' ? ' aria-current="page"' : '' ?>>
                <svg aria-hidden="true"><use href="<?= $iconSprite ?>#check-square"></use></svg>
                <span><?= $te('assets.nav_approvals') ?></span>
                <?php if ($pendingApprovalsCount > 0): ?>
                    <span class="ad-nav-badge" aria-label="<?= $te('assets.nav_pending_approvals_aria', ['count' => (int) $pendingApprovalsCount]) ?>"><?= number_format($pendingApprovalsCount) ?></span>
                <?php endif; ?>
            </a>
            <?php endif; ?>

            <?php if ($canNav('reports')): ?>
            <a class="ad-nav-link<?= $activeNav === 'reports' ? ' is-active' : '' ?>" href="/asset/reports"<?= $activeNav === 'reports' ? ' aria-current="page"' : '' ?>>
                <svg aria-hidden="true"><use href="<?= $iconSprite ?>#chart"></use></svg>
                <span><?= $te('assets.nav_reports') ?></span>
            </a>
            <?php endif; ?>

            <p class="ad-group-label ad-group-divider"><?= $te('assets.group_workspace') ?></p>

            <?php if ($canNav('audit')): ?>
            <a class="ad-nav-link<?= $activeNav === 'audit' ? ' is-active' : '' ?>" href="/asset/audit"<?= $activeNav === 'audit' ? ' aria-current="page"' : '' ?>>
                <svg aria-hidden="true"><use href="<?= $iconSprite ?>#history"></use></svg>
                <span><?= $te('assets.nav_activity_audit') ?></span>
            </a>
            <?php endif; ?>

            <?php if ($canNav('documents')): ?>
            <a class="ad-nav-link<?= $activeNav === 'documents' ? ' is-active' : '' ?>" href="/asset/documents"<?= $activeNav === 'documents' ? ' aria-current="page"' : '' ?>>
                <svg aria-hidden="true"><use href="<?= $iconSprite ?>#folder"></use></svg>
                <span><?= $te('assets.nav_document_centre') ?></span>
            </a>
            <?php endif; ?>

            <?php if ($canNav('numbering')): ?>
            <a class="ad-nav-link<?= $activeNav === 'numbering' ? ' is-active' : '' ?>" href="/asset/numbering"<?= $activeNav === 'numbering' ? ' aria-current="page"' : '' ?>>
                <svg aria-hidden="true"><use href="<?= $iconSprite ?>#hash"></use></svg>
                <span><?= $te('assets.nav_numbering') ?></span>
            </a>
            <?php endif; ?>

            <?php if ($canNav('settings')): ?>
            <a class="ad-nav-link<?= $activeNav === 'settings' ? ' is-active' : '' ?>" href="/asset/settings"<?= $activeNav === 'settings' ? ' aria-current="page"' : '' ?>>
                <svg aria-hidden="true"><use href="<?= $iconSprite ?>#settings"></use></svg>
                <span><?= $te('assets.nav_settings') ?></span>
            </a>
            <?php endif; ?>
        </nav>

        <div class="ad-sidebar-footer">
            <div class="ad-dept-card">
                <span class="ad-dept-icon" aria-hidden="true">
                    <svg aria-hidden="true"><use href="<?= $iconSprite ?>#box"></use></svg>
                </span>
                <span class="ad-dept-copy">
                    <small><?= $te('assets.dept_card_label') ?></small>
                    <strong><?= $te('common.brand_asset_inventory') ?></strong>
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
                <label for="ad-nav-toggle" class="ad-menu-btn" aria-label="<?= $te('common.open_nav') ?>">
                    <svg aria-hidden="true"><use href="<?= $iconSprite ?>#menu"></use></svg>
                </label>
                <nav class="ad-breadcrumb" aria-label="<?= $te('common.breadcrumb_aria') ?>">
                    <svg class="ad-crumb-home" aria-hidden="true"><use href="<?= $iconSprite ?>#home"></use></svg>
                    <?php $lastIndex = count($breadcrumbs) - 1; ?>
                    <?php foreach ($breadcrumbs as $index => $crumb): ?>
                        <?php if ($index > 0): ?><span class="ad-crumb-sep" aria-hidden="true">/</span><?php endif; ?>
                        <?php if ($index === $lastIndex): ?>
                            <strong aria-current="page"><?= $e($crumb['label']) ?></strong>
                        <?php elseif (is_string($crumb['href'] ?? null) && $crumb['href'] !== '' && ($crumb['href'] !== '/asset/dashboard' || $canNav('dashboard'))): ?>
                            <a href="<?= $e($crumb['href']) ?>"><?= $e($crumb['label']) ?></a>
                        <?php else: ?>
                            <span><?= $e($crumb['label']) ?></span>
                        <?php endif; ?>
                    <?php endforeach; ?>
                </nav>
            </div>

            <div class="ad-topbar-right">
                <?php
                $canGlobalSearch = $canNav('register') || $canNav('locations') || $canNav('categories')
                    || $canNav('custody') || $canNav('maintenance') || $canNav('inventory_items')
                    || $canNav('inventory_movements') || $canNav('procurement_suppliers')
                    || $canNav('procurement_requests') || $canNav('procurement_orders')
                    || $canNav('procurement_receipts') || $canNav('documents');
                ?>
                <?php if ($canGlobalSearch): ?>
                <form method="get" action="/asset/search" class="ad-search-box" role="search" aria-label="<?= $te('assets.search_register_aria') ?>">
                    <svg aria-hidden="true"><use href="<?= $iconSprite ?>#search"></use></svg>
                    <input type="search" name="q" value="<?= isset($searchBarQuery) && is_string($searchBarQuery) ? $e($searchBarQuery) : '' ?>" placeholder="<?= $te('assets.search_topbar_ph') ?>" aria-label="<?= $te('assets.search_assets_aria') ?>" maxlength="120">
                </form>
                <?php endif; ?>
                <a class="ad-topbar-link" href="/asset/notifications"><?= $te('assets.nav_notifications') ?></a>

                <div class="ad-period-chip" title="<?= $te('assets.period_chip_title') ?>">
                    <svg aria-hidden="true"><use href="<?= $iconSprite ?>#calendar"></use></svg>
                    <strong><?= $e($fiscalYearLabel) ?></strong>
                    <span aria-hidden="true">·</span>
                    <span><?= $te('common.active') ?></span>
                </div>

                <?php
                $langToggleCsrf = $csrfToken;
                $langToggleVariant = 'compact';
                $langToggleNext = Locale::currentRequestPath('/asset/dashboard');
                require dirname(__DIR__) . '/components/language-toggle.php';
                ?>

                <div class="ad-top-user">
                    <span class="ad-avatar ad-avatar-sm" aria-hidden="true"><?= $e($initials) ?></span>
                    <span class="ad-top-user-copy">
                        <strong><?= $e($actorDisplay) ?></strong>
                        <small><?= $e($roleLabel) ?></small>
                    </span>
                </div>

                <form method="post" action="/logout" class="ad-logout-form">
                    <input type="hidden" name="_csrf" value="<?= $e($csrfToken) ?>">
                    <button type="submit" class="ad-signout" aria-label="<?= $te('common.sign_out') ?>">
                        <svg aria-hidden="true"><use href="<?= $iconSprite ?>#logout"></use></svg>
                        <span><?= $te('common.sign_out') ?></span>
                    </button>
                </form>
            </div>
        </header>

        <main id="main-content" class="ad-content">
