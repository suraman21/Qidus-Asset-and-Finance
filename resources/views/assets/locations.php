<?php

declare(strict_types=1);

use App\Modules\Assets\Application\DTOs\AssetDashboardSnapshot as Snap;
use App\Modules\Assets\Presentation\Web\AssetWorkspaceContext as Ctx;
use App\Platform\I18n\Translator;
use App\Platform\Money\EtbMoney;

/**
 * A-21 Locations view (PRD §5.5 hierarchy + shared Inventory stock visibility).
 *
 * @var list<array<string, mixed>> $items
 * @var list<array<string, mixed>> $all
 * @var list<array<string, mixed>> $topNbv
 * @var int $totalLocations
 * @var int $activeLocations
 * @var int $rootLocations
 * @var int $totalAssets
 * @var int $totalNbvCents
 * @var int $totalCostCents
 * @var int $totalStockSkus
 * @var int $stockedLocationCount
 * @var list<array<string, mixed>> $topInventoryLocations
 * @var list<array<string, mixed>> $attention
 * @var string $search
 * @var string $statusFilter
 * @var string $sort
 * @var string $viewMode
 * @var string $panel
 * @var ?array<string, mixed> $editLocation
 * @var list<array{id:int, code:string, name:string, depth:int, path:string, indented_label:string, is_active:bool}> $parentOptions
 * @var string $returnTo
 * @var list<string> $locationTypes
 * @var int $maxDepth
 * @var array<string, string> $errors
 * @var array<string, mixed> $formInput
 * @var bool $canCreate
 * @var bool $canEdit
 * @var bool $canDeactivate
 * @var bool $canViewAssets
 * @var bool $canViewInventory
 * @var ?array{tone:string, message:string} $flash
 * @var string $csrfToken
 * @var string $iconSprite
 * @var callable(mixed): string $e
 */

$t = static fn (string $k, array $p = []): string => Translator::text($k, $p);
$te = static fn (string $k, array $p = []): string => Translator::e($k, $p);
$tm = static fn (string $msg): string => $e(Translator::message($msg));
$currency = $t('common.currency');
$locTypeLabel = static function (?string $raw) use ($t): string {
    if ($raw === null || trim($raw) === '') {
        return $t('assets.loc_general');
    }
    $key = 'assets.loctype_' . trim($raw);
    $resolved = $t($key);
    return $resolved !== $key ? $resolved : $raw;
};

$baseQuery = [
    'q' => $search !== '' ? $search : null,
    'status' => $statusFilter !== '' ? $statusFilter : null,
    'sort' => ($viewMode === 'tree' ? ($sort !== 'name_asc' ? $sort : null) : ($sort !== 'nbv_desc' ? $sort : null)),
];
$showForm = ($panel === 'create' && $canCreate) || ($editLocation !== null && $canEdit);
$val = static fn (string $k, mixed $fb = ''): string => (string) (array_key_exists($k, $formInput) ? $formInput[$k] : ($fb ?? ''));
$cancelHref = $returnTo !== '' ? $returnTo : '/asset/locations';

