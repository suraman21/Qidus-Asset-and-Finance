<?php

declare(strict_types=1);

use App\Modules\Procurement\Domain\ProcurementRules;
use App\Platform\Calendar\EthiopianCalendar;
use App\Platform\I18n\Translator;
use App\Platform\Money\EtbMoney;
use App\Platform\Units\UnitCatalog;

/**
 * Purchase Request detail, lines, supplier quotations, approval, and linked POs (PRD §5.4).
 *
 * @var array<string, mixed> $pr
 * @var list<array<string, mixed>> $lines
 * @var list<array<string, mixed>> $quotations
 * @var list<array<string, mixed>> $linkedOrders
 * @var list<array<string, mixed>> $auditEvents
 * @var list<array<string, mixed>> $suppliers
 * @var list<array<string, mixed>> $locations
 * @var list<array<string, mixed>> $assetCategories
 * @var list<array<string, mixed>> $inventoryItems
 * @var string $panel
 * @var array<string, mixed> $formInput
 * @var array<string, string> $errors
 * @var array<string, mixed> $quoteInput
 * @var array<string, string> $quoteErrors
 * @var ?array{tone:string, message:string} $flash
 * @var string $csrfToken
 * @var string $iconSprite
 * @var callable(mixed): string $e
 * @var bool $isSelf
 * @var bool $canEdit
 * @var bool $canManageQuotes
 * @var bool $canSubmit
 * @var bool $canApprove
 * @var bool $canReject
 * @var bool $canReturn
 * @var bool $canCancel
 * @var bool $canCreateOrder
 * @var bool $canViewOrders
 * @var bool $canViewAudit
 */

$t = static fn (string $k, array $p = []): string => Translator::text($k, $p);
$te = static fn (string $k, array $p = []): string => Translator::e($k, $p);
$tm = static fn (string $msg): string => $e(Translator::message($msg));
$currency = $t('common.currency');
$prId = (int) $pr['id'];
$st = (string) $pr['status'];
$prio = (string) $pr['priority'];
$val = static fn (string $k, mixed $fb = ''): string => (string) (array_key_exists($k, $formInput) ? $formInput[$k] : ($fb ?? ''));
$qval = static fn (string $k, mixed $fb = ''): string => (string) (array_key_exists($k, $quoteInput) ? $quoteInput[$k] : ($fb ?? ''));
?>

<section class="ap-head">
    <div class="ap-head-main">
        <a class="ap-back-btn" href="/asset/procurement" aria-label="<?= $te('procurement.back_to_requests') ?>">
            <svg aria-hidden="true"><use href="<?= $iconSprite ?>#arrow-left"></use></svg>
        </a>
        <div>
            <div class="ap-title-row">
                <h1 class="ap-title"><?= $e($pr['request_number']) ?> · <?= $e($pr['title']) ?></h1>
                <span class="ap-pill ap-pill-<?= $e(ProcurementRules::statusTone($st)) ?>"><?= $te('procurement.pr_status_' . $st) ?></span>
                <span class="ap-pill ap-pill-<?= $e(ProcurementRules::statusTone($prio)) ?>"><?= $te('procurement.priority_' . $prio) ?></span>
                <?php if (!empty($pr['self_approved'])): ?>
                    <span class="ap-pill ap-pill-warn"><?= $te('inventory.badge_self_approved') ?></span>
                <?php endif; ?>
            </div>
            <p class="ap-subtitle"><?= $e($pr['requesting_department']) ?> · <?= $te('procurement.requested_by_on', [
                'name' => (string) $pr['requested_by_name'],
                'date' => EthiopianCalendar::formatStoredDate((string) $pr['request_date_ec']),
            ]) ?></p>
        </div>
    </div>
    <div class="ap-actions">
        <?php if ($canEdit): ?>
            <a class="ad-btn ad-btn-secondary" href="/asset/procurement/requests/<?= $prId ?>?panel=edit"><?= $te('common.edit') ?></a>
        <?php endif; ?>
        <?php if ($canManageQuotes): ?>
            <a class="ad-btn ad-btn-secondary" href="/asset/procurement/requests/<?= $prId ?>?panel=quotation"><?= $te('procurement.btn_add_quote') ?></a>
        <?php endif; ?>
        <?php if ($canSubmit && $lines !== []): ?>
            <form method="post" action="/asset/procurement/requests/<?= $prId ?>" class="ap-inline-form">
                <input type="hidden" name="_csrf" value="<?= $e($csrfToken) ?>">
                <input type="hidden" name="action" value="submit_request">
                <button type="submit" class="ad-btn ad-btn-primary"><?= $te('procurement.btn_submit_approval') ?></button>
            </form>
        <?php endif; ?>
        <?php if ($canCreateOrder): ?>
            <a class="ad-btn ad-btn-primary" href="/asset/procurement/orders?panel=new&amp;request_id=<?= $prId ?>"><?= $te('procurement.btn_issue_po') ?></a>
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

