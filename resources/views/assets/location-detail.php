<?php

declare(strict_types=1);

use App\Modules\Assets\Application\DTOs\AssetDashboardSnapshot as Snap;
use App\Modules\Assets\Domain\AssetStatusWorkflow;
use App\Modules\Assets\Presentation\Web\AssetWorkspaceContext as Ctx;
use App\Platform\Calendar\EthiopianCalendar;
use App\Platform\I18n\Locale;
use App\Platform\I18n\Translator;
use App\Platform\Money\EtbMoney;
use App\Platform\Units\UnitCatalog;

/**
 * Location Detail view (`/asset/locations/{id}`, PRD §5.5).
 *
 * @var array<string, mixed> $location
 * @var array<string, mixed> $node
 * @var ?array{id:int, code:string, name:string, is_active:bool} $parent
 * @var list<array{id:int, code:string, name:string, is_active:bool}> $ancestors
 * @var int $depth
 * @var int $maxDepth
 * @var list<array<string, mixed>> $children
 * @var bool $hasDescendants
 * @var int $descendantCount
 * @var string $scope
 * @var string $tab
 * @var array<string, int> $summary
 * @var array{items:list<array<string, mixed>>, total:int, page:int, per_page:int, total_pages:int} $assetsPage
 * @var string $assetStatus
 * @var list<string> $assetStatuses
 * @var array{items:list<array<string, mixed>>, total:int, page:int, per_page:int, total_pages:int} $inventoryPage
 * @var bool $includeZero
 * @var array{items:list<array<string, mixed>>, total:int, page:int, per_page:int, total_pages:int} $movementsPage
 * @var string $movKind
 * @var bool $canCreate
 * @var bool $canAddChild
 * @var bool $canEdit
 * @var bool $canDeactivate
 * @var bool $canViewAssets
 * @var bool $canCreateAsset
 * @var bool $canViewInventory
 * @var bool $canReceiveStock
 * @var bool $canViewCustody
 * @var bool $canCreateCustody
 * @var bool $canViewInvMovements
 * @var bool $canViewMovements
 * @var string $selfPath
 * @var ?array{tone:string, message:string} $flash
 * @var string $csrfToken
 * @var string $iconSprite
 * @var callable(mixed): string $e
 */

$t = static fn (string $k, array $p = []): string => Translator::text($k, $p);
$te = static fn (string $k, array $p = []): string => Translator::e($k, $p);
$tm = static fn (string $msg): string => $e(Translator::message($msg));
$currency = $t('common.currency');
$locId = (int) $location['id'];
$isActive = (bool) $location['is_active'];
$showSubLocCol = ($scope === 'subtree' && $hasDescendants);
$scopeParam = ($hasDescendants && $scope === 'direct') ? 'direct' : null;
$locTypeLabel = static function (?string $raw) use ($t): string {
    if ($raw === null || trim($raw) === '') {
        return $t('assets.loc_general');
    }
    $key = 'assets.loctype_' . trim($raw);
    $resolved = $t($key);
    return $resolved !== $key ? $resolved : $raw;
};
$lookup = static function (string $prefix, string $raw, ?string $fallback = null) use ($t): string {
    $key = $prefix . trim($raw);
    $resolved = $t($key);
    return $resolved !== $key ? $resolved : ($fallback ?? $raw);
};
$fmtDate = static fn (?string $ec): string => ($ec === null || $ec === '')
    ? '—'
    : (EthiopianCalendar::formatStoredDate($ec, Locale::current()) ?: $ec);

$urlFor = static fn (array $extra = []): string => $selfPath . Ctx::queryString([
    'tab' => $tab !== 'overview' ? $tab : null,
    'scope' => $scopeParam,
    ...$extra,
]);

