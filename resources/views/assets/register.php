<?php

declare(strict_types=1);

use App\Modules\Assets\Application\DTOs\AssetDashboardSnapshot as Snap;
use App\Modules\Assets\Domain\AssetStatusWorkflow;
use App\Modules\Assets\Presentation\Web\AssetWorkspaceContext as Ctx;
use App\Platform\Calendar\EthiopianCalendar;
use App\Platform\I18n\Translator;
use App\Platform\Money\EtbMoney;

/**
 * A-02 Asset Register view.
 *
 * @var array<string, int> $summary
 * @var array<string, mixed> $result
 * @var array<string, mixed> $filters
 * @var string $viewMode
 * @var bool $hasActiveFilters
 * @var list<array<string, mixed>> $categories
 * @var list<array<string, mixed>> $locations
 * @var bool $canCreate
 * @var bool $canExport
 * @var string $nextAssetNumber
 * @var ?array{tone:string, message:string} $flash
 * @var string $iconSprite
 * @var callable(mixed): string $e
 */

$t = static fn (string $k, array $p = []): string => Translator::text($k, $p);
$te = static fn (string $k, array $p = []): string => Translator::e($k, $p);
$unit = static fn (int $n, string $one, string $many): string => $t($n === 1 ? $one : $many);
$statusLabel = static function (string $status, string $fallback) use ($t): string {
    $key = 'assets.status_' . $status;
    $resolved = $t($key);
    return $resolved !== $key ? $resolved : $fallback;
};
$currency = $t('common.currency');

$baseQuery = [
    'q' => $filters['q'],
    'category' => $filters['category_id'] ?: null,
    'location' => $filters['location_id'] ?: null,
    'status' => $filters['status'] !== 'active' ? $filters['status'] : null,
    'sort' => $filters['sort'] !== 'number_desc' ? $filters['sort'] : null,
    'per_page' => $filters['per_page'] !== 25 ? $filters['per_page'] : null,
];
$exportUrl = '/asset/register/export.csv' . Ctx::queryString([
    'q' => $filters['q'],
    'category' => $filters['category_id'] ?: null,
    'location' => $filters['location_id'] ?: null,
    'status' => $filters['status'] !== 'active' ? $filters['status'] : null,
    'sort' => $filters['sort'] !== 'number_desc' ? $filters['sort'] : null,
]);
?>

<section class="ap-head">
    <div class="ap-head-main">
        <div>
            <div class="ap-title-row">
                <h1 class="ap-title"><?= $te('assets.reg_title') ?></h1>
                <span class="ap-code"><?= $te('assets.reg_next_badge', ['code' => $nextAssetNumber]) ?></span>
            </div>
            <p class="ap-subtitle">
                <?= $te('assets.reg_subtitle', [
                    'count' => number_format($summary['total_active']),
                    'unit' => $unit($summary['total_active'], 'assets.asset_one', 'assets.asset_many'),
                    'cats' => number_format($summary['category_count']),
                    'cat_unit' => $unit($summary['category_count'], 'assets.category_one', 'assets.category_many'),
                ]) ?>
                <?php if ($summary['disposed'] > 0): ?> · <?= $te('assets.reg_disposed_archived', ['count' => number_format($summary['disposed'])]) ?><?php endif; ?>
            </p>
        </div>
    </div>
    <div class="ap-actions">
        <?php if ($canExport): ?>
            <a class="ad-btn ad-btn-secondary" href="<?= $e($exportUrl) ?>">
                <svg aria-hidden="true"><use href="<?= $iconSprite ?>#download"></use></svg>
                <span><?= $te('assets.btn_export_csv') ?></span>
            </a>
        <?php endif; ?>
        <?php if ($canCreate): ?>
            <a class="ad-btn ad-btn-primary" href="/asset/register/new">
                <svg aria-hidden="true"><use href="<?= $iconSprite ?>#plus"></use></svg>
                <span><?= $te('assets.btn_register_asset') ?></span>
            </a>
        <?php endif; ?>
    </div>
</section>

<?php if ($flash !== null): ?>
    <div class="ap-flash ap-flash-<?= $e($flash['tone']) ?>" role="status">
        <svg aria-hidden="true"><use href="<?= $iconSprite ?>#<?= $flash['tone'] === 'ok' ? 'check-circle' : 'alert' ?>"></use></svg>
        <div><?= $e(Translator::message($flash['message'])) ?></div>
    </div>
