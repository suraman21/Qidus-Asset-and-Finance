<?php

declare(strict_types=1);

use App\Modules\Assets\Presentation\Web\AssetWorkspaceContext as Ctx;
use App\Modules\Procurement\Domain\ProcurementRules;
use App\Platform\Calendar\EthiopianCalendar;
use App\Platform\I18n\Translator;
use App\Platform\Units\UnitCatalog;

/**
 * Goods Received Notes (GRN) register and receiving form (PRD §5.4, AC-14).
 *
 * @var array<string, int> $summary
 * @var array{items:list<array<string,mixed>>, total:int, page:int, per_page:int, total_pages:int} $result
 * @var array{q:string, posting:string, discrepancy:string} $filters
 * @var string $panel
 * @var list<array<string, mixed>> $receivableOrders
 * @var ?array<string, mixed> $selectedOrder
 * @var list<array<string, mixed>> $selectedLines
 * @var list<array<string, mixed>> $locations
 * @var array<string, mixed> $formInput
 * @var array<string, string> $errors
 * @var ?array{tone:string, message:string} $flash
 * @var string $csrfToken
 * @var string $iconSprite
 * @var callable(mixed): string $e
 * @var bool $canCreate
 * @var bool $canPost
 * @var bool $canViewOrders
 */

$te = static fn (string $k, array $p = []): string => Translator::e($k, $p);
$tm = static fn (string $msg): string => $e(Translator::message($msg));
$val = static fn (string $k, mixed $fb = ''): string => (string) (array_key_exists($k, $formInput) ? $formInput[$k] : ($fb ?? ''));
$baseQuery = [
    'q' => $filters['q'] !== '' ? $filters['q'] : null,
    'posting' => $filters['posting'] !== '' ? $filters['posting'] : null,
    'discrepancy' => $filters['discrepancy'] !== '' ? $filters['discrepancy'] : null,
];
$hasFilters = array_filter($baseQuery, static fn (mixed $v): bool => $v !== null) !== [];
?>

