<?php

declare(strict_types=1);

use App\Modules\Assets\Presentation\Web\AssetWorkspaceContext as Ctx;
use App\Platform\I18n\Translator;
use App\Platform\Units\UnitCatalog;

/**
 * Inventory & Consumables catalogue and stock overview (PRD INV-01).
 *
 * @var array<string, mixed> $filters
 * @var array{items:list<array<string,mixed>>, total:int, page:int, per_page:int, total_pages:int} $result
 * @var array{active_items:int, low_stock:int, out_of_stock:int, reusable_issued:string, pending_adjustments:int} $summary
 * @var list<array<string, mixed>> $categories
 * @var list<array<string, mixed>> $locations
 * @var string $panel
 * @var array<string, mixed> $formInput
 * @var array<string, string> $errors
 * @var ?array{tone:string, message:string} $flash
 * @var string $csrfToken
 * @var string $iconSprite
 * @var callable(mixed): string $e
 * @var bool $canCreate
 * @var bool $canExport
 * @var bool $canReceive
 * @var bool $canIssue
 * @var bool $canViewAdjustments
 */

$t = static fn (string $k, array $p = []): string => Translator::text($k, $p);
$te = static fn (string $k, array $p = []): string => Translator::e($k, $p);
$tm = static fn (string $msg): string => $e(Translator::message($msg));
$val = static fn (string $k, mixed $fb = ''): string => (string) (array_key_exists($k, $formInput) ? $formInput[$k] : ($fb ?? ''));

$baseQuery = [
    'q' => $filters['q'] !== '' ? $filters['q'] : null,
    'item_type' => $filters['item_type'] !== '' ? $filters['item_type'] : null,
    'category_id' => $filters['category_id'] > 0 ? $filters['category_id'] : null,
    'location_id' => $filters['location_id'] > 0 ? $filters['location_id'] : null,
    'stock' => $filters['stock'] !== '' ? $filters['stock'] : null,
    'status' => $filters['status'] !== 'active' ? $filters['status'] : null,
];
$hasFilters = array_filter($baseQuery, static fn (mixed $v): bool => $v !== null) !== [];
?>

<section class="ap-head">
    <div class="ap-head-main">
        <div>
            <h1 class="ap-title"><?= $te('inventory.page_catalogue_title') ?></h1>
            <p class="ap-subtitle"><?= $te('inventory.page_catalogue_desc') ?></p>
        </div>
    </div>
    <div class="ap-actions">
        <?php if ($canExport): ?>
            <a class="ad-btn ad-btn-secondary" href="/asset/inventory/export.csv<?= $e(Ctx::queryString($baseQuery)) ?>">
                <svg aria-hidden="true"><use href="<?= $iconSprite ?>#download"></use></svg>
                <span><?= $te('inventory.btn_export_csv') ?></span>
            </a>
        <?php endif; ?>
        <?php if ($canReceive): ?>
            <a class="ad-btn ad-btn-secondary" href="/asset/inventory/movements?panel=receive"><?= $te('inventory.btn_receive_stock') ?></a>
        <?php endif; ?>
        <?php if ($canIssue): ?>
            <a class="ad-btn ad-btn-secondary" href="/asset/inventory/movements?panel=issue"><?= $te('inventory.btn_issue_stock') ?></a>
        <?php endif; ?>
        <?php if ($canCreate): ?>
            <a class="ad-btn ad-btn-secondary" href="/asset/inventory?panel=category"><?= $te('inventory.btn_categories') ?></a>
            <a class="ad-btn ad-btn-primary" href="/asset/inventory?panel=new">
                <svg aria-hidden="true"><use href="<?= $iconSprite ?>#plus"></use></svg>
                <span><?= $te('inventory.btn_new_item') ?></span>
            </a>
        <?php endif; ?>
    </div>
</section>

<?php require __DIR__ . '/_tabs.php'; ?>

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

