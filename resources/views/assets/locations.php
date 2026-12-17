<?php

declare(strict_types=1);

use App\Modules\Assets\Application\DTOs\AssetDashboardSnapshot as Snap;
use App\Modules\Assets\Presentation\Web\AssetWorkspaceContext as Ctx;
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
            <h1 class="ap-title">Locations</h1>
            <p class="ap-subtitle">Physical rooms, offices, stores, and buildings holding organization fixed assets (never deleted while assets or history exist).</p>
        </div>
    </div>
    <div class="ap-actions">
        <?php if ($canCreate): ?>
            <a class="ad-btn ad-btn-primary" href="/asset/locations?panel=create">
                <svg aria-hidden="true"><use href="<?= $iconSprite ?>#plus"></use></svg>
                <span>New location</span>
            </a>
        <?php endif; ?>
    </div>
</section>

<?php if ($flash !== null): ?>
    <div class="ap-flash ap-flash-<?= $e($flash['tone']) ?>" role="status">
        <svg aria-hidden="true"><use href="<?= $iconSprite ?>#<?= $flash['tone'] === 'ok' ? 'check-circle' : 'alert' ?>"></use></svg>
        <div><?= $e($flash['message']) ?></div>
    </div>
<?php endif; ?>

<?php if ($errors !== []): ?>
    <div class="ap-flash ap-flash-danger" role="alert">
        <svg aria-hidden="true"><use href="<?= $iconSprite ?>#alert"></use></svg>
        <div>
            <ul class="ap-flash-list">
                <?php foreach ($errors as $msg): ?><li><?= $e($msg) ?></li><?php endforeach; ?>
            </ul>
        </div>
    </div>
<?php endif; ?>

<?php if ($showForm): ?>
    <?php $isEdit = $editLocation !== null; ?>
    <section class="ap-card ap-panel-card" aria-label="<?= $isEdit ? 'Edit location' : 'Create location' ?>">
        <header class="ap-card-head">
            <div>
                <h2><?= $isEdit ? 'Edit location · ' . $e($editLocation['code']) : 'New location' ?></h2>
                <p>Use concise, unique codes (e.g. <code>ADM-01</code>, <code>LAB-02</code>, <code>STR-MAIN</code>).</p>
            </div>
            <a class="ap-btn-sm" href="/asset/locations">Cancel</a>
        </header>
        <form method="post" action="/asset/locations" class="ap-card-pad">
            <input type="hidden" name="_csrf" value="<?= $e($csrfToken) ?>">
            <input type="hidden" name="action" value="<?= $isEdit ? 'update' : 'create' ?>">
            <?php if ($isEdit): ?><input type="hidden" name="id" value="<?= (int) $editLocation['id'] ?>"><?php endif; ?>
            <div class="ap-form-grid">
                <div class="ap-field">
                    <label class="ap-label" for="l-code">Location code <span class="ap-req">*</span></label>
                    <input id="l-code" type="text" name="code" value="<?= $e($val('code', $editLocation['code'] ?? '')) ?>" placeholder="e.g. LAB-01" class="ap-input ap-input-full" maxlength="24" required>
                </div>
                <div class="ap-field">
                    <label class="ap-label" for="l-name">Location name <span class="ap-req">*</span></label>
                    <input id="l-name" type="text" name="name" value="<?= $e($val('name', $editLocation['name'] ?? '')) ?>" placeholder="e.g. Computer Lab 1" class="ap-input ap-input-full" maxlength="140" required>
                </div>
                <div class="ap-field">
                    <label class="ap-label" for="l-type">Type</label>
                    <select id="l-type" name="location_type" class="ap-select ap-select-full">
                        <option value="">Select type…</option>
                        <?php $curType = $val('location_type', $editLocation['location_type'] ?? ''); ?>
                        <?php foreach ($locationTypes as $t): ?>
                            <option value="<?= $e($t) ?>"<?= $curType === $t ? ' selected' : '' ?>><?= $e($t) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="ap-field">
                    <label class="ap-label" for="l-lead">Location lead / responsible person</label>
                    <input id="l-lead" type="text" name="lead_name" value="<?= $e($val('lead_name', $editLocation['lead_name'] ?? '')) ?>" class="ap-input ap-input-full" maxlength="160">
                </div>
                <div class="ap-field ap-form-span-2">
                    <label class="ap-label" for="l-desc">Description</label>
                    <input id="l-desc" type="text" name="description" value="<?= $e($val('description', $editLocation['description'] ?? '')) ?>" class="ap-input ap-input-full" maxlength="255">
                </div>
            </div>
            <div class="ap-actions ap-mt-16">
                <button type="submit" class="ad-btn ad-btn-primary"><?= $isEdit ? 'Save location' : 'Create location' ?></button>
                <a class="ad-btn ad-btn-secondary" href="/asset/locations">Cancel</a>
            </div>
        </form>
    </section>
