<?php

declare(strict_types=1);

use App\Modules\Assets\Presentation\Web\AssetWorkspaceContext as Ctx;
use App\Platform\I18n\Translator;
use App\Platform\Money\EtbMoney;

/**
 * Reusable Procurement supplier directory (PRD §5.4).
 *
 * @var array{total:int, active:int, inactive:int, total_orders:int} $summary
 * @var array{items:list<array<string,mixed>>, total:int, page:int, per_page:int, total_pages:int} $result
 * @var string $search
 * @var string $statusFilter
 * @var string $panel
 * @var ?array<string, mixed> $editSupplier
 * @var array<string, mixed> $formInput
 * @var array<string, string> $errors
 * @var ?array{tone:string, message:string} $flash
 * @var string $csrfToken
 * @var string $iconSprite
 * @var callable(mixed): string $e
 * @var bool $canCreate
 * @var bool $canEdit
 * @var bool $canDeactivate
 */

$t = static fn (string $k, array $p = []): string => Translator::text($k, $p);
$te = static fn (string $k, array $p = []): string => Translator::e($k, $p);
$tm = static fn (string $msg): string => $e(Translator::message($msg));
$val = static fn (string $k, mixed $fb = ''): string => (string) (array_key_exists($k, $formInput) ? $formInput[$k] : ($fb ?? ''));
$currency = $t('common.currency');
$baseQuery = [
    'q' => $search !== '' ? $search : null,
    'status' => $statusFilter !== 'active' ? $statusFilter : null,
];
$hasFilters = $search !== '' || $statusFilter !== 'active';
$showForm = ($panel === 'new' && $canCreate) || ($editSupplier !== null && $canEdit);
?>

<section class="ap-head">
    <div class="ap-head-main">
        <div>
            <h1 class="ap-title"><?= $te('procurement.page_suppliers_title') ?></h1>
            <p class="ap-subtitle"><?= $te('procurement.page_suppliers_desc') ?></p>
        </div>
    </div>
    <div class="ap-actions">
        <?php if ($canCreate): ?>
            <a class="ad-btn ad-btn-primary" href="/asset/procurement/suppliers?panel=new">
                <svg aria-hidden="true"><use href="<?= $iconSprite ?>#plus"></use></svg>
                <span><?= $te('procurement.btn_new_supplier') ?></span>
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

<?php if ($showForm): ?>
    <section class="ap-card ap-panel-card" aria-label="<?= $te($editSupplier !== null ? 'procurement.panel_edit_supplier' : 'procurement.panel_new_supplier') ?>">
        <header class="ap-card-head">
            <div>
                <h2><?= $te($editSupplier !== null ? 'procurement.panel_edit_supplier' : 'procurement.panel_new_supplier') ?></h2>
                <p><?= $editSupplier !== null ? $e((string) $editSupplier['supplier_code']) : $te('procurement.panel_new_supplier_sub') ?></p>
            </div>
            <a class="ap-btn-sm" href="/asset/procurement/suppliers"><?= $te('common.cancel') ?></a>
        </header>
        <form method="post" action="/asset/procurement/suppliers" class="ap-card-pad">
            <input type="hidden" name="_csrf" value="<?= $e($csrfToken) ?>">
            <input type="hidden" name="action" value="<?= $editSupplier !== null ? 'update_supplier' : 'create_supplier' ?>">
            <?php if ($editSupplier !== null): ?>
                <input type="hidden" name="supplier_id" value="<?= (int) $editSupplier['id'] ?>">
            <?php endif; ?>
            <div class="ap-form-grid ap-form-grid-3">
                <div class="ap-field ap-form-span-2">
                    <label class="ap-label" for="sup-name"><?= $te('procurement.field_supplier_name') ?> <span class="ap-req">*</span></label>
                    <input id="sup-name" type="text" name="name" value="<?= $e($val('name')) ?>" class="ap-input ap-input-full" maxlength="180" required>
                </div>
                <div class="ap-field">
                    <label class="ap-label" for="sup-tin"><?= $te('procurement.field_tin') ?></label>
                    <input id="sup-tin" type="text" name="tin_number" value="<?= $e($val('tin_number')) ?>" class="ap-input ap-input-full" maxlength="60">
                </div>
                <div class="ap-field">
                    <label class="ap-label" for="sup-contact"><?= $te('procurement.field_contact_person') ?></label>
                    <input id="sup-contact" type="text" name="contact_person" value="<?= $e($val('contact_person')) ?>" class="ap-input ap-input-full" maxlength="160">
                </div>
                <div class="ap-field">
                    <label class="ap-label" for="sup-phone"><?= $te('procurement.field_phone') ?></label>
                    <input id="sup-phone" type="text" name="phone" value="<?= $e($val('phone')) ?>" class="ap-input ap-input-full" maxlength="60">
                </div>
                <div class="ap-field">
                    <label class="ap-label" for="sup-email"><?= $te('procurement.field_email') ?></label>
                    <input id="sup-email" type="email" name="email" value="<?= $e($val('email')) ?>" class="ap-input ap-input-full" maxlength="160">
                </div>
                <div class="ap-field ap-form-span-3">
                    <label class="ap-label" for="sup-addr"><?= $te('procurement.field_address') ?></label>
                    <input id="sup-addr" type="text" name="address" value="<?= $e($val('address')) ?>" class="ap-input ap-input-full" maxlength="255">
                </div>
                <div class="ap-field ap-form-span-3">
                    <label class="ap-label" for="sup-notes"><?= $te('common.notes') ?></label>
                    <textarea id="sup-notes" name="notes" rows="2" class="ap-textarea ap-textarea-full" maxlength="2000"><?= $e($val('notes')) ?></textarea>
                </div>
            </div>
            <div class="ap-form-footer">
                <a class="ap-btn-sm" href="/asset/procurement/suppliers"><?= $te('common.cancel') ?></a>
                <button type="submit" class="ad-btn ad-btn-primary"><?= $te($editSupplier !== null ? 'common.save_changes' : 'procurement.btn_save_supplier') ?></button>
            </div>
        </form>
    </section>
