<?php

declare(strict_types=1);

use App\Modules\Assets\Presentation\Web\AssetWorkspaceContext as Ctx;
use App\Platform\I18n\Translator;
use App\Platform\Money\EtbMoney;
use App\Platform\Units\UnitCatalog;

/**
 * Stock movements ledger and receive / issue / return forms (PRD INV-02).
 *
 * @var array<string, mixed> $filters
 * @var array{items:list<array<string,mixed>>, total:int, page:int, per_page:int, total_pages:int} $result
 * @var array{total:int, receipts:int, issues:int, returns:int, unacknowledged:int} $summary
 * @var list<array<string, mixed>> $items
 * @var list<array<string, mixed>> $locations
 * @var list<array<string, mixed>> $openIssues
 * @var string $panel
 * @var array<string, mixed> $formInput
 * @var array<string, string> $errors
 * @var ?array{tone:string, message:string} $flash
 * @var string $csrfToken
 * @var string $iconSprite
 * @var callable(mixed): string $e
 * @var bool $canReceive
 * @var bool $canIssue
 * @var bool $canReturn
 * @var bool $canAcknowledge
 */

$t = static fn (string $k, array $p = []): string => Translator::text($k, $p);
$te = static fn (string $k, array $p = []): string => Translator::e($k, $p);
$tm = static fn (string $msg): string => $e(Translator::message($msg));
$val = static fn (string $k, mixed $fb = ''): string => (string) (array_key_exists($k, $formInput) ? $formInput[$k] : ($fb ?? ''));

$baseQuery = [
    'q' => $filters['q'] !== '' ? $filters['q'] : null,
    'movement_type' => $filters['movement_type'] !== '' ? $filters['movement_type'] : null,
    'item_id' => $filters['item_id'] > 0 ? $filters['item_id'] : null,
    'location_id' => $filters['location_id'] > 0 ? $filters['location_id'] : null,
];
$hasFilters = array_filter($baseQuery, static fn (mixed $v): bool => $v !== null) !== [];
$showForm = in_array($panel, ['receive', 'issue', 'return'], true);
?>