// Build permission-aware KPI band (no restricted counts exposed).
$kpiCells = [];
if ($canViewAssets) {
    $kpiCells[] = [
        'hero' => true,
        'label' => $t('assets.loc_assigned_assets'),
        'value' => number_format($summary['asset_count']),
        'unit' => '',
        'sub' => $t('assets.loc_kpi_asset_split', [
            'service' => number_format($summary['in_service_count']),
            'repair' => number_format($summary['under_repair_count']),
            'missing' => number_format($summary['missing_count']),
        ]),
    ];
    $kpiCells[] = [
        'hero' => false,
        'label' => $t('assets.kpi_nbv'),
        'value' => EtbMoney::ofMinor($summary['total_nbv_cents'])->format(),
        'unit' => $currency,
        'sub' => $t('assets.loc_cost_sub', ['amount' => EtbMoney::ofMinor($summary['total_cost_cents'])->format()]),
    ];
}
if ($canViewInventory) {
    $kpiCells[] = [
        'hero' => !$canViewAssets,
        'label' => $t('assets.loc_detail_kpi_inventory'),
        'value' => number_format($summary['inventory_sku_count']),
        'unit' => '',
        'sub' => $t('assets.loc_detail_kpi_inv_sub', [
            'instock' => number_format($summary['inventory_in_stock_count']),
            'issued' => number_format($summary['inventory_issued_count']),
            'low' => number_format($summary['inventory_low_stock_count']),
        ]),
    ];
}
if ($canViewMovements && (!$canViewAssets || !$canViewInventory)) {
    $kpiCells[] = [
        'hero' => $kpiCells === [],
        'label' => $t('assets.loc_tab_movements'),
        'value' => number_format($summary['total_movement_count']),
        'unit' => '',
        'sub' => $t('assets.loc_detail_kpi_mov_sub', [
            'custody' => number_format($summary['custody_movement_count']),
            'inv' => number_format($summary['inventory_movement_count']),
        ]),
    ];
}
$kpiCells[] = [
    'hero' => $kpiCells === [],
    'label' => $t('assets.loc_sublocations_title'),
    'value' => number_format(count($children)),
    'unit' => '',
    'sub' => $descendantCount > count($children)
        ? $t('assets.loc_detail_kpi_desc_sub', ['total' => number_format($descendantCount), 'level' => $depth + 1, 'max' => $maxDepth])
        : $t('assets.loc_detail_kpi_level_sub', ['level' => $depth + 1, 'max' => $maxDepth]),
];
$kpiClass = match (count($kpiCells)) {
    1, 2 => 'ap-kpi-band ap-kpi-band-2',
    3 => 'ap-kpi-band ap-kpi-band-3',
    default => 'ap-kpi-band',
};
$backHref = $parent !== null ? '/asset/locations/' . $parent['id'] : '/asset/locations';
$fullPath = (string) ($node['path'] ?? $location['name']);
?>

<section class="ap-head">
    <div class="ap-head-main">
        <a class="ap-back-btn" href="<?= $e($backHref) ?>" aria-label="<?= $te('assets.loc_back_to_list') ?>">
            <svg aria-hidden="true"><use href="<?= $iconSprite ?>#arrow-left"></use></svg>
        </a>
        <div>
            <?php if ($ancestors !== []): ?>
                <div class="ap-loc-crumb">
                    <?php foreach ($ancestors as $i => $anc): ?>
                        <?php if ($i > 0): ?><span aria-hidden="true"> / </span><?php endif; ?>
                        <a href="/asset/locations/<?= (int) $anc['id'] ?>"><?= $e($anc['name']) ?></a>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
            <div class="ap-title-row">
                <h1 class="ap-title"><?= $e($location['name']) ?></h1>
                <span class="ap-code"><?= $e($location['code']) ?></span>
                <span class="ap-pill ap-pill-<?= $isActive ? 'ok' : 'muted' ?>"><?= $te($isActive ? 'common.active' : 'common.inactive') ?></span>
                <?php if (!empty($location['location_type'])): ?>
                    <span class="ap-pill ap-pill-info"><?= $e($locTypeLabel((string) $location['location_type'])) ?></span>
                <?php endif; ?>
            </div>
            <p class="ap-subtitle">
                <?= $te('assets.loc_lead_prefix', ['name' => (string) ($location['lead_name'] ?? $t('common.unassigned'))]) ?>
                <?php if (!empty($location['description'])): ?>
                    · <?= $e($location['description']) ?>
                <?php endif; ?>
            </p>
        </div>
    </div>
    <div class="ap-actions">
        <?php if ($canAddChild): ?>
            <a class="ad-btn ad-btn-primary" href="/asset/locations<?= $e(Ctx::queryString(['panel' => 'create', 'parent' => $locId, 'return' => $selfPath])) ?>">
                <svg aria-hidden="true"><use href="<?= $iconSprite ?>#plus"></use></svg>
                <span><?= $te('assets.loc_btn_add_sub') ?></span>
            </a>
        <?php endif; ?>
        <?php if ($canEdit): ?>
            <a class="ad-btn ad-btn-secondary" href="/asset/locations<?= $e(Ctx::queryString(['edit' => $locId, 'return' => $selfPath])) ?>">
                <svg aria-hidden="true"><use href="<?= $iconSprite ?>#edit"></use></svg>
                <span><?= $te('common.edit') ?></span>
            </a>
        <?php endif; ?>
        <?php if ($canDeactivate): ?>
            <form method="post" action="/asset/locations" class="ap-inline-form">
                <input type="hidden" name="_csrf" value="<?= $e($csrfToken) ?>">
                <input type="hidden" name="id" value="<?= $locId ?>">
                <input type="hidden" name="return" value="<?= $e($selfPath) ?>">
                <input type="hidden" name="action" value="<?= $isActive ? 'deactivate' : 'reactivate' ?>">
                <button type="submit" class="ad-btn <?= $isActive ? 'ap-btn-danger-lg' : 'ad-btn-secondary' ?>">
                    <?= $te($isActive ? 'assets.btn_deactivate' : 'assets.btn_reactivate') ?>
                </button>
            </form>
        <?php endif; ?>
    </div>
</section>

<?php if ($flash !== null): ?>
    <div class="ap-flash ap-flash-<?= $e($flash['tone']) ?>" role="status">
        <svg aria-hidden="true"><use href="<?= $iconSprite ?>#<?= $flash['tone'] === 'ok' ? 'check-circle' : 'alert' ?>"></use></svg>
        <div><?= $tm($flash['message']) ?></div>
    </div>
<?php endif; ?>