<section class="ap-head">
    <div class="ap-head-main">
        <div>
            <h1 class="ap-title"><?= $te('procurement.page_receipts_title') ?></h1>
            <p class="ap-subtitle"><?= $te('procurement.page_receipts_desc') ?></p>
        </div>
    </div>
    <div class="ap-actions">
        <?php if ($canCreate): ?>
            <a class="ad-btn ad-btn-primary" href="/asset/procurement/receipts?panel=new">
                <svg aria-hidden="true"><use href="<?= $iconSprite ?>#plus"></use></svg>
                <span><?= $te('procurement.btn_record_grn') ?></span>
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
    <section class="ap-card ap-panel-card" aria-label="<?= $te('procurement.panel_new_grn') ?>">
        <header class="ap-card-head">
            <div>
                <h2><?= $te('procurement.panel_new_grn') ?></h2>
                <p><?= $te('procurement.panel_new_grn_sub') ?></p>
            </div>
            <a class="ap-btn-sm" href="/asset/procurement/receipts"><?= $te('common.cancel') ?></a>
        </header>

        <?php if ($selectedOrder === null): ?>
            <div class="ap-card-pad">
                <?php if ($receivableOrders === []): ?>
                    <p class="ap-muted"><?= $te('procurement.empty_receivable_pos') ?></p>
                <?php else: ?>
                    <form method="get" action="/asset/procurement/receipts" class="ap-filters">
                        <input type="hidden" name="panel" value="new">
                        <select name="order_id" class="ap-select" required aria-label="<?= $te('procurement.field_select_po') ?>">
                            <option value=""><?= $te('procurement.opt_choose_po') ?></option>
                            <?php foreach ($receivableOrders as $ro): ?>
                                <option value="<?= (int) $ro['id'] ?>"><?= $e($ro['po_number'] . ' — ' . $ro['supplier_name'] . ' (' . $ro['request_number'] . ')') ?></option>
                            <?php endforeach; ?>
                        </select>
                        <button type="submit" class="ad-btn ad-btn-primary"><?= $te('procurement.btn_load_po') ?></button>
                    </form>
                <?php endif; ?>
            </div>
        <?php else: ?>
            <form method="post" action="/asset/procurement/receipts" class="ap-card-pad">
                <input type="hidden" name="_csrf" value="<?= $e($csrfToken) ?>">
                <input type="hidden" name="action" value="create_receipt">
                <input type="hidden" name="order_id" value="<?= (int) $selectedOrder['id'] ?>">

                <div class="ap-flash ap-flash-ok ap-mb-12" role="note">
                    <svg aria-hidden="true"><use href="<?= $iconSprite ?>#truck"></use></svg>
                    <div><strong><?= $e($selectedOrder['po_number']) ?></strong> — <?= $e($selectedOrder['supplier_name']) ?> (<?= $e($selectedOrder['request_number']) ?>)</div>
                </div>

                <div class="ap-form-grid ap-form-grid-3">
                    <div class="ap-field">
                        <label class="ap-label" for="grn-loc"><?= $te('procurement.field_receiving_location') ?> <span class="ap-req">*</span></label>
                        <select id="grn-loc" name="location_id" class="ap-select ap-select-full" required>
                            <?php $selLoc = $val('location_id'); ?>
                            <?php foreach ($locations as $loc): ?>
                                <option value="<?= (int) $loc['id'] ?>"<?= $selLoc === (string) $loc['id'] ? ' selected' : '' ?>><?= $e($loc['name'] . ' (' . $loc['code'] . ')') ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="ap-field">
                        <label class="ap-label" for="grn-date"><?= $te('procurement.col_received_date') ?> <span class="ap-req">*</span></label>
                        <?php
                        $dpId = 'grn-date';
                        $dpName = 'received_date_ec';
                        $dpValue = $val('received_date_ec');
                        $dpRequired = true;
                        $dpInputClass = 'ap-input ap-input-full';
                        require dirname(__DIR__) . '/components/ethiopian-datepicker.php';
                        ?>
                    </div>
                    <div class="ap-field">
                        <label class="ap-label" for="grn-dn"><?= $te('procurement.field_delivery_note') ?></label>
                        <input id="grn-dn" type="text" name="delivery_note_ref" value="<?= $e($val('delivery_note_ref')) ?>" class="ap-input ap-input-full" maxlength="80" placeholder="e.g. DN-8841">
                    </div>
                    <div class="ap-field">
                        <label class="ap-label" for="grn-inv"><?= $te('procurement.field_invoice_ref') ?></label>
                        <input id="grn-inv" type="text" name="invoice_ref" value="<?= $e($val('invoice_ref')) ?>" class="ap-input ap-input-full" maxlength="80" placeholder="e.g. INV-2019-55">
                    </div>
                    <div class="ap-field">
                        <label class="ap-label" for="grn-insp"><?= $te('procurement.field_inspected_by') ?></label>
                        <input id="grn-insp" type="text" name="inspected_by_name" value="<?= $e($val('inspected_by_name')) ?>" class="ap-input ap-input-full" maxlength="160">
                    </div>
                    <div class="ap-field">
                        <label class="ap-label" for="grn-notes"><?= $te('common.notes') ?></label>
                        <input id="grn-notes" type="text" name="notes" value="<?= $e($val('notes')) ?>" class="ap-input ap-input-full" maxlength="2000">
                    </div>
                </div>

                <h3 class="ap-label ap-mt-16 ap-mb-12"><?= $te('procurement.heading_receive_lines') ?></h3>
                <div class="ap-table-wrap">
                    <table class="ap-table">
                        <thead>
                            <tr>
                                <th><?= $te('common.description') ?></th>
                                <th class="ap-num"><?= $te('procurement.col_remaining') ?></th>
                                <th class="ap-num"><?= $te('procurement.col_qty_accepted') ?></th>
                                <th class="ap-num"><?= $te('procurement.col_qty_damaged') ?></th>
                                <th class="ap-num"><?= $te('procurement.col_qty_missing') ?></th>
                                <th><?= $te('procurement.col_condition') ?></th>
                                <th><?= $te('procurement.col_discrepancy_note') ?></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php $postedLines = is_array($formInput['lines'] ?? null) ? $formInput['lines'] : []; ?>
                            <?php foreach ($selectedLines as $ol): ?>
                                <?php
                                $olId = (int) $ol['id'];
                                $rem = (string) $ol['remaining_qty'];
                                if (UnitCatalog::compare($rem, '0.000') <= 0) {
                                    continue;
                                }
                                $pEntry = is_array($postedLines[$olId] ?? null) ? $postedLines[$olId] : [];
                                $accVal = (string) ($pEntry['accepted_qty'] ?? UnitCatalog::formatInput($rem));
                                $dmgVal = (string) ($pEntry['damaged_qty'] ?? '0');
                                $missVal = (string) ($pEntry['missing_qty'] ?? '0');
                                $condVal = (string) ($pEntry['condition_label'] ?? 'New');
                                $noteVal = (string) ($pEntry['discrepancy_note'] ?? '');
                                ?>
                                <tr>
                                    <td>
                                        <span class="ap-pill ap-pill-info"><?= $te('procurement.kind_' . (string) $ol['item_kind']) ?></span>
                                        <strong><?= $e($ol['description']) ?></strong>
                                    </td>
                                    <td class="ap-num"><?= $e(UnitCatalog::format($rem) . ' ' . UnitCatalog::symbol((string) $ol['unit'])) ?></td>
                                    <td class="ap-num"><input type="text" inputmode="decimal" name="lines[<?= $olId ?>][accepted_qty]" value="<?= $e($accVal) ?>" class="ap-input ap-input-qty" aria-label="<?= $te('procurement.col_qty_accepted') ?>"></td>
                                    <td class="ap-num"><input type="text" inputmode="decimal" name="lines[<?= $olId ?>][damaged_qty]" value="<?= $e($dmgVal) ?>" class="ap-input ap-input-qty" aria-label="<?= $te('procurement.col_qty_damaged') ?>"></td>
                                    <td class="ap-num"><input type="text" inputmode="decimal" name="lines[<?= $olId ?>][missing_qty]" value="<?= $e($missVal) ?>" class="ap-input ap-input-qty" aria-label="<?= $te('procurement.col_qty_missing') ?>"></td>
                                    <td>
                                        <select name="lines[<?= $olId ?>][condition_label]" class="ap-select" aria-label="<?= $te('procurement.col_condition') ?>">
                                            <?php foreach (ProcurementRules::RECEIPT_CONDITIONS as $cOpt): ?>
                                                <option value="<?= $e($cOpt) ?>"<?= $condVal === $cOpt ? ' selected' : '' ?>><?= $e($cOpt) ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    </td>
                                    <td><input type="text" name="lines[<?= $olId ?>][discrepancy_note]" value="<?= $e($noteVal) ?>" class="ap-input ap-input-full" maxlength="255" placeholder="<?= $te('procurement.ph_discrepancy') ?>"></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

                <?php if ($canPost): ?>
                    <label class="ap-check-row ap-mt-12">
                        <input type="checkbox" name="auto_post" value="1"<?= !empty($formInput['auto_post']) ? ' checked' : '' ?>>
                        <span><?= $te('procurement.opt_auto_post') ?></span>
                    </label>
                <?php endif; ?>

                <div class="ap-form-footer">
                    <a class="ap-btn-sm" href="/asset/procurement/receipts?panel=new"><?= $te('procurement.btn_change_po') ?></a>
                    <button type="submit" class="ad-btn ad-btn-primary"><?= $te('procurement.btn_save_grn') ?></button>
                </div>
            </form>
        <?php endif; ?>
    </section>