<?php if ($errors !== [] || $quoteErrors !== []): ?>
    <div class="ap-flash ap-flash-danger" role="alert">
        <svg aria-hidden="true"><use href="<?= $iconSprite ?>#alert"></use></svg>
        <div>
            <ul class="ap-flash-list">
                <?php foreach ([...$errors, ...$quoteErrors] as $msg): ?><li><?= $tm((string) $msg) ?></li><?php endforeach; ?>
            </ul>
        </div>
    </div>
<?php endif; ?>

<?php if ($panel === 'edit' && $canEdit): ?>
    <section class="ap-card ap-panel-card" aria-label="<?= $te('procurement.panel_edit_pr') ?>">
        <header class="ap-card-head">
            <div><h2><?= $te('procurement.panel_edit_pr') ?></h2></div>
            <a class="ap-btn-sm" href="/asset/procurement/requests/<?= $prId ?>"><?= $te('common.cancel') ?></a>
        </header>
        <form method="post" action="/asset/procurement/requests/<?= $prId ?>" class="ap-card-pad">
            <input type="hidden" name="_csrf" value="<?= $e($csrfToken) ?>">
            <input type="hidden" name="action" value="update_request">
            <div class="ap-form-grid ap-form-grid-3">
                <div class="ap-field ap-form-span-2">
                    <label class="ap-label" for="ep-title"><?= $te('procurement.col_title') ?> <span class="ap-req">*</span></label>
                    <input id="ep-title" type="text" name="title" value="<?= $e($val('title', $pr['title'])) ?>" class="ap-input ap-input-full" maxlength="180" required>
                </div>
                <div class="ap-field">
                    <label class="ap-label" for="ep-dept"><?= $te('procurement.col_department') ?> <span class="ap-req">*</span></label>
                    <input id="ep-dept" type="text" name="requesting_department" value="<?= $e($val('requesting_department', $pr['requesting_department'])) ?>" class="ap-input ap-input-full" maxlength="140" required>
                </div>
                <div class="ap-field">
                    <label class="ap-label" for="ep-prio"><?= $te('procurement.col_priority') ?></label>
                    <select id="ep-prio" name="priority" class="ap-select ap-select-full">
                        <?php $epPrio = $val('priority', $prio); ?>
                        <?php foreach (ProcurementRules::PRIORITIES as $pOpt): ?>
                            <option value="<?= $e($pOpt) ?>"<?= $epPrio === $pOpt ? ' selected' : '' ?>><?= $te('procurement.priority_' . $pOpt) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="ap-field">
                    <label class="ap-label" for="ep-needed"><?= $te('procurement.col_needed_by') ?></label>
                    <?php
                    $dpId = 'ep-needed';
                    $dpName = 'needed_by_date_ec';
                    $dpValue = $val('needed_by_date_ec', $pr['needed_by_date_ec'] ?? '');
                    $dpRequired = false;
                    $dpInputClass = 'ap-input ap-input-full';
                    require dirname(__DIR__) . '/components/ethiopian-datepicker.php';
                    ?>
                </div>
                <div class="ap-field">
                    <label class="ap-label" for="ep-sup"><?= $te('procurement.field_preferred_supplier') ?></label>
                    <select id="ep-sup" name="preferred_supplier_id" class="ap-select ap-select-full">
                        <option value=""><?= $te('procurement.opt_any_supplier') ?></option>
                        <?php $epSup = $val('preferred_supplier_id', $pr['preferred_supplier_id'] ?? ''); ?>
                        <?php foreach ($suppliers as $sup): ?>
                            <option value="<?= (int) $sup['id'] ?>"<?= (string) $epSup === (string) $sup['id'] ? ' selected' : '' ?>><?= $e($sup['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="ap-field">
                    <label class="ap-label" for="ep-loc"><?= $te('procurement.field_delivery_location') ?></label>
                    <select id="ep-loc" name="target_location_id" class="ap-select ap-select-full">
                        <option value=""><?= $te('procurement.opt_select_location') ?></option>
                        <?php $epLoc = $val('target_location_id', $pr['target_location_id'] ?? ''); ?>
                        <?php foreach ($locations as $loc): ?>
                            <option value="<?= (int) $loc['id'] ?>"<?= (string) $epLoc === (string) $loc['id'] ? ' selected' : '' ?>><?= $e($loc['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="ap-field">
                    <label class="ap-label" for="ep-budget"><?= $te('procurement.field_budget_ref') ?></label>
                    <input id="ep-budget" type="text" name="budget_reference" value="<?= $e($val('budget_reference', $pr['budget_reference'] ?? '')) ?>" class="ap-input ap-input-full" maxlength="60">
                </div>
                <div class="ap-field">
                    <label class="ap-label" for="ep-fin"><?= $te('procurement.field_finance_ref') ?></label>
                    <input id="ep-fin" type="text" name="finance_reference" value="<?= $e($val('finance_reference', $pr['finance_reference'] ?? '')) ?>" class="ap-input ap-input-full" maxlength="60">
                </div>
                <div class="ap-field ap-form-span-3">
                    <label class="ap-label" for="ep-reason"><?= $te('procurement.field_reason') ?> <span class="ap-req">*</span></label>
                    <textarea id="ep-reason" name="reason" rows="2" class="ap-textarea ap-textarea-full" maxlength="2000" required><?= $e($val('reason', $pr['reason'])) ?></textarea>
                </div>
                <div class="ap-field ap-form-span-3">
                    <label class="ap-label" for="ep-notes"><?= $te('common.notes') ?></label>
                    <textarea id="ep-notes" name="notes" rows="2" class="ap-textarea ap-textarea-full" maxlength="2000"><?= $e($val('notes', $pr['notes'] ?? '')) ?></textarea>
                </div>
            </div>
            <div class="ap-form-footer">
                <a class="ap-btn-sm" href="/asset/procurement/requests/<?= $prId ?>"><?= $te('common.cancel') ?></a>
                <button type="submit" class="ad-btn ad-btn-primary"><?= $te('common.save_changes') ?></button>
            </div>
        </form>
    </section>
<?php endif; ?>

<?php if ($panel === 'quotation' && $canManageQuotes): ?>
    <section class="ap-card ap-panel-card" aria-label="<?= $te('procurement.panel_add_quote') ?>">
        <header class="ap-card-head">
            <div>
                <h2><?= $te('procurement.panel_add_quote') ?></h2>
                <p><?= $te('procurement.panel_add_quote_sub') ?></p>
            </div>
            <a class="ap-btn-sm" href="/asset/procurement/requests/<?= $prId ?>"><?= $te('common.cancel') ?></a>
        </header>
        <form method="post" action="/asset/procurement/requests/<?= $prId ?>" class="ap-card-pad">
            <input type="hidden" name="_csrf" value="<?= $e($csrfToken) ?>">
            <input type="hidden" name="action" value="add_quotation">
            <div class="ap-form-grid ap-form-grid-3">
                <div class="ap-field">
                    <label class="ap-label" for="qt-sup"><?= $te('procurement.col_supplier') ?></label>
                    <select id="qt-sup" name="supplier_id" class="ap-select ap-select-full">
                        <option value=""><?= $te('procurement.opt_other_supplier') ?></option>
                        <?php $qSup = $qval('supplier_id'); ?>
                        <?php foreach ($suppliers as $sup): ?>
                            <option value="<?= (int) $sup['id'] ?>"<?= $qSup === (string) $sup['id'] ? ' selected' : '' ?>><?= $e($sup['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="ap-field">
                    <label class="ap-label" for="qt-sup-name"><?= $te('procurement.field_supplier_other') ?></label>
                    <input id="qt-sup-name" type="text" name="supplier_name" value="<?= $e($qval('supplier_name')) ?>" class="ap-input ap-input-full" maxlength="180">
                </div>
                <div class="ap-field">
                    <label class="ap-label" for="qt-ref"><?= $te('procurement.field_quote_ref') ?> <span class="ap-req">*</span></label>
                    <input id="qt-ref" type="text" name="quotation_ref" value="<?= $e($qval('quotation_ref')) ?>" class="ap-input ap-input-full" maxlength="80" required placeholder="e.g. QT-2019-042">
                </div>
                <div class="ap-field">
                    <label class="ap-label" for="qt-date"><?= $te('procurement.field_quote_date') ?> <span class="ap-req">*</span></label>
                    <?php
                    $dpId = 'qt-date';
                    $dpName = 'quote_date_ec';
                    $dpValue = $qval('quote_date_ec');
                    $dpRequired = true;
                    $dpInputClass = 'ap-input ap-input-full';
                    require dirname(__DIR__) . '/components/ethiopian-datepicker.php';
                    ?>
                </div>
                <div class="ap-field">
                    <label class="ap-label" for="qt-valid"><?= $te('procurement.field_valid_until') ?></label>
                    <?php
                    $dpId = 'qt-valid';
                    $dpName = 'valid_until_ec';
                    $dpValue = $qval('valid_until_ec');
                    $dpRequired = false;
                    $dpInputClass = 'ap-input ap-input-full';
                    require dirname(__DIR__) . '/components/ethiopian-datepicker.php';
                    ?>
                </div>
                <div class="ap-field">
                    <label class="ap-label" for="qt-total"><?= $te('procurement.field_quote_total') ?> (<?= $e($currency) ?>) <span class="ap-req">*</span></label>
                    <input id="qt-total" type="text" inputmode="decimal" name="total_amount" value="<?= $e($qval('total_amount')) ?>" class="ap-input ap-input-full" required placeholder="0.00">
                </div>
                <div class="ap-field ap-form-span-3">
                    <label class="ap-label" for="qt-notes"><?= $te('common.notes') ?></label>
                    <input id="qt-notes" type="text" name="notes" value="<?= $e($qval('notes')) ?>" class="ap-input ap-input-full" maxlength="500">
                </div>
            </div>
            <div class="ap-form-footer">
                <a class="ap-btn-sm" href="/asset/procurement/requests/<?= $prId ?>"><?= $te('common.cancel') ?></a>
                <button type="submit" class="ad-btn ad-btn-primary"><?= $te('procurement.btn_save_quote') ?></button>
            </div>
        </form>
    </section>
<?php endif; ?>

<?php if ($canApprove || $canReject || $canReturn || $canCancel): ?>
    <section class="ap-card ap-panel-card" aria-label="<?= $te('procurement.panel_decision') ?>">
        <header class="ap-card-head">
            <div>
                <h2><?= $te($st === 'submitted' ? 'procurement.panel_decision' : 'procurement.panel_cancel_pr') ?></h2>
                <p><?= $te($st === 'submitted' ? 'procurement.panel_decision_sub' : 'procurement.panel_cancel_pr_sub') ?></p>
            </div>
        </header>
        <form method="post" action="/asset/procurement/requests/<?= $prId ?>" class="ap-card-pad">
            <input type="hidden" name="_csrf" value="<?= $e($csrfToken) ?>">
            <input type="hidden" name="action" value="decide_request">
            <?php if ($canApprove && $isSelf): ?>
                <div class="ap-flash ap-flash-warn ap-mb-12" role="note">
                    <svg aria-hidden="true"><use href="<?= $iconSprite ?>#alert"></use></svg>
                    <div><?= $te('procurement.warn_self_approval') ?></div>
                </div>
            <?php endif; ?>
            <div class="ap-field">
                <label class="ap-label" for="dec-note"><?= $te('procurement.field_decision_note') ?></label>
                <textarea id="dec-note" name="decision_note" rows="2" class="ap-textarea ap-textarea-full" maxlength="2000" placeholder="<?= $te('procurement.ph_decision_note') ?>"></textarea>
            </div>
            <div class="ap-form-footer">
                <?php if ($canCancel): ?>
                    <button type="submit" name="decision" value="cancel" class="ap-btn-sm ap-btn-danger"><?= $te('procurement.btn_cancel_pr') ?></button>
                <?php endif; ?>
                <?php if ($canReturn): ?>
                    <button type="submit" name="decision" value="return" class="ad-btn ad-btn-secondary"><?= $te('procurement.btn_return_revision') ?></button>
                <?php endif; ?>
                <?php if ($canReject): ?>
                    <button type="submit" name="decision" value="reject" class="ad-btn ad-btn-secondary ap-btn-danger"><?= $te('procurement.btn_reject') ?></button>
                <?php endif; ?>
                <?php if ($canApprove): ?>
                    <button type="submit" name="decision" value="approve" class="ad-btn ad-btn-primary"><?= $te('procurement.btn_approve') ?></button>
                <?php endif; ?>
            </div>
        </form>
    </section>
<?php endif; ?>

<section class="ap-inv-grid-2">
    <article class="ap-card">
        <header class="ap-card-head"><h2><?= $te('procurement.sec_summary') ?></h2></header>
        <div class="ap-card-pad">
            <dl class="ap-dl">
                <div><dt><?= $te('procurement.col_estimated_total') ?></dt><dd><strong><?= $e(EtbMoney::ofMinor((int) $pr['estimated_total_cents'])->format()) ?> <?= $e($currency) ?></strong></dd></div>
                <div><dt><?= $te('procurement.col_needed_by') ?></dt><dd><?= !empty($pr['needed_by_date_ec']) ? $e(EthiopianCalendar::formatStoredDate((string) $pr['needed_by_date_ec'])) : '—' ?></dd></div>
                <div><dt><?= $te('procurement.field_preferred_supplier') ?></dt><dd><?= $e($pr['preferred_supplier_name'] ?: '—') ?></dd></div>
                <div><dt><?= $te('procurement.field_delivery_location') ?></dt><dd><?= $e($pr['location_name'] ?: '—') ?></dd></div>
                <div><dt><?= $te('procurement.field_budget_ref') ?></dt><dd><?= $e($pr['budget_reference'] ?: '—') ?></dd></div>
                <div><dt><?= $te('procurement.field_finance_ref') ?></dt><dd><?= $e($pr['finance_reference'] ?: '—') ?></dd></div>
                <div class="ap-dl-span"><dt><?= $te('procurement.field_reason') ?></dt><dd><?= nl2br($e($pr['reason']), false) ?></dd></div>
                <?php if (!empty($pr['notes'])): ?>
                    <div class="ap-dl-span"><dt><?= $te('common.notes') ?></dt><dd><?= nl2br($e($pr['notes']), false) ?></dd></div>
                <?php endif; ?>
            </dl>
        </div>
    </article>

    <article class="ap-card">
        <header class="ap-card-head"><h2><?= $te('procurement.sec_approval_status') ?></h2></header>
        <div class="ap-card-pad">
            <dl class="ap-dl">
                <div><dt><?= $te('common.status') ?></dt><dd><span class="ap-pill ap-pill-<?= $e(ProcurementRules::statusTone($st)) ?>"><?= $te('procurement.pr_status_' . $st) ?></span></dd></div>
                <div><dt><?= $te('procurement.col_requester') ?></dt><dd><?= $e($pr['requested_by_name']) ?></dd></div>
                <div><dt><?= $te('procurement.field_submitted_at') ?></dt><dd><?= !empty($pr['submitted_at']) ? $e(EthiopianCalendar::formatUtcTimestamp((string) $pr['submitted_at'], true)) : '—' ?></dd></div>
                <div><dt><?= $te('procurement.field_decided_by') ?></dt><dd><?= $e($pr['decided_by_name'] ?: '—') ?></dd></div>
                <?php if (!empty($pr['decided_at'])): ?>
                    <div><dt><?= $te('procurement.field_decided_at') ?></dt><dd><?= $e(EthiopianCalendar::formatUtcTimestamp((string) $pr['decided_at'], true)) ?></dd></div>
                <?php endif; ?>
                <?php if (!empty($pr['decision_note'])): ?>
                    <div class="ap-dl-span"><dt><?= $te('procurement.field_decision_note') ?></dt><dd><?= nl2br($e($pr['decision_note']), false) ?></dd></div>
                <?php endif; ?>
            </dl>
        </div>
    </article>
</section>

<section class="ap-card" aria-label="<?= $te('procurement.sec_lines') ?>">
    <header class="ap-card-head">
        <div>
            <h2><?= $te('procurement.sec_lines') ?></h2>
            <p><?= $te('procurement.sec_lines_sub', ['count' => count($lines)]) ?></p>
        </div>
    </header>
    <?php if ($lines === []): ?>
        <div class="ap-empty">
            <h3><?= $te('procurement.empty_lines_title') ?></h3>
            <p><?= $te('procurement.empty_lines_body') ?></p>
        </div>
    <?php else: ?>
        <div class="ap-table-wrap">
            <table class="ap-table">
                <thead>
                    <tr>
                        <th>#</th>
                        <th><?= $te('common.type') ?></th>
                        <th><?= $te('common.description') ?></th>
                        <th><?= $te('procurement.col_link_target') ?></th>
                        <th class="ap-num"><?= $te('procurement.col_qty_requested') ?></th>
                        <th class="ap-num"><?= $te('procurement.col_qty_ordered') ?></th>
                        <th class="ap-num"><?= $te('procurement.col_unit_cost') ?></th>
                        <th class="ap-num"><?= $te('procurement.col_line_total') ?></th>
                        <?php if ($canEdit): ?><th class="ap-num"><?= $te('common.actions') ?></th><?php endif; ?>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($lines as $ln): ?>
                        <tr>
                            <td><?= (int) $ln['line_no'] ?></td>
                            <td><span class="ap-pill ap-pill-info"><?= $te('procurement.kind_' . (string) $ln['item_kind']) ?></span></td>
                            <td>
                                <strong><?= $e($ln['description']) ?></strong>
                                <?php if (!empty($ln['specifications'])): ?>
                                    <div class="ap-item-sub"><?= $e($ln['specifications']) ?></div>
                                <?php endif; ?>
                            </td>
                            <td class="ap-muted">
                                <?php if ($ln['item_kind'] === 'asset'): ?>
                                    <?= $e($ln['asset_category_name'] ?: '—') ?>
                                <?php elseif ($ln['item_kind'] === 'inventory'): ?>
                                    <?= $e(($ln['inventory_item_code'] ?? '') . ' · ' . ($ln['inventory_item_name'] ?? '')) ?>
                                <?php else: ?>
                                    —
                                <?php endif; ?>
                            </td>
                            <td class="ap-num"><?= $e(UnitCatalog::format((string) $ln['requested_qty']) . ' ' . UnitCatalog::symbol((string) $ln['unit'])) ?></td>
                            <td class="ap-num"><?= $e(UnitCatalog::format((string) $ln['ordered_qty']) . ' ' . UnitCatalog::symbol((string) $ln['unit'])) ?></td>
                            <td class="ap-num"><?= $e(EtbMoney::ofMinor((int) $ln['estimated_unit_cost_cents'])->format()) ?></td>
                            <td class="ap-num"><strong><?= $e(EtbMoney::ofMinor((int) $ln['estimated_total_cents'])->format()) ?></strong> <?= $e($currency) ?></td>
                            <?php if ($canEdit): ?>
                                <td class="ap-num">
                                    <form method="post" action="/asset/procurement/requests/<?= $prId ?>" class="ap-inline-form">
                                        <input type="hidden" name="_csrf" value="<?= $e($csrfToken) ?>">
                                        <input type="hidden" name="action" value="remove_line">
                                        <input type="hidden" name="line_id" value="<?= (int) $ln['id'] ?>">
                                        <button type="submit" class="ap-btn-sm ap-btn-danger"><?= $te('common.remove') ?></button>
                                    </form>
                                </td>
                            <?php endif; ?>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>

    <?php if ($canEdit): ?>
        <form method="post" action="/asset/procurement/requests/<?= $prId ?>" class="ap-card-pad ap-border-top">
            <input type="hidden" name="_csrf" value="<?= $e($csrfToken) ?>">
            <input type="hidden" name="action" value="add_line">
            <h3 class="ap-label ap-mb-12"><?= $te('procurement.heading_add_line') ?></h3>
            <div class="ap-form-grid ap-form-grid-3">
                <div class="ap-field">
                    <label class="ap-label" for="ln-kind"><?= $te('common.type') ?> <span class="ap-req">*</span></label>
                    <select id="ln-kind" name="item_kind" class="ap-select ap-select-full" required>
                        <?php $selKind = $panel === '' ? $val('item_kind', 'inventory') : 'inventory'; ?>
                        <?php foreach (ProcurementRules::ITEM_KINDS as $k): ?>
                            <option value="<?= $e($k) ?>"<?= $selKind === $k ? ' selected' : '' ?>><?= $te('procurement.kind_' . $k) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="ap-field">
                    <label class="ap-label" for="ln-inv"><?= $te('procurement.field_inventory_item') ?></label>
                    <select id="ln-inv" name="inventory_item_id" class="ap-select ap-select-full">
                        <option value=""><?= $te('procurement.opt_for_inventory_only') ?></option>
                        <?php $selInv = $panel === '' ? $val('inventory_item_id') : ''; ?>
                        <?php foreach ($inventoryItems as $ii): ?>
                            <option value="<?= (int) $ii['id'] ?>"<?= $selInv === (string) $ii['id'] ? ' selected' : '' ?>><?= $e($ii['item_code'] . ' — ' . $ii['name'] . ' (' . $ii['base_unit'] . ')') ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="ap-field">
                    <label class="ap-label" for="ln-cat"><?= $te('procurement.field_asset_category') ?></label>
                    <select id="ln-cat" name="asset_category_id" class="ap-select ap-select-full">
                        <option value=""><?= $te('procurement.opt_for_asset_only') ?></option>
                        <?php $selCat = $panel === '' ? $val('asset_category_id') : ''; ?>
                        <?php foreach ($assetCategories as $ac): ?>
                            <option value="<?= (int) $ac['id'] ?>"<?= $selCat === (string) $ac['id'] ? ' selected' : '' ?>><?= $e($ac['name'] . ' (' . $ac['code'] . ')') ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="ap-field ap-form-span-2">
                    <label class="ap-label" for="ln-desc"><?= $te('common.description') ?> <span class="ap-muted"><?= $te('procurement.hint_desc_inv_auto') ?></span></label>
                    <input id="ln-desc" type="text" name="description" value="<?= $e($panel === '' ? $val('description') : '') ?>" class="ap-input ap-input-full" maxlength="220" placeholder="<?= $te('procurement.ph_line_desc') ?>">
                </div>
                <div class="ap-field">
                    <label class="ap-label" for="ln-specs"><?= $te('procurement.field_specs') ?></label>
                    <input id="ln-specs" type="text" name="specifications" value="<?= $e($panel === '' ? $val('specifications') : '') ?>" class="ap-input ap-input-full" maxlength="255">
                </div>
                <div class="ap-field">
                    <label class="ap-label" for="ln-qty"><?= $te('procurement.col_qty_requested') ?> <span class="ap-req">*</span></label>
                    <input id="ln-qty" type="text" inputmode="decimal" name="requested_qty" value="<?= $e($panel === '' ? $val('requested_qty', '1') : '1') ?>" class="ap-input ap-input-full" required>
                </div>
                <div class="ap-field">
                    <label class="ap-label" for="ln-unit"><?= $te('procurement.col_unit') ?></label>
                    <select id="ln-unit" name="unit" class="ap-select ap-select-full">
                        <?php $selUnit = $panel === '' ? $val('unit', '') : ''; ?>
                        <option value=""><?= $te('procurement.opt_default_unit') ?></option>
                        <?php foreach (UnitCatalog::UNITS as $uCode => $uMeta): ?>
                            <option value="<?= $e($uCode) ?>"<?= $selUnit === $uCode ? ' selected' : '' ?>><?= $e($t($uMeta['label_key']) . ' (' . $uMeta['symbol'] . ')') ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="ap-field">
                    <label class="ap-label" for="ln-cost"><?= $te('procurement.col_unit_cost') ?> (<?= $e($currency) ?>)</label>
                    <input id="ln-cost" type="text" inputmode="decimal" name="estimated_unit_cost" value="<?= $e($panel === '' ? $val('estimated_unit_cost', '0') : '0') ?>" class="ap-input ap-input-full" placeholder="0.00">
                </div>
            </div>
            <div class="ap-form-footer">
                <button type="submit" class="ad-btn ad-btn-secondary">
                    <svg aria-hidden="true"><use href="<?= $iconSprite ?>#plus"></use></svg>
                    <span><?= $te('procurement.btn_add_line') ?></span>
                </button>
            </div>
        </form>
    <?php endif; ?>
</section>

<section class="ap-card ap-mt-16" aria-label="<?= $te('procurement.sec_quotations') ?>">
    <header class="ap-card-head">
        <div>
            <h2><?= $te('procurement.sec_quotations') ?></h2>
            <p><?= $te('procurement.sec_quotations_sub') ?></p>
        </div>
        <?php if ($canManageQuotes): ?>
            <a class="ap-btn-sm" href="/asset/procurement/requests/<?= $prId ?>?panel=quotation"><?= $te('procurement.btn_add_quote') ?></a>
        <?php endif; ?>
    </header>
    <?php if ($quotations === []): ?>
        <div class="ap-card-pad ap-muted"><?= $te('procurement.empty_quotations') ?></div>
    <?php else: ?>
        <div class="ap-table-wrap">
            <table class="ap-table">
                <thead>
                    <tr>
                        <th><?= $te('procurement.field_quote_ref') ?></th>
                        <th><?= $te('procurement.col_supplier') ?></th>
                        <th><?= $te('procurement.field_quote_date') ?></th>
                        <th><?= $te('procurement.field_valid_until') ?></th>
                        <th class="ap-num"><?= $te('procurement.field_quote_total') ?></th>
                        <th><?= $te('common.status') ?></th>
                        <?php if ($canManageQuotes): ?><th class="ap-num"><?= $te('common.actions') ?></th><?php endif; ?>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($quotations as $qt): ?>
                        <tr>
                            <td><span class="ap-code"><?= $e($qt['quotation_ref']) ?></span></td>
                            <td>
                                <strong><?= $e($qt['supplier_name']) ?></strong>
                                <?php if (!empty($qt['notes'])): ?><div class="ap-item-sub"><?= $e($qt['notes']) ?></div><?php endif; ?>
                            </td>
                            <td><?= $e(EthiopianCalendar::formatStoredDate((string) $qt['quote_date_ec'])) ?></td>
                            <td><?= !empty($qt['valid_until_ec']) ? $e(EthiopianCalendar::formatStoredDate((string) $qt['valid_until_ec'])) : '—' ?></td>
                            <td class="ap-num"><strong><?= $e(EtbMoney::ofMinor((int) $qt['total_amount_cents'])->format()) ?></strong> <?= $e($currency) ?></td>
                            <td>
                                <?php if ($qt['is_selected']): ?>
                                    <span class="ap-pill ap-pill-ok"><?= $te('procurement.badge_selected_quote') ?></span>
                                <?php else: ?>
                                    <span class="ap-pill ap-pill-muted"><?= $te('procurement.badge_candidate') ?></span>
                                <?php endif; ?>
                            </td>
                            <?php if ($canManageQuotes): ?>
                                <td class="ap-num">
                                    <div class="ap-row-actions">
                                        <?php if (!$qt['is_selected']): ?>
                                            <form method="post" action="/asset/procurement/requests/<?= $prId ?>" class="ap-inline-form">
                                                <input type="hidden" name="_csrf" value="<?= $e($csrfToken) ?>">
                                                <input type="hidden" name="action" value="select_quotation">
                                                <input type="hidden" name="quotation_id" value="<?= (int) $qt['id'] ?>">
                                                <button type="submit" class="ap-btn-sm"><?= $te('procurement.btn_select_quote') ?></button>
                                            </form>
                                        <?php endif; ?>
                                        <form method="post" action="/asset/procurement/requests/<?= $prId ?>" class="ap-inline-form">
                                            <input type="hidden" name="_csrf" value="<?= $e($csrfToken) ?>">
                                            <input type="hidden" name="action" value="remove_quotation">
                                            <input type="hidden" name="quotation_id" value="<?= (int) $qt['id'] ?>">
                                            <button type="submit" class="ap-btn-sm ap-btn-danger"><?= $te('common.remove') ?></button>
                                        </form>
                                    </div>
                                </td>
                            <?php endif; ?>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>

<?php if ($linkedOrders !== [] && $canViewOrders): ?>
    <section class="ap-card ap-mt-16" aria-label="<?= $te('procurement.sec_linked_orders') ?>">
        <header class="ap-card-head"><h2><?= $te('procurement.sec_linked_orders') ?></h2></header>
        <div class="ap-table-wrap">
            <table class="ap-table">
                <thead>
                    <tr>
                        <th><?= $te('procurement.col_po_number') ?></th>
                        <th><?= $te('procurement.col_supplier') ?></th>
                        <th><?= $te('procurement.col_order_date') ?></th>
                        <th><?= $te('procurement.field_delivery_location') ?></th>
                        <th class="ap-num"><?= $te('procurement.col_total') ?></th>
                        <th><?= $te('common.status') ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($linkedOrders as $po): ?>
                        <tr>
                            <td><a class="ap-code-link" href="/asset/procurement/orders/<?= (int) $po['id'] ?>"><?= $e($po['po_number']) ?></a></td>
                            <td><?= $e($po['supplier_name']) ?></td>
                            <td><?= $e(EthiopianCalendar::formatStoredDate((string) $po['order_date_ec'])) ?></td>
                            <td><?= $e($po['location_name']) ?></td>
                            <td class="ap-num"><?= $e(EtbMoney::ofMinor((int) $po['total_cents'])->format()) ?> <?= $e($currency) ?></td>
                            <td><span class="ap-pill ap-pill-<?= $e(ProcurementRules::statusTone((string) $po['status'])) ?>"><?= $te('procurement.po_status_' . (string) $po['status']) ?></span></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </section>
<?php endif; ?>

<?php if (!empty($canViewDocuments)): ?>
    <?php
    $docEntityType = 'purchase_request';
    $docEntityId = (int) $pr['id'];
    $docReturnTo = '/asset/procurement/requests/' . (int) $pr['id'];
    $docItems = $prDocuments ?? [];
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
