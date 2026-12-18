<?php

declare(strict_types=1);

use App\Platform\I18n\Translator;
use App\Platform\Units\UnitCatalog;

/**
 * Location-based physical stocktakes, discrepancy review, and posting (PRD INV-03).
 *
 * @var string $statusFilter
 * @var int $locFilter
 * @var list<array<string, mixed>> $stocktakes
 * @var ?array<string, mixed> $selected
 * @var list<array<string, mixed>> $lines
 * @var list<array<string, mixed>> $generatedAdjustments
 * @var list<array<string, mixed>> $locations
 * @var string $panel
 * @var array<string, mixed> $formInput
 * @var array<string, string> $errors
 * @var ?array{tone:string, message:string} $flash
 * @var string $csrfToken
 * @var string $iconSprite
 * @var callable(mixed): string $e
 * @var int $actorId
 * @var bool $canCreate
 * @var bool $canCount
 * @var bool $canSubmit
 * @var bool $canApprove
 * @var bool $canCancel
 */

$t = static fn (string $k, array $p = []): string => Translator::text($k, $p);
$te = static fn (string $k, array $p = []): string => Translator::e($k, $p);
$tm = static fn (string $msg): string => $e(Translator::message($msg));
$val = static fn (string $k, mixed $fb = ''): string => (string) (array_key_exists($k, $formInput) ? $formInput[$k] : ($fb ?? ''));
?>

<section class="ap-head">
    <div class="ap-head-main">
        <div>
            <h1 class="ap-title"><?= $te('inventory.page_stocktakes_title') ?></h1>
            <p class="ap-subtitle"><?= $te('inventory.page_stocktakes_desc') ?></p>
        </div>
    </div>
    <?php if ($canCreate): ?>
        <div class="ap-actions">
            <a class="ad-btn ad-btn-primary" href="/asset/inventory/stocktakes?panel=create">
                <svg aria-hidden="true"><use href="<?= $iconSprite ?>#plus"></use></svg>
                <span><?= $te('inventory.btn_new_stocktake') ?></span>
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
    <section class="ap-card ap-panel-card" aria-label="<?= $te('inventory.panel_new_stocktake') ?>">
        <header class="ap-card-head">
            <div>
                <h2><?= $te('inventory.panel_new_stocktake') ?></h2>
                <p><?= $te('inventory.panel_new_stocktake_sub') ?></p>
            </div>
            <a class="ap-btn-sm" href="/asset/inventory/stocktakes"><?= $te('common.cancel') ?></a>
        </header>
        <form method="post" action="/asset/inventory/stocktakes" class="ap-card-pad">
            <input type="hidden" name="_csrf" value="<?= $e($csrfToken) ?>">
            <input type="hidden" name="action" value="create">
            <div class="ap-form-grid ap-form-grid-3">
                <div class="ap-field ap-form-span-2">
                    <label class="ap-label" for="s-title"><?= $te('inventory.field_stocktake_title') ?> <span class="ap-req">*</span></label>
                    <input id="s-title" type="text" name="title" value="<?= $e($val('title')) ?>" class="ap-input ap-input-full" maxlength="180" required placeholder="<?= $te('inventory.ph_stocktake_title') ?>">
                </div>
                <div class="ap-field">
                    <label class="ap-label" for="s-loc"><?= $te('inventory.col_location') ?> <span class="ap-req">*</span></label>
                    <select id="s-loc" name="location_id" class="ap-select ap-select-full" required>
                        <option value=""><?= $te('inventory.opt_select_location') ?></option>
                        <?php foreach ($locations as $loc): ?>
                            <option value="<?= (int) $loc['id'] ?>"<?= (string) $loc['id'] === $val('location_id') ? ' selected' : '' ?>><?= $e($loc['name'] . ' (' . $loc['code'] . ')') ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="ap-field">
                    <label class="ap-label" for="s-date"><?= $te('inventory.col_count_date') ?> <span class="ap-req">*</span></label>
                    <?php
                    $dpId = 's-date';
                    $dpName = 'count_date_ec';
                    $dpValue = $val('count_date_ec');
                    $dpRequired = true;
                    $dpPlaceholder = $t('calendar.placeholder');
                    $dpDescribedBy = null;
                    $dpInputClass = 'ap-input ap-input-full';
                    require dirname(__DIR__) . '/components/ethiopian-datepicker.php';
                    ?>
                </div>
                <div class="ap-field">
                    <label class="ap-label" for="s-scope"><?= $te('inventory.field_scope') ?></label>
                    <select id="s-scope" name="scope" class="ap-select ap-select-full">
                        <option value="location"<?= $val('scope', 'location') === 'location' ? ' selected' : '' ?>><?= $te('inventory.scope_location') ?></option>
                        <option value="all"<?= $val('scope') === 'all' ? ' selected' : '' ?>><?= $te('inventory.scope_all') ?></option>
                    </select>
                </div>
                <div class="ap-field">
                    <label class="ap-label" for="s-notes"><?= $te('common.notes') ?></label>
                    <input id="s-notes" type="text" name="notes" value="<?= $e($val('notes')) ?>" class="ap-input ap-input-full" maxlength="500">
                </div>
            </div>
            <div class="ap-form-footer">
                <span></span>
                <div class="ap-row-actions">
                    <a class="ad-btn ad-btn-secondary" href="/asset/inventory/stocktakes"><?= $te('common.cancel') ?></a>
                    <button type="submit" class="ad-btn ad-btn-primary"><?= $te('inventory.btn_start_stocktake') ?></button>
                </div>
            </div>
        </form>
    </section>