<?php endif; ?>

<section class="ap-kpi-band" aria-label="<?= $te('assets.reg_totals_aria') ?>">
    <div class="ap-kpi-cell ap-kpi-hero">
        <span class="ap-kpi-label"><?= $te('assets.kpi_nbv') ?></span>
        <div class="ap-kpi-value">
            <?= $e(EtbMoney::ofMinor($summary['total_nbv_cents'])->format()) ?><span class="ap-kpi-unit"><?= $e($currency) ?></span>
        </div>
        <span class="ap-kpi-sub">
            <?= $te('assets.reg_acq_cost_sub', ['amount' => EtbMoney::ofMinor($summary['total_cost_cents'])->format()]) ?>
        </span>
    </div>
    <div class="ap-kpi-cell">
        <span class="ap-kpi-label"><?= $te('assets.reg_active_assets') ?></span>
        <div class="ap-kpi-value"><?= number_format($summary['total_active']) ?></div>
        <span class="ap-kpi-sub">
            <?= $te('assets.reg_active_sub', [
                'service' => number_format($summary['in_service']),
                'retired' => number_format($summary['retired']),
            ]) ?>
        </span>
    </div>
    <div class="ap-kpi-cell">
        <span class="ap-kpi-label"><?= $te('assets.reg_acc_dep') ?></span>
        <div class="ap-kpi-value">
            <?= $e(EtbMoney::ofMinor($summary['total_depreciation_cents'])->format()) ?><span class="ap-kpi-unit"><?= $e($currency) ?></span>
        </div>
        <span class="ap-kpi-sub"><?= $te('assets.reg_acc_dep_sub') ?></span>
    </div>
    <div class="ap-kpi-cell">
        <span class="ap-kpi-label"><?= $te('assets.attention_title') ?></span>
        <div class="ap-kpi-value"><?= number_format($summary['under_repair'] + $summary['missing'] + $summary['pending_disposals']) ?></div>
        <span class="ap-kpi-sub">
            <?= $te('assets.reg_attention_sub', [
                'repair' => number_format($summary['under_repair']),
                'missing' => number_format($summary['missing']),
                'disposal' => number_format($summary['pending_disposals']),
            ]) ?>
        </span>
    </div>
</section>