<?php if ($hasDescendants): ?>
    <div class="ap-scope-bar" role="region" aria-label="<?= $te('assets.loc_scope_aria') ?>">
        <span class="ap-muted"><?= $te('assets.loc_scope_label') ?></span>
        <div class="ap-view-toggle" role="group">
            <a class="ap-btn-sm<?= $scope === 'subtree' ? ' ap-btn-primary-sm' : '' ?>" href="<?= $e($urlFor(['scope' => null, 'page' => null])) ?>">
                <?= $te($descendantCount === 1 ? 'assets.loc_scope_subtree_one' : 'assets.loc_scope_subtree_many', ['count' => number_format($descendantCount)]) ?>
            </a>
            <a class="ap-btn-sm<?= $scope === 'direct' ? ' ap-btn-primary-sm' : '' ?>" href="<?= $e($urlFor(['scope' => 'direct', 'page' => null])) ?>">
                <?= $te('assets.loc_scope_direct') ?>
            </a>
        </div>
    </div>
<?php endif; ?>

<section class="<?= $e($kpiClass) ?>" aria-label="<?= $te('assets.loc_detail_summary_aria') ?>">
    <?php foreach ($kpiCells as $cell): ?>
        <div class="ap-kpi-cell<?= $cell['hero'] ? ' ap-kpi-hero' : '' ?>">
            <span class="ap-kpi-label"><?= $e($cell['label']) ?></span>
            <div class="ap-kpi-value"><?= $e($cell['value']) ?><?php if ($cell['unit'] !== ''): ?><span class="ap-kpi-unit"><?= $e($cell['unit']) ?></span><?php endif; ?></div>
            <span class="ap-kpi-sub"><?= $e($cell['sub']) ?></span>
        </div>
    <?php endforeach; ?>
</section>

<nav class="ap-tabs" aria-label="<?= $te('assets.loc_detail_tabs_aria') ?>">
    <a class="ap-tab<?= $tab === 'overview' ? ' is-active' : '' ?>" href="<?= $e($urlFor(['tab' => null, 'page' => null, 'status' => null, 'zero' => null, 'kind' => null])) ?>">
        <?= $te('assets.tab_overview') ?>
    </a>
    <?php if ($canViewAssets): ?>
        <a class="ap-tab<?= $tab === 'assets' ? ' is-active' : '' ?>" href="<?= $e($urlFor(['tab' => 'assets', 'page' => null, 'zero' => null, 'kind' => null])) ?>">
            <?= $te('assets.loc_tab_assets') ?>
            <span class="ap-tab-count"><?= number_format($summary['asset_count']) ?></span>
        </a>
    <?php endif; ?>
    <?php if ($canViewInventory): ?>
        <a class="ap-tab<?= $tab === 'inventory' ? ' is-active' : '' ?>" href="<?= $e($urlFor(['tab' => 'inventory', 'page' => null, 'status' => null, 'kind' => null])) ?>">
            <?= $te('assets.loc_tab_inventory') ?>
            <span class="ap-tab-count"><?= number_format($summary['inventory_sku_count']) ?></span>
        </a>
    <?php endif; ?>
    <?php if ($canViewMovements): ?>
        <a class="ap-tab<?= $tab === 'movements' ? ' is-active' : '' ?>" href="<?= $e($urlFor(['tab' => 'movements', 'page' => null, 'status' => null, 'zero' => null])) ?>">
            <?= $te('assets.loc_tab_movements') ?>
            <span class="ap-tab-count"><?= number_format($summary['total_movement_count']) ?></span>
        </a>
    <?php endif; ?>
</nav>