<?php endif; ?>

<?php if ($selected !== null): ?>
    <?php
    $stkId = (int) $selected['id'];
    $stkStatus = (string) $selected['status'];
    $stkTone = match ($stkStatus) {
        'posted' => 'ok',
        'submitted' => 'warn',
        'open' => 'info',
        default => 'muted',
    };
    $isOpen = $stkStatus === 'open';
    $isSubmitted = $stkStatus === 'submitted';
    $isSelf = (int) ($selected['created_by_user_id'] ?? 0) === $actorId;
    $postedCounted = is_array($formInput['counted'] ?? null) ? $formInput['counted'] : [];
    $postedNotes = is_array($formInput['line_note'] ?? null) ? $formInput['line_note'] : [];
    ?>
    <section class="ap-card ap-panel-card" aria-label="<?= $e($selected['reference_code']) ?>">
        <header class="ap-card-head">
            <div>
                <h2><code><?= $e($selected['reference_code']) ?></code> — <?= $e($selected['title']) ?></h2>
                <p>
                    <?= $e($selected['location_name'] . ' (' . $selected['location_code'] . ') · ' . $selected['count_date_ec']) ?>
                    · <span class="ap-pill ap-pill-<?= $stkTone ?>"><?= $te('inventory.stk_status_' . $stkStatus) ?></span>
                    <?php if (!empty($selected['self_approved'])): ?>
                        · <span class="ap-pill ap-pill-warn"><?= $te('inventory.badge_self_approved') ?></span>
                    <?php endif; ?>
                </p>
            </div>
            <div class="ap-row-actions">
                <?php if (($isOpen || $isSubmitted) && $canCancel): ?>
                    <form method="post" action="/asset/inventory/stocktakes" class="ap-inline-form">
                        <input type="hidden" name="_csrf" value="<?= $e($csrfToken) ?>">
                        <input type="hidden" name="action" value="cancel">
                        <input type="hidden" name="stocktake_id" value="<?= $stkId ?>">
                        <button type="submit" class="ap-btn-sm ap-btn-danger"><?= $te('inventory.btn_cancel_req') ?></button>
                    </form>
                <?php endif; ?>
                <a class="ap-btn-sm" href="/asset/inventory/stocktakes"><?= $te('common.close') ?></a>
            </div>
        </header>

        <form method="post" action="/asset/inventory/stocktakes">
            <input type="hidden" name="_csrf" value="<?= $e($csrfToken) ?>">
            <input type="hidden" name="action" value="save_counts">
            <input type="hidden" name="stocktake_id" value="<?= $stkId ?>">
            <div class="ap-table-wrap">
                <table class="ap-table">
                    <thead>
                        <tr>
                            <th><?= $te('inventory.col_item') ?></th>
                            <th class="ap-num"><?= $te('inventory.col_system_qty') ?></th>
                            <th class="ap-num"><?= $te('inventory.col_counted_qty') ?></th>
                            <th class="ap-num"><?= $te('inventory.col_variance') ?></th>
                            <th><?= $te('common.notes') ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($lines as $ln): ?>
                            <?php
                            $lid = (int) $ln['id'];
                            $sym = UnitCatalog::symbol((string) $ln['base_unit']);
                            $cVal = array_key_exists($lid, $postedCounted)
                                ? (string) $postedCounted[$lid]
                                : ($ln['counted_qty'] !== null ? UnitCatalog::formatInput((string) $ln['counted_qty']) : '');
                            $nVal = array_key_exists($lid, $postedNotes)
                                ? (string) $postedNotes[$lid]
                                : (string) ($ln['note'] ?? '');
                            $var = $ln['variance_qty'] !== null ? (string) $ln['variance_qty'] : null;
                            $varCmp = $var !== null ? UnitCatalog::compare($var, '0.000') : 0;
                            ?>
                            <tr>
                                <td>
                                    <strong><?= $e($ln['item_name']) ?></strong>
                                    <div class="ap-item-sub"><?= $e($ln['item_code'] . ' · ' . $sym) ?></div>
                                </td>
                                <td class="ap-num"><?= $e(UnitCatalog::format((string) $ln['system_qty']) . ' ' . $sym) ?></td>
                                <td class="ap-num">
                                    <?php if ($isOpen && $canCount): ?>
                                        <input type="text" inputmode="decimal" name="counted[<?= $lid ?>]" value="<?= $e($cVal) ?>" class="ap-input ap-input-qty" aria-label="<?= $e($ln['item_code']) ?>">
                                    <?php else: ?>
                                        <?= $ln['counted_qty'] !== null ? $e(UnitCatalog::format((string) $ln['counted_qty']) . ' ' . $sym) : '—' ?>
                                    <?php endif; ?>
                                </td>
                                <td class="ap-num">
                                    <?php if ($var === null): ?>
                                        <span class="ap-muted">—</span>
                                    <?php elseif ($varCmp === 0): ?>
                                        <span class="ap-pill ap-pill-ok">0</span>
                                    <?php else: ?>
                                        <span class="ap-pill ap-pill-<?= $varCmp > 0 ? 'info' : 'danger' ?>"><?= $e(($varCmp > 0 ? '+' : '') . UnitCatalog::format($var) . ' ' . $sym) ?></span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if ($isOpen && $canCount): ?>
                                        <input type="text" name="line_note[<?= $lid ?>]" value="<?= $e($nVal) ?>" class="ap-input ap-input-full" maxlength="255">
                                    <?php else: ?>
                                        <?= $e($nVal !== '' ? $nVal : '—') ?>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php if ($isOpen && $canCount): ?>
                <div class="ap-card-pad ap-form-footer">
                    <span class="ap-muted"><?= $te('inventory.stocktake_save_hint') ?></span>
                    <button type="submit" class="ad-btn ad-btn-secondary"><?= $te('inventory.btn_save_counts') ?></button>
                </div>
            <?php endif; ?>
        </form>

        <?php if ($isOpen && $canSubmit): ?>
            <div class="ap-card-pad ap-border-top ap-form-footer">
                <span class="ap-muted"><?= $te('inventory.stocktake_submit_hint') ?></span>
                <form method="post" action="/asset/inventory/stocktakes" class="ap-inline-form">
                    <input type="hidden" name="_csrf" value="<?= $e($csrfToken) ?>">
                    <input type="hidden" name="action" value="submit">
                    <input type="hidden" name="stocktake_id" value="<?= $stkId ?>">
                    <button type="submit" class="ad-btn ad-btn-primary"><?= $te('inventory.btn_submit_stocktake') ?></button>
                </form>
            </div>
        <?php endif; ?>

        <?php if ($isSubmitted && $canApprove): ?>
            <div class="ap-card-pad ap-border-top">
                <?php if ($isSelf): ?>
                    <div class="ap-flash ap-flash-warn" role="note">
                        <svg aria-hidden="true"><use href="<?= $iconSprite ?>#alert"></use></svg>
                        <div><?= $te('inventory.self_approval_warning') ?></div>
                    </div>
                <?php endif; ?>
                <form method="post" action="/asset/inventory/stocktakes" class="ap-form-footer">
                    <input type="hidden" name="_csrf" value="<?= $e($csrfToken) ?>">
                    <input type="hidden" name="action" value="approve_post">
                    <input type="hidden" name="stocktake_id" value="<?= $stkId ?>">
                    <input type="text" name="approval_note" value="<?= $e($val('approval_note')) ?>" class="ap-input ap-search-input" maxlength="500" placeholder="<?= $te('inventory.ph_approval_note') ?>">
                    <button type="submit" class="ad-btn ad-btn-primary"><?= $te('inventory.btn_approve_post_stk') ?></button>
                </form>
            </div>
        <?php endif; ?>

        <?php if ($stkStatus === 'posted'): ?>
            <div class="ap-card-pad ap-border-top">
                <p class="ap-muted"><?= $te('inventory.stocktake_posted_by', ['name' => (string) ($selected['posted_by_name'] ?: '—'), 'count' => (string) count($generatedAdjustments)]) ?></p>
                <?php if ($generatedAdjustments !== []): ?>
                    <div class="ap-table-wrap">
                        <table class="ap-table">
                            <thead>
                                <tr>
                                    <th><?= $te('inventory.col_ref') ?></th>
                                    <th><?= $te('inventory.col_item') ?></th>
                                    <th class="ap-num"><?= $te('inventory.col_delta') ?></th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($generatedAdjustments as $ga): ?>
                                    <tr>
                                        <td><code><?= $e($ga['reference_code']) ?></code></td>
                                        <td><?= $e($ga['item_code'] . ' — ' . $ga['item_name']) ?></td>
                                        <td class="ap-num"><?= $e(($ga['direction'] === 'increase' ? '+' : '-') . UnitCatalog::format((string) $ga['base_qty']) . ' ' . UnitCatalog::symbol((string) $ga['base_unit'])) ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        <?php endif; ?>
    </section>
