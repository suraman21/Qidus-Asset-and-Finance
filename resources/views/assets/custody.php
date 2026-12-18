<?php

declare(strict_types=1);

use App\Modules\Assets\Presentation\Web\AssetWorkspaceContext as Ctx;
use App\Platform\Calendar\EthiopianCalendar;
use App\Platform\I18n\Translator;

/**
 * Custody assignments, transfers, and returns ledger (PRD AST-02 & AST-03).
 *
 * @var array{total:int, active_assignments:int, transfers:int, returns:int, unacknowledged:int} $summary
 * @var array{items:list<array<string, mixed>>, total:int, page:int, per_page:int, total_pages:int} $result
 * @var string $search
 * @var string $actionFilter
 * @var string $ackFilter
 * @var string $panel
 * @var bool $showForm
 * @var bool $canCreate
 * @var bool $canAck
 * @var list<array<string, mixed>> $selectableAssets
 * @var list<array<string, mixed>> $locations
 * @var list<string> $conditions
 * @var array<string, mixed> $formInput
 * @var array<string, string> $errors
 * @var ?array{tone:string, message:string} $flash
 * @var string $csrfToken
 * @var string $iconSprite
 * @var callable(mixed): string $e
 */

$t = static fn (string $k, array $p = []): string => Translator::text($k, $p);
$te = static fn (string $k, array $p = []): string => Translator::e($k, $p);
$tm = static fn (string $msg): string => $e(Translator::message($msg));
$lookup = static function (string $prefix, string $raw, ?string $fallback = null) use ($t): string {
    $key = $prefix . trim($raw);
    $resolved = $t($key);
    return $resolved !== $key ? $resolved : ($fallback ?? $raw);
};
$val = static fn (string $k, mixed $fb = ''): string => (string) (array_key_exists($k, $formInput) ? $formInput[$k] : ($fb ?? ''));
$baseQuery = [
    'q' => $search !== '' ? $search : null,
    'action_type' => $actionFilter !== '' ? $actionFilter : null,
    'ack' => $ackFilter !== '' ? $ackFilter : null,
];
$hasFilters = $search !== '' || $actionFilter !== '' || $ackFilter !== '';
$formMode = in_array($panel, ['assign', 'transfer', 'return'], true) ? $panel : 'assign';
?>

<section class="ap-head">
    <div class="ap-head-main">
        <div>
            <h1 class="ap-title"><?= $te('assets.cust_title') ?></h1>
            <p class="ap-subtitle"><?= $te('assets.cust_subtitle') ?></p>
        </div>
    </div>
    <?php if ($canCreate): ?>
        <div class="ap-actions">
            <a class="ad-btn ad-btn-secondary" href="/asset/custody?panel=return"><?= $te('assets.cust_btn_return') ?></a>
            <a class="ad-btn ad-btn-secondary" href="/asset/custody?panel=transfer"><?= $te('assets.cust_btn_transfer') ?></a>
            <a class="ad-btn ad-btn-primary" href="/asset/custody?panel=assign">
                <svg aria-hidden="true"><use href="<?= $iconSprite ?>#plus"></use></svg>
                <span><?= $te('assets.cust_btn_assign') ?></span>
            </a>
        </div>
    <?php endif; ?>
