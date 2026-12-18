<?php

declare(strict_types=1);

use App\Modules\Assets\Presentation\Web\AssetWorkspaceContext as Ctx;
use App\Modules\Procurement\Domain\ProcurementRules;
use App\Platform\Calendar\EthiopianCalendar;
use App\Platform\I18n\Translator;
use App\Platform\Money\EtbMoney;
use App\Platform\Units\UnitCatalog;

/**
 * Purchase Orders register and issuance form (PRD §5.4, OD-15 PO required).
 *
 * @var array<string, int> $summary
 * @var array{items:list<array<string,mixed>>, total:int, page:int, per_page:int, total_pages:int} $result
 * @var array{q:string, status:string, supplier_id:int, payment_status:string} $filters
 * @var string $panel
 * @var list<array<string, mixed>> $suppliers
 * @var list<array<string, mixed>> $locations
 * @var list<array<string, mixed>> $orderableRequests
 * @var ?array<string, mixed> $selectedRequest
 * @var list<array<string, mixed>> $selectedLines
 * @var list<array<string, mixed>> $selectedQuotations
 * @var array<string, mixed> $formInput
 * @var array<string, string> $errors
 * @var ?array{tone:string, message:string} $flash
 * @var string $csrfToken
 * @var string $iconSprite
 * @var callable(mixed): string $e
 * @var bool $canCreate
 */

$t = static fn (string $k, array $p = []): string => Translator::text($k, $p);
$te = static fn (string $k, array $p = []): string => Translator::e($k, $p);
$tm = static fn (string $msg): string => $e(Translator::message($msg));
$val = static fn (string $k, mixed $fb = ''): string => (string) (array_key_exists($k, $formInput) ? $formInput[$k] : ($fb ?? ''));
$currency = $t('common.currency');
$baseQuery = [
    'q' => $filters['q'] !== '' ? $filters['q'] : null,
    'status' => $filters['status'] !== 'all' ? $filters['status'] : null,
    'supplier_id' => $filters['supplier_id'] > 0 ? $filters['supplier_id'] : null,
    'payment_status' => $filters['payment_status'] !== '' ? $filters['payment_status'] : null,
];
$hasFilters = array_filter($baseQuery, static fn (mixed $v): bool => $v !== null) !== [];
?>