<?php if ($tab === 'overview'): ?>
    <div class="ap-detail-grid">
        <article class="ap-card">
            <header class="ap-card-head"><h2><?= $te('assets.loc_info_title') ?></h2></header>
            <div class="ap-card-pad">
                <dl class="ap-dl">
                    <div>
                        <dt><?= $te('assets.field_loc_code') ?></dt>
                        <dd><span class="ap-code"><?= $e($location['code']) ?></span></dd>
                    </div>
                    <div>
                        <dt><?= $te('common.type') ?></dt>
                        <dd><?= $e($locTypeLabel($location['location_type'] ?? null)) ?></dd>
                    </div>
                    <div>
                        <dt><?= $te('assets.field_loc_parent') ?></dt>
                        <dd>
                            <?php if ($parent !== null): ?>
                                <a href="/asset/locations/<?= (int) $parent['id'] ?>"><?= $e($parent['name']) ?></a>
                                <span class="ap-note-muted">(<?= $e($parent['code']) ?>)</span>
                            <?php else: ?>
                                <?= $te('assets.loc_top_level_badge') ?>
                            <?php endif; ?>
                        </dd>
                    </div>
                    <div>
                        <dt><?= $te('assets.col_lead') ?></dt>
                        <dd><?= $e($location['lead_name'] ?? $t('common.unassigned')) ?></dd>
                    </div>
                    <div class="ap-dl-span">
                        <dt><?= $te('assets.loc_field_full_path') ?></dt>
                        <dd><?= $e($fullPath) ?></dd>
                    </div>
                    <div class="ap-dl-span">
                        <dt><?= $te('common.description') ?></dt>
                        <dd><?= $e($location['description'] ?? $t('common.no_description')) ?></dd>
                    </div>
                </dl>
            </div>
        </article>

        <article class="ap-card">
            <header class="ap-card-head"><h2><?= $te('assets.loc_quick_actions') ?></h2></header>
            <div class="ap-card-pad ap-quick-links">
                <?php if ($canViewAssets): ?>
                    <a class="ap-btn-sm ap-btn-block" href="/asset/register?location=<?= $locId ?>"><?= $te('assets.loc_qa_open_register') ?></a>
                <?php endif; ?>
                <?php if ($canCreateAsset && $isActive): ?>
                    <a class="ap-btn-sm ap-btn-block" href="/asset/register/new?location=<?= $locId ?>"><?= $te('assets.loc_qa_register_asset') ?></a>
                <?php endif; ?>
                <?php if ($canViewInventory): ?>
                    <a class="ap-btn-sm ap-btn-block" href="/asset/inventory?location_id=<?= $locId ?>"><?= $te('assets.loc_qa_open_inventory') ?></a>
                <?php endif; ?>
                <?php if ($canReceiveStock && $isActive): ?>
                    <a class="ap-btn-sm ap-btn-block" href="/asset/inventory/movements?panel=receive&amp;location_id=<?= $locId ?>"><?= $te('assets.loc_qa_receive_stock') ?></a>
                <?php endif; ?>
                <?php if ($canCreateCustody && $isActive): ?>
                    <a class="ap-btn-sm ap-btn-block" href="/asset/custody?panel=transfer"><?= $te('assets.cust_btn_transfer') ?></a>
                <?php endif; ?>
                <a class="ap-btn-sm ap-btn-block" href="/asset/locations"><?= $te('assets.loc_qa_all_locations') ?></a>
            </div>
        </article>
    </div>

    <section class="ap-card ap-mt-16" aria-label="<?= $te('assets.loc_sublocations_title') ?>">
        <header class="ap-card-head">
            <div>
                <h2><?= $te('assets.loc_sublocations_title') ?></h2>
                <p><?= $te('assets.loc_sublocations_sub') ?></p>
            </div>
            <?php if ($canAddChild): ?>
                <a class="ap-btn-sm ap-btn-primary-sm" href="/asset/locations<?= $e(Ctx::queryString(['panel' => 'create', 'parent' => $locId, 'return' => $selfPath])) ?>">
                    <?= $te('assets.loc_btn_add_sub') ?>
                </a>
            <?php endif; ?>
        </header>
        <?php if ($children === []): ?>
            <div class="ap-card-pad">
                <p class="ap-note-muted">
                    <?= $te(($depth + 1) >= $maxDepth ? 'assets.loc_max_depth_note' : 'assets.loc_sublocations_empty', ['max' => $maxDepth]) ?>
                </p>
            </div>
        <?php else: ?>
            <div class="ap-table-wrap">
                <table class="ap-table">
                    <thead>
                        <tr>
                            <th><?= $te('common.code') ?></th>
                            <th><?= $te('assets.col_location') ?></th>
                            <th><?= $te('common.type') ?></th>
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
                        <?php foreach ($children as $ch): ?>
                            <?php
                            $chId = (int) $ch['id'];
                            $chDesc = (int) ($ch['descendant_count'] ?? 0);
                            $chAssets = (int) ($ch['rollup_asset_count'] ?? $ch['asset_count'] ?? 0);
                            $chNbv = (int) ($ch['rollup_nbv_cents'] ?? $ch['total_nbv_cents'] ?? 0);
                            $chSkus = (int) ($ch['rollup_stock_item_count'] ?? $ch['stock_item_count'] ?? 0);
                            ?>
                            <tr>
                                <td><a class="ap-code-link" href="/asset/locations/<?= $chId ?>"><?= $e($ch['code']) ?></a></td>
                                <td>
                                    <a class="ap-item-title" href="/asset/locations/<?= $chId ?>"><?= $e($ch['name']) ?></a>
                                    <?php if ($chDesc > 0): ?>
                                        <div class="ap-item-sub"><?= $te($chDesc === 1 ? 'assets.loc_sub_one' : 'assets.loc_sub_many', ['count' => number_format($chDesc)]) ?></div>
                                    <?php endif; ?>
                                </td>
                                <td><?= $e($locTypeLabel($ch['location_type'] ?? null)) ?></td>
                                <td><?= $e($ch['lead_name'] ?? $t('common.unassigned')) ?></td>
                                <?php if ($canViewAssets): ?>
                                    <td class="ap-num"><strong><?= number_format($chAssets) ?></strong></td>
                                    <td class="ap-num"><?= $e(EtbMoney::ofMinor($chNbv)->format()) ?></td>
                                <?php endif; ?>
                                <?php if ($canViewInventory): ?>
                                    <td class="ap-num"><?= $chSkus > 0 ? number_format($chSkus) : '—' ?></td>
                                <?php endif; ?>
                                <td><span class="ap-pill ap-pill-<?= $ch['is_active'] ? 'ok' : 'muted' ?>"><?= $te($ch['is_active'] ? 'common.active' : 'common.inactive') ?></span></td>
                                <td class="ap-num"><a class="ap-btn-sm" href="/asset/locations/<?= $chId ?>"><?= $te('common.view') ?></a></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>

    <?php if ($canViewMovements && $movementsPage['items'] !== []): ?>
        <section class="ap-card ap-mt-16" aria-label="<?= $te('assets.loc_recent_movements') ?>">
            <header class="ap-card-head">
                <h2><?= $te('assets.loc_recent_movements') ?></h2>
                <a class="ap-btn-sm" href="<?= $e($urlFor(['tab' => 'movements', 'page' => null])) ?>"><?= $te('assets.loc_view_all_movements') ?></a>
            </header>
            <div class="ap-table-wrap">
                <table class="ap-table">
                    <thead>
                        <tr>
                            <th><?= $te('assets.col_date_ec') ?></th>
                            <th><?= $te('assets.loc_col_direction') ?></th>
                            <th><?= $te('assets.col_ref') ?></th>
                            <th><?= $te('assets.loc_col_record') ?></th>
                            <th><?= $te('common.type') ?></th>
                            <th><?= $te('assets.col_actor') ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($movementsPage['items'] as $m): ?>
                            <?php
                            $isCust = $m['kind'] === 'custody';
                            $dir = (string) $m['direction'];
                            $dirTone = $dir === 'in' ? 'ok' : ($dir === 'out' ? 'warn' : 'info');
                            $typeLabel = $isCust
                                ? $lookup('assets.cust_type_', (string) $m['sub_type'])
                                : $lookup('inventory.mov_', (string) $m['sub_type']);
                            ?>
                            <tr>
                                <td><?= $e($fmtDate((string) $m['date_ec'])) ?></td>
                                <td><span class="ap-pill ap-pill-<?= $dirTone ?>"><?= $te('assets.loc_dir_' . $dir) ?></span></td>
                                <td><span class="ap-code"><?= $e($m['reference_code']) ?></span></td>
                                <td>
                                    <?php if ($isCust && $canViewAssets): ?>
                                        <a href="/asset/items/<?= (int) $m['subject_id'] ?>"><?= $e($m['subject_name']) ?></a>
                                    <?php elseif (!$isCust && $canViewInventory): ?>
                                        <a href="/asset/inventory/items/<?= (int) $m['subject_id'] ?>"><?= $e($m['subject_name']) ?></a>
                                    <?php else: ?>
                                        <?= $e($m['subject_name']) ?>
                                    <?php endif; ?>
                                    <div class="ap-item-sub"><?= $e($m['subject_code']) ?></div>
                                </td>
                                <td><?= $e($typeLabel) ?></td>
                                <td><?= $e($m['actor_name'] !== '' ? $m['actor_name'] : '—') ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </section>
    <?php endif; ?>

    <?php if (!empty($canViewDocuments)): ?>
        <?php
        $docEntityType = 'location';
        $docEntityId = $locId;
        $docReturnTo = $selfPath;
        $docItems = $locationDocuments ?? [];
        $docCanUpload = !empty($canUploadDocuments);
        $docCanDelete = !empty($canDeleteDocuments);
        require dirname(__DIR__) . '/components/documents-panel.php';
        ?>
    <?php endif; ?>