<?php endif; ?>

<section class="ap-kpi-band" aria-label="<?= $te('procurement.kpi_receipts_aria') ?>">
    <div class="ap-kpi-cell">
        <span class="ap-kpi-label"><?= $te('procurement.kpi_total_grns') ?></span>
        <div class="ap-kpi-value"><?= number_format($summary['total']) ?></div>
        <span class="ap-kpi-sub"><?= $te('procurement.kpi_recorded_deliveries') ?></span>
    </div>
    <div class="ap-kpi-cell">
        <span class="ap-kpi-label"><?= $te('procurement.kpi_pending_post') ?></span>
        <div class="ap-kpi-value"><?= number_format($summary['pending_post_lines']) ?></div>
        <span class="ap-kpi-sub"><?= $te('procurement.kpi_pending_post_sub') ?></span>
    </div>
    <div class="ap-kpi-cell">
        <span class="ap-kpi-label"><?= $te('procurement.kpi_posted_lines') ?></span>
        <div class="ap-kpi-value"><?= number_format($summary['posted_lines']) ?></div>
        <span class="ap-kpi-sub"><?= $te('procurement.kpi_posted_lines_sub') ?></span>
    </div>
    <div class="ap-kpi-cell">
        <span class="ap-kpi-label"><?= $te('procurement.kpi_discrepancies') ?></span>
        <div class="ap-kpi-value"><?= number_format($summary['discrepancy_receipts']) ?></div>
        <span class="ap-kpi-sub"><?= $te('procurement.kpi_discrepancies_sub') ?></span>
    </div>
</section>

