<?php

declare(strict_types=1);

use App\Modules\Assets\Presentation\Web\AssetWorkspaceContext as Ctx;
use App\Platform\I18n\Translator;
use App\Platform\Units\UnitCatalog;

/**
 * Controlled stock adjustments & approval queue (PRD INV-03).
 *
 * @var array<string, mixed> $filters
 * @var array{items:list<array<string,mixed>>, total:int, page:int, per_page:int, total_pages:int} $result
 * @var array{pending:int, approved:int, rejected:int, cancelled:int} $summary
 * @var list<array<string, mixed>> $items
 * @var list<array<string, mixed>> $locations
 * @var string $panel
 * @var ?array<string, mixed> $decideRecord
 * @var array<string, mixed> $formInput
 * @var array<string, string> $errors
 * @var ?array{tone:string, message:string} $flash
 * @var string $csrfToken
 * @var string $iconSprite
 * @var callable(mixed): string $e
 * @var int $actorId
 * @var bool $canCreate
 * @var bool $canApprove
 * @var bool $canReject
 * @var bool $canCancel
 */

$t = static fn (string $k, array $p = []): string => Translator::text($k, $p);
$te = static fn (string $k, array $p = []): string => Translator::e($k, $p);
$tm = static fn (string $msg): string => $e(Translator::message($msg));
$val = static fn (string $k, mixed $fb = ''): string => (string) (array_key_exists($k, $formInput) ? $formInput[$k] : ($fb ?? ''));

$baseQuery = [
    'q' => $filters['q'] !== '' ? $filters['q'] : null,
    'status' => $filters['status'] !== '' ? $filters['status'] : null,
    'reason' => $filters['reason'] !== '' ? $filters['reason'] : null,
];
$hasFilters = array_filter($baseQuery, static fn (mixed $v): bool => $v !== null) !== [];
?>

<section class="ap-head">
    <div class="ap-head-main">
        <div>
            <h1 class="ap-title"><?= $te('inventory.page_adjustments_title') ?></h1>
            <p class="ap-subtitle"><?= $te('inventory.page_adjustments_desc') ?></p>
        </div>
    </div>
    <?php if ($canCreate): ?>
        <div class="ap-actions">
            <a class="ad-btn ad-btn-primary" href="/asset/inventory/adjustments?panel=create">
                <svg aria-hidden="true"><use href="<?= $iconSprite ?>#plus"></use></svg>
                <span><?= $te('inventory.btn_request_adjustment') ?></span>
            </a>
        </div>
    <?php endif; ?>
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