<?php elseif ($tab === 'assets' && $canViewAssets): ?>
    <section class="ap-card" aria-label="<?= $te('assets.loc_tab_assets') ?>">
        <div class="ap-toolbar">
            <form method="get" action="<?= $e($selfPath) ?>" class="ap-filters">
                <input type="hidden" name="tab" value="assets">
                <?php if ($scopeParam !== null): ?><input type="hidden" name="scope" value="<?= $e($scopeParam) ?>"><?php endif; ?>
                <select name="status" class="ap-select" aria-label="<?= $te('assets.filter_status_aria') ?>">
                    <option value="active"<?= $assetStatus === 'active' ? ' selected' : '' ?>><?= $te('assets.loc_status_active_assets') ?></option>
                    <option value="all"<?= $assetStatus === 'all' ? ' selected' : '' ?>><?= $te('assets.all_statuses') ?></option>
                    <?php foreach ($assetStatuses as $st): ?>
                        <option value="<?= $e($st) ?>"<?= $assetStatus === $st ? ' selected' : '' ?>><?= $e($lookup('assets.status_', $st, AssetStatusWorkflow::meta($st)['label'])) ?></option>
                    <?php endforeach; ?>
                </select>
                <button type="submit" class="ap-btn-sm ap-btn-primary-sm"><?= $te('common.filter') ?></button>
            </form>
            <?php if ($canCreateAsset && $isActive): ?>
                <a class="ap-btn-sm" href="/asset/register/new?location=<?= $locId ?>"><?= $te('assets.loc_qa_register_asset') ?></a>
            <?php endif; ?>
        </div>
        <?php if ($assetsPage['items'] === []): ?>
            <div class="ap-empty">
                <span class="ap-empty-icon" aria-hidden="true"><svg aria-hidden="true"><use href="<?= $iconSprite ?>#box"></use></svg></span>
                <h3><?= $te('assets.loc_assets_empty_title') ?></h3>
                <p><?= $te('assets.loc_assets_empty_body') ?></p>
            </div>
        <?php else: ?>
            <div class="ap-table-wrap">
                <table class="ap-table">
                    <thead>
                        <tr>
                            <th><?= $te('assets.col_asset_num') ?></th>
                            <th><?= $te('assets.col_asset') ?></th>
                            <th><?= $te('assets.col_category') ?></th>
                            <?php if ($showSubLocCol): ?><th><?= $te('assets.col_location') ?></th><?php endif; ?>
                            <th><?= $te('assets.col_custodian') ?></th>
                            <th><?= $te('common.status') ?></th>
                            <th class="ap-num"><?= $te('assets.col_nbv_etb') ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($assetsPage['items'] as $a): ?>
                            <?php
                            $sm = AssetStatusWorkflow::meta((string) $a['status']);
                            $stLabel = $lookup('assets.status_', (string) $a['status'], $sm['label']);
                            ?>
                            <tr>
                                <td><a class="ap-code-link" href="/asset/items/<?= (int) $a['id'] ?>"><?= $e($a['asset_number']) ?></a></td>
                                <td>
                                    <a class="ap-item-title" href="/asset/items/<?= (int) $a['id'] ?>"><?= $e($a['name']) ?></a>
                                    <?php if (!empty($a['serial_number'])): ?><div class="ap-item-sub"><?= $e($a['serial_number']) ?></div><?php endif; ?>
                                </td>
                                <td>
                                    <span class="ap-cat-tag">
                                        <span class="ap-cat-dot <?= $e(Snap::colorClass((int) $a['category_color'])) ?>" aria-hidden="true"></span>
                                        <?= $e($a['category_name']) ?>
                                    </span>
                                </td>
                                <?php if ($showSubLocCol): ?>
                                    <td><a href="/asset/locations/<?= (int) $a['location_id'] ?>"><?= $e($a['location_name']) ?></a></td>
                                <?php endif; ?>
                                <td><?= $e($a['custodian_name'] ?? $t('common.unassigned')) ?></td>
                                <td><span class="ap-pill ap-pill-<?= $e($sm['tone']) ?>"><?= $e($stLabel) ?></span></td>
                                <td class="ap-num"><?= $e(EtbMoney::ofMinor((int) $a['nbv_cents'])->format()) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php if ($assetsPage['total_pages'] > 1): ?>
                <div class="ap-pager">
                    <span><?= $te('common.page_of', ['page' => $assetsPage['page'], 'total' => $assetsPage['total_pages']]) ?></span>
                    <div class="ap-pager-links">
                        <?php if ($assetsPage['page'] > 1): ?>
                            <a class="ap-btn-sm" href="<?= $e($urlFor(['status' => $assetStatus !== 'active' ? $assetStatus : null, 'page' => $assetsPage['page'] - 1])) ?>"><?= $te('common.previous') ?></a>
                        <?php endif; ?>
                        <?php if ($assetsPage['page'] < $assetsPage['total_pages']): ?>
                            <a class="ap-btn-sm" href="<?= $e($urlFor(['status' => $assetStatus !== 'active' ? $assetStatus : null, 'page' => $assetsPage['page'] + 1])) ?>"><?= $te('common.next') ?></a>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endif; ?>
        <?php endif; ?>
    </section>