<?php endif; ?>

<section class="ap-kpi-band" aria-label="Location summary">
    <div class="ap-kpi-cell ap-kpi-hero">
        <span class="ap-kpi-label">Locations</span>
        <div class="ap-kpi-value"><?= number_format($totalLocations) ?></div>
        <span class="ap-kpi-sub"><?= number_format($activeLocations) ?> active · <?= number_format($totalLocations - $activeLocations) ?> inactive</span>
    </div>
    <div class="ap-kpi-cell">
        <span class="ap-kpi-label">Assigned assets</span>
        <div class="ap-kpi-value"><?= number_format($totalAssets) ?></div>
        <span class="ap-kpi-sub">Active (non-disposed) assets placed in locations</span>
    </div>
    <div class="ap-kpi-cell">
        <span class="ap-kpi-label">Located net book value</span>
        <div class="ap-kpi-value"><?= $e(EtbMoney::ofMinor($totalNbvCents)->format()) ?><span class="ap-kpi-unit">ETB</span></div>
        <span class="ap-kpi-sub">Cost <?= $e(EtbMoney::ofMinor($totalCostCents)->format()) ?> ETB</span>
    </div>
    <div class="ap-kpi-cell">
        <span class="ap-kpi-label">Needs attention</span>
        <div class="ap-kpi-value"><?= number_format(count($attention)) ?></div>
        <span class="ap-kpi-sub"><?= count($attention) === 1 ? 'Location' : 'Locations' ?> with repair or missing assets</span>
    </div>
</section>