</section>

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
    <section class="ap-card ap-panel-card" aria-label="<?= $te('assets.cust_panel_' . $formMode) ?>">
        <header class="ap-card-head">
            <div>
                <h2><?= $te('assets.cust_panel_' . $formMode) ?></h2>
                <p><?= $te('assets.cust_immutable_note') ?></p>
            </div>
            <div class="ap-row-actions">
                <a class="ap-btn-sm<?= $formMode === 'assign' ? ' is-active' : '' ?>" href="/asset/custody<?= $e(Ctx::queryString(['panel' => 'assign', 'asset_id' => $val('asset_id')])) ?>"><?= $te('assets.cust_type_assign') ?></a>
                <a class="ap-btn-sm<?= $formMode === 'transfer' ? ' is-active' : '' ?>" href="/asset/custody<?= $e(Ctx::queryString(['panel' => 'transfer', 'asset_id' => $val('asset_id')])) ?>"><?= $te('assets.cust_type_transfer') ?></a>
                <a class="ap-btn-sm<?= $formMode === 'return' ? ' is-active' : '' ?>" href="/asset/custody<?= $e(Ctx::queryString(['panel' => 'return', 'asset_id' => $val('asset_id')])) ?>"><?= $te('assets.cust_type_return') ?></a>
                <a class="ap-btn-sm" href="/asset/custody"><?= $te('common.cancel') ?></a>
            </div>
        </header>
        <form method="post" action="/asset/custody" class="ap-card-pad">
            <input type="hidden" name="_csrf" value="<?= $e($csrfToken) ?>">
            <input type="hidden" name="action" value="record">
            <input type="hidden" name="action_type" value="<?= $e($formMode) ?>">
            <?php if ($val('return_to') !== ''): ?>
                <input type="hidden" name="return_to" value="<?= $e($val('return_to')) ?>">
            <?php endif; ?>

            <?php $transferNeedsApproval = $formMode === 'transfer' && !empty($requireTransferApproval); ?>
            <?php if ($transferNeedsApproval): ?>
                <div class="ap-flash ap-flash-info ap-mb-16" role="status">
                    <?= $te('assets.cust_transfer_approval_notice') ?>
                </div>
            <?php endif; ?>

            <div class="ap-form-grid">
                <div class="ap-field ap-form-span-2">
                    <label class="ap-label" for="c-asset"><?= $te('assets.field_asset') ?> <span class="ap-req">*</span></label>
                    <select id="c-asset" name="asset_id" class="ap-select ap-select-full" required>
                        <option value=""><?= $te('assets.select_asset') ?></option>
                        <?php $selAsset = $val('asset_id'); ?>
                        <?php foreach ($selectableAssets as $a): ?>
                            <?php
                            $meta = $a['custodian_name'] !== null
                                ? ' · ' . $a['custodian_name']
                                : ($a['location_name'] !== null ? ' · ' . $a['location_name'] : '');
                            ?>
                            <option value="<?= (int) $a['id'] ?>"<?= (string) $a['id'] === $selAsset ? ' selected' : '' ?>>
                                <?= $e($a['asset_number'] . ' — ' . $a['name'] . $meta) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <?php if ($formMode !== 'return'): ?>
                    <div class="ap-field">
                        <label class="ap-label" for="c-custodian">
                            <?= $te('assets.cust_field_recipient') ?>
                            <?php if ($formMode === 'assign'): ?><span class="ap-req">*</span><?php endif; ?>
                        </label>
                        <input id="c-custodian" type="text" name="to_custodian_name" value="<?= $e($val('to_custodian_name')) ?>" class="ap-input ap-input-full" maxlength="160" placeholder="<?= $te('assets.cust_ph_recipient') ?>"<?= $formMode === 'assign' ? ' required' : '' ?>>
                    </div>
                    <div class="ap-field">
                        <label class="ap-label" for="c-dept"><?= $te('assets.cust_field_department') ?></label>
                        <input id="c-dept" type="text" name="to_department" value="<?= $e($val('to_department')) ?>" class="ap-input ap-input-full" maxlength="140" placeholder="<?= $te('assets.cust_ph_department') ?>">
                    </div>
                <?php endif; ?>

                <div class="ap-field">
                    <label class="ap-label" for="c-loc"><?= $te($formMode === 'return' ? 'assets.cust_field_return_loc' : 'assets.cust_field_dest_loc') ?></label>
                    <select id="c-loc" name="to_location_id" class="ap-select ap-select-full">
                        <option value=""><?= $te('assets.cust_keep_location') ?></option>
                        <?php $selLoc = $val('to_location_id'); ?>
                        <?php foreach ($locations as $loc): ?>
                            <option value="<?= (int) $loc['id'] ?>"<?= (string) $loc['id'] === $selLoc ? ' selected' : '' ?>>
                                <?= $e(($loc['path'] ?? $loc['name']) . ' (' . $loc['code'] . ')') ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="ap-field">
                    <label class="ap-label" for="c-cond"><?= $te('assets.cust_field_condition') ?> <span class="ap-req">*</span></label>
                    <select id="c-cond" name="condition_label" class="ap-select ap-select-full" required>
                        <?php $selCond = $val('condition_label', 'Good'); ?>
                        <?php foreach ($conditions as $cond): ?>
                            <option value="<?= $e($cond) ?>"<?= $selCond === $cond ? ' selected' : '' ?>><?= $e($lookup('assets.cond_', $cond)) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="ap-field">
                    <label class="ap-label" for="c-handover-date"><?= $te('assets.cust_field_date') ?> <span class="ap-req">*</span></label>
                    <?php
                    $dpId = 'c-handover-date';
                    $dpName = 'handover_date_ec';
                    $dpValue = $val('handover_date_ec');
                    $dpRequired = true;
                    $dpPlaceholder = $t('calendar.placeholder');
                    $dpDescribedBy = null;
                    $dpInputClass = 'ap-input ap-input-full';
                    require dirname(__DIR__) . '/components/ethiopian-datepicker.php';
                    ?>
                </div>

                <?php if ($formMode !== 'return'): ?>
                    <div class="ap-field">
                        <label class="ap-label" for="c-return-date"><?= $te('assets.cust_field_expected_return') ?></label>
                        <?php
                        $dpId = 'c-return-date';
                        $dpName = 'expected_return_date_ec';
                        $dpValue = $val('expected_return_date_ec');
                        $dpRequired = false;
                        $dpPlaceholder = $t('calendar.placeholder');
                        $dpDescribedBy = null;
                        $dpInputClass = 'ap-input ap-input-full';
                        require dirname(__DIR__) . '/components/ethiopian-datepicker.php';
                        ?>
                    </div>
                <?php endif; ?>

                <div class="ap-field">
                    <label class="ap-label" for="c-ack"><?= $te('assets.cust_field_ack_by') ?></label>
                    <input id="c-ack" type="text" name="acknowledged_by" value="<?= $e($val('acknowledged_by')) ?>" class="ap-input ap-input-full" maxlength="160" placeholder="<?= $te('assets.cust_ph_ack_by') ?>">
                </div>

                <div class="ap-field">
                    <label class="ap-label" for="c-reason">
                        <?= $te('assets.cust_field_reason') ?>
                        <?php if ($formMode === 'transfer'): ?><span class="ap-req">*</span><?php endif; ?>
                    </label>
                    <input id="c-reason" type="text" name="reason" value="<?= $e($val('reason')) ?>" class="ap-input ap-input-full" maxlength="255" placeholder="<?= $te('assets.cust_ph_reason') ?>"<?= $formMode === 'transfer' ? ' required' : '' ?>>
                </div>

                <div class="ap-field ap-form-span-2">
                    <label class="ap-label" for="c-notes"><?= $te('common.notes') ?></label>
                    <textarea id="c-notes" name="notes" class="ap-textarea ap-textarea-full" maxlength="2000" rows="2"><?= $e($val('notes')) ?></textarea>
                </div>
            </div>

            <div class="ap-actions ap-mt-16">
                <button type="submit" class="ad-btn ad-btn-primary"><?= $te($transferNeedsApproval ? 'assets.cust_btn_submit_transfer_approval' : 'assets.cust_btn_submit') ?></button>
                <a class="ad-btn ad-btn-secondary" href="/asset/custody"><?= $te('common.cancel') ?></a>
            </div>
        </form>
    </section>