// Build symmetrical, permission-aware KPI band (no restricted counts leaked).
$kpiCells = [
    [
        'hero' => true,
        'label' => $t('assets.loc_title'),
        'value' => number_format($totalLocations),
        'unit' => '',
        'sub' => $t('assets.loc_active_root_sub', [
            'active' => number_format($activeLocations),
            'inactive' => number_format($totalLocations - $activeLocations),
            'roots' => number_format($rootLocations),
        ]),
    ],
];
if ($canViewAssets) {
    $kpiCells[] = [
        'hero' => false,
        'label' => $t('assets.loc_assigned_assets'),
        'value' => number_format($totalAssets),
        'unit' => '',
        'sub' => $t('assets.loc_assigned_sub'),
    ];
    $kpiCells[] = [
        'hero' => false,
        'label' => $t('assets.loc_nbv_label'),
        'value' => EtbMoney::ofMinor($totalNbvCents)->format(),
        'unit' => $currency,
        'sub' => $t('assets.loc_cost_sub', ['amount' => EtbMoney::ofMinor($totalCostCents)->format()]),
    ];
    $kpiCells[] = [
        'hero' => false,
        'label' => $t('assets.attention_title'),
        'value' => number_format(count($attention)),
        'unit' => '',
        'sub' => $t('assets.loc_attention_sub', ['unit' => $t(count($attention) === 1 ? 'assets.location_cap_one' : 'assets.location_cap_many')]),
    ];
} elseif ($canViewInventory) {
    $kpiCells[] = [
        'hero' => false,
        'label' => $t('assets.loc_kpi_stock_skus'),
        'value' => number_format($totalStockSkus),
        'unit' => '',
        'sub' => $t('assets.loc_kpi_stock_skus_sub', ['count' => number_format($stockedLocationCount)]),
    ];
}
$kpiClass = match (count($kpiCells)) {
    1, 2 => 'ap-kpi-band ap-kpi-band-2',
    3 => 'ap-kpi-band ap-kpi-band-3',
    default => 'ap-kpi-band',
};
?>

<section class="ap-head">
    <div class="ap-head-main">
        <div>
            <h1 class="ap-title"><?= $te('assets.loc_title') ?></h1>
            <p class="ap-subtitle"><?= $te('assets.loc_subtitle') ?></p>
        </div>
    </div>
    <div class="ap-actions">
        <?php if ($canCreate): ?>
            <a class="ad-btn ad-btn-primary" href="/asset/locations?panel=create">
                <svg aria-hidden="true"><use href="<?= $iconSprite ?>#plus"></use></svg>
                <span><?= $te('assets.btn_new_location') ?></span>
            </a>
        <?php endif; ?>
    </div>
</section>

<?php if ($flash !== null): ?>
    <div class="ap-flash ap-flash-<?= $e($flash['tone']) ?>" role="status">
        <svg aria-hidden="true"><use href="<?= $iconSprite ?>#<?= $flash['tone'] === 'ok' ? 'check-circle' : 'alert' ?>"></use></svg>
        <div><?= $tm($flash['message']) ?></div>
    </div>
<?php endif; ?>

<?php if ($errors !== []): ?>
    <div class="ap-flash ap-flash-danger" role="alert">
        <svg aria-hidden="true"><use href="<?= $iconSprite ?>#alert"></use></svg>
        <div>
            <ul class="ap-flash-list">
                <?php foreach ($errors as $msg): ?><li><?= $tm((string) $msg) ?></li><?php endforeach; ?>
            </ul>
        </div>
    </div>
<?php endif; ?>