<?php if ($panel === 'create' && $canCreate): ?>
    <section class="ap-card ap-panel-card" aria-label="<?= $te('inventory.panel_new_adjustment') ?>">
        <header class="ap-card-head">
            <div>
                <h2><?= $te('inventory.panel_new_adjustment') ?></h2>
                <p><?= $te('inventory.panel_new_adjustment_sub') ?></p>
            </div>
            <a class="ap-btn-sm" href="/asset/inventory/adjustments"><?= $te('common.cancel') ?></a>
        </header>
        <form method="post" action="/asset/inventory/adjustments" class="ap-card-pad">
            <input type="hidden" name="_csrf" value="<?= $e($csrfToken) ?>">
            <input type="hidden" name="action" value="create">
            <div class="ap-form-grid ap-form-grid-3">
                <div class="ap-field ap-form-span-2">
                    <label class="ap-label" for="a-item"><?= $te('inventory.col_item') ?> <span class="ap-req">*</span></label>
                    <select id="a-item" name="item_id" class="ap-select ap-select-full" required>
                        <option value=""><?= $te('inventory.opt_select_item') ?></option>
                        <?php foreach ($items as $it): ?>
                            <option value="<?= (int) $it['id'] ?>"<?= (string) $it['id'] === $val('item_id') ? ' selected' : '' ?>>
                                <?= $e($it['item_code'] . ' — ' . $it['name'] . ' (' . UnitCatalog::format((string) $it['total_on_hand']) . ' ' . UnitCatalog::symbol((string) $it['base_unit']) . ')') ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="ap-field">
                    <label class="ap-label" for="a-loc"><?= $te('inventory.col_location') ?> <span class="ap-req">*</span></label>
                    <select id="a-loc" name="location_id" class="ap-select ap-select-full" required>
                        <option value=""><?= $te('inventory.opt_select_location') ?></option>
                        <?php foreach ($locations as $loc): ?>
                            <option value="<?= (int) $loc['id'] ?>"<?= (string) $loc['id'] === $val('location_id') ? ' selected' : '' ?>><?= $e($loc['name'] . ' (' . $loc['code'] . ')') ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="ap-field">
                    <label class="ap-label" for="a-dir"><?= $te('inventory.field_direction') ?> <span class="ap-req">*</span></label>
                    <select id="a-dir" name="direction" class="ap-select ap-select-full" required>
                        <option value="decrease"<?= $val('direction', 'decrease') === 'decrease' ? ' selected' : '' ?>><?= $te('inventory.dir_decrease') ?></option>
                        <option value="increase"<?= $val('direction') === 'increase' ? ' selected' : '' ?>><?= $te('inventory.dir_increase') ?></option>
                    </select>
                </div>
                <div class="ap-field">
                    <label class="ap-label" for="a-qty"><?= $te('inventory.field_quantity') ?> <span class="ap-req">*</span></label>
                    <input id="a-qty" type="text" inputmode="decimal" name="quantity" value="<?= $e($val('quantity')) ?>" class="ap-input ap-input-full" required>
                </div>
                <div class="ap-field">
                    <label class="ap-label" for="a-unit"><?= $te('inventory.col_unit') ?></label>
                    <select id="a-unit" name="unit" class="ap-select ap-select-full">
                        <option value=""><?= $te('inventory.opt_base_unit_default') ?></option>
                        <?php foreach (UnitCatalog::UNITS as $uCode => $uMeta): ?>
                            <option value="<?= $e($uCode) ?>"<?= $val('unit') === $uCode ? ' selected' : '' ?>><?= $e($t($uMeta['label_key']) . ' (' . $uMeta['symbol'] . ')') ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="ap-field">
                    <label class="ap-label" for="a-reason"><?= $te('inventory.field_reason') ?> <span class="ap-req">*</span></label>
                    <select id="a-reason" name="reason_code" class="ap-select ap-select-full" required>
                        <?php foreach (['loss', 'damage', 'expiry', 'count_correction', 'other'] as $rc): ?>
                            <option value="<?= $rc ?>"<?= $val('reason_code', 'count_correction') === $rc ? ' selected' : '' ?>><?= $te('inventory.reason_' . $rc) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="ap-field">
                    <label class="ap-label" for="a-date"><?= $te('inventory.col_date') ?> <span class="ap-req">*</span></label>
                    <?php
                    $dpId = 'a-date';
                    $dpName = 'date_ec';
                    $dpValue = $val('date_ec');
                    $dpRequired = true;
                    $dpPlaceholder = $t('calendar.placeholder');
                    $dpDescribedBy = null;
                    $dpInputClass = 'ap-input ap-input-full';
                    require dirname(__DIR__) . '/components/ethiopian-datepicker.php';
                    ?>
                </div>
                <div class="ap-field ap-form-span-3">
                    <label class="ap-label" for="a-expl"><?= $te('inventory.field_explanation') ?> <span class="ap-req">*</span></label>
                    <textarea id="a-expl" name="explanation" rows="2" class="ap-input ap-input-full" maxlength="1000" required placeholder="<?= $te('inventory.ph_explanation') ?>"><?= $e($val('explanation')) ?></textarea>
                </div>
            </div>
            <div class="ap-form-footer">
                <span class="ap-muted"><?= $te('inventory.adj_approval_required_note') ?></span>
                <div class="ap-row-actions">
                    <a class="ad-btn ad-btn-secondary" href="/asset/inventory/adjustments"><?= $te('common.cancel') ?></a>
                    <button type="submit" class="ad-btn ad-btn-primary"><?= $te('inventory.btn_submit_adjustment') ?></button>
                </div>
            </div>
        </form>
    </section>
<?php endif; ?>

