<?php

declare(strict_types=1);

use App\Modules\Procurement\Domain\ProcurementRules;
use App\Platform\Calendar\EthiopianCalendar;
use App\Platform\I18n\Translator;
use App\Platform\Money\EtbMoney;
use App\Platform\Units\UnitCatalog;

/**
 * Purchase Order detail, receiving progress, Finance reference link, and linked GRNs.
 *
 * @var array<string, mixed> $po
 * @var list<array<string, mixed>> $lines
 * @var list<array<string, mixed>> $receipts
 * @var list<array<string, mixed>> $auditEvents
 * @var array<string, string> $errors
 * @var ?array{tone:string, message:string} $flash
 * @var string $csrfToken
 * @var string $iconSprite
 * @var callable(mixed): string $e
 * @var bool $canEdit
 * @var bool $canClose
 * @var bool $canCancel
 * @var bool $canReceive
 * @var bool $canViewRequests
 * @var bool $canViewReceipts
 * @var bool $canViewAudit
 */

$t = static fn (string $k, array $p = []): string => Translator::text($k, $p);
$te = static fn (string $k, array $p = []): string => Translator::e($k, $p);
$tm = static fn (string $msg): string => $e(Translator::message($msg));
$currency = $t('common.currency');
$poId = (int) $po['id'];
$st = (string) $po['status'];
$ps = (string) $po['payment_status'];
?>

<section class="ap-head">
    <div class="ap-head-main">
        <a class="ap-back-btn" href="/asset/procurement/orders" aria-label="<?= $te('procurement.back_to_orders') ?>">
            <svg aria-hidden="true"><use href="<?= $iconSprite ?>#arrow-left"></use></svg>
        </a>
        <div>
            <div class="ap-title-row">
                <h1 class="ap-title"><?= $e($po['po_number']) ?> · <?= $e($po['supplier_name']) ?></h1>
                <span class="ap-pill ap-pill-<?= $e(ProcurementRules::statusTone($st)) ?>"><?= $te('procurement.po_status_' . $st) ?></span>
                <span class="ap-pill ap-pill-<?= $e(ProcurementRules::statusTone($ps)) ?>"><?= $te('procurement.pay_status_' . $ps) ?></span>
            </div>
            <p class="ap-subtitle">
                <?php if ($canViewRequests): ?>
                    <a href="/asset/procurement/requests/<?= (int) $po['request_id'] ?>"><?= $e($po['request_number'] . ' — ' . $po['request_title']) ?></a>
                <?php else: ?>
                    <?= $e($po['request_number'] . ' — ' . $po['request_title']) ?>
                <?php endif; ?>
                · <?= $e(EthiopianCalendar::formatStoredDate((string) $po['order_date_ec'])) ?>
            </p>
        </div>
    </div>
    <div class="ap-actions">
        <?php if ($canReceive): ?>
            <a class="ad-btn ad-btn-primary" href="/asset/procurement/receipts?panel=new&amp;order_id=<?= $poId ?>">
                <svg aria-hidden="true"><use href="<?= $iconSprite ?>#truck"></use></svg>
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