<section class="ap-card" aria-label="<?= $te('procurement.receipts_list_aria') ?>">
    <div class="ap-toolbar">
        <form method="get" action="/asset/procurement/receipts" class="ap-filters">
            <input type="search" name="q" value="<?= $e($filters['q']) ?>" placeholder="<?= $te('procurement.search_receipts_ph') ?>" class="ap-input ap-search-input" aria-label="<?= $te('procurement.search_receipts_ph') ?>">
            <select name="posting" class="ap-select" aria-label="<?= $te('procurement.col_posting') ?>">
                <option value=""><?= $te('procurement.opt_all_posting') ?></option>
                <option value="pending"<?= $filters['posting'] === 'pending' ? ' selected' : '' ?>><?= $te('procurement.opt_posting_pending') ?></option>
                <option value="posted"<?= $filters['posting'] === 'posted' ? ' selected' : '' ?>><?= $te('procurement.opt_posting_done') ?></option>
            </select>
            <select name="discrepancy" class="ap-select" aria-label="<?= $te('procurement.kpi_discrepancies') ?>">
                <option value=""><?= $te('procurement.opt_all_deliveries') ?></option>
                <option value="1"<?= $filters['discrepancy'] === '1' ? ' selected' : '' ?>><?= $te('procurement.opt_discrepancy_only') ?></option>
            </select>
            <button type="submit" class="ad-btn ad-btn-secondary"><?= $te('common.apply') ?></button>
            <?php if ($hasFilters): ?>
                <a class="ap-btn-sm" href="/asset/procurement/receipts"><?= $te('common.clear') ?></a>
            <?php endif; ?>
        </form>
    </div>

    <?php if ($result['items'] === []): ?>
        <div class="ap-empty">
            <span class="ap-empty-icon" aria-hidden="true"><svg aria-hidden="true"><use href="<?= $iconSprite ?>#truck"></use></svg></span>
            <h3><?= $te('procurement.empty_receipts_title') ?></h3>
            <p><?= $te('procurement.empty_receipts_body') ?></p>
        </div>
    <?php else: ?>
        <div class="ap-table-wrap">
            <table class="ap-table">
                <thead>
                    <tr>
                        <th><?= $te('procurement.col_grn_number') ?></th>
                        <th><?= $te('procurement.col_po_number') ?></th>
                        <th><?= $te('procurement.col_supplier') ?></th>
                        <th><?= $te('procurement.field_receiving_location') ?></th>
                        <th><?= $te('procurement.field_delivery_note') ?></th>
                        <th><?= $te('procurement.col_posting') ?></th>
                        <th class="ap-num"><?= $te('common.actions') ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($result['items'] as $gr): ?>
                        <?php $hasDisc = UnitCatalog::compare((string) ($gr['discrepancy_qty'] ?? '0.000'), '0.000') > 0; ?>
                        <tr>
                            <td>
                                <a class="ap-code-link" href="/asset/procurement/receipts/<?= (int) $gr['id'] ?>"><?= $e($gr['grn_number']) ?></a>
                                <div class="ap-item-sub"><?= $e(EthiopianCalendar::formatStoredDate((string) $gr['received_date_ec'])) ?></div>
                            </td>
                            <td>
                                <?php if ($canViewOrders): ?>
                                    <a class="ap-code-link" href="/asset/procurement/orders/<?= (int) $gr['order_id'] ?>"><?= $e($gr['po_number']) ?></a>
                                <?php else: ?>
                                    <span class="ap-code"><?= $e($gr['po_number']) ?></span>
                                <?php endif; ?>
                            </td>
                            <td><?= $e($gr['supplier_name']) ?></td>
                            <td><?= $e($gr['location_name']) ?></td>
                            <td><?= $e($gr['delivery_note_ref'] ?: '—') ?></td>
                            <td>
                                <?php if ((int) $gr['pending_post_count'] > 0): ?>
                                    <span class="ap-pill ap-pill-warn"><?= $te('procurement.badge_pending_post', ['count' => (int) $gr['pending_post_count']]) ?></span>
                                <?php else: ?>
                                    <span class="ap-pill ap-pill-ok"><?= $te('procurement.badge_all_posted') ?></span>
                                <?php endif; ?>
                                <?php if ($hasDisc): ?>
                                    <div class="ap-item-sub"><span class="ap-pill ap-pill-danger"><?= $te('procurement.badge_discrepancy') ?></span></div>
                                <?php endif; ?>
                            </td>
                            <td class="ap-num">
                                <a class="ap-btn-sm" href="/asset/procurement/receipts/<?= (int) $gr['id'] ?>"><?= $te('common.view') ?></a>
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
                        <a class="ap-btn-sm" href="/asset/procurement/receipts<?= $e(Ctx::queryString([...$baseQuery, 'page' => $result['page'] - 1])) ?>"><?= $te('common.previous') ?></a>
                    <?php endif; ?>
                    <?php if ($result['page'] < $result['total_pages']): ?>
                        <a class="ap-btn-sm" href="/asset/procurement/receipts<?= $e(Ctx::queryString([...$baseQuery, 'page' => $result['page'] + 1])) ?>"><?= $te('common.next') ?></a>
                    <?php endif; ?>
                </div>
            </div>
        <?php endif; ?>
    <?php endif; ?>
</section>