<section class="ap-head">
    <div class="ap-head-main">
        <div>
            <h1 class="ap-title"><?= $te('procurement.page_orders_title') ?></h1>
            <p class="ap-subtitle"><?= $te('procurement.page_orders_desc') ?></p>
        </div>
    </div>
    <div class="ap-actions">
        <?php if ($canCreate): ?>
            <a class="ad-btn ad-btn-primary" href="/asset/procurement/orders?panel=new">
                <svg aria-hidden="true"><use href="<?= $iconSprite ?>#plus"></use></svg>
                <span><?= $te('procurement.btn_issue_po') ?></span>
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
    <section class="ap-card ap-panel-card" aria-label="<?= $te('procurement.panel_new_po') ?>">
        <header class="ap-card-head">
            <div>
                <h2><?= $te('procurement.panel_new_po') ?></h2>
                <p><?= $te('procurement.panel_new_po_sub') ?></p>
            </div>
            <a class="ap-btn-sm" href="/asset/procurement/orders"><?= $te('common.cancel') ?></a>
        </header>

        <?php if ($selectedRequest === null): ?>
            <div class="ap-card-pad">
                <?php if ($orderableRequests === []): ?>
                    <p class="ap-muted"><?= $te('procurement.empty_orderable_prs') ?></p>
                <?php else: ?>
                    <form method="get" action="/asset/procurement/orders" class="ap-filters">
                        <input type="hidden" name="panel" value="new">
                        <select name="request_id" class="ap-select" required aria-label="<?= $te('procurement.field_select_pr') ?>">
                            <option value=""><?= $te('procurement.opt_choose_pr') ?></option>
                            <?php foreach ($orderableRequests as $or): ?>
                                <option value="<?= (int) $or['id'] ?>"><?= $e($or['request_number'] . ' — ' . $or['title'] . ' (' . $or['requesting_department'] . ')') ?></option>
                            <?php endforeach; ?>
                        </select>
                        <button type="submit" class="ad-btn ad-btn-primary"><?= $te('procurement.btn_load_pr') ?></button>
                    </form>
                <?php endif; ?>
            </div>
        <?php else: ?>
            <form method="post" action="/asset/procurement/orders" class="ap-card-pad">
                <input type="hidden" name="_csrf" value="<?= $e($csrfToken) ?>">
                <input type="hidden" name="action" value="create_order">
                <input type="hidden" name="request_id" value="<?= (int) $selectedRequest['id'] ?>">

                <div class="ap-flash ap-flash-ok ap-mb-12" role="note">
                    <svg aria-hidden="true"><use href="<?= $iconSprite ?>#check-circle"></use></svg>
                    <div><strong><?= $e($selectedRequest['request_number']) ?></strong> — <?= $e($selectedRequest['title']) ?> (<?= $e($selectedRequest['requesting_department']) ?>)</div>
                </div>

                <div class="ap-form-grid ap-form-grid-3">
                    <div class="ap-field">
                        <label class="ap-label" for="po-sup"><?= $te('procurement.col_supplier') ?> <span class="ap-req">*</span></label>
                        <select id="po-sup" name="supplier_id" class="ap-select ap-select-full">
                            <option value=""><?= $te('procurement.opt_other_supplier') ?></option>
                            <?php $selSup = $val('supplier_id'); ?>
                            <?php foreach ($suppliers as $sup): ?>
                                <option value="<?= (int) $sup['id'] ?>"<?= $selSup === (string) $sup['id'] ? ' selected' : '' ?>><?= $e($sup['name'] . ' (' . $sup['supplier_code'] . ')') ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="ap-field">
                        <label class="ap-label" for="po-sup-other"><?= $te('procurement.field_supplier_other') ?></label>
                        <input id="po-sup-other" type="text" name="supplier_name" value="<?= $e($val('supplier_name')) ?>" class="ap-input ap-input-full" maxlength="180">
                    </div>
                    <div class="ap-field">
                        <label class="ap-label" for="po-qt"><?= $te('procurement.field_linked_quote') ?></label>
                        <select id="po-qt" name="quotation_id" class="ap-select ap-select-full">
                            <option value=""><?= $te('procurement.opt_no_quote') ?></option>
                            <?php $selQt = $val('quotation_id'); ?>
                            <?php foreach ($selectedQuotations as $qt): ?>
                                <option value="<?= (int) $qt['id'] ?>"<?= $selQt === (string) $qt['id'] ? ' selected' : '' ?>>
                                    <?= $e($qt['quotation_ref'] . ' · ' . $qt['supplier_name'] . ' (' . EtbMoney::ofMinor((int) $qt['total_amount_cents'])->format() . ' ' . $currency . ')') ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="ap-field">
                        <label class="ap-label" for="po-loc"><?= $te('procurement.field_delivery_location') ?> <span class="ap-req">*</span></label>
                        <select id="po-loc" name="delivery_location_id" class="ap-select ap-select-full" required>
                            <option value=""><?= $te('procurement.opt_select_location') ?></option>
                            <?php $selLoc = $val('delivery_location_id'); ?>
                            <?php foreach ($locations as $loc): ?>
                                <option value="<?= (int) $loc['id'] ?>"<?= $selLoc === (string) $loc['id'] ? ' selected' : '' ?>><?= $e($loc['name'] . ' (' . $loc['code'] . ')') ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="ap-field">
                        <label class="ap-label" for="po-date"><?= $te('procurement.col_order_date') ?> <span class="ap-req">*</span></label>
                        <?php
                        $dpId = 'po-date';
                        $dpName = 'order_date_ec';
                        $dpValue = $val('order_date_ec');
                        $dpRequired = true;
                        $dpInputClass = 'ap-input ap-input-full';
                        require dirname(__DIR__) . '/components/ethiopian-datepicker.php';
                        ?>
                    </div>
                    <div class="ap-field">
                        <label class="ap-label" for="po-exp"><?= $te('procurement.field_expected_delivery') ?></label>
                        <?php
                        $dpId = 'po-exp';
                        $dpName = 'expected_delivery_ec';
                        $dpValue = $val('expected_delivery_ec');
                        $dpRequired = false;
                        $dpInputClass = 'ap-input ap-input-full';
                        require dirname(__DIR__) . '/components/ethiopian-datepicker.php';
                        ?>
                    </div>
                    <div class="ap-field">
                        <label class="ap-label" for="po-tax"><?= $te('procurement.field_tax_amount') ?> (<?= $e($currency) ?>)</label>
                        <input id="po-tax" type="text" inputmode="decimal" name="tax_amount" value="<?= $e($val('tax_amount', '0')) ?>" class="ap-input ap-input-full" placeholder="0.00">
                    </div>
                    <div class="ap-field">
                        <label class="ap-label" for="po-terms"><?= $te('procurement.field_payment_terms') ?></label>
                        <input id="po-terms" type="text" name="payment_terms" value="<?= $e($val('payment_terms')) ?>" class="ap-input ap-input-full" maxlength="160" placeholder="e.g. Net 30 / On delivery">
                    </div>
                    <div class="ap-field">
                        <label class="ap-label" for="po-fin"><?= $te('procurement.field_finance_ref') ?></label>
                        <input id="po-fin" type="text" name="finance_reference" value="<?= $e($val('finance_reference')) ?>" class="ap-input ap-input-full" maxlength="60" placeholder="e.g. EXP-2019-010">
                    </div>
                </div>

                <h3 class="ap-label ap-mt-16 ap-mb-12"><?= $te('procurement.heading_order_lines') ?></h3>
                <div class="ap-table-wrap">
                    <table class="ap-table">
                        <thead>
                            <tr>
                                <th>#</th>
                                <th><?= $te('common.description') ?></th>
                                <th class="ap-num"><?= $te('procurement.col_remaining') ?></th>
                                <th class="ap-num"><?= $te('procurement.col_qty_to_order') ?></th>
                                <th class="ap-num"><?= $te('procurement.col_unit_cost') ?> (<?= $e($currency) ?>)</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php $postedLines = is_array($formInput['lines'] ?? null) ? $formInput['lines'] : []; ?>
                            <?php foreach ($selectedLines as $rl): ?>
                                <?php
                                $rlId = (int) $rl['id'];
                                $rem = (string) $rl['remaining_qty'];
                                if (UnitCatalog::compare($rem, '0.000') <= 0) {
                                    continue;
                                }
                                $pEntry = is_array($postedLines[$rlId] ?? null) ? $postedLines[$rlId] : [];
                                $qtyVal = (string) ($pEntry['qty'] ?? UnitCatalog::formatInput($rem));
                                $costVal = (string) ($pEntry['unit_cost'] ?? EtbMoney::ofMinor((int) $rl['estimated_unit_cost_cents'])->formatInput());
                                ?>
                                <tr>
                                    <td><?= (int) $rl['line_no'] ?></td>
                                    <td>
                                        <span class="ap-pill ap-pill-info"><?= $te('procurement.kind_' . (string) $rl['item_kind']) ?></span>
                                        <strong><?= $e($rl['description']) ?></strong>
                                    </td>
                                    <td class="ap-num"><?= $e(UnitCatalog::format($rem) . ' ' . UnitCatalog::symbol((string) $rl['unit'])) ?></td>
                                    <td class="ap-num">
                                        <input type="text" inputmode="decimal" name="lines[<?= $rlId ?>][qty]" value="<?= $e($qtyVal) ?>" class="ap-input ap-input-qty" aria-label="<?= $te('procurement.col_qty_to_order') ?>">
                                    </td>
                                    <td class="ap-num">
                                        <input type="text" inputmode="decimal" name="lines[<?= $rlId ?>][unit_cost]" value="<?= $e($costVal) ?>" class="ap-input ap-input-qty" aria-label="<?= $te('procurement.col_unit_cost') ?>">
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

                <div class="ap-field ap-mt-12">
                    <label class="ap-label" for="po-notes"><?= $te('common.notes') ?></label>
                    <textarea id="po-notes" name="notes" rows="2" class="ap-textarea ap-textarea-full" maxlength="2000"><?= $e($val('notes')) ?></textarea>
                </div>

                <div class="ap-form-footer">
                    <a class="ap-btn-sm" href="/asset/procurement/orders?panel=new"><?= $te('procurement.btn_change_pr') ?></a>
                    <button type="submit" class="ad-btn ad-btn-primary"><?= $te('procurement.btn_confirm_issue_po') ?></button>
                </div>
            </form>
        <?php endif; ?>
    </section>