<section class="ap-inv-grid-2">
    <article class="ap-card">
        <header class="ap-card-head"><h2><?= $te('procurement.sec_po_details') ?></h2></header>
        <div class="ap-card-pad">
            <dl class="ap-dl">
                <div><dt><?= $te('procurement.col_supplier') ?></dt><dd><strong><?= $e($po['supplier_name']) ?></strong><?php if (!empty($po['supplier_code'])): ?> <span class="ap-muted">(<?= $e($po['supplier_code']) ?>)</span><?php endif; ?></dd></div>
                <div><dt><?= $te('procurement.field_delivery_location') ?></dt><dd><?= $e($po['location_name']) ?></dd></div>
                <div><dt><?= $te('procurement.col_order_date') ?></dt><dd><?= $e(EthiopianCalendar::formatStoredDate((string) $po['order_date_ec'])) ?></dd></div>
                <div><dt><?= $te('procurement.field_expected_delivery') ?></dt><dd><?= !empty($po['expected_delivery_ec']) ? $e(EthiopianCalendar::formatStoredDate((string) $po['expected_delivery_ec'])) : '—' ?></dd></div>
                <div><dt><?= $te('procurement.field_linked_quote') ?></dt><dd><?= $e($po['quotation_ref'] ?: '—') ?></dd></div>
                <div><dt><?= $te('procurement.field_payment_terms') ?></dt><dd><?= $e($po['payment_terms'] ?: '—') ?></dd></div>
                <div><dt><?= $te('procurement.field_subtotal') ?></dt><dd><?= $e(EtbMoney::ofMinor((int) $po['subtotal_cents'])->format()) ?> <?= $e($currency) ?></dd></div>
                <div><dt><?= $te('procurement.field_tax_amount') ?></dt><dd><?= $e(EtbMoney::ofMinor((int) $po['tax_cents'])->format()) ?> <?= $e($currency) ?></dd></div>
                <div><dt><?= $te('procurement.col_total') ?></dt><dd><strong><?= $e(EtbMoney::ofMinor((int) $po['total_cents'])->format()) ?> <?= $e($currency) ?></strong></dd></div>
                <div><dt><?= $te('procurement.field_issued_by') ?></dt><dd><?= $e($po['issued_by_name']) ?></dd></div>
                <?php if (!empty($po['notes'])): ?>
                    <div class="ap-dl-span"><dt><?= $te('common.notes') ?></dt><dd><?= nl2br($e($po['notes']), false) ?></dd></div>
                <?php endif; ?>
                <?php if (!empty($po['close_note'])): ?>
                    <div class="ap-dl-span"><dt><?= $te('procurement.field_close_note') ?></dt><dd><?= nl2br($e($po['close_note']), false) ?></dd></div>
                <?php endif; ?>
            </dl>
        </div>
    </article>

    <article class="ap-card">
        <header class="ap-card-head">
            <div>
                <h2><?= $te('procurement.sec_finance_link') ?></h2>
                <p><?= $te('procurement.sec_finance_link_sub') ?></p>
            </div>
        </header>
        <div class="ap-card-pad">
            <?php if ($canEdit): ?>
                <form method="post" action="/asset/procurement/orders/<?= $poId ?>">
                    <input type="hidden" name="_csrf" value="<?= $e($csrfToken) ?>">
                    <input type="hidden" name="action" value="update_finance">
                    <div class="ap-form-grid">
                        <div class="ap-field">
                            <label class="ap-label" for="po-fin-ref"><?= $te('procurement.field_finance_ref') ?></label>
                            <input id="po-fin-ref" type="text" name="finance_reference" value="<?= $e($po['finance_reference'] ?? '') ?>" class="ap-input ap-input-full" maxlength="60" placeholder="e.g. EXP-000012 / PV-000008">
                        </div>
                        <div class="ap-field">
                            <label class="ap-label" for="po-pay-st"><?= $te('procurement.col_payment') ?></label>
                            <select id="po-pay-st" name="payment_status" class="ap-select ap-select-full">
                                <?php foreach (ProcurementRules::PAYMENT_STATUSES as $pOpt): ?>
                                    <option value="<?= $e($pOpt) ?>"<?= $ps === $pOpt ? ' selected' : '' ?>><?= $te('procurement.pay_status_' . $pOpt) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                    <div class="ap-form-footer">
                        <button type="submit" class="ad-btn ad-btn-secondary"><?= $te('procurement.btn_save_finance') ?></button>
                    </div>
                </form>
            <?php else: ?>
                <dl class="ap-dl">
                    <div><dt><?= $te('procurement.field_finance_ref') ?></dt><dd><?= $e($po['finance_reference'] ?: '—') ?></dd></div>
                    <div><dt><?= $te('procurement.col_payment') ?></dt><dd><span class="ap-pill ap-pill-<?= $e(ProcurementRules::statusTone($ps)) ?>"><?= $te('procurement.pay_status_' . $ps) ?></span></dd></div>
                </dl>
            <?php endif; ?>

            <?php if ($canClose || $canCancel): ?>
                <form method="post" action="/asset/procurement/orders/<?= $poId ?>" class="ap-divider-top ap-mt-16">
                    <input type="hidden" name="_csrf" value="<?= $e($csrfToken) ?>">
                    <div class="ap-field ap-mt-12">
                        <label class="ap-label" for="po-close-note"><?= $te('procurement.field_close_note') ?></label>
                        <input id="po-close-note" type="text" name="close_note" class="ap-input ap-input-full" maxlength="500" placeholder="<?= $te('procurement.ph_close_note') ?>">
                    </div>
                    <div class="ap-form-footer">
                        <?php if ($canCancel): ?>
                            <button type="submit" name="action" value="cancel_order" class="ap-btn-sm ap-btn-danger"><?= $te('procurement.btn_cancel_po') ?></button>
                        <?php endif; ?>
                        <?php if ($canClose): ?>
                            <button type="submit" name="action" value="close_order" class="ad-btn ad-btn-secondary"><?= $te('procurement.btn_close_po') ?></button>
                        <?php endif; ?>
                    </div>
                </form>
            <?php endif; ?>
        </div>
    </article>
</section>