<?php if ($showForm): ?>
    <?php
    $isEdit = $editLocation !== null;
    $curParent = $val('parent_id', $editLocation['parent_id'] ?? '');
    $curType = $val('location_type', $editLocation['location_type'] ?? '');
    ?>
    <section class="ap-card ap-panel-card" aria-label="<?= $te($isEdit ? 'assets.loc_edit_aria' : 'assets.loc_create_aria') ?>">
        <header class="ap-card-head">
            <div>
                <h2><?= $isEdit ? $te('assets.loc_edit_title', ['code' => (string) $editLocation['code']]) : $te('assets.btn_new_location') ?></h2>
                <p><?= $te('assets.loc_code_hint_before') ?> <code>ADM-01</code>, <code>LAB-02</code>, <code>STR-MAIN</code><?= $te('assets.loc_code_hint_after') ?></p>
            </div>
            <a class="ap-btn-sm" href="<?= $e($cancelHref) ?>"><?= $te('common.cancel') ?></a>
        </header>
        <form method="post" action="/asset/locations" class="ap-card-pad">
            <input type="hidden" name="_csrf" value="<?= $e($csrfToken) ?>">
            <input type="hidden" name="action" value="<?= $isEdit ? 'update' : 'create' ?>">
            <?php if ($returnTo !== '/asset/locations'): ?>
                <input type="hidden" name="return" value="<?= $e($returnTo) ?>">
            <?php endif; ?>
            <?php if ($isEdit): ?><input type="hidden" name="id" value="<?= (int) $editLocation['id'] ?>"><?php endif; ?>
            <div class="ap-form-grid">
                <div class="ap-field">
                    <label class="ap-label" for="l-code"><?= $te('assets.field_loc_code') ?> <span class="ap-req">*</span></label>
                    <input id="l-code" type="text" name="code" value="<?= $e($val('code', $editLocation['code'] ?? '')) ?>" placeholder="<?= $te('assets.ph_loc_code') ?>" class="ap-input ap-input-full" maxlength="24" required>
                </div>
                <div class="ap-field">
                    <label class="ap-label" for="l-name"><?= $te('assets.field_loc_name') ?> <span class="ap-req">*</span></label>
                    <input id="l-name" type="text" name="name" value="<?= $e($val('name', $editLocation['name'] ?? '')) ?>" placeholder="<?= $te('assets.ph_loc_name') ?>" class="ap-input ap-input-full" maxlength="140" required>
                </div>
                <div class="ap-field">
                    <label class="ap-label" for="l-parent"><?= $te('assets.field_loc_parent') ?></label>
                    <select id="l-parent" name="parent_id" class="ap-select ap-select-full">
                        <option value=""><?= $te('assets.opt_loc_top_level') ?></option>
                        <?php foreach ($parentOptions as $po): ?>
                            <option value="<?= (int) $po['id'] ?>"<?= (string) $curParent === (string) $po['id'] ? ' selected' : '' ?>>
                                <?= $e($po['indented_label'] . ' (' . $po['code'] . ')') ?><?= !$po['is_active'] ? ' ' . $te('common.inactive_paren') : '' ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <span class="ap-help"><?= $te('assets.help_loc_parent', ['max' => $maxDepth]) ?></span>
                </div>
                <div class="ap-field">
                    <label class="ap-label" for="l-type"><?= $te('common.type') ?></label>
                    <select id="l-type" name="location_type" class="ap-select ap-select-full">
                        <option value=""><?= $te('assets.select_type') ?></option>
                        <?php foreach ($locationTypes as $lt): ?>
                            <option value="<?= $e($lt) ?>"<?= $curType === $lt ? ' selected' : '' ?>><?= $e($locTypeLabel($lt)) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="ap-field">
                    <label class="ap-label" for="l-lead"><?= $te('assets.field_loc_lead') ?></label>
                    <input id="l-lead" type="text" name="lead_name" value="<?= $e($val('lead_name', $editLocation['raw_lead_name'] ?? $editLocation['lead_name'] ?? '')) ?>" class="ap-input ap-input-full" maxlength="160">
                </div>
                <div class="ap-field">
                    <label class="ap-label" for="l-desc"><?= $te('common.description') ?></label>
                    <input id="l-desc" type="text" name="description" value="<?= $e($val('description', $editLocation['description'] ?? '')) ?>" class="ap-input ap-input-full" maxlength="255">
                </div>
            </div>
            <div class="ap-actions ap-mt-16">
                <button type="submit" class="ad-btn ad-btn-primary"><?= $te($isEdit ? 'assets.btn_save_location' : 'assets.btn_create_location') ?></button>
                <a class="ad-btn ad-btn-secondary" href="<?= $e($cancelHref) ?>"><?= $te('common.cancel') ?></a>
            </div>
        </form>
    </section>
<?php endif; ?>