<section class="ap-card" aria-label="<?= $te('assets.reg_table_aria') ?>">
    <div class="ap-toolbar">
        <form method="get" action="/asset/register" class="ap-filters">
            <input type="hidden" name="view" value="<?= $e($viewMode) ?>">
            <input
                type="search"
                name="q"
                value="<?= $e($filters['q']) ?>"
                placeholder="<?= $te('assets.reg_search_ph') ?>"
                class="ap-input ap-search-input"
                aria-label="<?= $te('assets.search_assets_aria') ?>"
                maxlength="100"
            >
            <select name="category" class="ap-select" aria-label="<?= $te('assets.filter_cat_aria') ?>">
                <option value=""><?= $te('assets.all_categories') ?></option>
                <?php foreach ($categories as $cat): ?>
                    <option value="<?= (int) $cat['id'] ?>"<?= (int) $filters['category_id'] === (int) $cat['id'] ? ' selected' : '' ?>>
                        <?= $e($cat['name']) ?><?= !$cat['is_active'] ? ' ' . $te('common.inactive_paren') : '' ?>
                    </option>
                <?php endforeach; ?>
            </select>
            <select name="location" class="ap-select" aria-label="<?= $te('assets.filter_loc_aria') ?>">
                <option value=""><?= $te('assets.all_locations') ?></option>
                <?php foreach ($locations as $loc): ?>
                    <option value="<?= (int) $loc['id'] ?>"<?= (int) $filters['location_id'] === (int) $loc['id'] ? ' selected' : '' ?>>
                        <?= $e($loc['path'] ?? $loc['name']) ?><?= !$loc['is_active'] ? ' ' . $te('common.inactive_paren') : '' ?>
                    </option>
                <?php endforeach; ?>
            </select>
            <select name="status" class="ap-select" aria-label="<?= $te('assets.filter_status_aria') ?>">
                <option value="active"<?= $filters['status'] === 'active' ? ' selected' : '' ?>><?= $te('assets.status_active_excl') ?></option>
                <option value="in_service"<?= $filters['status'] === 'in_service' ? ' selected' : '' ?>><?= $te('assets.status_in_service') ?></option>
                <option value="under_repair"<?= $filters['status'] === 'under_repair' ? ' selected' : '' ?>><?= $te('assets.status_under_repair') ?></option>
                <option value="missing"<?= $filters['status'] === 'missing' ? ' selected' : '' ?>><?= $te('assets.status_missing') ?></option>
                <option value="retired"<?= $filters['status'] === 'retired' ? ' selected' : '' ?>><?= $te('assets.status_retired') ?></option>
                <option value="disposed"<?= $filters['status'] === 'disposed' ? ' selected' : '' ?>><?= $te('assets.status_disposed') ?></option>
                <option value="all"<?= $filters['status'] === 'all' ? ' selected' : '' ?>><?= $te('assets.all_statuses') ?></option>
            </select>
            <select name="sort" class="ap-select" aria-label="<?= $te('assets.sort_assets_aria') ?>">
                <option value="number_desc"<?= $filters['sort'] === 'number_desc' ? ' selected' : '' ?>><?= $te('assets.sort_newest') ?></option>
                <option value="number_asc"<?= $filters['sort'] === 'number_asc' ? ' selected' : '' ?>><?= $te('assets.sort_code_asc') ?></option>
                <option value="name_asc"<?= $filters['sort'] === 'name_asc' ? ' selected' : '' ?>><?= $te('assets.sort_name_asc') ?></option>
                <option value="nbv_desc"<?= $filters['sort'] === 'nbv_desc' ? ' selected' : '' ?>><?= $te('assets.sort_nbv_desc') ?></option>
                <option value="cost_desc"<?= $filters['sort'] === 'cost_desc' ? ' selected' : '' ?>><?= $te('assets.sort_cost_desc') ?></option>
                <option value="acquired_desc"<?= $filters['sort'] === 'acquired_desc' ? ' selected' : '' ?>><?= $te('assets.sort_acq_desc') ?></option>
                <option value="acquired_asc"<?= $filters['sort'] === 'acquired_asc' ? ' selected' : '' ?>><?= $te('assets.sort_acq_asc') ?></option>
            </select>
            <button type="submit" class="ap-btn-sm ap-btn-primary-sm"><?= $te('common.filter') ?></button>
            <?php if ($hasActiveFilters): ?>
                <a class="ap-btn-sm" href="/asset/register<?= $viewMode === 'cards' ? '?view=cards' : '' ?>"><?= $te('common.reset') ?></a>
            <?php endif; ?>
        </form>

        <div class="ap-view-toggle" role="group" aria-label="<?= $te('common.display_mode_aria') ?>">
            <a class="ap-view-btn<?= $viewMode === 'table' ? ' is-active' : '' ?>" href="/asset/register<?= $e(Ctx::queryString([...$baseQuery, 'view' => null])) ?>" title="<?= $te('common.table_view') ?>" aria-label="<?= $te('common.table_view') ?>">
                <svg aria-hidden="true"><use href="<?= $iconSprite ?>#list"></use></svg>
            </a>
            <a class="ap-view-btn<?= $viewMode === 'cards' ? ' is-active' : '' ?>" href="/asset/register<?= $e(Ctx::queryString([...$baseQuery, 'view' => 'cards'])) ?>" title="<?= $te('common.card_view') ?>" aria-label="<?= $te('common.card_view') ?>">
                <svg aria-hidden="true"><use href="<?= $iconSprite ?>#grid"></use></svg>
            </a>
        </div>
    </div>

    <?php if ($result['items'] === []): ?>
        <div class="ap-empty">
            <span class="ap-empty-icon" aria-hidden="true">
                <svg aria-hidden="true"><use href="<?= $iconSprite ?>#box"></use></svg>
            </span>
            <?php if ($hasActiveFilters): ?>
                <h3><?= $te('assets.reg_empty_filtered_title') ?></h3>
                <p><?= $te('assets.reg_empty_filtered_body') ?></p>
                <a class="ad-btn ad-btn-secondary" href="/asset/register"><?= $te('common.clear_filters') ?></a>
            <?php else: ?>
                <h3><?= $te('assets.reg_empty_title') ?></h3>
                <p><?= $te('assets.reg_empty_p1') ?> <a href="/asset/categories"><?= $te('assets.reg_empty_cat_link') ?></a> <?= $te('assets.reg_empty_and') ?> <a href="/asset/locations"><?= $te('assets.reg_empty_loc_link') ?></a><?= $te('assets.reg_empty_p2') ?> <strong><?= $e($nextAssetNumber) ?></strong><?= \App\Platform\I18n\Locale::isAmharic() ? '።' : '.' ?></p>
                <?php if ($canCreate): ?>
                    <a class="ad-btn ad-btn-primary" href="/asset/register/new"><?= $te('assets.btn_register_first') ?></a>
                <?php endif; ?>
            <?php endif; ?>
        </div>
    <?php elseif ($viewMode === 'cards'): ?>
        <div class="ap-card-grid">
            <?php foreach ($result['items'] as $row): ?>
                <?php $st = AssetStatusWorkflow::meta((string) $row['status']); ?>
                <article class="ap-grid-item">
                    <div class="ap-grid-top">
                        <a class="ap-code-link" href="/asset/items/<?= (int) $row['id'] ?>">
                            <span class="ap-code"><?= $e($row['asset_number']) ?></span>
                        </a>
                        <span class="ap-pill ap-pill-<?= $e($st['tone']) ?>"><?= $e($statusLabel((string) $row['status'], $st['label'])) ?></span>
                    </div>
                    <div>
                        <a class="ap-item-title" href="/asset/items/<?= (int) $row['id'] ?>"><?= $e($row['name']) ?></a>
                        <div class="ap-item-sub">
                            <span class="ap-cat-tag">
                                <span class="ap-cat-dot <?= $e(Snap::colorClass((int) $row['category_color'])) ?>" aria-hidden="true"></span>
                                <?= $e($row['category_name']) ?>
                            </span>
                        </div>
                    </div>
                    <dl class="ap-grid-meta">
                        <div>
                            <dt><?= $te('assets.book_value') ?></dt>
                            <dd><?= $e(EtbMoney::ofMinor((int) $row['nbv_cents'])->format()) ?> <?= $e($currency) ?></dd>
                        </div>
                        <div>
                            <dt><?= $te('assets.acquired') ?></dt>
                            <dd><?= $e(EthiopianCalendar::formatStoredDate($row['acquisition_date_ec'])) ?></dd>
                        </div>
                        <div>
                            <dt><?= $te('assets.col_location') ?></dt>
                            <dd><?= $e($row['location_name'] ?? $t('common.unassigned')) ?></dd>
                        </div>
                        <div>
                            <dt><?= $te('assets.custodian') ?></dt>
                            <dd><?= $e($row['custodian_name'] ?? $t('common.unassigned')) ?></dd>
                        </div>
                    </dl>
                    <div class="ap-row-actions">
                        <a class="ap-btn-sm" href="/asset/items/<?= (int) $row['id'] ?>"><?= $te('common.view_details') ?></a>
                        <a class="ap-btn-sm" href="/asset/items/<?= (int) $row['id'] ?>/label"><?= $te('assets.label_short') ?></a>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>
    <?php else: ?>
        <div class="ap-table-wrap">
            <table class="ap-table">
                <thead>
                    <tr>
                        <th><?= $te('common.code') ?></th>
                        <th><?= $te('assets.col_asset') ?></th>
                        <th><?= $te('assets.col_category') ?></th>
                        <th><?= $te('assets.col_loc_cust') ?></th>
                        <th><?= $te('assets.col_acquired_ec') ?></th>
                        <th class="ap-num"><?= $te('assets.col_cost_etb') ?></th>
                        <th class="ap-num"><?= $te('assets.book_value') ?></th>
                        <th><?= $te('common.status') ?></th>
                        <th class="ap-num"><?= $te('common.actions') ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($result['items'] as $row): ?>
                        <?php $st = AssetStatusWorkflow::meta((string) $row['status']); ?>
                        <tr>
                            <td>
                                <a class="ap-code-link" href="/asset/items/<?= (int) $row['id'] ?>">
                                    <span class="ap-code"><?= $e($row['asset_number']) ?></span>
                                </a>
                            </td>
                            <td>
                                <a class="ap-item-title" href="/asset/items/<?= (int) $row['id'] ?>"><?= $e($row['name']) ?></a>
                                <?php $subParts = array_filter([$row['brand'] ?? null, $row['model'] ?? null, !empty($row['serial_number']) ? $t('assets.sn_prefix', ['sn' => (string) $row['serial_number']]) : null]); ?>
                                <?php if ($subParts !== []): ?>
                                    <div class="ap-item-sub"><?= $e(implode(' · ', $subParts)) ?></div>
                                <?php endif; ?>
                            </td>
                            <td>
                                <span class="ap-cat-tag">
                                    <span class="ap-cat-dot <?= $e(Snap::colorClass((int) $row['category_color'])) ?>" aria-hidden="true"></span>
                                    <span><?= $e($row['category_name']) ?></span>
                                </span>
                            </td>
                            <td>
                                <div><?= $e($row['location_name'] ?? $t('common.unassigned')) ?></div>
                                <div class="ap-item-sub"><?= $e($row['custodian_name'] ?? $t('assets.no_custodian')) ?></div>
                            </td>
                            <td><?= $e($row['acquisition_date_ec'] ?? '—') ?></td>
                            <td class="ap-num"><?= $e(EtbMoney::ofMinor((int) $row['acquisition_cost_cents'])->format()) ?></td>
                            <td class="ap-num"><strong><?= $e(EtbMoney::ofMinor((int) $row['nbv_cents'])->format()) ?></strong></td>
                            <td><span class="ap-pill ap-pill-<?= $e($st['tone']) ?>"><?= $e($statusLabel((string) $row['status'], $st['label'])) ?></span></td>
                            <td class="ap-num">
                                <span class="ap-row-actions">
                                    <a class="ap-btn-sm" href="/asset/items/<?= (int) $row['id'] ?>" title="<?= $te('assets.view_asset_title') ?>"><?= $te('common.view') ?></a>
                                    <a class="ap-btn-sm" href="/asset/items/<?= (int) $row['id'] ?>/label" title="<?= $te('assets.print_qr_title') ?>" aria-label="<?= $te('assets.print_qr_title') ?>">
                                        <svg aria-hidden="true"><use href="<?= $iconSprite ?>#qr-code"></use></svg>
                                    </a>
                                </span>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
                <tfoot>
                    <tr>
                        <td colspan="5">
                            <?= $te('assets.page_subtotal', [
                                'shown' => count($result['items']),
                                'total' => number_format($result['total']),
                            ]) ?>
                        </td>
                        <td class="ap-num"><?= $e(EtbMoney::ofMinor((int) $result['page_cost_cents'])->format()) ?></td>
                        <td class="ap-num"><?= $e(EtbMoney::ofMinor((int) $result['page_nbv_cents'])->format()) ?></td>
                        <td colspan="2"></td>
                    </tr>
                </tfoot>
            </table>
        </div>
    <?php endif; ?>

    <?php if ($result['total'] > 0): ?>
        <?php
        $from = (($result['page'] - 1) * $result['per_page']) + 1;
        $to = min($result['total'], $result['page'] * $result['per_page']);
        $pagerBase = [...$baseQuery, 'view' => $viewMode === 'cards' ? 'cards' : null];
        ?>
        <div class="ap-pager">
            <span>
                <?= $te('admin.showing_range_prefix') ?> <strong><?= number_format($from) ?>–<?= number_format($to) ?></strong> <?= $te('admin.showing_range_of') ?> <strong><?= number_format($result['total']) ?></strong>
                · <?= $te('assets.matching_nbv') ?> <strong><?= $e(EtbMoney::ofMinor((int) $result['filtered_nbv_cents'])->format()) ?> <?= $e($currency) ?></strong>
            </span>
            <div class="ap-pager-links">
                <?php if ($result['page'] > 1): ?>
                    <a class="ap-btn-sm" href="/asset/register<?= $e(Ctx::queryString([...$pagerBase, 'page' => $result['page'] - 1])) ?>"><?= $te('assets.prev_arrow') ?></a>
                <?php endif; ?>
                <span><?= $te('common.page_of', ['page' => (int) $result['page'], 'total' => (int) $result['total_pages']]) ?></span>
                <?php if ($result['page'] < $result['total_pages']): ?>
                    <a class="ap-btn-sm" href="/asset/register<?= $e(Ctx::queryString([...$pagerBase, 'page' => $result['page'] + 1])) ?>"><?= $te('assets.next_arrow') ?></a>
                <?php endif; ?>
            </div>
        </div>
    <?php endif; ?>
</section>