<section class="ap-card" aria-label="<?= $te('procurement.sec_po_lines') ?>">
    <header class="ap-card-head"><h2><?= $te('procurement.sec_po_lines') ?></h2></header>
    <div class="ap-table-wrap">
        <table class="ap-table">
            <thead>
                <tr>
                    <th>#</th>
                    <th><?= $te('common.type') ?></th>
                    <th><?= $te('common.description') ?></th>
                    <th class="ap-num"><?= $te('procurement.col_qty_ordered') ?></th>
                    <th class="ap-num"><?= $te('procurement.col_qty_accepted') ?></th>
                    <th class="ap-num"><?= $te('procurement.col_qty_damaged') ?></th>
                    <th class="ap-num"><?= $te('procurement.col_qty_missing') ?></th>
                    <th class="ap-num"><?= $te('procurement.col_remaining') ?></th>
                    <th class="ap-num"><?= $te('procurement.col_unit_cost') ?></th>
                    <th class="ap-num"><?= $te('procurement.col_line_total') ?></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($lines as $ln): ?>
                    <?php $uSym = UnitCatalog::symbol((string) $ln['unit']); ?>
                    <tr>
                        <td><?= (int) $ln['line_no'] ?></td>
                        <td><span class="ap-pill ap-pill-info"><?= $te('procurement.kind_' . (string) $ln['item_kind']) ?></span></td>
                        <td><strong><?= $e($ln['description']) ?></strong></td>
                        <td class="ap-num"><?= $e(UnitCatalog::format((string) $ln['ordered_qty']) . ' ' . $uSym) ?></td>
                        <td class="ap-num"><?= $e(UnitCatalog::format((string) $ln['received_qty'])) ?></td>
                        <td class="ap-num"><?= $e(UnitCatalog::format((string) $ln['damaged_qty'])) ?></td>
                        <td class="ap-num"><?= $e(UnitCatalog::format((string) $ln['missing_qty'])) ?></td>
                        <td class="ap-num"><strong><?= $e(UnitCatalog::format((string) $ln['remaining_qty'])) ?></strong></td>
                        <td class="ap-num"><?= $e(EtbMoney::ofMinor((int) $ln['unit_cost_cents'])->format()) ?></td>
                        <td class="ap-num"><strong><?= $e(EtbMoney::ofMinor((int) $ln['line_total_cents'])->format()) ?></strong> <?= $e($currency) ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>

<?php if ($canViewReceipts): ?>
    <section class="ap-card ap-mt-16" aria-label="<?= $te('procurement.sec_linked_receipts') ?>">
        <header class="ap-card-head">
            <h2><?= $te('procurement.sec_linked_receipts') ?></h2>
            <?php if ($canReceive): ?>
                <a class="ap-btn-sm" href="/asset/procurement/receipts?panel=new&amp;order_id=<?= $poId ?>"><?= $te('procurement.btn_record_grn') ?></a>
            <?php endif; ?>
        </header>
        <?php if ($receipts === []): ?>
            <div class="ap-card-pad ap-muted"><?= $te('procurement.empty_linked_receipts') ?></div>
        <?php else: ?>
            <div class="ap-table-wrap">
                <table class="ap-table">
                    <thead>
                        <tr>
                            <th><?= $te('procurement.col_grn_number') ?></th>
                            <th><?= $te('procurement.col_received_date') ?></th>
                            <th><?= $te('procurement.field_delivery_location') ?></th>
                            <th><?= $te('procurement.field_delivery_note') ?></th>
                            <th><?= $te('procurement.col_posting') ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($receipts as $gr): ?>
                            <tr>
                                <td><a class="ap-code-link" href="/asset/procurement/receipts/<?= (int) $gr['id'] ?>"><?= $e($gr['grn_number']) ?></a></td>
                                <td><?= $e(EthiopianCalendar::formatStoredDate((string) $gr['received_date_ec'])) ?></td>
                                <td><?= $e($gr['location_name']) ?></td>
                                <td><?= $e($gr['delivery_note_ref'] ?: '—') ?></td>
                                <td>
                                    <?php if ((int) $gr['pending_post_count'] > 0): ?>
                                        <span class="ap-pill ap-pill-warn"><?= $te('procurement.badge_pending_post', ['count' => (int) $gr['pending_post_count']]) ?></span>
                                    <?php else: ?>
                                        <span class="ap-pill ap-pill-ok"><?= $te('procurement.badge_all_posted') ?></span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>
<?php endif; ?>

<?php if (!empty($canViewDocuments)): ?>
    <?php
    $docEntityType = 'purchase_order';
    $docEntityId = (int) $po['id'];
    $docReturnTo = '/asset/procurement/orders/' . (int) $po['id'];
    $docItems = $poDocuments ?? [];
    $docCanUpload = !empty($canUploadDocuments);
    $docCanDelete = !empty($canDeleteDocuments);
    require dirname(__DIR__) . '/components/documents-panel.php';
    ?>
<?php endif; ?>

<?php if ($canViewAudit && $auditEvents !== []): ?>
    <section class="ap-card ap-mt-16" aria-label="<?= $te('procurement.sec_audit') ?>">
        <header class="ap-card-head"><h2><?= $te('procurement.sec_audit') ?></h2></header>
        <div class="ap-card-pad">
            <ul class="ap-timeline">
                <?php foreach ($auditEvents as $ev): ?>
                    <li>
                        <span class="ap-tl-dot" aria-hidden="true"></span>
                        <div class="ap-tl-title"><?= $e($ev['summary']) ?></div>
                        <div class="ap-tl-meta"><?= $e($ev['actor_name']) ?> · <?= $e(EthiopianCalendar::formatUtcTimestamp((string) $ev['occurred_at'], true)) ?> · <code><?= $e($ev['operation']) ?></code></div>
                    </li>
                <?php endforeach; ?>
            </ul>
        </div>
    </section>
<?php endif; ?>