<section class="ap-card" aria-label="Locations list">
    <div class="ap-toolbar">
        <form method="get" action="/asset/locations" class="ap-filters">
            <input type="hidden" name="view" value="<?= $e($viewMode) ?>">
            <input type="search" name="q" value="<?= $e($search) ?>" placeholder="Search code, name, lead…" class="ap-input ap-search-input" aria-label="Search locations">
            <select name="status" class="ap-select" aria-label="Filter status">
                <option value=""<?= $statusFilter === '' ? ' selected' : '' ?>>All statuses</option>
                <option value="active"<?= $statusFilter === 'active' ? ' selected' : '' ?>>Active only</option>
                <option value="inactive"<?= $statusFilter === 'inactive' ? ' selected' : '' ?>>Inactive only</option>
            </select>
            <select name="sort" class="ap-select" aria-label="Sort locations">
                <option value="nbv_desc"<?= $sort === 'nbv_desc' ? ' selected' : '' ?>>Book value: high–low</option>
                <option value="assets_desc"<?= $sort === 'assets_desc' ? ' selected' : '' ?>>Assets: high–low</option>
                <option value="name_asc"<?= $sort === 'name_asc' ? ' selected' : '' ?>>Name A–Z</option>
                <option value="code_asc"<?= $sort === 'code_asc' ? ' selected' : '' ?>>Code A–Z</option>
            </select>
            <button type="submit" class="ap-btn-sm ap-btn-primary-sm">Filter</button>
            <?php if ($search !== '' || $statusFilter !== ''): ?>
                <a class="ap-btn-sm" href="/asset/locations">Reset</a>
            <?php endif; ?>
        </form>
        <div class="ap-view-toggle" role="group" aria-label="Display mode">
            <a class="ap-view-btn<?= $viewMode === 'table' ? ' is-active' : '' ?>" href="/asset/locations<?= $e(Ctx::queryString([...$baseQuery, 'view' => null])) ?>" aria-label="Table view">
                <svg aria-hidden="true"><use href="<?= $iconSprite ?>#list"></use></svg>
            </a>
            <a class="ap-view-btn<?= $viewMode === 'cards' ? ' is-active' : '' ?>" href="/asset/locations<?= $e(Ctx::queryString([...$baseQuery, 'view' => 'cards'])) ?>" aria-label="Card view">
                <svg aria-hidden="true"><use href="<?= $iconSprite ?>#grid"></use></svg>
            </a>
        </div>
    </div>

    <?php if ($items === []): ?>
        <div class="ap-empty">
            <span class="ap-empty-icon" aria-hidden="true"><svg aria-hidden="true"><use href="<?= $iconSprite ?>#map-pin"></use></svg></span>
            <h3><?= $totalLocations === 0 ? 'No locations added yet' : 'No matching locations' ?></h3>
            <p><?= $totalLocations === 0 ? 'Add your rooms, offices, stores, and buildings so assets can be tracked by physical placement.' : 'Try clearing your search or status filter.' ?></p>
            <?php if ($totalLocations === 0 && $canCreate): ?>
                <a class="ad-btn ad-btn-primary" href="/asset/locations?panel=create">Add first location</a>
            <?php endif; ?>
        </div>
    <?php elseif ($viewMode === 'cards'): ?>
        <div class="ap-card-grid">
            <?php foreach ($items as $loc): ?>
                <article class="ap-grid-item">
                    <div class="ap-grid-top">
                        <span class="ap-code"><?= $e($loc['code']) ?></span>
                        <span class="ap-pill ap-pill-<?= $loc['is_active'] ? 'ok' : 'muted' ?>"><?= $loc['is_active'] ? 'Active' : 'Inactive' ?></span>
                    </div>
                    <div>
                        <a class="ap-item-title" href="/asset/register?location=<?= (int) $loc['id'] ?>"><?= $e($loc['name']) ?></a>
                        <div class="ap-item-sub"><?= $e($loc['location_type'] ?? 'General') ?> · Lead: <?= $e($loc['lead_name'] ?? 'Unassigned') ?></div>
                    </div>
                    <dl class="ap-grid-meta">
                        <div><dt>Assets</dt><dd><?= number_format($loc['asset_count']) ?></dd></div>
                        <div><dt>Book value</dt><dd><?= $e(EtbMoney::ofMinor($loc['total_nbv_cents'])->format()) ?> ETB</dd></div>
                    </dl>
                    <div class="ap-row-actions">
                        <a class="ap-btn-sm" href="/asset/register?location=<?= (int) $loc['id'] ?>">View assets</a>
                        <?php if ($canEdit): ?><a class="ap-btn-sm" href="/asset/locations?edit=<?= (int) $loc['id'] ?>">Edit</a><?php endif; ?>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>
    <?php else: ?>
        <div class="ap-table-wrap">
            <table class="ap-table">
                <thead>
                    <tr>
                        <th>Code</th>
                        <th>Location</th>
                        <th>Lead</th>
                        <th class="ap-num">Assets</th>
                        <th class="ap-num">Net book value (ETB)</th>
                        <th>Status</th>
                        <th class="ap-num">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($items as $loc): ?>
                        <tr>
                            <td><span class="ap-code"><?= $e($loc['code']) ?></span></td>
                            <td>
                                <a class="ap-item-title" href="/asset/register?location=<?= (int) $loc['id'] ?>"><?= $e($loc['name']) ?></a>
                                <?php if (!empty($loc['location_type']) || !empty($loc['description'])): ?>
                                    <div class="ap-item-sub"><?= $e(implode(' · ', array_filter([$loc['location_type'], $loc['description']]))) ?></div>
                                <?php endif; ?>
                            </td>
                            <td><?= $e($loc['lead_name'] ?? 'Unassigned') ?></td>
                            <td class="ap-num">
                                <strong><?= number_format($loc['asset_count']) ?></strong>
                                <?php if ($loc['under_repair_count'] > 0): ?>
                                    <div class="ap-item-sub"><?= number_format($loc['under_repair_count']) ?> repair</div>
                                <?php endif; ?>
                            </td>
                            <td class="ap-num">
                                <strong><?= $e(EtbMoney::ofMinor($loc['total_nbv_cents'])->format()) ?></strong>
                                <span class="ap-bar-track ap-bar-fill-sm" aria-hidden="true">
                                    <span class="ap-bar-fill <?= $e(Snap::widthClass($loc['total_nbv_cents'], max(1, $totalNbvCents))) ?>"></span>
                                </span>
                            </td>
                            <td>
                                <span class="ap-pill ap-pill-<?= $loc['is_active'] ? 'ok' : 'muted' ?>"><?= $loc['is_active'] ? 'Active' : 'Inactive' ?></span>
                            </td>
                            <td class="ap-num">
                                <span class="ap-row-actions">
                                    <a class="ap-btn-sm" href="/asset/register?location=<?= (int) $loc['id'] ?>">Assets</a>
                                    <?php if ($canEdit): ?>
                                        <a class="ap-btn-sm" href="/asset/locations?edit=<?= (int) $loc['id'] ?>">Edit</a>
                                    <?php endif; ?>
                                    <?php if ($canDeactivate): ?>
                                        <form method="post" action="/asset/locations" class="ap-inline-form">
                                            <input type="hidden" name="_csrf" value="<?= $e($csrfToken) ?>">
                                            <input type="hidden" name="id" value="<?= (int) $loc['id'] ?>">
                                            <input type="hidden" name="action" value="<?= $loc['is_active'] ? 'deactivate' : 'reactivate' ?>">
                                            <button type="submit" class="ap-btn-sm<?= $loc['is_active'] ? ' ap-btn-danger' : '' ?>">
                                                <?= $loc['is_active'] ? 'Deactivate' : 'Reactivate' ?>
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
    <section class="ap-bottom-3" aria-label="Location value and attention breakdown">
        <article class="ap-card">
            <header class="ap-card-head"><h2>Top book value by location</h2></header>
            <div class="ap-card-pad">
                <?php foreach (array_slice($all, 0, 5) as $loc): ?>
                    <div class="ap-rank-row">
                        <div class="ap-rank-top">
                            <span><?= $e($loc['name']) ?></span>
                            <strong><?= $e(EtbMoney::ofMinor($loc['total_nbv_cents'])->formatCompact()) ?> ETB</strong>
                        </div>
                        <div class="ap-bar-track">
                            <div class="ap-bar-fill <?= $e(Snap::widthClass($loc['total_nbv_cents'], max(1, $totalNbvCents))) ?>"></div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        </article>
        <article class="ap-card">
            <header class="ap-card-head"><h2>Consumables &amp; stock</h2></header>
            <div class="ap-card-pad">
                <p class="ap-note-muted">Inventory stock balances per store location will appear here once the Inventory &amp; Stock module is built. These locations are shared directly with Inventory.</p>
            </div>
        </article>
        <article class="ap-card">
            <header class="ap-card-head"><h2>Locations needing attention</h2></header>
            <div class="ap-card-pad">
                <?php if ($attention === []): ?>
                    <p class="ap-note-muted">No locations currently have assets under repair or reported missing.</p>
                <?php else: ?>
                    <?php foreach (array_slice($attention, 0, 5) as $loc): ?>
                        <div class="ap-rank-row">
                            <div class="ap-rank-top">
                                <a href="/asset/register?location=<?= (int) $loc['id'] ?>"><?= $e($loc['name']) ?></a>
                                <span class="ap-pill ap-pill-warn">
                                    <?= $loc['under_repair_count'] ?> repair<?= $loc['missing_count'] > 0 ? ' · ' . $loc['missing_count'] . ' missing' : '' ?>
                                </span>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </article>
    </section>
<?php endif; ?>