<?php endif; ?>

<section class="ap-kpi-band" aria-label="<?= $te('assets.cust_kpi_aria') ?>">
    <div class="ap-kpi-cell ap-kpi-hero">
        <span class="ap-kpi-label"><?= $te('assets.cust_kpi_active') ?></span>
        <div class="ap-kpi-value"><?= number_format($summary['active_assignments']) ?></div>
        <span class="ap-kpi-sub"><?= $te('assets.cust_kpi_active_sub') ?></span>
    </div>
    <div class="ap-kpi-cell">
        <span class="ap-kpi-label"><?= $te('assets.cust_kpi_total') ?></span>
        <div class="ap-kpi-value"><?= number_format($summary['total']) ?></div>
        <span class="ap-kpi-sub"><?= $te('assets.cust_kpi_total_sub') ?></span>
    </div>
    <div class="ap-kpi-cell">
        <span class="ap-kpi-label"><?= $te('assets.cust_kpi_transfers') ?></span>
        <div class="ap-kpi-value"><?= number_format($summary['transfers']) ?></div>
        <span class="ap-kpi-sub"><?= $te('assets.cust_kpi_returns_sub', ['count' => number_format($summary['returns'])]) ?></span>
    </div>
    <div class="ap-kpi-cell">
        <span class="ap-kpi-label"><?= $te('assets.cust_kpi_unack') ?></span>
        <div class="ap-kpi-value"><?= number_format($summary['unacknowledged']) ?></div>
        <span class="ap-kpi-sub"><?= $te('assets.cust_kpi_unack_sub') ?></span>
    </div>