<?php endif; ?>

<section class="ap-kpi-band" aria-label="<?= $te('procurement.kpi_orders_aria') ?>">
    <div class="ap-kpi-cell">
        <span class="ap-kpi-label"><?= $te('procurement.po_status_issued') ?></span>
        <div class="ap-kpi-value"><?= number_format($summary['issued']) ?></div>
        <span class="ap-kpi-sub"><?= $te('procurement.kpi_awaiting_delivery') ?></span>
    </div>
    <div class="ap-kpi-cell">
        <span class="ap-kpi-label"><?= $te('procurement.po_status_partially_received') ?></span>
        <div class="ap-kpi-value"><?= number_format($summary['partially_received']) ?></div>
        <span class="ap-kpi-sub"><?= $te('procurement.kpi_more_expected') ?></span>
    </div>
    <div class="ap-kpi-cell">
        <span class="ap-kpi-label"><?= $te('procurement.po_status_received') ?></span>
        <div class="ap-kpi-value"><?= number_format($summary['received']) ?></div>
        <span class="ap-kpi-sub"><?= $te('procurement.kpi_closed_count', ['count' => number_format($summary['closed'])]) ?></span>
    </div>
    <div class="ap-kpi-cell">
        <span class="ap-kpi-label"><?= $te('procurement.kpi_open_po_value') ?></span>
        <div class="ap-kpi-value"><?= $e(EtbMoney::ofMinor($summary['open_value_cents'])->formatCompact()) ?> <span class="ap-kpi-unit"><?= $e($currency) ?></span></div>
        <span class="ap-kpi-sub"><?= $te('procurement.kpi_open_po_sub') ?></span>
    </div>
