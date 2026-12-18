<?php

declare(strict_types=1);

use App\Modules\Assets\Application\DTOs\AssetDashboardSnapshot as Snap;
use App\Platform\I18n\Locale;
use App\Platform\I18n\Translator;

/**
 * Asset Dashboard (A-01) — dedicated Asset & Inventory department landing screen.
 *
 * @var Snap $snapshot
 * @var string $actorName
 * @var string $roleLabel
 * @var string $csrfToken
 * @var string $iconSprite
 * @var string $stylesheet
 * @var ?string $i18nStylesheet
 */

$e = static fn(mixed $value): string => htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$t = static fn(string $key, array $params = []): string => Translator::text($key, $params);
$te = static fn(string $key, array $params = []): string => Translator::e($key, $params);
$isAm = Locale::isAmharic();
$locEra = static fn(string $value): string => $isAm ? str_replace('E.C.', 'ዓ.ም.', $value) : $value;
$unit = static fn(int $count, string $oneKey, string $manyKey): string => $t($count === 1 ? $oneKey : $manyKey);
$currency = $t('common.currency');

$makeInitials = static function (string $name): string {
    $out = '';
    foreach (preg_split('/\s+/u', trim($name), -1, PREG_SPLIT_NO_EMPTY) ?: [] as $part) {
        $out .= mb_strtoupper(mb_substr($part, 0, 1, 'UTF-8'), 'UTF-8');
        if (mb_strlen($out, 'UTF-8') >= 2) {
            break;
        }
    }
    return $out !== '' ? $out : 'AM';
};

$actorDisplay = trim($actorName) !== '' ? trim($actorName) : $t('assets.role_asset_manager');
$initials = $makeInitials($actorDisplay);
$fiscalYearLabel = $locEra($snapshot->fiscalYearLabel);
$awaitingTotalCount = ($pendingApprovalsBadge ?? ($snapshot->awaitingCount + $snapshot->pendingInventoryCount));
$pendingApprovalsCount = (!isset($navPerms) || !is_array($navPerms) || !empty($navPerms['approvals']))
    ? $awaitingTotalCount
    : 0;

$nbvShareOfCost = Snap::percent($snapshot->totalNbvCents, $snapshot->totalCostCents);
$depShareOfCost = Snap::percent($snapshot->totalDepreciationCents, $snapshot->totalCostCents);
$inServicePct = Snap::percent($snapshot->inServiceCount, $snapshot->totalAssets);
$underRepairPct = Snap::percent($snapshot->underRepairCount, $snapshot->totalAssets);
$retiredPct = Snap::percent($snapshot->retiredCount, $snapshot->totalAssets);

$maxCategoryNbv = 0;
foreach ($snapshot->categories as $cat) {
    if ($cat['nbv_cents'] > $maxCategoryNbv) {
        $maxCategoryNbv = $cat['nbv_cents'];
    }
}

$periodLabels = [
    Snap::PERIOD_MONTH => $t('assets.period_month'),
    Snap::PERIOD_YEAR => $t('assets.period_year'),
    Snap::PERIOD_ALL => $t('assets.period_all'),
];

$eventMeta = static function (string $type) use ($t): array {
    return match ($type) {
        'service' => ['icon' => 'truck', 'tone' => 'teal', 'label' => $t('assets.ev_service')],
        'custody' => ['icon' => 'users', 'tone' => 'blue', 'label' => $t('assets.ev_custody')],
        'disposal' => ['icon' => 'archive', 'tone' => 'amber', 'label' => $t('assets.ev_disposal')],
        'repair' => ['icon' => 'wrench', 'tone' => 'red', 'label' => $t('assets.ev_repair')],
        'retire' => ['icon' => 'archive', 'tone' => 'slate', 'label' => $t('assets.ev_retire')],
        'import' => ['icon' => 'layers', 'tone' => 'green', 'label' => $t('assets.ev_register')],
        'update' => ['icon' => 'edit', 'tone' => 'slate', 'label' => $t('assets.ev_update')],
        default => ['icon' => 'monitor', 'tone' => 'green', 'label' => $t('assets.ev_register')],
    };
};

