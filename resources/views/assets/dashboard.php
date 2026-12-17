<?php

declare(strict_types=1);

use App\Modules\Assets\Application\DTOs\AssetDashboardSnapshot as Snap;

/**
 * Asset Dashboard (A-01) — dedicated Asset & Inventory department landing screen.
 *
 * @var Snap $snapshot
 * @var string $actorName
 * @var string $roleLabel
 * @var string $csrfToken
 * @var string $iconSprite
 * @var string $stylesheet
 */

$e = static fn(mixed $value): string => htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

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

$actorDisplay = trim($actorName) !== '' ? trim($actorName) : 'Asset Manager';
$initials = $makeInitials($actorDisplay);
$fiscalYearLabel = $snapshot->fiscalYearLabel;
$pendingApprovalsCount = $snapshot->awaitingCount;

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
    Snap::PERIOD_MONTH => 'This month',
    Snap::PERIOD_YEAR => 'Current year',
    Snap::PERIOD_ALL => 'All time',
];

$eventMeta = static function (string $type): array {
    return match ($type) {
        'service' => ['icon' => 'truck', 'tone' => 'teal', 'label' => 'Service'],
        'custody' => ['icon' => 'users', 'tone' => 'blue', 'label' => 'Custody'],
        'disposal' => ['icon' => 'archive', 'tone' => 'amber', 'label' => 'Disposal'],
        'repair' => ['icon' => 'wrench', 'tone' => 'red', 'label' => 'Repair'],
        'retire' => ['icon' => 'archive', 'tone' => 'slate', 'label' => 'Retired'],
        'import' => ['icon' => 'layers', 'tone' => 'green', 'label' => 'Register'],
        'update' => ['icon' => 'edit', 'tone' => 'slate', 'label' => 'Update'],
        default => ['icon' => 'monitor', 'tone' => 'green', 'label' => 'Register'],
    };
};

$pageTitle = 'Asset Dashboard';
$pageDescription = 'Dedicated Qidus Asset & Inventory department overview: net book value, operational state, category breakdown, activity, and pending decisions.';
$activeNav = 'dashboard';
$extraStylesheet = null;
$breadcrumbs = [
    ['label' => 'Qidus', 'href' => '/assets/dashboard'],
    ['label' => 'Assets & Inventory', 'href' => null],
    ['label' => 'Fixed assets', 'href' => null],
    ['label' => 'Asset Dashboard', 'href' => null],
];