<section class="<?= $e($kpiClass) ?>" aria-label="<?= $te('assets.loc_summary_aria') ?>">
    <?php foreach ($kpiCells as $cell): ?>
        <div class="ap-kpi-cell<?= $cell['hero'] ? ' ap-kpi-hero' : '' ?>">
            <span class="ap-kpi-label"><?= $e($cell['label']) ?></span>
            <div class="ap-kpi-value"><?= $e($cell['value']) ?><?php if ($cell['unit'] !== ''): ?><span class="ap-kpi-unit"><?= $e($cell['unit']) ?></span><?php endif; ?></div>
            <span class="ap-kpi-sub"><?= $e($cell['sub']) ?></span>
        </div>
    <?php endforeach; ?>
</section>

<section class="ap-card" aria-label="<?= $te('assets.loc_list_aria') ?>">
    <div class="ap-toolbar">
        <form method="get" action="/asset/locations" class="ap-filters">
            <input type="hidden" name="view" value="<?= $e($viewMode) ?>">
            <input type="search" name="q" value="<?= $e($search) ?>" placeholder="<?= $te('assets.loc_search_ph') ?>" class="ap-input ap-search-input" aria-label="<?= $te('assets.loc_search_ph') ?>">
            <select name="status" class="ap-select" aria-label="<?= $te('assets.filter_status_aria') ?>">
                <option value=""<?= $statusFilter === '' ? ' selected' : '' ?>><?= $te('assets.all_statuses') ?></option>
                <option value="active"<?= $statusFilter === 'active' ? ' selected' : '' ?>><?= $te('assets.active_only') ?></option>
                <option value="inactive"<?= $statusFilter === 'inactive' ? ' selected' : '' ?>><?= $te('assets.inactive_only') ?></option>
            </select>
            <select name="sort" class="ap-select" aria-label="<?= $te('assets.sort_loc_aria') ?>">
                <option value="name_asc"<?= $sort === 'name_asc' ? ' selected' : '' ?>><?= $te('assets.sort_name_asc') ?></option>
                <option value="code_asc"<?= $sort === 'code_asc' ? ' selected' : '' ?>><?= $te('assets.sort_code_asc') ?></option>
                <?php if ($canViewAssets): ?>
                    <option value="nbv_desc"<?= $sort === 'nbv_desc' ? ' selected' : '' ?>><?= $te('assets.sort_nbv_desc') ?></option>
                    <option value="assets_desc"<?= $sort === 'assets_desc' ? ' selected' : '' ?>><?= $te('assets.sort_assets_desc') ?></option>
                <?php endif; ?>
            </select>
            <button type="submit" class="ap-btn-sm ap-btn-primary-sm"><?= $te('common.filter') ?></button>
            <?php if ($search !== '' || $statusFilter !== ''): ?>
                <a class="ap-btn-sm" href="/asset/locations<?= $viewMode !== 'tree' ? '?view=' . $e($viewMode) : '' ?>"><?= $te('common.reset') ?></a>
            <?php endif; ?>
        </form>
        <div class="ap-view-toggle" role="group" aria-label="<?= $te('common.display_mode_aria') ?>">
            <a class="ap-view-btn<?= $viewMode === 'tree' ? ' is-active' : '' ?>" href="/asset/locations<?= $e(Ctx::queryString([...$baseQuery, 'view' => null, 'sort' => $sort === 'nbv_desc' && $viewMode !== 'tree' ? null : $baseQuery['sort']])) ?>" aria-label="<?= $te('assets.loc_tree_view') ?>" title="<?= $te('assets.loc_tree_view') ?>">
                <svg aria-hidden="true"><use href="<?= $iconSprite ?>#layers"></use></svg>
            </a>
            <a class="ap-view-btn<?= $viewMode === 'table' ? ' is-active' : '' ?>" href="/asset/locations<?= $e(Ctx::queryString([...$baseQuery, 'view' => 'table'])) ?>" aria-label="<?= $te('common.table_view') ?>" title="<?= $te('common.table_view') ?>">
                <svg aria-hidden="true"><use href="<?= $iconSprite ?>#list"></use></svg>
            </a>
            <a class="ap-view-btn<?= $viewMode === 'cards' ? ' is-active' : '' ?>" href="/asset/locations<?= $e(Ctx::queryString([...$baseQuery, 'view' => 'cards'])) ?>" aria-label="<?= $te('common.card_view') ?>" title="<?= $te('common.card_view') ?>">
                <svg aria-hidden="true"><use href="<?= $iconSprite ?>#grid"></use></svg>
            </a>
        </div>
    </div>

    <?php if ($items === []): ?>
        <div class="ap-empty">
            <span class="ap-empty-icon" aria-hidden="true"><svg aria-hidden="true"><use href="<?= $iconSprite ?>#map-pin"></use></svg></span>
            <h3><?= $te($totalLocations === 0 ? 'assets.loc_empty_title' : 'assets.loc_empty_match') ?></h3>
            <p><?= $te($totalLocations === 0 ? 'assets.loc_empty_body' : 'assets.loc_empty_match_body') ?></p>
            <?php if ($totalLocations === 0 && $canCreate): ?>
                <a class="ad-btn ad-btn-primary" href="/asset/locations?panel=create"><?= $te('assets.btn_add_first_loc') ?></a>
            <?php endif; ?>
        </div>
    <?php elseif ($viewMode === 'cards'): ?>
        <div class="ap-card-grid">
            <?php foreach ($items as $loc): ?>
                <?php
                $locId = (int) $loc['id'];
                $descCount = (int) ($loc['descendant_count'] ?? 0);
                $childCount = (int) ($loc['child_count'] ?? 0);
                $ownAssets = (int) ($loc['asset_count'] ?? 0);
                $rollupAssets = (int) ($loc['rollup_asset_count'] ?? $ownAssets);
                $rollupNbv = (int) ($loc['rollup_nbv_cents'] ?? $loc['total_nbv_cents'] ?? 0);
                $ownSkus = (int) ($loc['stock_item_count'] ?? 0);
                $rollupSkus = (int) ($loc['rollup_stock_item_count'] ?? $ownSkus);
                $parentPath = (string) ($loc['parent_path'] ?? '');
                ?>
                <article class="ap-grid-item">
                    <div class="ap-grid-top">
                        <span class="ap-code"><?= $e($loc['code']) ?></span>
                        <span class="ap-pill ap-pill-<?= $loc['is_active'] ? 'ok' : 'muted' ?>"><?= $te($loc['is_active'] ? 'common.active' : 'common.inactive') ?></span>
                    </div>
                    <div>
                        <?php if ($parentPath !== ''): ?>
                            <div class="ap-loc-crumb"><?= $e($parentPath) ?></div>
                        <?php endif; ?>
                        <a class="ap-item-title" href="/asset/locations/<?= $locId ?>"><?= $e($loc['name']) ?></a>
                        <div class="ap-item-sub">
                            <?= $e($locTypeLabel($loc['location_type'] ?? null)) ?>
                            <?php if ($childCount > 0): ?> · <?= $te($childCount === 1 ? 'assets.loc_sub_one' : 'assets.loc_sub_many', ['count' => number_format($childCount)]) ?><?php endif; ?>
                            · <?= $te('assets.loc_lead_prefix', ['name' => (string) ($loc['lead_name'] ?? $t('common.unassigned'))]) ?>
                        </div>
                    </div>
                    <dl class="ap-grid-meta">
                        <?php if ($canViewAssets): ?>
                            <div>
                                <dt><?= $te('assets.col_assets') ?></dt>
                                <dd><?= number_format($descCount > 0 ? $rollupAssets : $ownAssets) ?></dd>
                            </div>
                            <div>
                                <dt><?= $te('assets.book_value') ?></dt>
                                <dd><?= $e(EtbMoney::ofMinor($descCount > 0 ? $rollupNbv : (int) $loc['total_nbv_cents'])->format()) ?> <?= $e($currency) ?></dd>
                            </div>
                        <?php endif; ?>
                        <?php if ($canViewInventory): ?>
                            <div>
                                <dt><?= $te('assets.loc_col_stock') ?></dt>
                                <dd><?= number_format($descCount > 0 ? $rollupSkus : $ownSkus) ?></dd>
                            </div>
                        <?php endif; ?>
                    </dl>
                    <div class="ap-row-actions">
                        <a class="ap-btn-sm" href="/asset/locations/<?= $locId ?>"><?= $te('common.view_details') ?></a>
                        <?php if ($canEdit): ?><a class="ap-btn-sm" href="/asset/locations?edit=<?= $locId ?>"><?= $te('common.edit') ?></a><?php endif; ?>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>
    <?php else: ?>
        <?php $isTree = ($viewMode === 'tree'); ?>
        <div class="ap-table-wrap">
            <table class="ap-table">
                <thead>
                    <tr>
                        <th><?= $te('common.code') ?></th>
                        <th><?= $te('assets.col_location') ?></th>
                        <th><?= $te('assets.col_lead') ?></th>
                        <?php if ($canViewAssets): ?>
                            <th class="ap-num"><?= $te('assets.col_assets') ?></th>
                            <th class="ap-num"><?= $te('assets.col_nbv_etb') ?></th>
                        <?php endif; ?>
                        <?php if ($canViewInventory): ?>
                            <th class="ap-num"><?= $te('assets.loc_col_stock') ?></th>
                        <?php endif; ?>
                        <th><?= $te('common.status') ?></th>
                        <th class="ap-num"><?= $te('common.actions') ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($items as $loc): ?>
                        <?php
                        $locId = (int) $loc['id'];
                        $depth = (int) ($loc['depth'] ?? 0);
                        $indentClass = (string) ($loc['indent_class'] ?? 'ap-loc-d0');
                        $isMatch = (bool) ($loc['is_filter_match'] ?? true);
                        $childCount = (int) ($loc['child_count'] ?? 0);
                        $descCount = (int) ($loc['descendant_count'] ?? 0);
                        $parentPath = (string) ($loc['parent_path'] ?? '');
                        $ownAssets = (int) ($loc['asset_count'] ?? 0);
                        $rollupAssets = (int) ($loc['rollup_asset_count'] ?? $ownAssets);
                        $ownNbv = (int) ($loc['total_nbv_cents'] ?? 0);
                        $rollupNbv = (int) ($loc['rollup_nbv_cents'] ?? $ownNbv);
                        $ownSkus = (int) ($loc['stock_item_count'] ?? 0);
                        $rollupSkus = (int) ($loc['rollup_stock_item_count'] ?? $ownSkus);
                        $displayAssets = ($isTree && $descCount > 0) ? $rollupAssets : $ownAssets;
                        $displayNbv = ($isTree && $descCount > 0) ? $rollupNbv : $ownNbv;
                        $displaySkus = ($isTree && $descCount > 0) ? $rollupSkus : $ownSkus;
                        ?>
                        <tr<?= !$isMatch ? ' class="ap-loc-dim"' : '' ?>>
                            <td><a class="ap-code-link" href="/asset/locations/<?= $locId ?>"><?= $e($loc['code']) ?></a></td>
                            <td>
                                <div class="ap-loc-node <?= $isTree ? $e($indentClass) : '' ?>">
                                    <?php if ($isTree && $depth > 0): ?>
                                        <span class="ap-loc-branch" aria-hidden="true"></span>
                                    <?php endif; ?>
                                    <div>
                                        <?php if (!$isTree && $parentPath !== ''): ?>
                                            <div class="ap-loc-crumb"><?= $e($parentPath) ?></div>
                                        <?php endif; ?>
                                        <a class="ap-item-title" href="/asset/locations/<?= $locId ?>"><?= $e($loc['name']) ?></a>
                                        <?php
                                        $metaParts = [];
                                        if (!empty($loc['location_type'])) {
                                            $metaParts[] = $locTypeLabel((string) $loc['location_type']);
                                        }
                                        if ($childCount > 0) {
                                            $metaParts[] = $t($childCount === 1 ? 'assets.loc_sub_one' : 'assets.loc_sub_many', ['count' => number_format($childCount)]);
                                        }
                                        if (!empty($loc['description'])) {
                                            $metaParts[] = (string) $loc['description'];
                                        }
                                        ?>
                                        <?php if ($metaParts !== []): ?>
                                            <div class="ap-item-sub"><?= $e(implode(' · ', $metaParts)) ?></div>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </td>
                            <td><?= $e($loc['lead_name'] ?? $t('common.unassigned')) ?></td>
                            <?php if ($canViewAssets): ?>
                                <td class="ap-num">
                                    <strong><?= number_format($displayAssets) ?></strong>
                                    <?php if ($descCount > 0): ?>
                                        <div class="ap-item-sub"><?= $isTree
                                            ? $te('assets.loc_direct_sub', ['count' => number_format($ownAssets)])
                                            : $te('assets.loc_total_incl_sub', ['count' => number_format($rollupAssets)]) ?></div>
                                    <?php elseif ((int) $loc['under_repair_count'] > 0): ?>
                                        <div class="ap-item-sub"><?= $te('assets.repair_count', ['count' => number_format((int) $loc['under_repair_count'])]) ?></div>
                                    <?php endif; ?>
                                </td>
                                <td class="ap-num">
                                    <strong><?= $e(EtbMoney::ofMinor($displayNbv)->format()) ?></strong>
                                    <span class="ap-bar-track ap-bar-fill-sm" aria-hidden="true">
                                        <span class="ap-bar-fill <?= $e(Snap::widthClass($displayNbv, max(1, $totalNbvCents))) ?>"></span>
                                    </span>
                                </td>
                            <?php endif; ?>
                            <?php if ($canViewInventory): ?>
                                <td class="ap-num">
                                    <?php if ($displaySkus > 0): ?>
                                        <strong><?= number_format($displaySkus) ?></strong>
                                        <?php if ($descCount > 0): ?>
                                            <div class="ap-item-sub"><?= $isTree
                                                ? $te('assets.loc_direct_sub', ['count' => number_format($ownSkus)])
                                                : $te('assets.loc_total_incl_sub', ['count' => number_format($rollupSkus)]) ?></div>
                                        <?php endif; ?>
                                    <?php else: ?>
                                        <span class="ap-muted">—</span>
                                    <?php endif; ?>
                                </td>
                            <?php endif; ?>
                            <td>
                                <span class="ap-pill ap-pill-<?= $loc['is_active'] ? 'ok' : 'muted' ?>"><?= $te($loc['is_active'] ? 'common.active' : 'common.inactive') ?></span>
                            </td>
                            <td class="ap-num">
                                <span class="ap-row-actions">
                                    <a class="ap-btn-sm" href="/asset/locations/<?= $locId ?>"><?= $te('common.view') ?></a>
                                    <?php if ($canCreate && $loc['is_active'] && ($depth + 1) < $maxDepth): ?>
                                        <a class="ap-btn-sm" href="/asset/locations?panel=create&amp;parent=<?= $locId ?>" title="<?= $te('assets.loc_btn_add_sub') ?>">+</a>
                                    <?php endif; ?>
                                    <?php if ($canEdit): ?>
                                        <a class="ap-btn-sm" href="/asset/locations?edit=<?= $locId ?>"><?= $te('common.edit') ?></a>
                                    <?php endif; ?>
                                    <?php if ($canDeactivate): ?>
                                        <form method="post" action="/asset/locations" class="ap-inline-form">
                                            <input type="hidden" name="_csrf" value="<?= $e($csrfToken) ?>">
                                            <input type="hidden" name="id" value="<?= $locId ?>">
                                            <input type="hidden" name="action" value="<?= $loc['is_active'] ? 'deactivate' : 'reactivate' ?>">
                                            <button type="submit" class="ap-btn-sm<?= $loc['is_active'] ? ' ap-btn-danger' : '' ?>">
                                                <?= $te($loc['is_active'] ? 'assets.btn_deactivate' : 'assets.btn_reactivate') ?>
                                            </button>
                                        </form>
                                    <?php endif; ?>
                                </span>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>