<?php if ($panel === 'new' && $canCreate): ?>
    <section class="ap-card ap-panel-card" aria-label="<?= $te('inventory.panel_new_item') ?>">
        <header class="ap-card-head">
            <div>
                <h2><?= $te('inventory.panel_new_item') ?></h2>
                <p><?= $te('inventory.panel_new_item_sub') ?></p>
            </div>
            <a class="ap-btn-sm" href="/asset/inventory"><?= $te('common.cancel') ?></a>
        </header>
        <form method="post" action="/asset/inventory" class="ap-card-pad">
            <input type="hidden" name="_csrf" value="<?= $e($csrfToken) ?>">
            <input type="hidden" name="action" value="create_item">
            <div class="ap-form-grid ap-form-grid-3">
                <div class="ap-field ap-form-span-2">
                    <label class="ap-label" for="inv-name"><?= $te('inventory.col_name') ?> <span class="ap-req">*</span></label>
                    <input id="inv-name" type="text" name="name" value="<?= $e($val('name')) ?>" class="ap-input ap-input-full" maxlength="180" required placeholder="<?= $te('inventory.ph_item_name') ?>">
                </div>
                <div class="ap-field">
                    <label class="ap-label" for="inv-sku"><?= $te('inventory.col_sku') ?> <span class="ap-muted"><?= $te('common.optional_paren') ?></span></label>
                    <input id="inv-sku" type="text" name="sku" value="<?= $e($val('sku')) ?>" class="ap-input ap-input-full" maxlength="60" placeholder="e.g. PPR-A4-80G">
                </div>
                <div class="ap-field">
                    <label class="ap-label" for="inv-type"><?= $te('inventory.field_tracking_type') ?> <span class="ap-req">*</span></label>
                    <select id="inv-type" name="item_type" class="ap-select ap-select-full" required>
                        <option value="consumable"<?= $val('item_type', 'consumable') === 'consumable' ? ' selected' : '' ?>><?= $te('inventory.type_consumable') ?></option>
                        <option value="reusable"<?= $val('item_type') === 'reusable' ? ' selected' : '' ?>><?= $te('inventory.type_reusable') ?></option>
                    </select>
                </div>
                <div class="ap-field">
                    <label class="ap-label" for="inv-unit"><?= $te('inventory.field_base_unit') ?> <span class="ap-req">*</span></label>
                    <select id="inv-unit" name="base_unit" class="ap-select ap-select-full" required>
                        <?php $selUnit = $val('base_unit', 'pcs'); ?>
                        <?php foreach (UnitCatalog::UNITS as $uCode => $uMeta): ?>
                            <option value="<?= $e($uCode) ?>"<?= $selUnit === $uCode ? ' selected' : '' ?>>
                                <?= $e($t($uMeta['label_key']) . ' (' . $uMeta['symbol'] . ')') ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="ap-field">
                    <label class="ap-label" for="inv-min"><?= $te('inventory.col_min_stock') ?></label>
                    <input id="inv-min" type="text" inputmode="decimal" name="min_stock_qty" value="<?= $e($val('min_stock_qty', '0')) ?>" class="ap-input ap-input-full" placeholder="0">
                </div>
                <div class="ap-field">
                    <label class="ap-label" for="inv-cat"><?= $te('inventory.col_category') ?></label>
                    <select id="inv-cat" name="category_id" class="ap-select ap-select-full">
                        <option value=""><?= $te('inventory.opt_no_category') ?></option>
                        <?php $selCat = $val('category_id'); ?>
                        <?php foreach ($categories as $cat): ?>
                            <?php if (!(bool) $cat['is_active']) { continue; } ?>
                            <option value="<?= (int) $cat['id'] ?>"<?= (string) $cat['id'] === $selCat ? ' selected' : '' ?>>
                                <?= $e($cat['name'] . ' (' . $cat['code'] . ')') ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="ap-field">
                    <label class="ap-label" for="inv-loc"><?= $te('inventory.col_default_loc') ?></label>
                    <select id="inv-loc" name="default_location_id" class="ap-select ap-select-full">
                        <option value=""><?= $te('inventory.opt_no_location') ?></option>
                        <?php $selLoc = $val('default_location_id'); ?>
                        <?php foreach ($locations as $loc): ?>
                            <option value="<?= (int) $loc['id'] ?>"<?= (string) $loc['id'] === $selLoc ? ' selected' : '' ?>>
                                <?= $e($loc['name'] . ' (' . $loc['code'] . ')') ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="ap-field">
                    <label class="ap-label" for="inv-desc"><?= $te('common.description') ?></label>
                    <input id="inv-desc" type="text" name="description" value="<?= $e($val('description')) ?>" class="ap-input ap-input-full" maxlength="500" placeholder="<?= $te('inventory.ph_item_desc') ?>">
                </div>
            </div>
            <div class="ap-form-footer">
                <span class="ap-muted"><?= $te('inventory.no_direct_qty_note') ?></span>
                <div class="ap-row-actions">
                    <a class="ad-btn ad-btn-secondary" href="/asset/inventory"><?= $te('common.cancel') ?></a>
                    <button type="submit" class="ad-btn ad-btn-primary"><?= $te('inventory.btn_save_item') ?></button>
                </div>
            </div>
        </form>
    </section>