require dirname(__DIR__) . '/layouts/asset-shell-start.php';
?>
            <section class="ad-heading" aria-labelledby="ad-page-title">
                <p class="ad-eyebrow"><span class="ad-eyebrow-rule" aria-hidden="true"></span>ASSET DEPARTMENT · FIXED ASSETS</p>
                <h1 id="ad-page-title">Asset Dashboard</h1>
                <p class="ad-subtitle">
                    What the organization owns, what it is worth and what is waiting on a decision.
                    Net book value <strong><?= $e(Snap::formatMoney($snapshot->totalNbvCents)) ?> ETB</strong> across
                    <strong><?= number_format($snapshot->totalAssets) ?></strong> <?= $snapshot->totalAssets === 1 ? 'registered asset' : 'registered assets' ?>.
                </p>

                <div class="ad-action-bar">
                    <form method="get" action="/assets/dashboard" class="ad-period-form" aria-label="Filter recent activity period">
                        <span class="ad-period-tag">PERIOD</span>
                        <label for="ad-period-select" class="ad-sr-only">Activity period</label>
                        <span class="ad-period-input">
                            <svg aria-hidden="true"><use href="<?= $iconSprite ?>#calendar"></use></svg>
                            <select id="ad-period-select" name="period">
                                <?php foreach ($periodLabels as $key => $label): ?>
                                    <option value="<?= $e($key) ?>"<?= $snapshot->period === $key ? ' selected' : '' ?>><?= $e($label) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </span>
                        <button type="submit" class="ad-period-apply">Apply</button>
                    </form>

                    <span class="ad-btn ad-btn-primary is-disabled" aria-disabled="true" title="Asset registration screen (A-03) will be added next">
                        <svg aria-hidden="true"><use href="<?= $iconSprite ?>#plus"></use></svg>
                        <span>Register asset</span>
                    </span>

                    <span class="ad-btn ad-btn-secondary is-disabled" aria-disabled="true" title="Purchase request screen (A-18) will be added next">
                        <svg aria-hidden="true"><use href="<?= $iconSprite ?>#shopping-cart"></use></svg>
                        <span>Purchase request</span>
                    </span>

                    <span class="ad-btn ad-btn-ghost is-disabled" aria-disabled="true" title="Asset register screen (A-02) will be added next">
                        <svg aria-hidden="true"><use href="<?= $iconSprite ?>#monitor"></use></svg>
                        <span>Asset register</span>
                        <svg class="ad-btn-arrow" aria-hidden="true"><use href="<?= $iconSprite ?>#arrow-right"></use></svg>
                    </span>
                </div>
            </section>

            <?php if (!$snapshot->schemaReady): ?>
                <div class="ad-banner ad-banner-warn" role="status">
                    <svg aria-hidden="true"><use href="<?= $iconSprite ?>#alert"></use></svg>
                    <div>
                        <strong>Asset register base schema is not ready yet.</strong>
                        <span>Tables have not been created in this database yet. Numbers below remain zero until the 1.2.0 upgrade or Asset migration finishes.</span>
                    </div>
                </div>
            <?php endif; ?>

            <section class="ad-kpi-grid" aria-label="Key asset metrics">
                <article class="ad-kpi-card ad-kpi-hero">
                    <div class="ad-kpi-head">
                        <span>Net book value</span>
                        <span class="ad-kpi-icon is-hero" aria-hidden="true">
                            <svg aria-hidden="true"><use href="<?= $iconSprite ?>#monitor"></use></svg>
                        </span>
                    </div>
                    <div class="ad-kpi-value">
                        <strong><?= $e(Snap::formatWholeOrMoney($snapshot->totalNbvCents)) ?></strong>
                        <span class="ad-kpi-unit">ETB</span>
                    </div>
                    <p class="ad-kpi-sub">
                        <?php if ($snapshot->totalAssets > 0): ?>
                            <?= number_format($snapshot->totalAssets) ?> <?= $snapshot->totalAssets === 1 ? 'asset' : 'assets' ?> ·
                            <strong><?= $e(Snap::formatPercent($nbvShareOfCost)) ?></strong> of acquisition cost
                        <?php else: ?>
                            0 assets · no register entries yet
                        <?php endif; ?>
                    </p>
                    <svg class="ad-kpi-spark" viewBox="0 0 110 28" aria-hidden="true">
                        <path d="M2 24 C28 22, 54 19, 108 6" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"/>
                    </svg>
                </article>

                <article class="ad-kpi-card">
                    <div class="ad-kpi-head">
                        <span>Acquisition cost</span>
                        <span class="ad-kpi-icon is-blue" aria-hidden="true">
                            <svg aria-hidden="true"><use href="<?= $iconSprite ?>#wallet"></use></svg>
                        </span>
                    </div>
                    <div class="ad-kpi-value">
                        <strong><?= $e(Snap::formatWholeOrMoney($snapshot->totalCostCents)) ?></strong>
                        <span class="ad-kpi-unit">ETB</span>
                    </div>
                    <p class="ad-kpi-sub">
                        <?php if ($snapshot->totalCostCents > 0): ?>
                            Depreciation to date <?= $e(Snap::formatWholeOrMoney($snapshot->totalDepreciationCents)) ?> ·
                            <strong><?= $e(Snap::formatPercent($depShareOfCost)) ?></strong>
                        <?php else: ?>
                            Depreciation to date 0 · <strong>0.0%</strong>
                        <?php endif; ?>
                    </p>
                </article>

                <article class="ad-kpi-card">
                    <div class="ad-kpi-head">
                        <span>In service</span>
                        <span class="ad-kpi-icon is-teal" aria-hidden="true">
                            <svg aria-hidden="true"><use href="<?= $iconSprite ?>#check-circle"></use></svg>
                        </span>
                    </div>
                    <div class="ad-kpi-value">
                        <strong><?= number_format($snapshot->inServiceCount) ?></strong>
                        <span class="ad-kpi-unit">of <?= number_format($snapshot->totalAssets) ?></span>
                    </div>
                    <p class="ad-kpi-sub">
                        <?= number_format($snapshot->underRepairCount) ?> under repair ·
                        <?= number_format($snapshot->retiredCount) ?> retired awaiting disposal
                    </p>
                </article>

                <article class="ad-kpi-card">
                    <div class="ad-kpi-head">
                        <span>Awaiting decision</span>
                        <span class="ad-kpi-icon is-amber" aria-hidden="true">
                            <svg aria-hidden="true"><use href="<?= $iconSprite ?>#clock"></use></svg>
                        </span>
                    </div>
                    <div class="ad-kpi-value">
                        <strong><?= number_format($snapshot->awaitingCount) ?></strong>
                        <span class="ad-kpi-unit"><?= $snapshot->awaitingCount === 1 ? 'request' : 'requests' ?></span>
                    </div>
                    <p class="ad-kpi-sub">
                        <?php if ($snapshot->awaitingSummary !== null): ?>
                            <?= $e($snapshot->awaitingSummary) ?>
                        <?php else: ?>
                            No pending disposal, custody or purchase requests
                        <?php endif; ?>
                    </p>
                </article>
            </section>

            <section class="ad-row-2" aria-label="Asset valuation and operational status">
                <article class="ad-card">
                    <header class="ad-card-head">
                        <div>
                            <h2>Net book value by category</h2>
                            <p class="ad-card-sub">
                                <?= $e($snapshot->fiscalYearLabel) ?> ·
                                <?= $e(Snap::formatMoney($snapshot->totalNbvCents)) ?> ETB across
                                <?= number_format($snapshot->activeCategoryCount) ?> <?= $snapshot->activeCategoryCount === 1 ? 'category' : 'categories' ?>
                            </p>
                        </div>
                        <span class="ad-inline-link is-disabled" aria-disabled="true">Asset register →</span>
                    </header>

                    <div class="ad-card-body">
                        <?php if ($snapshot->categories === []): ?>
                            <div class="ad-empty">
                                <span class="ad-empty-icon" aria-hidden="true"><svg aria-hidden="true"><use href="<?= $iconSprite ?>#layers"></use></svg></span>
                                <strong>No asset categories recorded yet</strong>
                                <p>Once categories and fixed assets are added to the register, net book value bars will appear here automatically.</p>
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
                                                <small><?= number_format($cat['asset_count']) ?> <?= $cat['asset_count'] === 1 ? 'asset' : 'assets' ?></small>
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
                        <span>Bar = net book value · depreciated portion not shown</span>
                        <span class="ad-inline-link is-disabled" aria-disabled="true">Asset report →</span>
                    </footer>
                </article>

                <article class="ad-card ad-card-self">
                    <header class="ad-card-head ad-card-head-line">
                        <h2>Operational state</h2>
                        <span class="ad-head-count ad-num"><?= number_format($snapshot->totalAssets) ?> <?= $snapshot->totalAssets === 1 ? 'asset' : 'assets' ?></span>
                    </header>

                    <div class="ad-card-body">
                        <div class="ad-state-list">
                            <div class="ad-state-item">
                                <div class="ad-state-meta">
                                    <span>In service</span>
                                    <span class="ad-num"><strong><?= number_format($snapshot->inServiceCount) ?></strong> <small><?= $e(Snap::formatPercent($inServicePct)) ?></small></span>
                                </div>
                                <div class="ad-bar-track is-thin" aria-hidden="true">
                                    <span class="ad-bar-fill ad-c-4 <?= $e(Snap::widthClass($snapshot->inServiceCount, $snapshot->totalAssets)) ?>"></span>
                                </div>
                            </div>

                            <div class="ad-state-item">
                                <div class="ad-state-meta">
                                    <span>Under repair</span>
                                    <span class="ad-num"><strong><?= number_format($snapshot->underRepairCount) ?></strong> <small><?= $e(Snap::formatPercent($underRepairPct)) ?></small></span>
                                </div>
                                <div class="ad-bar-track is-thin" aria-hidden="true">
                                    <span class="ad-bar-fill ad-c-2 <?= $e(Snap::widthClass($snapshot->underRepairCount, $snapshot->totalAssets)) ?>"></span>
                                </div>
                            </div>

                            <div class="ad-state-item">
                                <div class="ad-state-meta">
                                    <span>Retired</span>
                                    <span class="ad-num"><strong><?= number_format($snapshot->retiredCount) ?></strong> <small><?= $e(Snap::formatPercent($retiredPct)) ?></small></span>
                                </div>
                                <div class="ad-bar-track is-thin" aria-hidden="true">
                                    <span class="ad-bar-fill ad-c-slate-soft <?= $e(Snap::widthClass($snapshot->retiredCount, $snapshot->totalAssets)) ?>"></span>
                                </div>
                            </div>
                        </div>

                        <dl class="ad-facts">
                            <div class="ad-fact-row">
                                <dt>Register opened</dt>
                                <dd class="ad-num"><?= $snapshot->registerOpenedLabel !== null ? $e($snapshot->registerOpenedLabel) : 'Not opened yet' ?></dd>
                            </div>
                            <div class="ad-fact-row">
                                <dt>Last number issued</dt>
                                <dd class="ad-num"><?= $snapshot->lastIssuedLabel !== null ? $e($snapshot->lastIssuedLabel) : 'None issued yet' ?></dd>
                            </div>
                            <div class="ad-fact-row">
                                <dt>Next number</dt>
                                <dd class="ad-num ad-mono"><?= $e($snapshot->nextAssetNumber) ?></dd>
                            </div>
                            <div class="ad-fact-row">
                                <dt>Fully depreciated</dt>
                                <dd>
                                    <?php if ($snapshot->fullyDepreciatedCount === 0): ?>
                                        0 assets
                                    <?php else: ?>
                                        <?= number_format($snapshot->fullyDepreciatedCount) ?> <?= $snapshot->fullyDepreciatedCount === 1 ? 'asset' : 'assets' ?>
                                    <?php endif; ?>
                                </dd>
                            </div>
                        </dl>
                    </div>
                </article>
            </section>

            <section class="ad-row-3" aria-label="Recent activity, approvals and additions pipeline">
                <article class="ad-card">
                    <header class="ad-card-head ad-card-head-line">
                        <h2>Recent asset activity</h2>
                        <span class="ad-inline-link is-disabled" aria-disabled="true">Asset register →</span>
                    </header>

                    <?php if ($snapshot->recentEvents === []): ?>
                        <div class="ad-card-body">
                            <div class="ad-empty is-compact">
                                <span class="ad-empty-icon" aria-hidden="true"><svg aria-hidden="true"><use href="<?= $iconSprite ?>#history"></use></svg></span>
                                <strong>No asset activity recorded<?= $snapshot->period !== Snap::PERIOD_ALL ? ' for this period' : ' yet' ?></strong>
                                <p>Registrations, custody transfers, repairs and disposals will appear here in chronological order.</p>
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
                                    $event['occurred_ec'],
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
                        <span>Latest six changes · custody, register and repair</span>
                        <span class="ad-inline-link is-disabled" aria-disabled="true">All activity →</span>
                    </footer>
                </article>

                <article class="ad-card ad-card-self">
                    <header class="ad-card-head ad-card-head-line">
                        <h2>Awaiting decision</h2>
                        <span class="ad-pill <?= $snapshot->awaitingCount > 0 ? 'is-amber' : 'is-slate' ?>">
                            <i aria-hidden="true"></i><?= number_format($snapshot->awaitingCount) ?> <?= $snapshot->awaitingCount === 1 ? 'request' : 'requests' ?>
                        </span>
                    </header>

                    <?php if ($snapshot->awaitingRequests === []): ?>
                        <div class="ad-card-body">
                            <div class="ad-empty is-compact">
                                <span class="ad-empty-icon" aria-hidden="true"><svg aria-hidden="true"><use href="<?= $iconSprite ?>#check-circle"></use></svg></span>
                                <strong>No requests waiting</strong>
                                <p>Pending disposals, custody transfers and purchase requests will queue here.</p>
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
                                    $req['age_label'],
                                    $req['stage_label'] !== null ? 'awaiting ' . $req['stage_label'] : null,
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
                                        <strong><?= $req['amount_cents'] !== null ? $e(Snap::formatWholeOrMoney($req['amount_cents'])) . ' ETB' : '—' ?></strong>
                                    </div>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    <?php endif; ?>

                    <footer class="ad-card-foot">
                        <span><?= number_format($snapshot->urgentAwaitingCount) ?> urgent</span>
                        <span class="ad-inline-link is-disabled" aria-disabled="true">Open approval inbox →</span>
                    </footer>
                </article>

                <article class="ad-card ad-card-self">
                    <header class="ad-card-head ad-card-head-line">
                        <h2>Additions in the pipeline</h2>
                    </header>

                    <?php if ($snapshot->pipelineAdditions === []): ?>
                        <div class="ad-card-body">
                            <div class="ad-empty is-compact">
                                <span class="ad-empty-icon" aria-hidden="true"><svg aria-hidden="true"><use href="<?= $iconSprite ?>#shopping-cart"></use></svg></span>
                                <strong>No pending additions</strong>
                                <p>Approved or in-flight purchase requests ready to become fixed assets will show here.</p>
                            </div>
                        </div>
                    <?php else: ?>
                        <ul class="ad-feed">
                            <?php foreach ($snapshot->pipelineAdditions as $item): ?>
                                <?php
                                $isApproved = $item['status'] === 'approved';
                                $sub = $item['summary'] !== null
                                    ? $item['summary'] . ' · ' . $item['submitted_ec']
                                    : $item['reference_code'] . ' · ' . ($isApproved ? 'approved' : 'awaiting approval') . ' since ' . $item['submitted_ec'];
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
                                            <span class="ad-pill is-green">Approved</span>
                                        <?php elseif ($item['amount_cents'] !== null): ?>
                                            <strong><?= $e(Snap::formatWholeOrMoney($item['amount_cents'])) ?> ETB</strong>
                                        <?php else: ?>
                                            <strong>—</strong>
                                        <?php endif; ?>
                                    </div>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    <?php endif; ?>

                    <footer class="ad-card-foot ad-card-foot-wrap">
                        <span>Assets are registered from the paid expense — no re-typing. Next number <strong class="ad-mono"><?= $e($snapshot->nextAssetNumber) ?></strong>.</span>
                    </footer>
                </article>
            </section>

            <section class="ad-card ad-card-block" aria-labelledby="ad-numbers-title">
                <header class="ad-card-head">
                    <div>
                        <h2 id="ad-numbers-title">The numbers</h2>
                        <p class="ad-card-sub">ETB · exact figures reconcile to the Asset Register</p>
                    </div>
                </header>

                <div class="ad-table-wrap">
                    <table class="ad-table">
                        <thead>
                            <tr>
                                <th scope="col">Category</th>
                                <th scope="col" class="ad-col-num">Assets</th>
                                <th scope="col" class="ad-col-num">Acquisition cost</th>
                                <th scope="col" class="ad-col-num">Depreciation to date</th>
                                <th scope="col" class="ad-col-num">Net book value</th>
                                <th scope="col" class="ad-col-num">Share of NBV</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if ($snapshot->categories === []): ?>
                                <tr class="ad-table-empty">
                                    <td colspan="6">No asset categories or registered assets yet.</td>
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
                                <th scope="row">Total · <?= number_format($snapshot->activeCategoryCount) ?> <?= $snapshot->activeCategoryCount === 1 ? 'category' : 'categories' ?></th>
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
                    <span>Net book value = acquisition cost − depreciation to date. Retired assets stay in the register until a disposal is approved and never drop out of the history.</span>
                </footer>
            </section>

            <section class="ad-card ad-card-block" aria-labelledby="ad-attention-title">
                <header class="ad-card-head ad-card-head-line">
                    <h2 id="ad-attention-title">Needs attention</h2>
                    <span class="ad-head-count ad-num">
                        <?= number_format($snapshot->pendingDisposalCount) ?> disposal ·
                        <?= number_format($snapshot->underRepairCount) ?> repair ·
                        <?= number_format($snapshot->fullyDepreciatedCount) ?> fully depreciated
                    </span>
                </header>

                <?php if ($snapshot->attentionItems === []): ?>
                    <div class="ad-attention-clear">
                        <svg aria-hidden="true"><use href="<?= $iconSprite ?>#check-circle"></use></svg>
                        <span>No pending disposals, assets under repair, or fully depreciated items waiting on review.</span>
                    </div>
                <?php else: ?>
                    <ul class="ad-attention-list">
                        <?php foreach ($snapshot->attentionItems as $alert): ?>
                            <li class="ad-attention-row">
                                <span class="ad-att-icon is-<?= $e($alert['tone']) ?>" aria-hidden="true">
                                    <svg aria-hidden="true"><use href="<?= $iconSprite ?>#<?= $e($alert['icon']) ?>"></use></svg>
                                </span>
                                <div class="ad-att-copy">
                                    <strong><?= $e($alert['title']) ?></strong>
                                    <small><?= $e($alert['detail']) ?></small>
                                </div>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>

                <footer class="ad-card-foot">
                    <span>Disposal route: Asset Manager → Approver</span>
                    <span class="ad-inline-link is-disabled" aria-disabled="true">Open approval inbox →</span>
                </footer>
            </section>
<?php
$footerLeft = sprintf(
    'Qidus Asset Department · Asset & Inventory workspace · %s %s · next number %s.',
    number_format($snapshot->totalAssets),
    $snapshot->totalAssets === 1 ? 'asset' : 'assets',
    $snapshot->nextAssetNumber,
);
$footerRight = sprintf('Generated %s · Financial period %s', $snapshot->generatedEc, $snapshot->fiscalYearLabel);
require dirname(__DIR__) . '/layouts/asset-shell-end.php';