<?php endif; ?>

<section class="ap-card" aria-label="<?= $te('inventory.stk_list_aria') ?>">
    <div class="ap-toolbar">
        <form method="get" action="/asset/inventory/stocktakes" class="ap-filters">
            <select name="status" class="ap-select" aria-label="<?= $te('common.status') ?>">
                <option value=""><?= $te('inventory.filter_all_status') ?></option>
                <?php foreach (['open', 'submitted', 'posted', 'cancelled'] as $st): ?>
                    <option value="<?= $st ?>"<?= $statusFilter === $st ? ' selected' : '' ?>><?= $te('inventory.stk_status_' . $st) ?></option>
                <?php endforeach; ?>
            </select>
            <select name="location_id" class="ap-select" aria-label="<?= $te('inventory.col_location') ?>">
                <option value=""><?= $te('inventory.filter_all_locations') ?></option>
                <?php foreach ($locations as $loc): ?>
                    <option value="<?= (int) $loc['id'] ?>"<?= $locFilter === (int) $loc['id'] ? ' selected' : '' ?>><?= $e($loc['name']) ?></option>
                <?php endforeach; ?>
            </select>
            <button type="submit" class="ad-btn ad-btn-secondary"><?= $te('common.apply') ?></button>
            <?php if ($statusFilter !== '' || $locFilter > 0): ?>
                <a class="ap-btn-sm" href="/asset/inventory/stocktakes"><?= $te('common.clear') ?></a>
            <?php endif; ?>
        </form>
    </div>

    <?php if ($stocktakes === []): ?>
        <div class="ap-empty">
            <span class="ap-empty-icon" aria-hidden="true"><svg aria-hidden="true"><use href="<?= $iconSprite ?>#list"></use></svg></span>
            <h3><?= $te('inventory.empty_stocktakes') ?></h3>
        </div>
    <?php else: ?>
        <div class="ap-table-wrap">
            <table class="ap-table">
                <thead>
                    <tr>
                        <th><?= $te('inventory.col_ref') ?></th>
                        <th><?= $te('inventory.field_stocktake_title') ?></th>
                        <th><?= $te('inventory.col_location') ?></th>
                        <th><?= $te('inventory.col_count_date') ?></th>
                        <th class="ap-num"><?= $te('inventory.col_progress') ?></th>
                        <th class="ap-num"><?= $te('inventory.col_discrepancies') ?></th>
                        <th><?= $te('common.status') ?></th>
                        <th class="ap-num"><?= $te('common.actions') ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($stocktakes as $s): ?>
                        <?php
                        $st = (string) $s['status'];
                        $tone = match ($st) {
                            'posted' => 'ok',
                            'submitted' => 'warn',
                            'open' => 'info',
                            default => 'muted',
                        };
                        ?>
                        <tr>
                            <td><a class="ap-code-link" href="/asset/inventory/stocktakes?id=<?= (int) $s['id'] ?>"><?= $e($s['reference_code']) ?></a></td>
                            <td><?= $e($s['title']) ?></td>
                            <td><?= $e($s['location_name'] . ' (' . $s['location_code'] . ')') ?></td>
                            <td><?= $e($s['count_date_ec']) ?></td>
                            <td class="ap-num"><?= number_format((int) $s['counted_lines']) ?> / <?= number_format((int) $s['total_lines']) ?></td>
                            <td class="ap-num"><?= number_format((int) $s['discrepancy_lines']) ?></td>
                            <td><span class="ap-pill ap-pill-<?= $tone ?>"><?= $te('inventory.stk_status_' . $st) ?></span></td>
                            <td class="ap-num"><a class="ap-btn-sm" href="/asset/inventory/stocktakes?id=<?= (int) $s['id'] ?>"><?= $te('inventory.btn_open') ?></a></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>