$awaitingSummaryText = $snapshot->awaitingSummary;
if ($isAm && $snapshot->awaitingRequests !== []) {
    $parts = [];
    foreach (array_slice($snapshot->awaitingRequests, 0, 2) as $req) {
        $typeKey = 'assets.req_type_' . $req['request_type'];
        $typeLabel = $t($typeKey);
        if ($typeLabel === $typeKey) {
            $typeLabel = $req['request_type'];
        }
        $chunk = $req['reference_code'] . ' ' . $typeLabel;
        if ($req['amount_cents'] !== null) {
            $chunk .= ' · ' . Snap::formatMoney($req['amount_cents']) . ' ' . $currency;
        }
        $parts[] = $chunk;
    }
    $awaitingSummaryText = implode(' · ', $parts);
}

$pageTitle = $t('assets.dash_title');
$pageDescription = $t('assets.dash_desc');
$activeNav = 'dashboard';
$extraStylesheet = null;
$breadcrumbs = [
    ['label' => $t('common.brand_name'), 'href' => '/asset/dashboard'],
    ['label' => $t('assets.nav_assets_inventory'), 'href' => null],
    ['label' => $t('assets.nav_fixed_assets'), 'href' => null],
    ['label' => $t('assets.dash_title'), 'href' => null],
];