<?php elseif ($tab === 'inventory' && $canViewInventory): ?>
    <section class="ap-card" aria-label="<?= $te('assets.loc_tab_inventory') ?>">
        <div class="ap-toolbar">
            <form method="get" action="<?= $e($selfPath) ?>" class="ap-filters">
                <input type="hidden" name="tab" value="inventory">
                <?php if ($scopeParam !== null): ?><input type="hidden" name="scope" value="<?= $e($scopeParam) ?>"><?php endif; ?>
                <label class="ap-check-row">
                    <input type="checkbox" name="zero" value="1"<?= $includeZero ? ' checked' : '' ?>>
                    <span><?= $te('assets.loc_inv_include_zero') ?></span>
                </label>
                <button type="submit" class="ap-btn-sm ap-btn-primary-sm"><?= $te('common.apply') ?></button>
            </form>
            <?php if ($canReceiveStock && $isActive): ?>
                <a class="ap-btn-sm" href="/asset/inventory/movements?panel=receive&amp;location_id=<?= $locId ?>"><?= $te('assets.loc_qa_receive_stock') ?></a>
            <?php endif; ?>
        </div>
        <?php if ($inventoryPage['items'] === []): ?>
            <div class="ap-empty">
                <span class="ap-empty-icon" aria-hidden="true"><svg aria-hidden="true"><use href="<?= $iconSprite ?>#archive"></use></svg></span>
                <h3><?= $te('assets.loc_inv_empty_title') ?></h3>
                <p><?= $te('assets.loc_inv_empty_body') ?></p>
            </div>
        <?php else: ?>
            <div class="ap-table-wrap">
                <table class="ap-table">
                    <thead>
                        <tr>
                            <th><?= $te('common.code') ?></th>
                            <th><?= $te('inventory.col_item') ?></th>
                            <th><?= $te('common.type') ?></th>
                            <?php if ($showSubLocCol): ?><th><?= $te('assets.col_location') ?></th><?php endif; ?>
                            <th class="ap-num"><?= $te('inventory.col_on_hand') ?></th>
                            <th class="ap-num"><?= $te('inventory.col_issued') ?></th>
                            <th><?= $te('common.status') ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($inventoryPage['items'] as $b): ?>
                            <?php
                            $unitSym = UnitCatalog::symbol((string) $b['base_unit']);
                            $stKey = (string) $b['stock_status'];
                            $stTone = $stKey === 'ok' ? 'ok' : ($stKey === 'low' ? 'warn' : 'muted');
                            $isReusable = (string) $b['item_type'] === 'reusable';
                            ?>
                            <tr>
                                <td><a class="ap-code-link" href="/asset/inventory/items/<?= (int) $b['item_id'] ?>"><?= $e($b['item_code']) ?></a></td>
                                <td>
                                    <a class="ap-item-title" href="/asset/inventory/items/<?= (int) $b['item_id'] ?>"><?= $e($b['item_name']) ?></a>
                                    <?php if (!empty($b['category_name'])): ?><div class="ap-item-sub"><?= $e($b['category_name']) ?></div><?php endif; ?>
                                </td>
                                <td><?= $te('inventory.type_' . (string) $b['item_type']) ?></td>
                                <?php if ($showSubLocCol): ?>
                                    <td><a href="/asset/locations/<?= (int) $b['location_id'] ?>"><?= $e($b['location_name']) ?></a></td>
                                <?php endif; ?>
                                <td class="ap-num"><strong><?= $e(UnitCatalog::format((string) $b['on_hand_qty']) . ' ' . $unitSym) ?></strong></td>
                                <td class="ap-num"><?= $isReusable ? $e(UnitCatalog::format((string) $b['issued_qty']) . ' ' . $unitSym) : '—' ?></td>
                                <td><span class="ap-pill ap-pill-<?= $stTone ?>"><?= $te('inventory.stock_' . $stKey) ?></span></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php if ($inventoryPage['total_pages'] > 1): ?>
                <div class="ap-pager">
                    <span><?= $te('common.page_of', ['page' => $inventoryPage['page'], 'total' => $inventoryPage['total_pages']]) ?></span>
                    <div class="ap-pager-links">
                        <?php if ($inventoryPage['page'] > 1): ?>
                            <a class="ap-btn-sm" href="<?= $e($urlFor(['zero' => $includeZero ? '1' : null, 'page' => $inventoryPage['page'] - 1])) ?>"><?= $te('common.previous') ?></a>
                        <?php endif; ?>
                        <?php if ($inventoryPage['page'] < $inventoryPage['total_pages']): ?>
                            <a class="ap-btn-sm" href="<?= $e($urlFor(['zero' => $includeZero ? '1' : null, 'page' => $inventoryPage['page'] + 1])) ?>"><?= $te('common.next') ?></a>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endif; ?>
        <?php endif; ?>
    </section>

