<?php

declare(strict_types=1);

use App\Platform\I18n\Translator;
use App\Platform\Reports\Domain\ReportCatalog;

/**
 * Asset Department Reports & Exports Hub (`/asset/reports`, PRD §14).
 * Strict CSP (`script-src 'none'`, zero inline scripts/styles/handlers).
 *
 * @var ?string $group
 * @var array<string, int> $counts
 * @var list<array<string, mixed>> $reports
 * @var int $exportableCount
 * @var int $exportLimit
 * @var int $printLimit
 * @var string $iconSprite
 * @var callable(mixed): string $e
 */
$te = static fn (string $k, array $p = []): string => Translator::e($k, $p);
?>

<section class="ap-head">
    <div class="ap-head-main">
        <div>
            <h1 class="ap-title"><?= $te('reports.hub_title') ?></h1>
            <p class="ap-subtitle"><?= $te('reports.hub_subtitle') ?></p>
        </div>
    </div>
</section>

<section class="ap-kpi-band" aria-label="<?= $te('reports.hub_kpi_aria') ?>">
    <div class="ap-kpi-cell ap-kpi-hero">
        <span class="ap-kpi-label"><?= $te('reports.kpi_available') ?></span>
        <div class="ap-kpi-value"><?= number_format((int) ($counts['all'] ?? 0)) ?></div>
        <span class="ap-kpi-sub"><?= $te('reports.kpi_available_sub') ?></span>
    </div>
    <div class="ap-kpi-cell">
        <span class="ap-kpi-label"><?= $te('reports.group_assets') ?></span>
        <div class="ap-kpi-value"><?= number_format((int) ($counts[ReportCatalog::GROUP_ASSETS] ?? 0)) ?></div>
        <span class="ap-kpi-sub"><?= $te('reports.kpi_group_assets_sub') ?></span>
    </div>
    <div class="ap-kpi-cell">
        <span class="ap-kpi-label"><?= $te('reports.group_inventory') ?></span>
        <div class="ap-kpi-value"><?= number_format((int) ($counts[ReportCatalog::GROUP_INVENTORY] ?? 0)) ?></div>
        <span class="ap-kpi-sub"><?= $te('reports.kpi_group_inv_sub') ?></span>
    </div>
    <div class="ap-kpi-cell">
        <span class="ap-kpi-label"><?= $te('reports.kpi_exportable') ?></span>
        <div class="ap-kpi-value"><?= number_format($exportableCount) ?></div>
        <span class="ap-kpi-sub"><?= $te('reports.kpi_exportable_sub', ['limit' => number_format($exportLimit)]) ?></span>
    </div>
</section>

<nav class="ap-tabs" aria-label="<?= $te('reports.tabs_aria') ?>">
    <a class="ap-tab<?= $group === null ? ' is-active' : '' ?>" href="/asset/reports">
        <?= $te('reports.tab_all') ?> <span class="ap-tab-count"><?= number_format((int) ($counts['all'] ?? 0)) ?></span>
    </a>
    <?php foreach (ReportCatalog::GROUPS as $g): ?>
        <?php if (($counts[$g] ?? 0) > 0): ?>
            <a class="ap-tab<?= $group === $g ? ' is-active' : '' ?>" href="/asset/reports?group=<?= $e($g) ?>">
                <?= $te('reports.group_' . $g) ?> <span class="ap-tab-count"><?= number_format((int) $counts[$g]) ?></span>
            </a>
        <?php endif; ?>
    <?php endforeach; ?>
</nav>

<section class="ap-rpt-grid" aria-label="<?= $te('reports.catalog_aria') ?>">
    <?php foreach ($reports as $rep): ?>
        <?php
        $slug = (string) $rep['slug'];
        $canExp = !empty($rep['can_export']);
        ?>
        <article class="ap-card ap-rpt-card">
            <div class="ap-rpt-card-top">
                <span class="ap-rpt-icon" aria-hidden="true">
                    <svg aria-hidden="true"><use href="<?= $iconSprite ?>#<?= $e($rep['icon']) ?>"></use></svg>
                </span>
                <div class="ap-rpt-badges">
                    <span class="ap-code"><?= $e($rep['code']) ?></span>
                    <span class="ap-pill ap-pill-muted"><?= $te('reports.group_' . (string) $rep['group']) ?></span>
                </div>
            </div>
            <h2 class="ap-rpt-card-title"><?= $te((string) $rep['title_key']) ?></h2>
            <p class="ap-rpt-card-desc"><?= $te((string) $rep['desc_key']) ?></p>
            <div class="ap-rpt-card-meta">
                <span class="ap-pill ap-pill-<?= !empty($rep['supports_date_range']) ? 'info' : 'muted' ?>">
                    <?= $te(!empty($rep['supports_date_range']) ? 'reports.badge_date_filter' : 'reports.badge_snapshot') ?>
                </span>
                <span class="ap-pill ap-pill-<?= $canExp ? 'ok' : 'muted' ?>">
                    <?= $te($canExp ? 'reports.badge_csv_ready' : 'reports.badge_view_only') ?>
                </span>
            </div>
            <div class="ap-rpt-card-actions">
                <a class="ap-btn-sm ap-btn-primary-sm" href="/asset/reports/<?= $e($slug) ?>"><?= $te('reports.btn_open') ?></a>
                <a class="ap-btn-sm" href="/asset/reports/<?= $e($slug) ?>/print" target="_blank" rel="noopener">
                    <svg aria-hidden="true"><use href="<?= $iconSprite ?>#printer"></use></svg>
                    <span><?= $te('reports.btn_print') ?></span>
                </a>
                <?php if ($canExp): ?>
                    <a class="ap-btn-sm" href="/asset/reports/<?= $e($slug) ?>/export">
                        <svg aria-hidden="true"><use href="<?= $iconSprite ?>#download"></use></svg>
                        <span><?= $te('reports.btn_csv') ?></span>
                    </a>
                <?php endif; ?>
            </div>
        </article>
    <?php endforeach; ?>
</section>

<p class="ap-note-muted ap-mt-12"><?= $te('reports.hub_footnote', ['csv' => number_format($exportLimit), 'print' => number_format($printLimit)]) ?></p>
