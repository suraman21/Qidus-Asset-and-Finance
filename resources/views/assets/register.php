<?php

declare(strict_types=1);

use App\Modules\Assets\Application\DTOs\AssetDashboardSnapshot as Snap;
use App\Modules\Assets\Domain\AssetStatusWorkflow;
use App\Modules\Assets\Presentation\Web\AssetWorkspaceContext as Ctx;
use App\Platform\Calendar\EthiopianCalendar;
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
                <h1 class="ap-title">Asset Register</h1>
                <span class="ap-code"><?= $e($nextAssetNumber) ?> next</span>
            </div>
            <p class="ap-subtitle">
                <?= number_format($summary['total_active']) ?> active fixed <?= $summary['total_active'] === 1 ? 'asset' : 'assets' ?>
                across <?= number_format($summary['category_count']) ?> <?= $summary['category_count'] === 1 ? 'category' : 'categories' ?>
                <?php if ($summary['disposed'] > 0): ?> · <?= number_format($summary['disposed']) ?> disposed archived<?php endif; ?>
            </p>
        </div>
    </div>
    <div class="ap-actions">
        <?php if ($canExport): ?>
            <a class="ad-btn ad-btn-secondary" href="<?= $e($exportUrl) ?>">
                <svg aria-hidden="true"><use href="<?= $iconSprite ?>#download"></use></svg>
                <span>Export CSV</span>
            </a>
        <?php endif; ?>
        <?php if ($canCreate): ?>
            <a class="ad-btn ad-btn-primary" href="/asset/register/new">
                <svg aria-hidden="true"><use href="<?= $iconSprite ?>#plus"></use></svg>
                <span>Register asset</span>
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

<section class="ap-kpi-band" aria-label="Asset register totals">
    <div class="ap-kpi-cell ap-kpi-hero">
        <span class="ap-kpi-label">Net book value</span>
        <div class="ap-kpi-value">
            <?= $e(EtbMoney::ofMinor($summary['total_nbv_cents'])->format()) ?><span class="ap-kpi-unit">ETB</span>
        </div>
        <span class="ap-kpi-sub">
            Acquisition cost <?= $e(EtbMoney::ofMinor($summary['total_cost_cents'])->format()) ?> ETB
        </span>
    </div>
    <div class="ap-kpi-cell">
        <span class="ap-kpi-label">Active assets</span>
        <div class="ap-kpi-value"><?= number_format($summary['total_active']) ?></div>
        <span class="ap-kpi-sub">
            <?= number_format($summary['in_service']) ?> in service · <?= number_format($summary['retired']) ?> retired
        </span>
    </div>
    <div class="ap-kpi-cell">
        <span class="ap-kpi-label">Accumulated depreciation</span>
        <div class="ap-kpi-value">
            <?= $e(EtbMoney::ofMinor($summary['total_depreciation_cents'])->format()) ?><span class="ap-kpi-unit">ETB</span>
        </div>
        <span class="ap-kpi-sub">Opening &amp; recorded depreciation (auto-posting off)</span>
    </div>
    <div class="ap-kpi-cell">
        <span class="ap-kpi-label">Needs attention</span>
        <div class="ap-kpi-value"><?= number_format($summary['under_repair'] + $summary['missing'] + $summary['pending_disposals']) ?></div>
        <span class="ap-kpi-sub">
            <?= number_format($summary['under_repair']) ?> repair · <?= number_format($summary['missing']) ?> missing · <?= number_format($summary['pending_disposals']) ?> disposal
        </span>
    </div>
</section>