<section class="ap-head">
    <div class="ap-head-main">
        <div>
            <h1 class="ap-title"><?= $te('inventory.page_movements_title') ?></h1>
            <p class="ap-subtitle"><?= $te('inventory.page_movements_desc') ?></p>
        </div>
    </div>
    <div class="ap-actions">
        <?php if ($canReturn): ?>
            <a class="ad-btn ad-btn-secondary" href="/asset/inventory/movements?panel=return"><?= $te('inventory.btn_return_stock') ?></a>
        <?php endif; ?>
        <?php if ($canIssue): ?>
            <a class="ad-btn ad-btn-secondary" href="/asset/inventory/movements?panel=issue"><?= $te('inventory.btn_issue_stock') ?></a>
        <?php endif; ?>
        <?php if ($canReceive): ?>
            <a class="ad-btn ad-btn-primary" href="/asset/inventory/movements?panel=receive">
                <svg aria-hidden="true"><use href="<?= $iconSprite ?>#plus"></use></svg>
                <span><?= $te('inventory.btn_receive_stock') ?></span>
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
    <section class="ap-card ap-panel-card" aria-label="<?= $te('inventory.panel_mov_' . $panel) ?>">
        <header class="ap-card-head">
            <div>
                <h2><?= $te('inventory.panel_mov_' . $panel) ?></h2>
                <p><?= $te('inventory.immutable_ledger_note') ?></p>
            </div>
            <div class="ap-row-actions">
                <?php if ($canReceive): ?>
                    <a class="ap-btn-sm<?= $panel === 'receive' ? ' is-active' : '' ?>" href="/asset/inventory/movements?panel=receive"><?= $te('inventory.mov_receive') ?></a>
                <?php endif; ?>
                <?php if ($canIssue): ?>
                    <a class="ap-btn-sm<?= $panel === 'issue' ? ' is-active' : '' ?>" href="/asset/inventory/movements?panel=issue"><?= $te('inventory.mov_issue') ?></a>
                <?php endif; ?>
                <?php if ($canReturn): ?>
                    <a class="ap-btn-sm<?= $panel === 'return' ? ' is-active' : '' ?>" href="/asset/inventory/movements?panel=return"><?= $te('inventory.mov_return') ?></a>
                <?php endif; ?>
                <a class="ap-btn-sm" href="/asset/inventory/movements"><?= $te('common.cancel') ?></a>
            </div>
        </header>
        <form method="post" action="/asset/inventory/movements" class="ap-card-pad">
            <input type="hidden" name="_csrf" value="<?= $e($csrfToken) ?>">
            <input type="hidden" name="action" value="<?= $e($panel) ?>">
            <div class="ap-form-grid ap-form-grid-3">
                <?php if ($panel === 'return'): ?>
                    <div class="ap-field ap-form-span-2">
                        <label class="ap-label" for="m-issue"><?= $te('inventory.field_orig_issue') ?> <span class="ap-req">*</span></label>
                        <select id="m-issue" name="issue_movement_id" class="ap-select ap-select-full" required>
                            <option value=""><?= $te('inventory.opt_select_issue') ?></option>
                            <?php $selIss = $val('issue_movement_id'); ?>
                            <?php foreach ($openIssues as $oi): ?>
                                <?php $sym = UnitCatalog::symbol((string) $oi['base_unit']); ?>
                                <option value="<?= (int) $oi['id'] ?>"<?= (string) $oi['id'] === $selIss ? ' selected' : '' ?>>
                                    <?= $e($oi['reference_code'] . ' — ' . $oi['item_name'] . ' (' . $oi['recipient_name'] . ', ' . UnitCatalog::format((string) $oi['remaining_qty']) . ' ' . $sym . ' left)') ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="ap-field">
                        <label class="ap-label" for="m-outcome"><?= $te('inventory.field_return_outcome') ?> <span class="ap-req">*</span></label>
                        <select id="m-outcome" name="return_outcome" class="ap-select ap-select-full" required>
                            <?php $selOut = $val('return_outcome', 'returned_ok'); ?>
                            <option value="returned_ok"<?= $selOut === 'returned_ok' ? ' selected' : '' ?>><?= $te('inventory.outcome_returned_ok') ?></option>
                            <option value="returned_damaged"<?= $selOut === 'returned_damaged' ? ' selected' : '' ?>><?= $te('inventory.outcome_returned_damaged') ?></option>
                            <option value="lost"<?= $selOut === 'lost' ? ' selected' : '' ?>><?= $te('inventory.outcome_lost') ?></option>
                        </select>
                    </div>
                <?php else: ?>
                    <div class="ap-field ap-form-span-2">
                        <label class="ap-label" for="m-item"><?= $te('inventory.col_item') ?> <span class="ap-req">*</span></label>
                        <select id="m-item" name="item_id" class="ap-select ap-select-full" required>
                            <option value=""><?= $te('inventory.opt_select_item') ?></option>
                            <?php $selItem = $val('item_id'); ?>
                            <?php foreach ($items as $it): ?>
                                <?php $sym = UnitCatalog::symbol((string) $it['base_unit']); ?>
                                <option value="<?= (int) $it['id'] ?>"<?= (string) $it['id'] === $selItem ? ' selected' : '' ?>>
                                    <?= $e($it['item_code'] . ' — ' . $it['name'] . ' (' . UnitCatalog::format((string) $it['total_on_hand']) . ' ' . $sym . ')') ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="ap-field">
                        <label class="ap-label" for="m-loc"><?= $te('inventory.col_location') ?> <span class="ap-req">*</span></label>
                        <select id="m-loc" name="location_id" class="ap-select ap-select-full" required>
                            <option value=""><?= $te('inventory.opt_select_location') ?></option>
                            <?php $selLoc = $val('location_id'); ?>
                            <?php foreach ($locations as $loc): ?>
                                <option value="<?= (int) $loc['id'] ?>"<?= (string) $loc['id'] === $selLoc ? ' selected' : '' ?>>
                                    <?= $e($loc['name'] . ' (' . $loc['code'] . ')') ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                <?php endif; ?>

                <div class="ap-field">
                    <label class="ap-label" for="m-qty"><?= $te('inventory.field_quantity') ?> <span class="ap-req">*</span></label>
                    <input id="m-qty" type="text" inputmode="decimal" name="quantity" value="<?= $e($val('quantity')) ?>" class="ap-input ap-input-full" placeholder="1" required>
                </div>
                <div class="ap-field">
                    <label class="ap-label" for="m-unit"><?= $te('inventory.col_unit') ?></label>
                    <select id="m-unit" name="unit" class="ap-select ap-select-full">
                        <option value=""><?= $te('inventory.opt_base_unit_default') ?></option>
                        <?php $selU = $val('unit'); ?>
                        <?php foreach (UnitCatalog::UNITS as $uCode => $uMeta): ?>
                            <option value="<?= $e($uCode) ?>"<?= $selU === $uCode ? ' selected' : '' ?>>
                                <?= $e($t($uMeta['label_key']) . ' (' . $uMeta['symbol'] . ')') ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="ap-field">
                    <label class="ap-label" for="m-date"><?= $te('inventory.col_date') ?> <span class="ap-req">*</span></label>
                    <?php
                    $dpId = 'm-date';
                    $dpName = 'date_ec';
                    $dpValue = $val('date_ec');
                    $dpRequired = true;
                    $dpPlaceholder = $t('calendar.placeholder');
                    $dpDescribedBy = null;
                    $dpInputClass = 'ap-input ap-input-full';
                    require dirname(__DIR__) . '/components/ethiopian-datepicker.php';
                    ?>
                </div>

                <?php if ($panel === 'receive'): ?>
                    <div class="ap-field">
                        <label class="ap-label" for="m-supplier"><?= $te('inventory.field_supplier') ?></label>
                        <input id="m-supplier" type="text" name="supplier_name" value="<?= $e($val('supplier_name')) ?>" class="ap-input ap-input-full" maxlength="160">
                    </div>
                    <div class="ap-field">
                        <label class="ap-label" for="m-poref"><?= $te('inventory.field_po_ref') ?></label>
                        <input id="m-poref" type="text" name="purchase_reference" value="<?= $e($val('purchase_reference')) ?>" class="ap-input ap-input-full" maxlength="40" placeholder="PO-2019-001">
                    </div>
                    <div class="ap-field">
                        <label class="ap-label" for="m-cost"><?= $te('inventory.field_unit_cost') ?> <span class="ap-muted"><?= $te('common.optional_paren') ?></span></label>
                        <input id="m-cost" type="text" inputmode="decimal" name="unit_cost" value="<?= $e($val('unit_cost')) ?>" class="ap-input ap-input-full" placeholder="0.00">
                    </div>
                    <div class="ap-field">
                        <label class="ap-label" for="m-cond"><?= $te('inventory.field_condition') ?></label>
                        <select id="m-cond" name="condition_label" class="ap-select ap-select-full">
                            <?php $selC = $val('condition_label', 'New'); ?>
                            <?php foreach (['New', 'Good', 'Fair', 'Damaged'] as $c): ?>
                                <option value="<?= $e($c) ?>"<?= $selC === $c ? ' selected' : '' ?>><?= $e($c) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                <?php elseif ($panel === 'issue'): ?>
                    <div class="ap-field">
                        <label class="ap-label" for="m-recip"><?= $te('inventory.col_recipient') ?> <span class="ap-req">*</span></label>
                        <input id="m-recip" type="text" name="recipient_name" value="<?= $e($val('recipient_name')) ?>" class="ap-input ap-input-full" maxlength="160" required>
                    </div>
                    <div class="ap-field">
                        <label class="ap-label" for="m-dept"><?= $te('inventory.field_department') ?></label>
                        <input id="m-dept" type="text" name="recipient_department" value="<?= $e($val('recipient_department')) ?>" class="ap-input ap-input-full" maxlength="140">
                    </div>
                    <div class="ap-field">
                        <label class="ap-label" for="m-purpose"><?= $te('inventory.field_purpose') ?> <span class="ap-req">*</span></label>
                        <input id="m-purpose" type="text" name="purpose" value="<?= $e($val('purpose')) ?>" class="ap-input ap-input-full" maxlength="255" required>
                    </div>
                <?php endif; ?>

                <div class="ap-field ap-form-span-2">
                    <label class="ap-label" for="m-notes"><?= $te('common.notes') ?></label>
                    <input id="m-notes" type="text" name="notes" value="<?= $e($val('notes')) ?>" class="ap-input ap-input-full" maxlength="500">
                </div>
            </div>
            <div class="ap-form-footer">
                <span class="ap-muted"><?= $te('inventory.unit_conversion_hint') ?></span>
                <div class="ap-row-actions">
                    <a class="ad-btn ad-btn-secondary" href="/asset/inventory/movements"><?= $te('common.cancel') ?></a>
                    <button type="submit" class="ad-btn ad-btn-primary"><?= $te('inventory.btn_submit_' . $panel) ?></button>
                </div>
            </div>
        </form>
    </section>