</section>

<section class="ap-card" aria-label="<?= $te('assets.cust_list_aria') ?>">
    <div class="ap-toolbar">
        <form method="get" action="/asset/custody" class="ap-filters">
            <input type="search" name="q" value="<?= $e($search) ?>" placeholder="<?= $te('assets.cust_search_ph') ?>" class="ap-input ap-search-input" aria-label="<?= $te('assets.cust_search_ph') ?>">
            <select name="action_type" class="ap-select" aria-label="<?= $te('assets.cust_filter_type') ?>">
                <option value=""><?= $te('assets.cust_all_types') ?></option>
                <option value="assign"<?= $actionFilter === 'assign' ? ' selected' : '' ?>><?= $te('assets.cust_type_assign') ?></option>
                <option value="transfer"<?= $actionFilter === 'transfer' ? ' selected' : '' ?>><?= $te('assets.cust_type_transfer') ?></option>
                <option value="return"<?= $actionFilter === 'return' ? ' selected' : '' ?>><?= $te('assets.cust_type_return') ?></option>
            </select>
            <select name="ack" class="ap-select" aria-label="<?= $te('assets.cust_filter_ack') ?>">
                <option value=""><?= $te('assets.cust_all_ack') ?></option>
                <option value="no"<?= $ackFilter === 'no' ? ' selected' : '' ?>><?= $te('assets.cust_ack_pending') ?></option>
                <option value="yes"<?= $ackFilter === 'yes' ? ' selected' : '' ?>><?= $te('assets.cust_ack_done') ?></option>
            </select>
            <button type="submit" class="ad-btn ad-btn-secondary"><?= $te('common.apply') ?></button>
            <?php if ($hasFilters): ?>
                <a class="ap-btn-sm" href="/asset/custody"><?= $te('common.clear') ?></a>
            <?php endif; ?>
        </form>
    </div>

    <?php if ($result['items'] === []): ?>
        <div class="ap-empty">
            <span class="ap-empty-icon" aria-hidden="true"><svg aria-hidden="true"><use href="<?= $iconSprite ?>#users"></use></svg></span>
            <h3><?= $te($hasFilters ? 'assets.cust_empty_filtered_title' : 'assets.cust_empty_title') ?></h3>
            <p><?= $te($hasFilters ? 'assets.cust_empty_filtered_body' : 'assets.cust_empty_body') ?></p>
        </div>
    <?php else: ?>
        <div class="ap-table-wrap">
            <table class="ap-table">
                <thead>
                    <tr>
                        <th><?= $te('assets.col_ref') ?></th>
                        <th><?= $te('assets.col_asset') ?></th>
                        <th><?= $te('common.type') ?></th>
                        <th><?= $te('assets.cust_col_movement') ?></th>
                        <th><?= $te('assets.cust_col_date') ?></th>
                        <th><?= $te('assets.field_condition') ?></th>
                        <th><?= $te('assets.cust_col_ack') ?></th>
                        <th><?= $te('common.actions') ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($result['items'] as $row): ?>
                        <?php
                        $tone = match ($row['action_type']) {
                            'assign' => 'ok',
                            'transfer' => 'info',
                            default => 'muted',
                        };
                        $fromParty = $row['from_custodian_name'] ?? $row['from_location_name'] ?? $t('common.unassigned');
                        $toParty = $row['to_custodian_name'] ?? $row['to_location_name'] ?? $t('common.unassigned');
                        ?>
                        <tr>
                            <td>
                                <a class="ap-code-link" href="/asset/custody/<?= (int) $row['id'] ?>/certificate"><span class="ap-code"><?= $e($row['reference_code']) ?></span></a>
                                <?php if ($row['is_current']): ?>
                                    <div class="ap-item-sub"><?= $te('assets.cust_current_badge') ?></div>
                                <?php endif; ?>
                            </td>
                            <td>
                                <a class="ap-code-link" href="/asset/items/<?= (int) $row['asset_id'] ?>?tab=custody">
                                    <strong><?= $e($row['asset_name']) ?></strong>
                                </a>
                                <div class="ap-item-sub"><?= $e($row['asset_number']) ?></div>
                            </td>
                            <td><span class="ap-pill ap-pill-<?= $tone ?>"><?= $e($lookup('assets.cust_type_', (string) $row['action_type'])) ?></span></td>
                            <td>
                                <div><?= $e($fromParty) ?> → <strong><?= $e($toParty) ?></strong></div>
                                <?php if (!empty($row['to_location_name'])): ?>
                                    <div class="ap-item-sub"><?= $e($row['to_location_name']) ?><?php if (!empty($row['to_department'])): ?> · <?= $e($row['to_department']) ?><?php endif; ?></div>
                                <?php endif; ?>
                                <?php if (!empty($row['reason'])): ?>
                                    <div class="ap-item-sub"><?= $e($row['reason']) ?></div>
                                <?php endif; ?>
                            </td>
                            <td>
                                <div><?= $e(EthiopianCalendar::formatStoredDate((string) $row['handover_date_ec'])) ?></div>
                                <?php if (!empty($row['expected_return_date_ec'])): ?>
                                    <div class="ap-item-sub"><?= $te('assets.cust_due_prefix') ?> <?= $e(EthiopianCalendar::formatStoredDate((string) $row['expected_return_date_ec'])) ?></div>
                                <?php endif; ?>
                            </td>
                            <td><?= $e($lookup('assets.cond_', (string) $row['condition_label'])) ?></td>
                            <td>
                                <?php if (!empty($row['acknowledged_at'])): ?>
                                    <span class="ap-pill ap-pill-ok"><?= $te('assets.cust_ack_done') ?></span>
                                    <div class="ap-item-sub"><?= $e($row['acknowledged_by']) ?></div>
                                <?php elseif ($canAck): ?>
                                    <form method="post" action="/asset/custody" class="ap-inline-form">
                                        <input type="hidden" name="_csrf" value="<?= $e($csrfToken) ?>">
                                        <input type="hidden" name="action" value="acknowledge">
                                        <input type="hidden" name="record_id" value="<?= (int) $row['id'] ?>">
                                        <input type="text" name="acknowledged_by" value="<?= $e($row['to_custodian_name'] ?? '') ?>" class="ap-input ap-compact-input" placeholder="<?= $te('assets.cust_ph_ack_short') ?>" maxlength="160" required aria-label="<?= $te('assets.cust_field_ack_by') ?>">
                                        <button type="submit" class="ap-btn-sm"><?= $te('assets.cust_btn_ack') ?></button>
                                    </form>
                                <?php else: ?>
                                    <span class="ap-pill ap-pill-warn"><?= $te('assets.cust_ack_pending') ?></span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <a class="ap-btn-sm" href="/asset/custody/<?= (int) $row['id'] ?>/certificate"><?= $te('assets.cust_btn_certificate') ?></a>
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
                        <a class="ap-btn-sm" href="/asset/custody<?= $e(Ctx::queryString([...$baseQuery, 'page' => $result['page'] - 1])) ?>"><?= $te('common.previous') ?></a>
                    <?php endif; ?>
                    <?php if ($result['page'] < $result['total_pages']): ?>
                        <a class="ap-btn-sm" href="/asset/custody<?= $e(Ctx::queryString([...$baseQuery, 'page' => $result['page'] + 1])) ?>"><?= $te('common.next') ?></a>
                    <?php endif; ?>
                </div>
            </div>
        <?php endif; ?>
    <?php endif; ?>
</section>