<?php if ($all !== [] && ($canViewAssets || $canViewInventory)): ?>
    <section class="ap-bottom-3" aria-label="<?= $te('assets.loc_bottom_aria') ?>">
        <?php if ($canViewAssets): ?>
            <article class="ap-card">
                <header class="ap-card-head"><h2><?= $te('assets.loc_top_nbv') ?></h2></header>
                <div class="ap-card-pad">
                    <?php foreach ($topNbv as $loc): ?>
                        <div class="ap-rank-row">
                            <div class="ap-rank-top">
                                <a href="/asset/locations/<?= (int) $loc['id'] ?>"><?= $e($loc['name']) ?></a>
                                <strong><?= $e(EtbMoney::ofMinor((int) $loc['total_nbv_cents'])->formatCompact()) ?> <?= $e($currency) ?></strong>
                            </div>
                            <div class="ap-bar-track">
                                <div class="ap-bar-fill <?= $e(Snap::widthClass((int) $loc['total_nbv_cents'], max(1, $totalNbvCents))) ?>"></div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </article>
        <?php endif; ?>
        <?php if ($canViewInventory): ?>
            <article class="ap-card">
                <header class="ap-card-head"><h2><?= $te('assets.loc_stock_title') ?></h2></header>
                <div class="ap-card-pad">
                    <?php if ($topInventoryLocations === []): ?>
                        <p class="ap-note-muted"><?= $te('assets.loc_stock_empty') ?></p>
                    <?php else: ?>
                        <?php $maxSkus = max(1, (int) $topInventoryLocations[0]['in_stock_skus']); ?>
                        <?php foreach ($topInventoryLocations as $sl): ?>
                            <div class="ap-rank-row">
                                <div class="ap-rank-top">
                                    <a href="/asset/locations/<?= (int) $sl['id'] ?>?tab=inventory"><?= $e($sl['name']) ?></a>
                                    <strong>
                                        <?= $te('assets.loc_sku_count', ['count' => number_format((int) $sl['in_stock_skus'])]) ?>
                                        <?php if ((int) $sl['low_stock_skus'] > 0): ?>
                                            <span class="ap-pill ap-pill-warn"><?= $te('assets.loc_low_count', ['count' => number_format((int) $sl['low_stock_skus'])]) ?></span>
                                        <?php endif; ?>
                                    </strong>
                                </div>
                                <div class="ap-bar-track">
                                    <div class="ap-bar-fill <?= $e(Snap::widthClass((int) $sl['in_stock_skus'], $maxSkus)) ?>"></div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </article>
        <?php endif; ?>
        <?php if ($canViewAssets): ?>
            <article class="ap-card">
                <header class="ap-card-head"><h2><?= $te('assets.loc_att_title') ?></h2></header>
                <div class="ap-card-pad">
                    <?php if ($attention === []): ?>
                        <p class="ap-note-muted"><?= $te('assets.loc_att_empty') ?></p>
                    <?php else: ?>
                        <?php foreach (array_slice($attention, 0, 5) as $loc): ?>
                            <div class="ap-rank-row">
                                <div class="ap-rank-top">
                                    <a href="/asset/locations/<?= (int) $loc['id'] ?>?tab=assets&amp;scope=direct"><?= $e($loc['name']) ?></a>
                                    <span class="ap-pill ap-pill-warn">
                                        <?= $te('assets.repair_count', ['count' => (int) $loc['under_repair_count']]) ?><?= (int) $loc['missing_count'] > 0 ? ' · ' . $te('assets.missing_count', ['count' => (int) $loc['missing_count']]) : '' ?>
                                    </span>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </article>
        <?php endif; ?>
    </section>
<?php endif; ?>