</section>

<section class="ap-card" aria-label="<?= $te('procurement.orders_list_aria') ?>">
    <div class="ap-toolbar">
        <form method="get" action="/asset/procurement/orders" class="ap-filters">
            <input type="search" name="q" value="<?= $e($filters['q']) ?>" placeholder="<?= $te('procurement.search_orders_ph') ?>" class="ap-input ap-search-input" aria-label="<?= $te('procurement.search_orders_ph') ?>">
            <select name="status" class="ap-select" aria-label="<?= $te('common.status') ?>">
                <option value="all"<?= $filters['status'] === 'all' ? ' selected' : '' ?>><?= $te('procurement.opt_all_statuses') ?></option>
                <?php foreach (ProcurementRules::ORDER_STATUSES as $st): ?>
                    <option value="<?= $e($st) ?>"<?= $filters['status'] === $st ? ' selected' : '' ?>><?= $te('procurement.po_status_' . $st) ?></option>
                <?php endforeach; ?>
            </select>
            <select name="supplier_id" class="ap-select" aria-label="<?= $te('procurement.col_supplier') ?>">
                <option value=""><?= $te('procurement.opt_all_suppliers') ?></option>
                <?php foreach ($suppliers as $sup): ?>
                    <option value="<?= (int) $sup['id'] ?>"<?= $filters['supplier_id'] === (int) $sup['id'] ? ' selected' : '' ?>><?= $e($sup['name']) ?></option>
                <?php endforeach; ?>
            </select>
            <select name="payment_status" class="ap-select" aria-label="<?= $te('procurement.col_payment') ?>">
                <option value=""><?= $te('procurement.opt_all_payments') ?></option>
                <?php foreach (ProcurementRules::PAYMENT_STATUSES as $ps): ?>
                    <option value="<?= $e($ps) ?>"<?= $filters['payment_status'] === $ps ? ' selected' : '' ?>><?= $te('procurement.pay_status_' . $ps) ?></option>
                <?php endforeach; ?>
            </select>
            <button type="submit" class="ad-btn ad-btn-secondary"><?= $te('common.apply') ?></button>
            <?php if ($hasFilters): ?>
                <a class="ap-btn-sm" href="/asset/procurement/orders"><?= $te('common.clear') ?></a>
            <?php endif; ?>
        </form>
    </div>

    <?php if ($result['items'] === []): ?>
        <div class="ap-empty">
            <span class="ap-empty-icon" aria-hidden="true"><svg aria-hidden="true"><use href="<?= $iconSprite ?>#file-text"></use></svg></span>
            <h3><?= $te('procurement.empty_orders_title') ?></h3>
            <p><?= $te('procurement.empty_orders_body') ?></p>
        </div>
    <?php else: ?>
        <div class="ap-table-wrap">
            <table class="ap-table">
                <thead>
                    <tr>
                        <th><?= $te('procurement.col_po_number') ?></th>
                        <th><?= $te('procurement.col_pr_number') ?></th>
                        <th><?= $te('procurement.col_supplier') ?></th>
                        <th><?= $te('procurement.field_delivery_location') ?></th>
                        <th class="ap-num"><?= $te('procurement.col_total') ?></th>
                        <th><?= $te('procurement.col_payment') ?></th>
                        <th><?= $te('common.status') ?></th>
                        <th class="ap-num"><?= $te('common.actions') ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($result['items'] as $po): ?>
                        <?php $st = (string) $po['status']; $ps = (string) $po['payment_status']; ?>
                        <tr>
                            <td>
                                <a class="ap-code-link" href="/asset/procurement/orders/<?= (int) $po['id'] ?>"><?= $e($po['po_number']) ?></a>
                                <div class="ap-item-sub"><?= $e(EthiopianCalendar::formatStoredDate((string) $po['order_date_ec'])) ?></div>
                            </td>
                            <td>
                                <a class="ap-code-link" href="/asset/procurement/requests/<?= (int) $po['request_id'] ?>"><?= $e($po['request_number']) ?></a>
                                <div class="ap-item-sub"><?= $e($po['request_title']) ?></div>
                            </td>
                            <td><?= $e($po['supplier_name']) ?></td>
                            <td><?= $e($po['location_name']) ?></td>
                            <td class="ap-num"><strong><?= $e(EtbMoney::ofMinor((int) $po['total_cents'])->format()) ?></strong> <?= $e($currency) ?></td>
                            <td>
                                <span class="ap-pill ap-pill-<?= $e(ProcurementRules::statusTone($ps)) ?>"><?= $te('procurement.pay_status_' . $ps) ?></span>
                                <?php if (!empty($po['finance_reference'])): ?>
                                    <div class="ap-item-sub"><code><?= $e($po['finance_reference']) ?></code></div>
                                <?php endif; ?>
                            </td>
                            <td><span class="ap-pill ap-pill-<?= $e(ProcurementRules::statusTone($st)) ?>"><?= $te('procurement.po_status_' . $st) ?></span></td>
                            <td class="ap-num">
                                <a class="ap-btn-sm" href="/asset/procurement/orders/<?= (int) $po['id'] ?>"><?= $te('common.view') ?></a>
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
                        <a class="ap-btn-sm" href="/asset/procurement/orders<?= $e(Ctx::queryString([...$baseQuery, 'page' => $result['page'] - 1])) ?>"><?= $te('common.previous') ?></a>
                    <?php endif; ?>
                    <?php if ($result['page'] < $result['total_pages']): ?>
                        <a class="ap-btn-sm" href="/asset/procurement/orders<?= $e(Ctx::queryString([...$baseQuery, 'page' => $result['page'] + 1])) ?>"><?= $te('common.next') ?></a>
                    <?php endif; ?>
                </div>
            </div>
        <?php endif; ?>
    <?php endif; ?>
</section>