require dirname(__DIR__) . '/layouts/asset-shell-start.php';
?>
            <section class="ad-heading" aria-labelledby="ad-page-title">
                <p class="ad-eyebrow"><span class="ad-eyebrow-rule" aria-hidden="true"></span><?= $te('assets.dash_eyebrow') ?></p>
                <h1 id="ad-page-title"><?= $te('assets.dash_title') ?></h1>
                <p class="ad-subtitle">
                    <?= $te('assets.dash_subtitle_lead') ?>
                    <?= $te('assets.dash_subtitle_nbv') ?> <strong><?= $e(Snap::formatMoney($snapshot->totalNbvCents)) ?> <?= $e($currency) ?></strong> <?= $te('assets.dash_subtitle_across') ?>
                    <strong><?= number_format($snapshot->totalAssets) ?></strong> <?= $e($unit($snapshot->totalAssets, 'assets.registered_asset_one', 'assets.registered_asset_many')) ?>.
                </p>

                <div class="ad-action-bar">
                    <form method="get" action="/asset/dashboard" class="ad-period-form" aria-label="<?= $te('assets.period_form_aria') ?>">
                        <span class="ad-period-tag"><?= $te('assets.period_tag') ?></span>
                        <label for="ad-period-select" class="ad-sr-only"><?= $te('assets.period_select_label') ?></label>
                        <span class="ad-period-input">
                            <svg aria-hidden="true"><use href="<?= $iconSprite ?>#calendar"></use></svg>
                            <select id="ad-period-select" name="period">
                                <?php foreach ($periodLabels as $key => $label): ?>
                                    <option value="<?= $e($key) ?>"<?= $snapshot->period === $key ? ' selected' : '' ?>><?= $e($label) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </span>
                        <button type="submit" class="ad-period-apply"><?= $te('common.apply') ?></button>
                    </form>

                    <?php $dashCan = static fn (string $k): bool => !isset($navPerms) || !is_array($navPerms) || !empty($navPerms[$k]); ?>
                    <?php if ($dashCan('register_create')): ?>
                    <a class="ad-btn ad-btn-primary" href="/asset/register/new">
                        <svg aria-hidden="true"><use href="<?= $iconSprite ?>#plus"></use></svg>
                        <span><?= $te('assets.btn_register_asset') ?></span>
                    </a>
                    <?php endif; ?>

                    <?php if ($dashCan('procurement_requests_create')): ?>
                    <a class="ad-btn ad-btn-secondary" href="/asset/procurement/requests?panel=new">
                        <svg aria-hidden="true"><use href="<?= $iconSprite ?>#shopping-cart"></use></svg>
                        <span><?= $te('assets.btn_purchase_request') ?></span>
                    </a>
                    <?php endif; ?>

                    <?php if ($dashCan('register')): ?>
                    <a class="ad-btn ad-btn-ghost" href="/asset/register">
                        <svg aria-hidden="true"><use href="<?= $iconSprite ?>#monitor"></use></svg>
                        <span><?= $te('assets.btn_asset_register') ?></span>
                        <svg class="ad-btn-arrow" aria-hidden="true"><use href="<?= $iconSprite ?>#arrow-right"></use></svg>
                    </a>
                    <?php endif; ?>
                </div>
            </section>

            <?php if (!$snapshot->schemaReady): ?>
                <div class="ad-banner ad-banner-warn" role="status">
                    <svg aria-hidden="true"><use href="<?= $iconSprite ?>#alert"></use></svg>
                    <div>
                        <strong><?= $te('assets.schema_warn_title') ?></strong>
                        <span><?= $te('assets.schema_warn_body') ?></span>
                    </div>
                </div>
            <?php endif; ?>

            <section class="ad-kpi-grid" aria-label="<?= $te('assets.kpi_aria') ?>">
                <article class="ad-kpi-card ad-kpi-hero">
                    <div class="ad-kpi-head">
                        <span><?= $te('assets.kpi_nbv') ?></span>
                        <span class="ad-kpi-icon is-hero" aria-hidden="true">
                            <svg aria-hidden="true"><use href="<?= $iconSprite ?>#monitor"></use></svg>
                        </span>
                    </div>
                    <div class="ad-kpi-value">
                        <strong><?= $e(Snap::formatWholeOrMoney($snapshot->totalNbvCents)) ?></strong>
                        <span class="ad-kpi-unit"><?= $e($currency) ?></span>
                    </div>
                    <p class="ad-kpi-sub">
                        <?php if ($snapshot->totalAssets > 0): ?>
                            <?= number_format($snapshot->totalAssets) ?> <?= $e($unit($snapshot->totalAssets, 'assets.asset_one', 'assets.asset_many')) ?> ·
                            <strong><?= $e(Snap::formatPercent($nbvShareOfCost)) ?></strong> <?= $te('assets.kpi_of_acq_cost') ?>
                        <?php else: ?>
                            <?= $te('assets.kpi_nbv_empty') ?>
                        <?php endif; ?>
                    </p>
                    <svg class="ad-kpi-spark" viewBox="0 0 110 28" aria-hidden="true">
                        <path d="M2 24 C28 22, 54 19, 108 6" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"/>
                    </svg>
                </article>

                <article class="ad-kpi-card">
                    <div class="ad-kpi-head">
                        <span><?= $te('assets.kpi_acq_cost') ?></span>
                        <span class="ad-kpi-icon is-blue" aria-hidden="true">
                            <svg aria-hidden="true"><use href="<?= $iconSprite ?>#wallet"></use></svg>
                        </span>
                    </div>
                    <div class="ad-kpi-value">
                        <strong><?= $e(Snap::formatWholeOrMoney($snapshot->totalCostCents)) ?></strong>
                        <span class="ad-kpi-unit"><?= $e($currency) ?></span>
                    </div>
                    <p class="ad-kpi-sub">
                        <?php if ($snapshot->totalCostCents > 0): ?>
                            <?= $te('assets.kpi_dep_to_date') ?> <?= $e(Snap::formatWholeOrMoney($snapshot->totalDepreciationCents)) ?> ·
                            <strong><?= $e(Snap::formatPercent($depShareOfCost)) ?></strong>
                        <?php else: ?>
                            <?= $te('assets.kpi_dep_to_date') ?> 0 · <strong>0.0%</strong>
                        <?php endif; ?>
                    </p>
                </article>

                <article class="ad-kpi-card">
                    <div class="ad-kpi-head">
                        <span><?= $te('assets.status_in_service') ?></span>
                        <span class="ad-kpi-icon is-teal" aria-hidden="true">
                            <svg aria-hidden="true"><use href="<?= $iconSprite ?>#check-circle"></use></svg>
                        </span>
                    </div>
                    <div class="ad-kpi-value">
                        <strong><?= number_format($snapshot->inServiceCount) ?></strong>
                        <span class="ad-kpi-unit"><?= $te('assets.kpi_of_total', ['total' => number_format($snapshot->totalAssets)]) ?></span>
                    </div>
                    <p class="ad-kpi-sub">
                        <?= $te('assets.kpi_in_service_sub', [
                            'repair' => number_format($snapshot->underRepairCount),
                            'retired' => number_format($snapshot->retiredCount),
                        ]) ?>
                    </p>
                </article>

                <article class="ad-kpi-card">
                    <div class="ad-kpi-head">
                        <span><?= $te('assets.kpi_awaiting') ?></span>
                        <span class="ad-kpi-icon is-amber" aria-hidden="true">
                            <svg aria-hidden="true"><use href="<?= $iconSprite ?>#clock"></use></svg>
                        </span>
                    </div>
                    <?php $kpiAwaitingNum = $dashCan('approvals') ? $awaitingTotalCount : $snapshot->awaitingCount; ?>
                    <div class="ad-kpi-value">
                        <strong><?= number_format($kpiAwaitingNum) ?></strong>
                        <span class="ad-kpi-unit"><?= $e($unit($kpiAwaitingNum, 'assets.request_one', 'assets.request_many')) ?></span>
                    </div>
                    <p class="ad-kpi-sub">
                        <?php
                        $awaitSubBits = [];
                        if ($awaitingSummaryText !== null) {
                            $awaitSubBits[] = $awaitingSummaryText;
                        }
                        if ($snapshot->pendingInventoryCount > 0) {
                            $awaitSubBits[] = $t('assets.kpi_awaiting_inv_sub', ['count' => number_format($snapshot->pendingInventoryCount)]);
                        }
                        ?>
                        <?php if ($awaitSubBits !== []): ?>
                            <?= $e(implode(' · ', $awaitSubBits)) ?>
                        <?php else: ?>
                            <?= $te('assets.kpi_awaiting_empty') ?>
                        <?php endif; ?>
                    </p>
                </article>
            </section>

            <section class="ad-row-2" aria-label="<?= $te('assets.row2_aria') ?>">
                <article class="ad-card">
                    <header class="ad-card-head">
                        <div>
                            <h2><?= $te('assets.nbv_by_cat_title') ?></h2>
                            <p class="ad-card-sub">
                                <?= $te('assets.nbv_by_cat_sub', [
                                    'fy' => $fiscalYearLabel,
                                    'amount' => Snap::formatMoney($snapshot->totalNbvCents),
                                    'count' => number_format($snapshot->activeCategoryCount),
                                    'unit' => $unit($snapshot->activeCategoryCount, 'assets.category_one', 'assets.category_many'),
                                ]) ?>
                            </p>
                        </div>
                        <a class="ad-inline-link" href="/asset/register"><?= $te('assets.link_asset_register') ?></a>
                    </header>

                    <div class="ad-card-body">
                        <?php if ($snapshot->categories === []): ?>
                            <div class="ad-empty">
                                <span class="ad-empty-icon" aria-hidden="true"><svg aria-hidden="true"><use href="<?= $iconSprite ?>#layers"></use></svg></span>
                                <strong><?= $te('assets.cat_empty_title') ?></strong>
                                <p><?= $te('assets.cat_empty_body') ?></p>
                            </div>
                        <?php else: ?>
                            <ul class="ad-cat-list">
                                <?php foreach ($snapshot->categories as $index => $cat): ?>
                                    <?php
                                    $barWidth = $maxCategoryNbv > 0
                                        ? Snap::widthClass($cat['nbv_cents'], $maxCategoryNbv)
                                        : 'ad-w-0';
                                    $barColor = Snap::colorClass($cat['color_index'] >= 0 ? $cat['color_index'] : $index);
                                    ?>
                                    <li class="ad-cat-item">
                                        <div class="ad-cat-meta">
                                            <span class="ad-cat-name">
                                                <strong><?= $e($cat['name']) ?></strong>
                                                <small><?= number_format($cat['asset_count']) ?> <?= $e($unit($cat['asset_count'], 'assets.asset_one', 'assets.asset_many')) ?></small>
                                            </span>
                                            <span class="ad-cat-val ad-num">
                                                <strong><?= $e(Snap::formatWholeOrMoney($cat['nbv_cents'])) ?></strong>
                                                <small>· <?= $e(Snap::formatPercent($cat['share_percent'])) ?></small>
                                            </span>
                                        </div>
                                        <div class="ad-bar-track" aria-hidden="true">
                                            <span class="ad-bar-fill <?= $e($barColor) ?> <?= $e($barWidth) ?>"></span>
                                        </div>
                                    </li>
                                <?php endforeach; ?>
                            </ul>
                        <?php endif; ?>
                    </div>

                    <footer class="ad-card-foot">
                        <span><?= $te('assets.cat_foot_note') ?></span>
                        <?php if ($dashCan('asset_reports')): ?>
                            <a class="ad-inline-link" href="/asset/reports"><?= $te('assets.link_asset_report') ?></a>
                        <?php endif; ?>
                    </footer>
                </article>

                <article class="ad-card ad-card-self">
                    <header class="ad-card-head ad-card-head-line">
                        <h2><?= $te('assets.op_state_title') ?></h2>
                        <span class="ad-head-count ad-num"><?= number_format($snapshot->totalAssets) ?> <?= $e($unit($snapshot->totalAssets, 'assets.asset_one', 'assets.asset_many')) ?></span>
                    </header>

                    <div class="ad-card-body">
                        <div class="ad-state-list">
                            <div class="ad-state-item">
                                <div class="ad-state-meta">
                                    <span><?= $te('assets.status_in_service') ?></span>
                                    <span class="ad-num"><strong><?= number_format($snapshot->inServiceCount) ?></strong> <small><?= $e(Snap::formatPercent($inServicePct)) ?></small></span>
                                </div>
                                <div class="ad-bar-track is-thin" aria-hidden="true">
                                    <span class="ad-bar-fill ad-c-4 <?= $e(Snap::widthClass($snapshot->inServiceCount, $snapshot->totalAssets)) ?>"></span>
                                </div>
                            </div>

                            <div class="ad-state-item">
                                <div class="ad-state-meta">
                                    <span><?= $te('assets.status_under_repair') ?></span>
                                    <span class="ad-num"><strong><?= number_format($snapshot->underRepairCount) ?></strong> <small><?= $e(Snap::formatPercent($underRepairPct)) ?></small></span>
                                </div>
                                <div class="ad-bar-track is-thin" aria-hidden="true">
                                    <span class="ad-bar-fill ad-c-2 <?= $e(Snap::widthClass($snapshot->underRepairCount, $snapshot->totalAssets)) ?>"></span>
                                </div>
                            </div>

                            <div class="ad-state-item">
                                <div class="ad-state-meta">
                                    <span><?= $te('assets.status_retired') ?></span>
                                    <span class="ad-num"><strong><?= number_format($snapshot->retiredCount) ?></strong> <small><?= $e(Snap::formatPercent($retiredPct)) ?></small></span>
                                </div>
                                <div class="ad-bar-track is-thin" aria-hidden="true">
                                    <span class="ad-bar-fill ad-c-slate-soft <?= $e(Snap::widthClass($snapshot->retiredCount, $snapshot->totalAssets)) ?>"></span>
                                </div>
                            </div>
                        </div>

                        <dl class="ad-facts">
                            <div class="ad-fact-row">
                                <dt><?= $te('assets.fact_register_opened') ?></dt>
                                <dd class="ad-num"><?= $snapshot->registerOpenedLabel !== null ? $e($locEra($snapshot->registerOpenedLabel)) : $te('assets.fact_not_opened') ?></dd>
                            </div>
                            <div class="ad-fact-row">
                                <dt><?= $te('assets.fact_last_issued') ?></dt>
                                <dd class="ad-num"><?= $snapshot->lastIssuedLabel !== null ? $e($locEra($snapshot->lastIssuedLabel)) : $te('assets.fact_none_issued') ?></dd>
                            </div>
                            <div class="ad-fact-row">
                                <dt><?= $te('assets.fact_next_number') ?></dt>
                                <dd class="ad-num ad-mono"><?= $e($snapshot->nextAssetNumber) ?></dd>
                            </div>
                            <div class="ad-fact-row">
                                <dt><?= $te('assets.fact_fully_dep') ?></dt>
                                <dd>
                                    <?php if ($snapshot->fullyDepreciatedCount === 0): ?>
                                        <?= $te('assets.fact_zero_assets') ?>
                                    <?php else: ?>
                                        <?= number_format($snapshot->fullyDepreciatedCount) ?> <?= $e($unit($snapshot->fullyDepreciatedCount, 'assets.asset_one', 'assets.asset_many')) ?>
                                    <?php endif; ?>
                                </dd>
                            </div>
                        </dl>
                    </div>
                </article>
            </section>

            <section class="ad-row-3" aria-label="<?= $te('assets.row3_aria') ?>">
                <article class="ad-card">
                    <header class="ad-card-head ad-card-head-line">
                        <h2><?= $te('assets.recent_activity_title') ?></h2>
                        <a class="ad-inline-link" href="/asset/register"><?= $te('assets.link_asset_register') ?></a>
                    </header>

                    <?php if ($snapshot->recentEvents === []): ?>
                        <div class="ad-card-body">
                            <div class="ad-empty is-compact">
                                <span class="ad-empty-icon" aria-hidden="true"><svg aria-hidden="true"><use href="<?= $iconSprite ?>#history"></use></svg></span>
                                <strong><?= $te($snapshot->period !== Snap::PERIOD_ALL ? 'assets.recent_empty_period' : 'assets.recent_empty_all') ?></strong>
                                <p><?= $te('assets.recent_empty_body') ?></p>
                            </div>
                        </div>
                    <?php else: ?>
                        <ul class="ad-feed">
                            <?php foreach ($snapshot->recentEvents as $event): ?>
                                <?php
                                $meta = $eventMeta($event['event_type']);
                                $details = array_values(array_filter([
                                    $event['asset_number'],
                                    $event['reference_code'],
                                    $locEra((string) $event['occurred_ec']),
                                    $event['actor_name'],
                                ], static fn(?string $v): bool => $v !== null && $v !== '' && $v !== '—'));
                                ?>
                                <li class="ad-feed-row">
                                    <span class="ad-row-icon is-<?= $e($meta['tone']) ?>" aria-hidden="true">
                                        <svg aria-hidden="true"><use href="<?= $iconSprite ?>#<?= $e($meta['icon']) ?>"></use></svg>
                                    </span>
                                    <div class="ad-feed-copy">
                                        <strong><?= $e($event['title']) ?></strong>
                                        <small><?= $e(implode(' · ', $details)) ?></small>
                                    </div>
                                    <div class="ad-feed-end ad-num">
                                        <strong><?= $event['amount_cents'] !== null ? $e(Snap::formatMoney($event['amount_cents'])) : '—' ?></strong>
                                        <small><?= $e($meta['label']) ?></small>
                                    </div>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    <?php endif; ?>

                    <footer class="ad-card-foot">
                        <span><?= $te('assets.recent_foot_note') ?></span>
                        <?php if ($canNav('audit')): ?>
                            <a class="ad-inline-link" href="/asset/audit?tab=activity"><?= $te('assets.link_all_activity') ?></a>
                        <?php endif; ?>
                    </footer>
                </article>

                <article class="ad-card ad-card-self">
                    <header class="ad-card-head ad-card-head-line">
                        <h2><?= $te('assets.kpi_awaiting') ?></h2>
                        <span class="ad-pill <?= $kpiAwaitingNum > 0 ? 'is-amber' : 'is-slate' ?>">
                            <i aria-hidden="true"></i><?= number_format($kpiAwaitingNum) ?> <?= $e($unit($kpiAwaitingNum, 'assets.request_one', 'assets.request_many')) ?>
                        </span>
                    </header>

                    <?php if ($snapshot->awaitingRequests === []): ?>
                        <div class="ad-card-body">
                            <div class="ad-empty is-compact">
                                <span class="ad-empty-icon" aria-hidden="true"><svg aria-hidden="true"><use href="<?= $iconSprite ?>#check-circle"></use></svg></span>
                                <strong><?= $te('assets.awaiting_empty_title') ?></strong>
                                <p><?= $te('assets.awaiting_empty_body') ?></p>
                            </div>
                        </div>
                    <?php else: ?>
                        <ul class="ad-feed">
                            <?php foreach ($snapshot->awaitingRequests as $req): ?>
                                <?php
                                $reqIcon = match ($req['request_type']) {
                                    'purchase' => ['icon' => 'shopping-cart', 'tone' => 'slate'],
                                    'custody' => ['icon' => 'users', 'tone' => 'blue'],
                                    'maintenance' => ['icon' => 'wrench', 'tone' => 'red'],
                                    default => ['icon' => 'archive', 'tone' => 'amber'],
                                };
                                $subParts = array_values(array_filter([
                                    $req['reference_code'],
                                    Translator::message((string) $req['age_label']),
                                    $req['stage_label'] !== null ? $t('assets.awaiting_stage', ['stage' => Translator::message($req['stage_label'])]) : null,
                                ], static fn(?string $v): bool => $v !== null && $v !== ''));
                                ?>
                                <li class="ad-feed-row">
                                    <span class="ad-row-icon is-<?= $e($reqIcon['tone']) ?>" aria-hidden="true">
                                        <svg aria-hidden="true"><use href="<?= $iconSprite ?>#<?= $e($reqIcon['icon']) ?>"></use></svg>
                                    </span>
                                    <div class="ad-feed-copy">
                                        <strong><?= $e($req['title']) ?></strong>
                                        <small><?= $e(implode(' · ', $subParts)) ?></small>
                                    </div>
                                    <div class="ad-feed-end ad-num">
                                        <strong><?= $req['amount_cents'] !== null ? $e(Snap::formatWholeOrMoney($req['amount_cents'])) . ' ' . $e($currency) : '—' ?></strong>
                                    </div>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    <?php endif; ?>

                    <footer class="ad-card-foot">
                        <span><?= $te('assets.urgent_count', ['count' => number_format($snapshot->urgentAwaitingCount)]) ?></span>
                        <?php if ($dashCan('approvals')): ?>
                        <a class="ad-inline-link" href="/asset/approvals"><?= $te('assets.link_approval_inbox') ?></a>
                        <?php endif; ?>
                    </footer>
                </article>

                <article class="ad-card ad-card-self">
                    <header class="ad-card-head ad-card-head-line">
                        <h2><?= $te('assets.pipeline_title') ?></h2>
                    </header>

                    <?php if ($snapshot->pipelineAdditions === []): ?>
                        <div class="ad-card-body">
                            <div class="ad-empty is-compact">
                                <span class="ad-empty-icon" aria-hidden="true"><svg aria-hidden="true"><use href="<?= $iconSprite ?>#shopping-cart"></use></svg></span>
                                <strong><?= $te('assets.pipeline_empty_title') ?></strong>
                                <p><?= $te('assets.pipeline_empty_body') ?></p>
                            </div>
                        </div>
                    <?php else: ?>
                        <ul class="ad-feed">
                            <?php foreach ($snapshot->pipelineAdditions as $item): ?>
                                <?php
                                $isApproved = $item['status'] === 'approved';
                                $sub = $item['summary'] !== null
                                    ? $item['summary'] . ' · ' . $locEra((string) $item['submitted_ec'])
                                    : $t($isApproved ? 'assets.pipeline_since_approved' : 'assets.pipeline_since_pending', [
                                        'ref' => $item['reference_code'],
                                        'date' => $locEra((string) $item['submitted_ec']),
                                    ]);
                                ?>
                                <li class="ad-feed-row">
                                    <span class="ad-row-icon is-<?= $isApproved ? 'blue' : 'amber' ?>" aria-hidden="true">
                                        <svg aria-hidden="true"><use href="<?= $iconSprite ?>#<?= $isApproved ? 'shopping-cart' : 'receipt' ?>"></use></svg>
                                    </span>
                                    <div class="ad-feed-copy">
                                        <strong><?= $e($item['title']) ?></strong>
                                        <small><?= $e($sub) ?></small>
                                    </div>
                                    <div class="ad-feed-end ad-num">
                                        <?php if ($isApproved): ?>
                                            <span class="ad-pill is-green"><?= $te('assets.req_status_approved') ?></span>
                                        <?php elseif ($item['amount_cents'] !== null): ?>
                                            <strong><?= $e(Snap::formatWholeOrMoney($item['amount_cents'])) ?> <?= $e($currency) ?></strong>
                                        <?php else: ?>
                                            <strong>—</strong>
                                        <?php endif; ?>
                                    </div>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    <?php endif; ?>

                    <footer class="ad-card-foot ad-card-foot-wrap">
                        <span><?= $te('assets.pipeline_foot_before') ?> <strong class="ad-mono"><?= $e($snapshot->nextAssetNumber) ?></strong>.</span>
                    </footer>
                </article>
            </section>

            <section class="ad-card ad-card-block" aria-labelledby="ad-numbers-title">
                <header class="ad-card-head">
                    <div>
                        <h2 id="ad-numbers-title"><?= $te('assets.numbers_title') ?></h2>
                        <p class="ad-card-sub"><?= $te('assets.numbers_sub') ?></p>
                    </div>
                </header>

                <div class="ad-table-wrap">
                    <table class="ad-table">
                        <thead>
                            <tr>
                                <th scope="col"><?= $te('assets.col_category') ?></th>
                                <th scope="col" class="ad-col-num"><?= $te('assets.col_assets') ?></th>
                                <th scope="col" class="ad-col-num"><?= $te('assets.col_acq_cost') ?></th>
                                <th scope="col" class="ad-col-num"><?= $te('assets.col_dep_to_date') ?></th>
                                <th scope="col" class="ad-col-num"><?= $te('assets.col_nbv') ?></th>
                                <th scope="col" class="ad-col-num"><?= $te('assets.col_share_nbv') ?></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if ($snapshot->categories === []): ?>
                                <tr class="ad-table-empty">
                                    <td colspan="6"><?= $te('assets.numbers_empty') ?></td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($snapshot->categories as $cat): ?>
                                    <tr>
                                        <td class="ad-td-strong"><?= $e($cat['name']) ?></td>
                                        <td class="ad-col-num ad-num"><?= number_format($cat['asset_count']) ?></td>
                                        <td class="ad-col-num ad-num"><?= $e(Snap::formatMoney($cat['cost_cents'])) ?></td>
                                        <td class="ad-col-num ad-num"><?= $e(Snap::formatMoney($cat['depreciation_cents'])) ?></td>
                                        <td class="ad-col-num ad-num"><?= $e(Snap::formatMoney($cat['nbv_cents'])) ?></td>
                                        <td class="ad-col-num ad-num"><?= $e(Snap::formatPercent($cat['share_percent'])) ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                        <tfoot>
                            <tr>
                                <th scope="row"><?= $te('assets.total_categories', [
                                    'count' => number_format($snapshot->activeCategoryCount),
                                    'unit' => $unit($snapshot->activeCategoryCount, 'assets.category_one', 'assets.category_many'),
                                ]) ?></th>
                                <td class="ad-col-num ad-num"><?= number_format($snapshot->totalAssets) ?></td>
                                <td class="ad-col-num ad-num"><?= $e(Snap::formatMoney($snapshot->totalCostCents)) ?></td>
                                <td class="ad-col-num ad-num"><?= $e(Snap::formatMoney($snapshot->totalDepreciationCents)) ?></td>
                                <td class="ad-col-num ad-num"><?= $e(Snap::formatMoney($snapshot->totalNbvCents)) ?></td>
                                <td class="ad-col-num ad-num"><?= $snapshot->totalNbvCents > 0 ? '100.0%' : '0.0%' ?></td>
                            </tr>
                        </tfoot>
                    </table>
                </div>

                <footer class="ad-card-foot">
                    <span><?= $te('assets.numbers_foot') ?></span>
                </footer>
            </section>

            <section class="ad-card ad-card-block" aria-labelledby="ad-attention-title">
                <header class="ad-card-head ad-card-head-line">
                    <h2 id="ad-attention-title"><?= $te('assets.attention_title') ?></h2>
                    <span class="ad-head-count ad-num">
                        <?= $te('assets.attention_counts', [
                            'disposal' => number_format($snapshot->pendingDisposalCount),
                            'repair' => number_format($snapshot->underRepairCount),
                            'dep' => number_format($snapshot->fullyDepreciatedCount),
                        ]) ?>
                    </span>
                </header>

                <?php if ($snapshot->attentionItems === []): ?>
                    <div class="ad-attention-clear">
                        <svg aria-hidden="true"><use href="<?= $iconSprite ?>#check-circle"></use></svg>
                        <span><?= $te('assets.attention_clear') ?></span>
                    </div>
                <?php else: ?>
                    <ul class="ad-attention-list">
                        <?php foreach ($snapshot->attentionItems as $alert): ?>
                            <li class="ad-attention-row">
                                <span class="ad-att-icon is-<?= $e($alert['tone']) ?>" aria-hidden="true">
                                    <svg aria-hidden="true"><use href="<?= $iconSprite ?>#<?= $e($alert['icon']) ?>"></use></svg>
                                </span>
                                <div class="ad-att-copy">
                                    <strong><?= $e(Translator::message($alert['title'])) ?></strong>
                                    <small><?= $e(Translator::message($alert['detail'])) ?></small>
                                </div>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>

                <footer class="ad-card-foot">
                    <span><?= $te('assets.attention_foot') ?></span>
                    <?php if ($dashCan('approvals')): ?>
                        <a class="ad-inline-link" href="/asset/approvals"><?= $te('assets.link_approval_inbox') ?></a>
                    <?php endif; ?>
                </footer>
            </section>
<?php
$footerLeft = $t('assets.dash_footer_left', [
    'count' => number_format($snapshot->totalAssets),
    'unit' => $unit($snapshot->totalAssets, 'assets.asset_one', 'assets.asset_many'),
    'next' => $snapshot->nextAssetNumber,
]);
$footerRight = $t('assets.dash_footer_right', [
    'gen' => $locEra($snapshot->generatedEc),
    'fy' => $fiscalYearLabel,
]);
require dirname(__DIR__) . '/layouts/asset-shell-end.php';