<section class="ap-card" aria-label="Asset register table">
    <div class="ap-toolbar">
        <form method="get" action="/asset/register" class="ap-filters">
            <input type="hidden" name="view" value="<?= $e($viewMode) ?>">
            <input
                type="search"
                name="q"
                value="<?= $e($filters['q']) ?>"
                placeholder="Search code, name, serial, custodian…"
                class="ap-input ap-search-input"
                aria-label="Search assets"
                maxlength="100"
            >
            <select name="category" class="ap-select" aria-label="Filter by category">
                <option value="">All categories</option>
                <?php foreach ($categories as $cat): ?>
                    <option value="<?= (int) $cat['id'] ?>"<?= (int) $filters['category_id'] === (int) $cat['id'] ? ' selected' : '' ?>>
                        <?= $e($cat['name']) ?><?= !$cat['is_active'] ? ' (inactive)' : '' ?>
                    </option>
                <?php endforeach; ?>
            </select>
            <select name="location" class="ap-select" aria-label="Filter by location">
                <option value="">All locations</option>
                <?php foreach ($locations as $loc): ?>
                    <option value="<?= (int) $loc['id'] ?>"<?= (int) $filters['location_id'] === (int) $loc['id'] ? ' selected' : '' ?>>
                        <?= $e($loc['name']) ?><?= !$loc['is_active'] ? ' (inactive)' : '' ?>
                    </option>
                <?php endforeach; ?>
            </select>
            <select name="status" class="ap-select" aria-label="Filter by status">
                <option value="active"<?= $filters['status'] === 'active' ? ' selected' : '' ?>>Active (excl. disposed)</option>
                <option value="in_service"<?= $filters['status'] === 'in_service' ? ' selected' : '' ?>>In service</option>
                <option value="under_repair"<?= $filters['status'] === 'under_repair' ? ' selected' : '' ?>>Under repair</option>
                <option value="missing"<?= $filters['status'] === 'missing' ? ' selected' : '' ?>>Missing</option>
                <option value="retired"<?= $filters['status'] === 'retired' ? ' selected' : '' ?>>Retired</option>
                <option value="disposed"<?= $filters['status'] === 'disposed' ? ' selected' : '' ?>>Disposed</option>
                <option value="all"<?= $filters['status'] === 'all' ? ' selected' : '' ?>>All statuses</option>
            </select>
            <select name="sort" class="ap-select" aria-label="Sort assets">
                <option value="number_desc"<?= $filters['sort'] === 'number_desc' ? ' selected' : '' ?>>Newest first</option>
                <option value="number_asc"<?= $filters['sort'] === 'number_asc' ? ' selected' : '' ?>>Code A–Z</option>
                <option value="name_asc"<?= $filters['sort'] === 'name_asc' ? ' selected' : '' ?>>Name A–Z</option>
                <option value="nbv_desc"<?= $filters['sort'] === 'nbv_desc' ? ' selected' : '' ?>>Book value: high–low</option>
                <option value="cost_desc"<?= $filters['sort'] === 'cost_desc' ? ' selected' : '' ?>>Cost: high–low</option>
                <option value="acquired_desc"<?= $filters['sort'] === 'acquired_desc' ? ' selected' : '' ?>>Acquired: newest</option>
                <option value="acquired_asc"<?= $filters['sort'] === 'acquired_asc' ? ' selected' : '' ?>>Acquired: oldest</option>
            </select>
            <button type="submit" class="ap-btn-sm ap-btn-primary-sm">Filter</button>
            <?php if ($hasActiveFilters): ?>
                <a class="ap-btn-sm" href="/asset/register<?= $viewMode === 'cards' ? '?view=cards' : '' ?>">Reset</a>
            <?php endif; ?>
        </form>

        <div class="ap-view-toggle" role="group" aria-label="Display mode">
            <a class="ap-view-btn<?= $viewMode === 'table' ? ' is-active' : '' ?>" href="/asset/register<?= $e(Ctx::queryString([...$baseQuery, 'view' => null])) ?>" title="Table view" aria-label="Table view">
                <svg aria-hidden="true"><use href="<?= $iconSprite ?>#list"></use></svg>
            </a>
            <a class="ap-view-btn<?= $viewMode === 'cards' ? ' is-active' : '' ?>" href="/asset/register<?= $e(Ctx::queryString([...$baseQuery, 'view' => 'cards'])) ?>" title="Card view" aria-label="Card view">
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
                <h3>No assets match your filters</h3>
                <p>Adjust your search term, category, location, or status filter to view more fixed assets.</p>
                <a class="ad-btn ad-btn-secondary" href="/asset/register">Clear filters</a>
            <?php else: ?>
                <h3>Your asset register is empty</h3>
                <p>Start by adding at least one <a href="/asset/categories">asset category</a> and <a href="/asset/locations">location</a>, then register your first fixed asset. Qidus assigns permanent sequential codes starting at <strong><?= $e($nextAssetNumber) ?></strong>.</p>
                <?php if ($canCreate): ?>
                    <a class="ad-btn ad-btn-primary" href="/asset/register/new">Register first asset</a>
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
                        <span class="ap-pill ap-pill-<?= $e($st['tone']) ?>"><?= $e($st['label']) ?></span>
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
                            <dt>Book value</dt>
                            <dd><?= $e(EtbMoney::ofMinor((int) $row['nbv_cents'])->format()) ?> ETB</dd>
                        </div>
                        <div>
                            <dt>Acquired</dt>
                            <dd><?= $e(EthiopianCalendar::formatStoredDate($row['acquisition_date_ec'])) ?></dd>
                        </div>
                        <div>
                            <dt>Location</dt>
                            <dd><?= $e($row['location_name'] ?? 'Unassigned') ?></dd>
                        </div>
                        <div>
                            <dt>Custodian</dt>
                            <dd><?= $e($row['custodian_name'] ?? 'Unassigned') ?></dd>
                        </div>
                    </dl>
                    <div class="ap-row-actions">
                        <a class="ap-btn-sm" href="/asset/items/<?= (int) $row['id'] ?>">View details</a>
                        <a class="ap-btn-sm" href="/asset/items/<?= (int) $row['id'] ?>/label">Label</a>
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
                        <th>Asset</th>
                        <th>Category</th>
                        <th>Location / Custodian</th>
                        <th>Acquired (E.C.)</th>
                        <th class="ap-num">Cost (ETB)</th>
                        <th class="ap-num">Book value</th>
                        <th>Status</th>
                        <th class="ap-num">Actions</th>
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
                                <?php $subParts = array_filter([$row['brand'] ?? null, $row['model'] ?? null, !empty($row['serial_number']) ? 'S/N ' . $row['serial_number'] : null]); ?>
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
                                <div><?= $e($row['location_name'] ?? 'Unassigned') ?></div>
                                <div class="ap-item-sub"><?= $e($row['custodian_name'] ?? 'No custodian') ?></div>
                            </td>
                            <td><?= $e($row['acquisition_date_ec'] ?? '—') ?></td>
                            <td class="ap-num"><?= $e(EtbMoney::ofMinor((int) $row['acquisition_cost_cents'])->format()) ?></td>
                            <td class="ap-num"><strong><?= $e(EtbMoney::ofMinor((int) $row['nbv_cents'])->format()) ?></strong></td>
                            <td><span class="ap-pill ap-pill-<?= $e($st['tone']) ?>"><?= $e($st['label']) ?></span></td>
                            <td class="ap-num">
                                <span class="ap-row-actions">
                                    <a class="ap-btn-sm" href="/asset/items/<?= (int) $row['id'] ?>" title="View asset details">View</a>
                                    <a class="ap-btn-sm" href="/asset/items/<?= (int) $row['id'] ?>/label" title="Print QR label" aria-label="Print QR label">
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
                            Page subtotal (<?= count($result['items']) ?> of <?= number_format($result['total']) ?> matching)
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
                Showing <strong><?= number_format($from) ?>–<?= number_format($to) ?></strong> of <strong><?= number_format($result['total']) ?></strong>
                · Matching NBV: <strong><?= $e(EtbMoney::ofMinor((int) $result['filtered_nbv_cents'])->format()) ?> ETB</strong>
            </span>
            <div class="ap-pager-links">
                <?php if ($result['page'] > 1): ?>
                    <a class="ap-btn-sm" href="/asset/register<?= $e(Ctx::queryString([...$pagerBase, 'page' => $result['page'] - 1])) ?>">← Previous</a>
                <?php endif; ?>
                <span>Page <?= (int) $result['page'] ?> of <?= (int) $result['total_pages'] ?></span>
                <?php if ($result['page'] < $result['total_pages']): ?>
                    <a class="ap-btn-sm" href="/asset/register<?= $e(Ctx::queryString([...$pagerBase, 'page' => $result['page'] + 1])) ?>">Next →</a>
                <?php endif; ?>
            </div>
        </div>
    <?php endif; ?>
</section>