<?php if ($decideRecord !== null && (string) $decideRecord['status'] === 'pending'): ?>
    <?php
    $dSym = UnitCatalog::symbol((string) $decideRecord['base_unit']);
    $isOwner = (int) ($decideRecord['requested_by_user_id'] ?? 0) === $actorId;
    $showSelfWarn = $isOwner && $canApprove;
    $dSign = (string) $decideRecord['direction'] === 'increase' ? '+' : '-';
    ?>
    <section class="ap-card ap-panel-card" aria-label="<?= $te('inventory.panel_decide_adjustment') ?>">
        <header class="ap-card-head">
            <div>
                <h2><?= $te('inventory.panel_decide_adjustment') ?>: <code><?= $e($decideRecord['reference_code']) ?></code></h2>
                <p>
                    <?= $e($decideRecord['item_code'] . ' — ' . $decideRecord['item_name'] . ' · ' . $decideRecord['location_name']) ?>
                    · <strong><?= $e($dSign . UnitCatalog::format((string) $decideRecord['base_qty']) . ' ' . $dSym) ?></strong>
                    (<?= $te('inventory.current_on_hand_lbl') ?>: <?= $e(UnitCatalog::format((string) $decideRecord['current_on_hand']) . ' ' . $dSym) ?>)
                </p>
            </div>
            <a class="ap-btn-sm" href="/asset/inventory/adjustments"><?= $te('common.close') ?></a>
        </header>
        <div class="ap-card-pad">
            <p><strong><?= $te('inventory.field_reason') ?>:</strong> <?= $te('inventory.reason_' . (string) $decideRecord['reason_code']) ?> — <?= $e($decideRecord['explanation']) ?></p>
            <p class="ap-muted"><?= $te('inventory.requested_by_lbl', ['name' => (string) ($decideRecord['requested_by_name'] ?: '—'), 'date' => (string) $decideRecord['adjustment_date_ec']]) ?></p>
            <?php if ($showSelfWarn): ?>
                <div class="ap-flash ap-flash-warn" role="note">
                    <svg aria-hidden="true"><use href="<?= $iconSprite ?>#alert"></use></svg>
                    <div><?= $te('inventory.self_approval_warning') ?></div>
                </div>
            <?php endif; ?>
            <form method="post" action="/asset/inventory/adjustments">
                <input type="hidden" name="_csrf" value="<?= $e($csrfToken) ?>">
                <input type="hidden" name="action" value="decide">
                <input type="hidden" name="adjustment_id" value="<?= (int) $decideRecord['id'] ?>">
                <div class="ap-field">
                    <label class="ap-label" for="d-note"><?= $te('inventory.field_decision_note') ?></label>
                    <input id="d-note" type="text" name="decision_note" value="<?= $e($val('decision_note')) ?>" class="ap-input ap-input-full" maxlength="500">
                </div>
                <div class="ap-form-footer">
                    <span></span>
                    <div class="ap-row-actions">
                        <?php if ($canCancel || $isOwner): ?>
                            <button type="submit" name="decision" value="cancel" class="ad-btn ad-btn-secondary"><?= $te('inventory.btn_cancel_req') ?></button>
                        <?php endif; ?>
                        <?php if ($canReject): ?>
                            <button type="submit" name="decision" value="reject" class="ad-btn ad-btn-secondary ap-btn-danger"><?= $te('inventory.btn_reject') ?></button>
                        <?php endif; ?>
                        <?php if ($canApprove): ?>
                            <button type="submit" name="decision" value="approve" class="ad-btn ad-btn-primary"><?= $te('inventory.btn_approve_post') ?></button>
                        <?php endif; ?>
                    </div>
                </div>
            </form>
        </div>
    </section>
<?php endif; ?>

<section class="ap-kpi-band" aria-label="<?= $te('inventory.kpi_adj_aria') ?>">
    <div class="ap-kpi-cell">
        <span class="ap-kpi-label"><?= $te('inventory.adj_status_pending') ?></span>
        <div class="ap-kpi-value"><?= number_format($summary['pending']) ?></div>
    </div>
    <div class="ap-kpi-cell">
        <span class="ap-kpi-label"><?= $te('inventory.adj_status_approved') ?></span>
        <div class="ap-kpi-value"><?= number_format($summary['approved']) ?></div>
    </div>
    <div class="ap-kpi-cell">
        <span class="ap-kpi-label"><?= $te('inventory.adj_status_rejected') ?></span>
        <div class="ap-kpi-value"><?= number_format($summary['rejected']) ?></div>
    </div>
    <div class="ap-kpi-cell">
        <span class="ap-kpi-label"><?= $te('inventory.adj_status_cancelled') ?></span>
        <div class="ap-kpi-value"><?= number_format($summary['cancelled']) ?></div>
    </div>
</section>

