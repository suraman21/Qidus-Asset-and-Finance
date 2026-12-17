<?php

declare(strict_types=1);

use App\Modules\Assets\Application\DTOs\AssetDashboardSnapshot as Snap;
use App\Modules\Assets\Presentation\Web\AssetWorkspaceContext as Ctx;
use App\Platform\I18n\Translator;
use App\Platform\Money\EtbMoney;

/**
 * A-21 Locations view.
 *
 * @var list<array<string, mixed>> $items
 * @var list<array<string, mixed>> $all
 * @var int $totalLocations
 * @var int $activeLocations
 * @var int $totalAssets
 * @var int $totalNbvCents
 * @var int $totalCostCents
 * @var list<array<string, mixed>> $attention
 * @var string $search
 * @var string $statusFilter
 * @var string $sort
 * @var string $viewMode
 * @var string $panel
 * @var ?array<string, mixed> $editLocation
 * @var list<string> $locationTypes
 * @var array<string, string> $errors
 * @var array<string, mixed> $formInput
 * @var bool $canCreate
 * @var bool $canEdit
 * @var bool $canDeactivate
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
    'sort' => $sort !== 'nbv_desc' ? $sort : null,
];
$showForm = ($panel === 'create' && $canCreate) || ($editLocation !== null && $canEdit);
$val = static fn (string $k, mixed $fb = ''): string => (string) (array_key_exists($k, $formInput) ? $formInput[$k] : ($fb ?? ''));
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
    <?php $isEdit = $editLocation !== null; ?>
    <section class="ap-card ap-panel-card" aria-label="<?= $te($isEdit ? 'assets.loc_edit_aria' : 'assets.loc_create_aria') ?>">
        <header class="ap-card-head">
            <div>
                <h2><?= $isEdit ? $te('assets.loc_edit_title', ['code' => (string) $editLocation['code']]) : $te('assets.btn_new_location') ?></h2>
                <p><?= $te('assets.loc_code_hint_before') ?> <code>ADM-01</code>, <code>LAB-02</code>, <code>STR-MAIN</code><?= $te('assets.loc_code_hint_after') ?></p>
            </div>
            <a class="ap-btn-sm" href="/asset/locations"><?= $te('common.cancel') ?></a>
        </header>
        <form method="post" action="/asset/locations" class="ap-card-pad">
            <input type="hidden" name="_csrf" value="<?= $e($csrfToken) ?>">
            <input type="hidden" name="action" value="<?= $isEdit ? 'update' : 'create' ?>">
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
                    <label class="ap-label" for="l-type"><?= $te('common.type') ?></label>
                    <select id="l-type" name="location_type" class="ap-select ap-select-full">
                        <option value=""><?= $te('assets.select_type') ?></option>
                        <?php $curType = $val('location_type', $editLocation['location_type'] ?? ''); ?>
                        <?php foreach ($locationTypes as $lt): ?>
                            <option value="<?= $e($lt) ?>"<?= $curType === $lt ? ' selected' : '' ?>><?= $e($locTypeLabel($lt)) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="ap-field">
                    <label class="ap-label" for="l-lead"><?= $te('assets.field_loc_lead') ?></label>
                    <input id="l-lead" type="text" name="lead_name" value="<?= $e($val('lead_name', $editLocation['lead_name'] ?? '')) ?>" class="ap-input ap-input-full" maxlength="160">
                </div>
                <div class="ap-field ap-form-span-2">
                    <label class="ap-label" for="l-desc"><?= $te('common.description') ?></label>
                    <input id="l-desc" type="text" name="description" value="<?= $e($val('description', $editLocation['description'] ?? '')) ?>" class="ap-input ap-input-full" maxlength="255">
                </div>
            </div>
            <div class="ap-actions ap-mt-16">
                <button type="submit" class="ad-btn ad-btn-primary"><?= $te($isEdit ? 'assets.btn_save_location' : 'assets.btn_create_location') ?></button>
                <a class="ad-btn ad-btn-secondary" href="/asset/locations"><?= $te('common.cancel') ?></a>
            </div>
        </form>
    </section>
<?php endif; ?>

<section class="ap-kpi-band" aria-label="<?= $te('assets.loc_summary_aria') ?>">
    <div class="ap-kpi-cell ap-kpi-hero">
        <span class="ap-kpi-label"><?= $te('assets.loc_title') ?></span>
        <div class="ap-kpi-value"><?= number_format($totalLocations) ?></div>
        <span class="ap-kpi-sub"><?= $te('assets.loc_active_sub', ['active' => number_format($activeLocations), 'inactive' => number_format($totalLocations - $activeLocations)]) ?></span>
    </div>
    <div class="ap-kpi-cell">
        <span class="ap-kpi-label"><?= $te('assets.loc_assigned_assets') ?></span>
        <div class="ap-kpi-value"><?= number_format($totalAssets) ?></div>
        <span class="ap-kpi-sub"><?= $te('assets.loc_assigned_sub') ?></span>
    </div>
    <div class="ap-kpi-cell">
        <span class="ap-kpi-label"><?= $te('assets.loc_nbv_label') ?></span>
        <div class="ap-kpi-value"><?= $e(EtbMoney::ofMinor($totalNbvCents)->format()) ?><span class="ap-kpi-unit"><?= $e($currency) ?></span></div>
        <span class="ap-kpi-sub"><?= $te('assets.loc_cost_sub', ['amount' => EtbMoney::ofMinor($totalCostCents)->format()]) ?></span>
    </div>
    <div class="ap-kpi-cell">
        <span class="ap-kpi-label"><?= $te('assets.attention_title') ?></span>
        <div class="ap-kpi-value"><?= number_format(count($attention)) ?></div>
        <span class="ap-kpi-sub"><?= $te('assets.loc_attention_sub', ['unit' => $t(count($attention) === 1 ? 'assets.location_cap_one' : 'assets.location_cap_many')]) ?></span>
    </div>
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
                <option value="nbv_desc"<?= $sort === 'nbv_desc' ? ' selected' : '' ?>><?= $te('assets.sort_nbv_desc') ?></option>
                <option value="assets_desc"<?= $sort === 'assets_desc' ? ' selected' : '' ?>><?= $te('assets.sort_assets_desc') ?></option>
                <option value="name_asc"<?= $sort === 'name_asc' ? ' selected' : '' ?>><?= $te('assets.sort_name_asc') ?></option>
                <option value="code_asc"<?= $sort === 'code_asc' ? ' selected' : '' ?>><?= $te('assets.sort_code_asc') ?></option>
            </select>
            <button type="submit" class="ap-btn-sm ap-btn-primary-sm"><?= $te('common.filter') ?></button>
            <?php if ($search !== '' || $statusFilter !== ''): ?>
                <a class="ap-btn-sm" href="/asset/locations"><?= $te('common.reset') ?></a>
            <?php endif; ?>
        </form>
        <div class="ap-view-toggle" role="group" aria-label="<?= $te('common.display_mode_aria') ?>">
            <a class="ap-view-btn<?= $viewMode === 'table' ? ' is-active' : '' ?>" href="/asset/locations<?= $e(Ctx::queryString([...$baseQuery, 'view' => null])) ?>" aria-label="<?= $te('common.table_view') ?>">
                <svg aria-hidden="true"><use href="<?= $iconSprite ?>#list"></use></svg>
            </a>
            <a class="ap-view-btn<?= $viewMode === 'cards' ? ' is-active' : '' ?>" href="/asset/locations<?= $e(Ctx::queryString([...$baseQuery, 'view' => 'cards'])) ?>" aria-label="<?= $te('common.card_view') ?>">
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
                <article class="ap-grid-item">
                    <div class="ap-grid-top">
                        <span class="ap-code"><?= $e($loc['code']) ?></span>
                        <span class="ap-pill ap-pill-<?= $loc['is_active'] ? 'ok' : 'muted' ?>"><?= $te($loc['is_active'] ? 'common.active' : 'common.inactive') ?></span>
                    </div>
                    <div>
                        <a class="ap-item-title" href="/asset/register?location=<?= (int) $loc['id'] ?>"><?= $e($loc['name']) ?></a>
                        <div class="ap-item-sub"><?= $e($locTypeLabel($loc['location_type'] ?? null)) ?> · <?= $te('assets.loc_lead_prefix', ['name' => (string) ($loc['lead_name'] ?? $t('common.unassigned'))]) ?></div>
                    </div>
                    <dl class="ap-grid-meta">
                        <div><dt><?= $te('assets.col_assets') ?></dt><dd><?= number_format($loc['asset_count']) ?></dd></div>
                        <div><dt><?= $te('assets.book_value') ?></dt><dd><?= $e(EtbMoney::ofMinor($loc['total_nbv_cents'])->format()) ?> <?= $e($currency) ?></dd></div>
                    </dl>
                    <div class="ap-row-actions">
                        <a class="ap-btn-sm" href="/asset/register?location=<?= (int) $loc['id'] ?>"><?= $te('assets.btn_view_assets') ?></a>
                        <?php if ($canEdit): ?><a class="ap-btn-sm" href="/asset/locations?edit=<?= (int) $loc['id'] ?>"><?= $te('common.edit') ?></a><?php endif; ?>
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
                        <th><?= $te('assets.col_location') ?></th>
                        <th><?= $te('assets.col_lead') ?></th>
                        <th class="ap-num"><?= $te('assets.col_assets') ?></th>
                        <th class="ap-num"><?= $te('assets.col_nbv_etb') ?></th>
                        <th><?= $te('common.status') ?></th>
                        <th class="ap-num"><?= $te('common.actions') ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($items as $loc): ?>
                        <tr>
                            <td><span class="ap-code"><?= $e($loc['code']) ?></span></td>
                            <td>
                                <a class="ap-item-title" href="/asset/register?location=<?= (int) $loc['id'] ?>"><?= $e($loc['name']) ?></a>
                                <?php if (!empty($loc['location_type']) || !empty($loc['description'])): ?>
                                    <div class="ap-item-sub"><?= $e(implode(' · ', array_filter([!empty($loc['location_type']) ? $locTypeLabel((string) $loc['location_type']) : null, $loc['description']]))) ?></div>
                                <?php endif; ?>
                            </td>
                            <td><?= $e($loc['lead_name'] ?? $t('common.unassigned')) ?></td>
                            <td class="ap-num">
                                <strong><?= number_format($loc['asset_count']) ?></strong>
                                <?php if ($loc['under_repair_count'] > 0): ?>
                                    <div class="ap-item-sub"><?= $te('assets.repair_count', ['count' => number_format($loc['under_repair_count'])]) ?></div>
                                <?php endif; ?>
                            </td>
                            <td class="ap-num">
                                <strong><?= $e(EtbMoney::ofMinor($loc['total_nbv_cents'])->format()) ?></strong>
                                <span class="ap-bar-track ap-bar-fill-sm" aria-hidden="true">
                                    <span class="ap-bar-fill <?= $e(Snap::widthClass($loc['total_nbv_cents'], max(1, $totalNbvCents))) ?>"></span>
                                </span>
                            </td>
                            <td>
                                <span class="ap-pill ap-pill-<?= $loc['is_active'] ? 'ok' : 'muted' ?>"><?= $te($loc['is_active'] ? 'common.active' : 'common.inactive') ?></span>
                            </td>
                            <td class="ap-num">
                                <span class="ap-row-actions">
                                    <a class="ap-btn-sm" href="/asset/register?location=<?= (int) $loc['id'] ?>"><?= $te('assets.col_assets') ?></a>
                                    <?php if ($canEdit): ?>
                                        <a class="ap-btn-sm" href="/asset/locations?edit=<?= (int) $loc['id'] ?>"><?= $te('common.edit') ?></a>
                                    <?php endif; ?>
                                    <?php if ($canDeactivate): ?>
                                        <form method="post" action="/asset/locations" class="ap-inline-form">
                                            <input type="hidden" name="_csrf" value="<?= $e($csrfToken) ?>">
                                            <input type="hidden" name="id" value="<?= (int) $loc['id'] ?>">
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

<?php if ($all !== []): ?>
    <section class="ap-bottom-3" aria-label="<?= $te('assets.loc_bottom_aria') ?>">
        <article class="ap-card">
            <header class="ap-card-head"><h2><?= $te('assets.loc_top_nbv') ?></h2></header>
            <div class="ap-card-pad">
                <?php foreach (array_slice($all, 0, 5) as $loc): ?>
                    <div class="ap-rank-row">
                        <div class="ap-rank-top">
                            <span><?= $e($loc['name']) ?></span>
                            <strong><?= $e(EtbMoney::ofMinor($loc['total_nbv_cents'])->formatCompact()) ?> <?= $e($currency) ?></strong>
                        </div>
                        <div class="ap-bar-track">
                            <div class="ap-bar-fill <?= $e(Snap::widthClass($loc['total_nbv_cents'], max(1, $totalNbvCents))) ?>"></div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        </article>
        <article class="ap-card">
            <header class="ap-card-head"><h2><?= $te('assets.loc_stock_title') ?></h2></header>
            <div class="ap-card-pad">
                <p class="ap-note-muted"><?= $te('assets.loc_stock_body') ?></p>
            </div>
        </article>
        <article class="ap-card">
            <header class="ap-card-head"><h2><?= $te('assets.loc_att_title') ?></h2></header>
            <div class="ap-card-pad">
                <?php if ($attention === []): ?>
                    <p class="ap-note-muted"><?= $te('assets.loc_att_empty') ?></p>
                <?php else: ?>
                    <?php foreach (array_slice($attention, 0, 5) as $loc): ?>
                        <div class="ap-rank-row">
                            <div class="ap-rank-top">
                                <a href="/asset/register?location=<?= (int) $loc['id'] ?>"><?= $e($loc['name']) ?></a>
                                <span class="ap-pill ap-pill-warn">
                                    <?= $te('assets.repair_count', ['count' => (int) $loc['under_repair_count']]) ?><?= $loc['missing_count'] > 0 ? ' · ' . $te('assets.missing_count', ['count' => (int) $loc['missing_count']]) : '' ?>
                                </span>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </article>
    </section>
<?php endif; ?>