<?php elseif ($panel === 'category' && $canCreate): ?>
    <section class="ap-card ap-panel-card" aria-label="<?= $te('inventory.panel_categories') ?>">
        <header class="ap-card-head">
            <div>
                <h2><?= $te('inventory.panel_categories') ?></h2>
                <p><?= $te('inventory.panel_categories_sub') ?></p>
            </div>
            <a class="ap-btn-sm" href="/asset/inventory"><?= $te('common.close') ?></a>
        </header>
        <form method="post" action="/asset/inventory" class="ap-card-pad">
            <input type="hidden" name="_csrf" value="<?= $e($csrfToken) ?>">
            <input type="hidden" name="action" value="create_category">
            <div class="ap-form-grid ap-form-grid-3">
                <div class="ap-field">
                    <label class="ap-label" for="cat-name"><?= $te('inventory.col_name') ?> <span class="ap-req">*</span></label>
                    <input id="cat-name" type="text" name="name" value="<?= $e($val('name')) ?>" class="ap-input ap-input-full" maxlength="140" required placeholder="<?= $te('inventory.ph_cat_name') ?>">
                </div>
                <div class="ap-field">
                    <label class="ap-label" for="cat-code"><?= $te('common.code') ?> <span class="ap-muted"><?= $te('common.optional_paren') ?></span></label>
                    <input id="cat-code" type="text" name="code" value="<?= $e($val('code')) ?>" class="ap-input ap-input-full" maxlength="32" placeholder="e.g. STAT">
                </div>
                <div class="ap-field">
                    <label class="ap-label" for="cat-desc"><?= $te('common.description') ?></label>
                    <input id="cat-desc" type="text" name="description" value="<?= $e($val('description')) ?>" class="ap-input ap-input-full" maxlength="255">
                </div>
            </div>
            <div class="ap-form-footer">
                <span></span>
                <button type="submit" class="ad-btn ad-btn-primary"><?= $te('inventory.btn_add_category') ?></button>
            </div>
        </form>
        <?php if ($categories !== []): ?>
            <div class="ap-table-wrap">
                <table class="ap-table">
                    <thead>
                        <tr>
                            <th><?= $te('common.code') ?></th>
                            <th><?= $te('inventory.col_name') ?></th>
                            <th><?= $te('common.description') ?></th>
                            <th class="ap-num"><?= $te('inventory.col_items') ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($categories as $cat): ?>
                            <tr>
                                <td><code><?= $e($cat['code']) ?></code></td>
                                <td><?= $e($cat['name']) ?></td>
                                <td class="ap-muted"><?= $e($cat['description'] ?: '—') ?></td>
                                <td class="ap-num"><?= number_format((int) $cat['item_count']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>
<?php endif; ?>

<section class="ap-kpi-band" aria-label="<?= $te('inventory.kpi_aria') ?>">
    <div class="ap-kpi-cell">
        <span class="ap-kpi-label"><?= $te('inventory.kpi_active_items') ?></span>
        <div class="ap-kpi-value"><?= number_format($summary['active_items']) ?></div>
        <span class="ap-kpi-sub"><?= $te('inventory.kpi_active_items_sub') ?></span>
    </div>
    <div class="ap-kpi-cell">
        <span class="ap-kpi-label"><?= $te('inventory.kpi_low_stock') ?></span>
        <div class="ap-kpi-value"><?= number_format($summary['low_stock']) ?></div>
        <span class="ap-kpi-sub"><?= $te('inventory.kpi_low_stock_sub') ?></span>
    </div>
    <div class="ap-kpi-cell">
        <span class="ap-kpi-label"><?= $te('inventory.kpi_out_of_stock') ?></span>
        <div class="ap-kpi-value"><?= number_format($summary['out_of_stock']) ?></div>
        <span class="ap-kpi-sub"><?= $te('inventory.kpi_out_of_stock_sub') ?></span>
    </div>
    <div class="ap-kpi-cell">
        <span class="ap-kpi-label"><?= $te('inventory.kpi_reusable_issued') ?></span>
        <div class="ap-kpi-value"><?= $e(UnitCatalog::format($summary['reusable_issued'])) ?></div>
        <span class="ap-kpi-sub">
            <?php if ($canViewAdjustments && $summary['pending_adjustments'] > 0): ?>
                <a href="/asset/inventory/adjustments?status=pending"><?= $te('inventory.kpi_pending_adj_link', ['count' => (string) $summary['pending_adjustments']]) ?></a>
            <?php else: ?>
                <?= $te('inventory.kpi_reusable_issued_sub') ?>
            <?php endif; ?>
        </span>
    </div>
</section>

<section class="ap-card" aria-label="<?= $te('inventory.catalogue_list_aria') ?>">
    <div class="ap-toolbar">
        <form method="get" action="/asset/inventory" class="ap-filters">
            <input type="search" name="q" value="<?= $e($filters['q']) ?>" placeholder="<?= $te('inventory.search_ph') ?>" class="ap-input ap-search-input" aria-label="<?= $te('inventory.search_ph') ?>">
            <select name="item_type" class="ap-select" aria-label="<?= $te('common.type') ?>">
                <option value=""><?= $te('inventory.filter_all_types') ?></option>
                <option value="consumable"<?= $filters['item_type'] === 'consumable' ? ' selected' : '' ?>><?= $te('inventory.type_consumable') ?></option>
                <option value="reusable"<?= $filters['item_type'] === 'reusable' ? ' selected' : '' ?>><?= $te('inventory.type_reusable') ?></option>
            </select>
            <select name="category_id" class="ap-select" aria-label="<?= $te('inventory.col_category') ?>">
                <option value=""><?= $te('inventory.filter_all_categories') ?></option>
                <?php foreach ($categories as $cat): ?>
                    <option value="<?= (int) $cat['id'] ?>"<?= (int) $filters['category_id'] === (int) $cat['id'] ? ' selected' : '' ?>><?= $e($cat['name']) ?></option>
                <?php endforeach; ?>
            </select>
            <select name="stock" class="ap-select" aria-label="<?= $te('inventory.filter_stock') ?>">
                <option value=""><?= $te('inventory.filter_all_stock') ?></option>
                <option value="low_or_out"<?= $filters['stock'] === 'low_or_out' ? ' selected' : '' ?>><?= $te('inventory.filter_low_or_out') ?></option>
                <option value="low"<?= $filters['stock'] === 'low' ? ' selected' : '' ?>><?= $te('inventory.filter_low') ?></option>
                <option value="out"<?= $filters['stock'] === 'out' ? ' selected' : '' ?>><?= $te('inventory.filter_out') ?></option>
            </select>
            <select name="status" class="ap-select" aria-label="<?= $te('common.status') ?>">
                <option value="active"<?= $filters['status'] === 'active' ? ' selected' : '' ?>><?= $te('common.active') ?></option>
                <option value="inactive"<?= $filters['status'] === 'inactive' ? ' selected' : '' ?>><?= $te('common.inactive') ?></option>
                <option value="all"<?= $filters['status'] === 'all' ? ' selected' : '' ?>><?= $te('inventory.filter_all_status') ?></option>
            </select>
            <button type="submit" class="ad-btn ad-btn-secondary"><?= $te('common.apply') ?></button>
            <?php if ($hasFilters): ?>
                <a class="ap-btn-sm" href="/asset/inventory"><?= $te('common.clear') ?></a>
            <?php endif; ?>
        </form>
    </div>

    <?php if ($result['items'] === []): ?>
        <div class="ap-empty">
            <span class="ap-empty-icon" aria-hidden="true"><svg aria-hidden="true"><use href="<?= $iconSprite ?>#layers"></use></svg></span>
            <h3><?= $te($hasFilters ? 'inventory.empty_filtered_title' : 'inventory.empty_catalogue_title') ?></h3>
            <p><?= $te($hasFilters ? 'inventory.empty_filtered_body' : 'inventory.empty_catalogue_body') ?></p>
        </div>
    <?php else: ?>
        <div class="ap-table-wrap">
            <table class="ap-table">
                <thead>
                    <tr>
                        <th><?= $te('inventory.col_code') ?></th>
                        <th><?= $te('inventory.col_item') ?></th>
                        <th><?= $te('common.type') ?></th>
                        <th><?= $te('inventory.col_default_loc') ?></th>
                        <th class="ap-num"><?= $te('inventory.col_on_hand') ?></th>
                        <th class="ap-num"><?= $te('inventory.col_available') ?></th>
                        <th class="ap-num"><?= $te('inventory.col_issued') ?></th>
                        <th class="ap-num"><?= $te('inventory.col_min_stock') ?></th>
                        <th><?= $te('common.status') ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($result['items'] as $row): ?>
                        <?php
                        $unitSym = UnitCatalog::symbol((string) $row['base_unit']);
                        $onHand = (string) $row['total_on_hand'];
                        $issued = (string) $row['total_issued'];
                        $minQty = (string) $row['min_stock_qty'];
                        $isOut = UnitCatalog::compare($onHand, '0.000') <= 0;
                        $isLow = !$isOut && UnitCatalog::compare($minQty, '0.000') > 0 && UnitCatalog::compare($onHand, $minQty) <= 0;
                        $isActive = (bool) $row['is_active'];
                        ?>
                        <tr>
                            <td>
                                <a class="ap-code-link" href="/asset/inventory/items/<?= (int) $row['id'] ?>"><?= $e($row['item_code']) ?></a>
                                <?php if (!empty($row['sku'])): ?>
                                    <div class="ap-item-sub"><?= $e($row['sku']) ?></div>
                                <?php endif; ?>
                            </td>
                            <td>
                                <a href="/asset/inventory/items/<?= (int) $row['id'] ?>" class="ap-item-title"><?= $e($row['name']) ?></a>
                                <?php if (!empty($row['category_name'])): ?>
                                    <div class="ap-item-sub"><?= $e($row['category_name']) ?></div>
                                <?php endif; ?>
                            </td>
                            <td>
                                <span class="ap-pill ap-pill-<?= $row['item_type'] === 'reusable' ? 'info' : 'muted' ?>">
                                    <?= $te('inventory.type_' . (string) $row['item_type']) ?>
                                </span>
                            </td>
                            <td><?= $e($row['default_location_name'] ? $row['default_location_name'] . ' (' . $row['default_location_code'] . ')' : '—') ?></td>
                            <td class="ap-num"><?= $e(UnitCatalog::format($onHand) . ' ' . $unitSym) ?></td>
                            <td class="ap-num"><?= $e(UnitCatalog::format($onHand) . ' ' . $unitSym) ?></td>
                            <td class="ap-num"><?= $row['item_type'] === 'reusable' ? $e(UnitCatalog::format($issued) . ' ' . $unitSym) : '—' ?></td>
                            <td class="ap-num"><?= $e(UnitCatalog::format($minQty) . ' ' . $unitSym) ?></td>
                            <td>
                                <?php if (!$isActive): ?>
                                    <span class="ap-pill ap-pill-muted"><?= $te('common.inactive') ?></span>
                                <?php elseif ($isOut): ?>
                                    <span class="ap-pill ap-pill-danger"><?= $te('inventory.stock_out') ?></span>
                                <?php elseif ($isLow): ?>
                                    <span class="ap-pill ap-pill-warn"><?= $te('inventory.stock_low') ?></span>
                                <?php else: ?>
                                    <span class="ap-pill ap-pill-ok"><?= $te('inventory.stock_ok') ?></span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <?php if ($result['total_pages'] > 1): ?>
            <div class="ap-pager">
                <span class="ap-muted"><?= $te('common.page_of', ['page' => (string) $result['page'], 'total' => (string) $result['total_pages']]) ?></span>
                <div class="ap-pager-links">
                    <?php if ($result['page'] > 1): ?>
                        <a class="ap-btn-sm" href="/asset/inventory<?= $e(Ctx::queryString(array_merge($baseQuery, ['page' => $result['page'] - 1]))) ?>"><?= $te('common.previous') ?></a>
                    <?php endif; ?>
                    <?php if ($result['page'] < $result['total_pages']): ?>
                        <a class="ap-btn-sm" href="/asset/inventory<?= $e(Ctx::queryString(array_merge($baseQuery, ['page' => $result['page'] + 1]))) ?>"><?= $te('common.next') ?></a>
                    <?php endif; ?>
                </div>
            </div>
        <?php endif; ?>
    <?php endif; ?>
</section>