<section class="ap-card" aria-label="<?= $te('inventory.adj_list_aria') ?>">
    <div class="ap-toolbar">
        <form method="get" action="/asset/inventory/adjustments" class="ap-filters">
            <input type="search" name="q" value="<?= $e($filters['q']) ?>" placeholder="<?= $te('inventory.adj_search_ph') ?>" class="ap-input ap-search-input">
            <select name="status" class="ap-select" aria-label="<?= $te('common.status') ?>">
                <option value=""><?= $te('inventory.filter_all_status') ?></option>
                <?php foreach (['pending', 'approved', 'rejected', 'cancelled'] as $st): ?>
                    <option value="<?= $st ?>"<?= $filters['status'] === $st ? ' selected' : '' ?>><?= $te('inventory.adj_status_' . $st) ?></option>
                <?php endforeach; ?>
            </select>
            <select name="reason" class="ap-select" aria-label="<?= $te('inventory.field_reason') ?>">
                <option value=""><?= $te('inventory.filter_all_reasons') ?></option>
                <?php foreach (['loss', 'damage', 'expiry', 'count_correction', 'other'] as $rc): ?>
                    <option value="<?= $rc ?>"<?= $filters['reason'] === $rc ? ' selected' : '' ?>><?= $te('inventory.reason_' . $rc) ?></option>
                <?php endforeach; ?>
            </select>
            <button type="submit" class="ad-btn ad-btn-secondary"><?= $te('common.apply') ?></button>
            <?php if ($hasFilters): ?>
                <a class="ap-btn-sm" href="/asset/inventory/adjustments"><?= $te('common.clear') ?></a>
            <?php endif; ?>
        </form>
    </div>

    <?php if ($result['items'] === []): ?>
        <div class="ap-empty">
            <span class="ap-empty-icon" aria-hidden="true"><svg aria-hidden="true"><use href="<?= $iconSprite ?>#check-square"></use></svg></span>
            <h3><?= $te('inventory.empty_adjustments') ?></h3>
        </div>
    <?php else: ?>
        <div class="ap-table-wrap">
            <table class="ap-table">
                <thead>
                    <tr>
                        <th><?= $te('inventory.col_ref') ?></th>
                        <th><?= $te('inventory.col_item') ?></th>
                        <th><?= $te('inventory.col_location') ?></th>
                        <th class="ap-num"><?= $te('inventory.col_delta') ?></th>
                        <th><?= $te('inventory.field_reason') ?></th>
                        <th><?= $te('inventory.col_date') ?></th>
                        <th><?= $te('common.status') ?></th>
                        <th class="ap-num"><?= $te('common.actions') ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($result['items'] as $a): ?>
                        <?php
                        $st = (string) $a['status'];
                        $tone = match ($st) {
                            'approved' => 'ok',
                            'pending' => 'warn',
                            'rejected' => 'danger',
                            default => 'muted',
                        };
                        $sym = UnitCatalog::symbol((string) $a['base_unit']);
                        $sign = (string) $a['direction'] === 'increase' ? '+' : '-';
                        $rowOwner = (int) ($a['requested_by_user_id'] ?? 0) === $actorId;
                        $canAct = $st === 'pending' && ($canApprove || $canReject || $canCancel || $rowOwner);
                        ?>
                        <tr>
                            <td>
                                <code><?= $e($a['reference_code']) ?></code>
                                <?php if (!empty($a['stocktake_code'])): ?>
                                    <div class="ap-item-sub"><?= $e($a['stocktake_code']) ?></div>
                                <?php endif; ?>
                            </td>
                            <td>
                                <a href="/asset/inventory/items/<?= (int) $a['item_id'] ?>"><?= $e($a['item_name']) ?></a>
                                <div class="ap-item-sub"><?= $e($a['item_code']) ?></div>
                            </td>
                            <td><?= $e($a['location_name']) ?></td>
                            <td class="ap-num"><strong><?= $e($sign . UnitCatalog::format((string) $a['base_qty']) . ' ' . $sym) ?></strong></td>
                            <td>
                                <?= $te('inventory.reason_' . (string) $a['reason_code']) ?>
                                <div class="ap-item-sub"><?= $e(mb_substr((string) $a['explanation'], 0, 70, 'UTF-8')) ?></div>
                            </td>
                            <td><?= $e($a['adjustment_date_ec']) ?></td>
                            <td>
                                <span class="ap-pill ap-pill-<?= $tone ?>"><?= $te('inventory.adj_status_' . $st) ?></span>
                                <?php if (!empty($a['self_approved'])): ?>
                                    <div class="ap-item-sub"><span class="ap-pill ap-pill-warn"><?= $te('inventory.badge_self_approved') ?></span></div>
                                <?php endif; ?>
                            </td>
                            <td class="ap-num">
                                <?php if ($canAct): ?>
                                    <a class="ap-btn-sm" href="/asset/inventory/adjustments?decide=<?= (int) $a['id'] ?>"><?= $te('inventory.btn_review') ?></a>
                                <?php elseif (!empty($a['decided_by_name'])): ?>
                                    <span class="ap-muted"><?= $e($a['decided_by_name']) ?></span>
                                <?php else: ?>
                                    —
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>