<?php elseif ($tab === 'movements' && $canViewMovements): ?>
    <section class="ap-card" aria-label="<?= $te('assets.loc_tab_movements') ?>">
        <?php if ($canViewCustody && $canViewInvMovements): ?>
            <div class="ap-toolbar">
                <form method="get" action="<?= $e($selfPath) ?>" class="ap-filters">
                    <input type="hidden" name="tab" value="movements">
                    <?php if ($scopeParam !== null): ?><input type="hidden" name="scope" value="<?= $e($scopeParam) ?>"><?php endif; ?>
                    <select name="kind" class="ap-select" aria-label="<?= $te('assets.loc_mov_filter_aria') ?>">
                        <option value="all"<?= $movKind === 'all' ? ' selected' : '' ?>><?= $te('assets.loc_mov_all') ?></option>
                        <option value="custody"<?= $movKind === 'custody' ? ' selected' : '' ?>><?= $te('assets.loc_mov_custody') ?></option>
                        <option value="inventory"<?= $movKind === 'inventory' ? ' selected' : '' ?>><?= $te('assets.loc_mov_inventory') ?></option>
                    </select>
                    <button type="submit" class="ap-btn-sm ap-btn-primary-sm"><?= $te('common.filter') ?></button>
                </form>
                <div class="ap-row-actions">
                    <a class="ap-btn-sm" href="/asset/custody"><?= $te('assets.nav_custody') ?></a>
                    <a class="ap-btn-sm" href="/asset/inventory/movements?location_id=<?= $locId ?>"><?= $te('assets.loc_qa_inv_ledger') ?></a>
                </div>
            </div>
        <?php endif; ?>
        <?php if ($movementsPage['items'] === []): ?>
            <div class="ap-empty">
                <span class="ap-empty-icon" aria-hidden="true"><svg aria-hidden="true"><use href="<?= $iconSprite ?>#history"></use></svg></span>
                <h3><?= $te('assets.loc_mov_empty_title') ?></h3>
                <p><?= $te('assets.loc_mov_empty_body') ?></p>
            </div>
        <?php else: ?>
            <div class="ap-table-wrap">
                <table class="ap-table">
                    <thead>
                        <tr>
                            <th><?= $te('assets.col_date_ec') ?></th>
                            <th><?= $te('assets.loc_col_direction') ?></th>
                            <th><?= $te('assets.col_ref') ?></th>
                            <th><?= $te('common.type') ?></th>
                            <th><?= $te('assets.loc_col_record') ?></th>
                            <th><?= $te('assets.loc_col_route_party') ?></th>
                            <th class="ap-num"><?= $te('assets.loc_col_qty_cond') ?></th>
                            <th><?= $te('assets.col_actor') ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($movementsPage['items'] as $m): ?>
                            <?php
                            $isCust = $m['kind'] === 'custody';
                            $dir = (string) $m['direction'];
                            $dirTone = $dir === 'in' ? 'ok' : ($dir === 'out' ? 'warn' : 'info');
                            $typeLabel = $isCust
                                ? $lookup('assets.cust_type_', (string) $m['sub_type'])
                                : $lookup('inventory.mov_', (string) $m['sub_type']);
                            ?>
                            <tr>
                                <td><?= $e($fmtDate((string) $m['date_ec'])) ?></td>
                                <td><span class="ap-pill ap-pill-<?= $dirTone ?>"><?= $te('assets.loc_dir_' . $dir) ?></span></td>
                                <td><span class="ap-code"><?= $e($m['reference_code']) ?></span></td>
                                <td>
                                    <?= $e($typeLabel) ?>
                                    <div class="ap-item-sub"><?= $te($isCust ? 'assets.loc_mov_kind_asset' : 'assets.loc_mov_kind_stock') ?></div>
                                </td>
                                <td>
                                    <?php if ($isCust && $canViewAssets): ?>
                                        <a href="/asset/items/<?= (int) $m['subject_id'] ?>"><?= $e($m['subject_name']) ?></a>
                                    <?php elseif (!$isCust && $canViewInventory): ?>
                                        <a href="/asset/inventory/items/<?= (int) $m['subject_id'] ?>"><?= $e($m['subject_name']) ?></a>
                                    <?php else: ?>
                                        <?= $e($m['subject_name']) ?>
                                    <?php endif; ?>
                                    <div class="ap-item-sub"><?= $e($m['subject_code']) ?></div>
                                </td>
                                <td>
                                    <?php if ($isCust): ?>
                                        <?php
                                        $fromText = $m['from_location_name'] ?? $m['from_party'] ?? $t('common.unassigned');
                                        $toText = $m['to_location_name'] ?? $m['to_party'] ?? $t('common.unassigned');
                                        ?>
                                        <?= $e($fromText . ' → ' . $toText) ?>
                                        <?php if (!empty($m['to_party']) && $m['to_party'] !== $toText): ?>
                                            <div class="ap-item-sub"><?= $e($m['to_party']) ?></div>
                                        <?php endif; ?>
                                    <?php else: ?>
                                        <?php
                                        $party = $m['from_party'] ?? $m['to_party'] ?? $m['to_location_name'] ?? '—';
                                        ?>
                                        <?= $e($party) ?>
                                        <?php if ($showSubLocCol && !empty($m['to_location_name']) && $party !== $m['to_location_name']): ?>
                                            <div class="ap-item-sub"><?= $e($m['to_location_name']) ?></div>
                                        <?php endif; ?>
                                    <?php endif; ?>
                                </td>
                                <td class="ap-num">
                                    <?php if ($isCust): ?>
                                        <?= $e($m['extra_label'] ?? '—') ?>
                                    <?php else: ?>
                                        <?php
                                        $delta = (string) ($m['delta_text'] ?? '0');
                                        $sign = UnitCatalog::compare($delta, '0') > 0 ? '+' : '';
                                        $bSym = UnitCatalog::symbol((string) ($m['base_unit'] ?? $m['unit_code'] ?? 'pcs'));
                                        ?>
                                        <strong><?= $e($sign . UnitCatalog::format($delta) . ' ' . $bSym) ?></strong>
                                    <?php endif; ?>
                                </td>
                                <td><?= $e($m['actor_name'] !== '' ? $m['actor_name'] : '—') ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php if ($movementsPage['total_pages'] > 1): ?>
                <div class="ap-pager">
                    <span><?= $te('common.page_of', ['page' => $movementsPage['page'], 'total' => $movementsPage['total_pages']]) ?></span>
                    <div class="ap-pager-links">
                        <?php if ($movementsPage['page'] > 1): ?>
                            <a class="ap-btn-sm" href="<?= $e($urlFor(['kind' => $movKind !== 'all' ? $movKind : null, 'page' => $movementsPage['page'] - 1])) ?>"><?= $te('common.previous') ?></a>
                        <?php endif; ?>
                        <?php if ($movementsPage['page'] < $movementsPage['total_pages']): ?>
                            <a class="ap-btn-sm" href="<?= $e($urlFor(['kind' => $movKind !== 'all' ? $movKind : null, 'page' => $movementsPage['page'] + 1])) ?>"><?= $te('common.next') ?></a>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endif; ?>
        <?php endif; ?>
    </section>
<?php endif; ?>