<?php endif; ?>

<section class="ap-kpi-band" aria-label="<?= $te('inventory.kpi_mov_aria') ?>">
    <div class="ap-kpi-cell">
        <span class="ap-kpi-label"><?= $te('inventory.kpi_mov_total') ?></span>
        <div class="ap-kpi-value"><?= number_format($summary['total']) ?></div>
    </div>
    <div class="ap-kpi-cell">
        <span class="ap-kpi-label"><?= $te('inventory.kpi_mov_receipts') ?></span>
        <div class="ap-kpi-value"><?= number_format($summary['receipts']) ?></div>
    </div>
    <div class="ap-kpi-cell">
        <span class="ap-kpi-label"><?= $te('inventory.kpi_mov_issues') ?></span>
        <div class="ap-kpi-value"><?= number_format($summary['issues']) ?></div>
    </div>
    <div class="ap-kpi-cell">
        <span class="ap-kpi-label"><?= $te('inventory.kpi_mov_unack') ?></span>
        <div class="ap-kpi-value"><?= number_format($summary['unacknowledged']) ?></div>
    </div>
</section>

<section class="ap-card" aria-label="<?= $te('inventory.mov_list_aria') ?>">
    <div class="ap-toolbar">
        <form method="get" action="/asset/inventory/movements" class="ap-filters">
            <input type="search" name="q" value="<?= $e($filters['q']) ?>" placeholder="<?= $te('inventory.mov_search_ph') ?>" class="ap-input ap-search-input">
            <select name="movement_type" class="ap-select" aria-label="<?= $te('common.type') ?>">
                <option value=""><?= $te('inventory.filter_all_types') ?></option>
                <?php foreach (['receive', 'issue', 'return', 'adjustment_in', 'adjustment_out'] as $mt): ?>
                    <option value="<?= $mt ?>"<?= $filters['movement_type'] === $mt ? ' selected' : '' ?>><?= $te('inventory.mov_' . $mt) ?></option>
                <?php endforeach; ?>
            </select>
            <select name="location_id" class="ap-select" aria-label="<?= $te('inventory.col_location') ?>">
                <option value=""><?= $te('inventory.filter_all_locations') ?></option>
                <?php foreach ($locations as $loc): ?>
                    <option value="<?= (int) $loc['id'] ?>"<?= (int) $filters['location_id'] === (int) $loc['id'] ? ' selected' : '' ?>><?= $e($loc['name']) ?></option>
                <?php endforeach; ?>
            </select>
            <button type="submit" class="ad-btn ad-btn-secondary"><?= $te('common.apply') ?></button>
            <?php if ($hasFilters): ?>
                <a class="ap-btn-sm" href="/asset/inventory/movements"><?= $te('common.clear') ?></a>
            <?php endif; ?>
        </form>
    </div>

    <?php if ($result['items'] === []): ?>
        <div class="ap-empty">
            <span class="ap-empty-icon" aria-hidden="true"><svg aria-hidden="true"><use href="<?= $iconSprite ?>#truck"></use></svg></span>
            <h3><?= $te('inventory.empty_movements') ?></h3>
        </div>
    <?php else: ?>
        <div class="ap-table-wrap">
            <table class="ap-table">
                <thead>
                    <tr>
                        <th><?= $te('inventory.col_ref') ?></th>
                        <th><?= $te('inventory.col_item') ?></th>
                        <th><?= $te('common.type') ?></th>
                        <th><?= $te('inventory.col_location') ?></th>
                        <th><?= $te('inventory.col_date') ?></th>
                        <th class="ap-num"><?= $te('inventory.col_delta') ?></th>
                        <th class="ap-num"><?= $te('inventory.col_balance_after') ?></th>
                        <th><?= $te('inventory.col_party') ?></th>
                        <th><?= $te('inventory.col_ack') ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($result['items'] as $m): ?>
                        <?php
                        $mType = (string) $m['movement_type'];
                        $sym = UnitCatalog::symbol((string) $m['base_unit']);
                        $entSym = UnitCatalog::symbol((string) $m['entered_unit']);
                        $tone = match ($mType) {
                            'receive', 'adjustment_in' => 'ok',
                            'issue', 'adjustment_out' => 'warn',
                            'return' => 'info',
                            default => 'muted',
                        };
                        $delta = (string) $m['base_qty_delta'];
                        $sign = UnitCatalog::compare($delta, '0.000') > 0 ? '+' : '';
                        ?>
                        <tr>
                            <td>
                                <code><?= $e($m['reference_code']) ?></code>
                                <?php if (!empty($m['related_reference_code'])): ?>
                                    <div class="ap-item-sub">↳ <?= $e($m['related_reference_code']) ?></div>
                                <?php endif; ?>
                            </td>
                            <td>
                                <a href="/asset/inventory/items/<?= (int) $m['item_id'] ?>"><?= $e($m['item_name']) ?></a>
                                <div class="ap-item-sub"><?= $e($m['item_code']) ?></div>
                            </td>
                            <td>
                                <span class="ap-pill ap-pill-<?= $tone ?>"><?= $te('inventory.mov_' . $mType) ?></span>
                                <?php if (!empty($m['return_outcome'])): ?>
                                    <div class="ap-item-sub"><?= $te('inventory.outcome_' . (string) $m['return_outcome']) ?></div>
                                <?php endif; ?>
                            </td>
                            <td><?= $e($m['location_name']) ?></td>
                            <td><?= $e($m['movement_date_ec']) ?></td>
                            <td class="ap-num">
                                <strong><?= $e($sign . UnitCatalog::format($delta) . ' ' . $sym) ?></strong>
                                <?php if ($m['entered_unit'] !== $m['base_unit']): ?>
                                    <div class="ap-item-sub"><?= $e(UnitCatalog::format((string) $m['entered_qty']) . ' ' . $entSym) ?></div>
                                <?php endif; ?>
                            </td>
                            <td class="ap-num">
                                <?= $e(UnitCatalog::format((string) $m['balance_after']) . ' ' . $sym) ?>
                                <?php if ($m['total_cost_cents'] !== null): ?>
                                    <div class="ap-item-sub"><?= $e(EtbMoney::ofMinor((int) $m['total_cost_cents'])->format(true, true)) ?></div>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if ($mType === 'receive'): ?>
                                    <?= $e($m['supplier_name'] ?: '—') ?>
                                    <?php if (!empty($m['purchase_reference'])): ?><div class="ap-item-sub"><?= $e($m['purchase_reference']) ?></div><?php endif; ?>
                                <?php elseif ($mType === 'issue' || $mType === 'return'): ?>
                                    <?= $e($m['recipient_name'] ?: '—') ?>
                                    <?php if (!empty($m['purpose'])): ?><div class="ap-item-sub"><?= $e($m['purpose']) ?></div><?php endif; ?>
                                <?php else: ?>
                                    <?= $e($m['actor_name'] ?: '—') ?>
                                    <?php if (!empty($m['notes'])): ?><div class="ap-item-sub"><?= $e(mb_substr((string) $m['notes'], 0, 60, 'UTF-8')) ?></div><?php endif; ?>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if ($mType === 'issue'): ?>
                                    <?php if ($m['acknowledged_at'] !== null): ?>
                                        <span class="ap-pill ap-pill-ok"><?= $te('inventory.ack_done') ?></span>
                                        <div class="ap-item-sub"><?= $e($m['acknowledged_by']) ?></div>
                                    <?php elseif ($canAcknowledge): ?>
                                        <form method="post" action="/asset/inventory/movements" class="ap-inline-form">
                                            <input type="hidden" name="_csrf" value="<?= $e($csrfToken) ?>">
                                            <input type="hidden" name="action" value="acknowledge">
                                            <input type="hidden" name="movement_id" value="<?= (int) $m['id'] ?>">
                                            <input type="hidden" name="acknowledged_by" value="<?= $e($m['recipient_name'] ?? '') ?>">
                                            <button type="submit" class="ap-btn-sm"><?= $te('inventory.btn_acknowledge') ?></button>
                                        </form>
                                    <?php else: ?>
                                        <span class="ap-pill ap-pill-muted"><?= $te('inventory.ack_pending') ?></span>
                                    <?php endif; ?>
                                <?php else: ?>
                                    —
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
                        <a class="ap-btn-sm" href="/asset/inventory/movements<?= $e(Ctx::queryString(array_merge($baseQuery, ['page' => $result['page'] - 1]))) ?>"><?= $te('common.previous') ?></a>
                    <?php endif; ?>
                    <?php if ($result['page'] < $result['total_pages']): ?>
                        <a class="ap-btn-sm" href="/asset/inventory/movements<?= $e(Ctx::queryString(array_merge($baseQuery, ['page' => $result['page'] + 1]))) ?>"><?= $te('common.next') ?></a>
                    <?php endif; ?>
                </div>
            </div>
        <?php endif; ?>
    <?php endif; ?>
</section>