<?php endif; ?>

<section class="ap-kpi-band" aria-label="<?= $te('procurement.kpi_suppliers_aria') ?>">
    <div class="ap-kpi-cell">
        <span class="ap-kpi-label"><?= $te('procurement.kpi_active_suppliers') ?></span>
        <div class="ap-kpi-value"><?= number_format($summary['active']) ?></div>
        <span class="ap-kpi-sub"><?= $te('procurement.kpi_total_registered', ['count' => number_format($summary['total'])]) ?></span>
    </div>
    <div class="ap-kpi-cell">
        <span class="ap-kpi-label"><?= $te('procurement.kpi_inactive_suppliers') ?></span>
        <div class="ap-kpi-value"><?= number_format($summary['inactive']) ?></div>
        <span class="ap-kpi-sub"><?= $te('procurement.kpi_retained_history') ?></span>
    </div>
    <div class="ap-kpi-cell">
        <span class="ap-kpi-label"><?= $te('procurement.kpi_total_pos') ?></span>
        <div class="ap-kpi-value"><?= number_format($summary['total_orders']) ?></div>
        <span class="ap-kpi-sub"><?= $te('procurement.kpi_non_cancelled_pos') ?></span>
    </div>
</section>

<section class="ap-card" aria-label="<?= $te('procurement.suppliers_list_aria') ?>">
    <div class="ap-toolbar">
        <form method="get" action="/asset/procurement/suppliers" class="ap-filters">
            <input type="search" name="q" value="<?= $e($search) ?>" placeholder="<?= $te('procurement.search_suppliers_ph') ?>" class="ap-input ap-search-input" aria-label="<?= $te('procurement.search_suppliers_ph') ?>">
            <select name="status" class="ap-select" aria-label="<?= $te('common.status') ?>">
                <option value="active"<?= $statusFilter === 'active' ? ' selected' : '' ?>><?= $te('common.active') ?></option>
                <option value="inactive"<?= $statusFilter === 'inactive' ? ' selected' : '' ?>><?= $te('common.inactive') ?></option>
                <option value="all"<?= $statusFilter === 'all' ? ' selected' : '' ?>><?= $te('procurement.opt_all_statuses') ?></option>
            </select>
            <button type="submit" class="ad-btn ad-btn-secondary"><?= $te('common.apply') ?></button>
            <?php if ($hasFilters): ?>
                <a class="ap-btn-sm" href="/asset/procurement/suppliers"><?= $te('common.clear') ?></a>
            <?php endif; ?>
        </form>
    </div>

    <?php if ($result['items'] === []): ?>
        <div class="ap-empty">
            <span class="ap-empty-icon" aria-hidden="true"><svg aria-hidden="true"><use href="<?= $iconSprite ?>#users"></use></svg></span>
            <h3><?= $te('procurement.empty_suppliers_title') ?></h3>
            <p><?= $te('procurement.empty_suppliers_body') ?></p>
        </div>
    <?php else: ?>
        <div class="ap-table-wrap">
            <table class="ap-table">
                <thead>
                    <tr>
                        <th><?= $te('common.code') ?></th>
                        <th><?= $te('procurement.col_supplier') ?></th>
                        <th><?= $te('procurement.col_contact') ?></th>
                        <th><?= $te('procurement.field_tin') ?></th>
                        <th class="ap-num"><?= $te('procurement.col_orders') ?></th>
                        <th class="ap-num"><?= $te('procurement.col_total_spend') ?></th>
                        <th><?= $te('common.status') ?></th>
                        <th class="ap-num"><?= $te('common.actions') ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($result['items'] as $s): ?>
                        <tr>
                            <td><span class="ap-code"><?= $e($s['supplier_code']) ?></span></td>
                            <td>
                                <strong><?= $e($s['name']) ?></strong>
                                <?php if (!empty($s['address'])): ?>
                                    <div class="ap-item-sub"><?= $e($s['address']) ?></div>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?= $e($s['contact_person'] ?: '—') ?>
                                <?php if (!empty($s['phone']) || !empty($s['email'])): ?>
                                    <div class="ap-item-sub"><?= $e(trim(($s['phone'] ?? '') . ' ' . ($s['email'] ?? ''))) ?></div>
                                <?php endif; ?>
                            </td>
                            <td><?= $e($s['tin_number'] ?: '—') ?></td>
                            <td class="ap-num"><?= number_format((int) $s['order_count']) ?></td>
                            <td class="ap-num"><?= $e(EtbMoney::ofMinor((int) $s['total_spend_cents'])->format()) ?> <?= $e($currency) ?></td>
                            <td>
                                <span class="ap-pill ap-pill-<?= $s['is_active'] ? 'ok' : 'muted' ?>">
                                    <?= $te($s['is_active'] ? 'common.active' : 'common.inactive') ?>
                                </span>
                            </td>
                            <td class="ap-num">
                                <div class="ap-row-actions">
                                    <?php if ($canEdit): ?>
                                        <a class="ap-btn-sm" href="/asset/procurement/suppliers?edit=<?= (int) $s['id'] ?>"><?= $te('common.edit') ?></a>
                                    <?php endif; ?>
                                    <?php if ($canDeactivate): ?>
                                        <form method="post" action="/asset/procurement/suppliers" class="ap-inline-form">
                                            <input type="hidden" name="_csrf" value="<?= $e($csrfToken) ?>">
                                            <input type="hidden" name="supplier_id" value="<?= (int) $s['id'] ?>">
                                            <input type="hidden" name="action" value="<?= $s['is_active'] ? 'deactivate' : 'reactivate' ?>">
                                            <button type="submit" class="ap-btn-sm"><?= $te($s['is_active'] ? 'procurement.btn_deactivate' : 'procurement.btn_reactivate') ?></button>
                                        </form>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php if ($result['total_pages'] > 1): ?>
            <div class="ap-pager">
                <span><?= $te('common.page_of', ['page' => $result['page'], 'total' => $result['total_pages']]) ?></span>
                <div class="ap-pager-links">
                    <?php if ($result['page'] > 1): ?>
                        <a class="ap-btn-sm" href="/asset/procurement/suppliers<?= $e(Ctx::queryString([...$baseQuery, 'page' => $result['page'] - 1])) ?>"><?= $te('common.previous') ?></a>
                    <?php endif; ?>
                    <?php if ($result['page'] < $result['total_pages']): ?>
                        <a class="ap-btn-sm" href="/asset/procurement/suppliers<?= $e(Ctx::queryString([...$baseQuery, 'page' => $result['page'] + 1])) ?>"><?= $te('common.next') ?></a>
                    <?php endif; ?>
                </div>
            </div>
        <?php endif; ?>
    <?php endif; ?>
</section>
