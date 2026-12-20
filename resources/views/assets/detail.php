<?php

declare(strict_types=1);

use App\Modules\Assets\Application\DTOs\AssetDashboardSnapshot as Snap;
use App\Modules\Assets\Domain\AssetStatusWorkflow;
use App\Modules\Assets\Domain\MaintenanceWorkflow;
use App\Platform\Calendar\EthiopianCalendar;
use App\Platform\I18n\Locale;
use App\Platform\I18n\Translator;
use App\Platform\Money\EtbMoney;

/**
 * A-04 Asset Details view.
 *
 * @var array<string, mixed> $asset
 * @var array<string, int> $metrics
 * @var ?string $endDateEc
 * @var list<array<string, mixed>> $events
 * @var list<array<string, mixed>> $requests
 * @var list<array<string, mixed>> $auditRows
 * @var list<array<string, mixed>> $allowedTransitions
 * @var list<string> $disposalMethods
 * @var bool $hasPendingDisposal
 * @var bool $canEdit
 * @var bool $canTransition
 * @var bool $canDispose
 * @var list<array<string, mixed>> $categories
 * @var list<array<string, mixed>> $locations
 * @var string $tab
 * @var string $panel
 * @var array<string, string> $errors
 * @var array<string, mixed> $formInput
 * @var string $qrPayload
 * @var string $createdEc
 * @var ?array{tone:string, message:string} $flash
 * @var string $csrfToken
 * @var string $iconSprite
 * @var callable(mixed): string $e
 */

$t = static fn (string $k, array $p = []): string => Translator::text($k, $p);
$te = static fn (string $k, array $p = []): string => Translator::e($k, $p);
$tm = static fn (string $msg): string => $e(Translator::message($msg));
$currency = $t('common.currency');
$locEra = static fn (?string $s): string => $s === null ? '—' : (Locale::isAmharic() ? str_replace('E.C.', 'ዓ.ም.', $s) : $s);
$lookup = static function (string $prefix, string $raw, ?string $fallback = null) use ($t): string {
    $key = $prefix . trim($raw);
    $resolved = $t($key);
    return $resolved !== $key ? $resolved : ($fallback ?? $raw);
};

$assetId = (int) $asset['id'];
$statusMeta = AssetStatusWorkflow::meta((string) $asset['status']);
$statusText = $lookup('assets.status_', (string) $asset['status'], $statusMeta['label']);
$depPct = $metrics['depreciated_percent'];
$val = static fn (string $key, mixed $fallback): string => (string) (array_key_exists($key, $formInput) ? $formInput[$key] : ($fallback ?? ''));
?>

<section class="ap-head">
    <div class="ap-head-main">
        <a class="ap-back-btn" href="/asset/register" aria-label="<?= $te('assets.back_to_register') ?>">
            <svg aria-hidden="true"><use href="<?= $iconSprite ?>#arrow-left"></use></svg>
        </a>
        <div>
            <div class="ap-title-row">
                <h1 class="ap-title"><?= $e($asset['name']) ?></h1>
                <span class="ap-code"><?= $e($asset['asset_number']) ?></span>
                <span class="ap-pill ap-pill-<?= $e($statusMeta['tone']) ?>"><?= $e($statusText) ?></span>
                <?php if ($asset['is_legacy']): ?>
                    <span class="ap-pill ap-pill-info"><?= $te('assets.legacy_badge') ?></span>
                <?php endif; ?>
            </div>
            <p class="ap-subtitle">
                <span class="ap-cat-tag">
                    <span class="ap-cat-dot <?= $e(Snap::colorClass((int) $asset['category_color'])) ?>" aria-hidden="true"></span>
                    <?= $e($asset['category_name']) ?>
                </span>
                · <?= $te('assets.entered_at', ['date' => $locEra($createdEc)]) ?>
                <?php if (!empty($asset['created_by_name'])): ?> <?= $te('assets.entered_by', ['name' => (string) $asset['created_by_name']]) ?><?php endif; ?>
            </p>
        </div>
    </div>
    <div class="ap-actions">
        <a class="ad-btn ad-btn-secondary" href="/asset/items/<?= $assetId ?>/label">
            <svg aria-hidden="true"><use href="<?= $iconSprite ?>#printer"></use></svg>
            <span><?= $te('assets.btn_print_label') ?></span>
        </a>
        <?php if ($canEdit): ?>
            <a class="ad-btn ad-btn-secondary" href="/asset/items/<?= $assetId ?>?panel=edit">
                <svg aria-hidden="true"><use href="<?= $iconSprite ?>#edit"></use></svg>
                <span><?= $te('assets.btn_edit_details') ?></span>
            </a>
        <?php endif; ?>
        <?php if ($canTransition && $allowedTransitions !== []): ?>
            <a class="ad-btn ad-btn-primary" href="/asset/items/<?= $assetId ?>?panel=status"><?= $te('assets.btn_change_status') ?></a>
        <?php endif; ?>
    </div>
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
                <?php foreach ($errors as $msg): ?>
                    <li><?= $tm((string) $msg) ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
    </div>
<?php endif; ?>

<section class="ap-kpi-band" aria-label="<?= $te('assets.detail_val_aria') ?>">
    <div class="ap-kpi-cell ap-kpi-hero">
        <span class="ap-kpi-label"><?= $te('assets.kpi_nbv') ?></span>
        <div class="ap-kpi-value">
            <?= $e(EtbMoney::ofMinor($metrics['nbv_cents'])->format()) ?><span class="ap-kpi-unit"><?= $e($currency) ?></span>
        </div>
        <span class="ap-kpi-sub"><?= $te('assets.dep_progress_sub', ['pct' => $depPct]) ?></span>
    </div>
    <div class="ap-kpi-cell">
        <span class="ap-kpi-label"><?= $te('assets.kpi_acq_cost') ?></span>
        <div class="ap-kpi-value">
            <?= $e(EtbMoney::ofMinor((int) $asset['acquisition_cost_cents'])->format()) ?><span class="ap-kpi-unit"><?= $e($currency) ?></span>
        </div>
        <span class="ap-kpi-sub"><?= $te('assets.acquired_sub', ['date' => EthiopianCalendar::formatStoredDate($asset['acquisition_date_ec'])]) ?></span>
    </div>
    <div class="ap-kpi-cell">
        <span class="ap-kpi-label"><?= $te('assets.reg_acc_dep') ?></span>
        <div class="ap-kpi-value">
            <?= $e(EtbMoney::ofMinor((int) $asset['accumulated_depreciation_cents'])->format()) ?><span class="ap-kpi-unit"><?= $e($currency) ?></span>
        </div>
        <span class="ap-kpi-sub"><?= $te('assets.residual_sub', ['amount' => EtbMoney::ofMinor((int) $asset['residual_value_cents'])->format()]) ?></span>
    </div>
    <div class="ap-kpi-cell ap-kpi-actions">
        <div class="ap-kpi-action-row">
            <a class="ap-btn-sm ap-btn-block" href="/asset/items/<?= $assetId ?>/label">
                <svg aria-hidden="true"><use href="<?= $iconSprite ?>#qr-code"></use></svg>
                <span><?= $te('assets.btn_qr_label') ?></span>
            </a>
            <?php if ($canEdit): ?>
                <a class="ap-btn-sm ap-btn-block" href="/asset/items/<?= $assetId ?>?panel=edit"><?= $te('common.edit') ?></a>
            <?php endif; ?>
        </div>
        <?php if ($canDispose): ?>
            <a class="ap-btn-sm ap-btn-danger ap-btn-block" href="/asset/items/<?= $assetId ?>?panel=dispose"><?= $te('assets.btn_request_disposal') ?></a>
        <?php elseif ($hasPendingDisposal): ?>
            <span class="ap-pill ap-pill-warn"><?= $te('assets.disposal_pending_pill') ?></span>
        <?php endif; ?>
    </div>
</section>

<!-- Inline action panels (strict CSP, zero JS modals) -->
<?php if ($panel === 'edit' && $canEdit): ?>
    <section class="ap-card ap-panel-card" aria-label="<?= $te('assets.edit_panel_title') ?>">
        <header class="ap-card-head">
            <div>
                <h2><?= $te('assets.edit_panel_title') ?></h2>
                <p><?= $te('assets.edit_panel_sub') ?></p>
            </div>
            <a class="ap-btn-sm" href="/asset/items/<?= $assetId ?>"><?= $te('common.cancel') ?></a>
        </header>
        <form method="post" action="/asset/items/<?= $assetId ?>" class="ap-card-pad">
            <input type="hidden" name="_csrf" value="<?= $e($csrfToken) ?>">
            <input type="hidden" name="action" value="update">
            <div class="ap-form-grid">
                <div class="ap-field ap-form-span-2">
                    <label class="ap-label" for="e-name"><?= $te('assets.field_asset_name') ?> <span class="ap-req">*</span></label>
                    <input id="e-name" type="text" name="name" value="<?= $e($val('name', $asset['name'])) ?>" class="ap-input ap-input-full" maxlength="180" required>
                </div>
                <div class="ap-field ap-form-span-2">
                    <label class="ap-label" for="e-description"><?= $te('assets.field_asset_description') ?></label>
                    <textarea id="e-description" name="description" class="ap-textarea ap-textarea-full" maxlength="500"><?= $e($val('description', $asset['description'] ?? '')) ?></textarea>
                </div>
                <div class="ap-field">
                    <label class="ap-label" for="e-cat"><?= $te('assets.col_category') ?> <span class="ap-req">*</span></label>
                    <select id="e-cat" name="category_id" class="ap-select ap-select-full" required>
                        <?php foreach ($categories as $cat): ?>
                            <option value="<?= (int) $cat['id'] ?>"<?= (string) $val('category_id', $asset['category_id']) === (string) $cat['id'] ? ' selected' : '' ?>>
                                <?= $e($cat['name']) ?><?= !$cat['is_active'] ? ' ' . $te('common.inactive_paren') : '' ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="ap-field">
                    <label class="ap-label" for="e-loc"><?= $te('assets.col_location') ?></label>
                    <select id="e-loc" name="location_id" class="ap-select ap-select-full">
                        <option value=""><?= $te('common.unassigned') ?></option>
                        <?php foreach ($locations as $loc): ?>
                            <option value="<?= (int) $loc['id'] ?>"<?= (string) $val('location_id', $asset['location_id'] ?? '') === (string) $loc['id'] ? ' selected' : '' ?>>
                                <?= $e($loc['path'] ?? $loc['name']) ?><?= !$loc['is_active'] ? ' ' . $te('common.inactive_paren') : '' ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="ap-field">
                    <label class="ap-label" for="e-cust"><?= $te('assets.field_custodian_name') ?></label>
                    <input id="e-cust" type="text" name="custodian_name" value="<?= $e($val('custodian_name', $asset['custodian_name'])) ?>" class="ap-input ap-input-full" maxlength="160">
                </div>
                <div class="ap-field">
                    <label class="ap-label" for="e-cond"><?= $te('assets.field_condition') ?></label>
                    <select id="e-cond" name="condition_label" class="ap-select ap-select-full">
                        <?php foreach (['', 'New', 'Good', 'Fair', 'Worn', 'Damaged'] as $c): ?>
                            <option value="<?= $e($c) ?>"<?= $val('condition_label', $asset['condition_label']) === $c ? ' selected' : '' ?>><?= $e($c !== '' ? $lookup('assets.cond_', $c) : '—') ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="ap-field">
                    <label class="ap-label" for="e-brand"><?= $te('assets.field_brand') ?></label>
                    <input id="e-brand" type="text" name="brand" value="<?= $e($val('brand', $asset['brand'])) ?>" class="ap-input ap-input-full" maxlength="120">
                </div>
                <div class="ap-field">
                    <label class="ap-label" for="e-model"><?= $te('assets.field_model') ?></label>
                    <input id="e-model" type="text" name="model" value="<?= $e($val('model', $asset['model'])) ?>" class="ap-input ap-input-full" maxlength="120">
                </div>
                <div class="ap-field">
                    <label class="ap-label" for="e-serial"><?= $te('assets.field_serial') ?></label>
                    <input id="e-serial" type="text" name="serial_number" value="<?= $e($val('serial_number', $asset['serial_number'])) ?>" class="ap-input ap-input-full" maxlength="120">
                </div>
                <div class="ap-field">
                    <label class="ap-label" for="e-supplier"><?= $te('assets.field_supplier_short') ?></label>
                    <input id="e-supplier" type="text" name="supplier_name" value="<?= $e($val('supplier_name', $asset['supplier_name'])) ?>" class="ap-input ap-input-full" maxlength="160">
                </div>
                <div class="ap-field">
                    <label class="ap-label" for="e-warranty"><?= $te('assets.field_warranty') ?></label>
                    <?php
                    $dpId = 'e-warranty';
                    $dpName = 'warranty_expiry_ec';
                    $dpValue = $val('warranty_expiry_ec', $asset['warranty_expiry_ec']);
                    $dpRequired = false;
                    $dpPlaceholder = $t('calendar.placeholder');
                    $dpDescribedBy = null;
                    $dpInputClass = 'ap-input ap-input-full';
                    require dirname(__DIR__) . '/components/ethiopian-datepicker.php';
                    ?>
                </div>
                <div class="ap-field">
                    <label class="ap-label" for="e-life"><?= $te('assets.field_useful_life') ?></label>
                    <input id="e-life" type="number" name="useful_life_months" value="<?= $e($val('useful_life_months', $asset['useful_life_months'])) ?>" min="1" max="1200" class="ap-input ap-input-full">
                </div>
                <div class="ap-field ap-form-span-2">
                    <label class="ap-label" for="e-notes"><?= $te('common.notes') ?></label>
                    <textarea id="e-notes" name="notes" class="ap-textarea ap-textarea-full" maxlength="2000"><?= $e($val('notes', $asset['notes'])) ?></textarea>
                </div>
            </div>
            <div class="ap-actions ap-mt-16">
                <button type="submit" class="ad-btn ad-btn-primary"><?= $te('common.save_changes') ?></button>
                <a class="ad-btn ad-btn-secondary" href="/asset/items/<?= $assetId ?>"><?= $te('common.cancel') ?></a>
            </div>
        </form>
    </section>
<?php elseif ($panel === 'status' && $canTransition && $allowedTransitions !== []): ?>
    <section class="ap-card ap-panel-card" aria-label="<?= $te('assets.status_panel_title') ?>">
        <header class="ap-card-head">
            <div>
                <h2><?= $te('assets.status_panel_title') ?></h2>
                <p><?= $te('assets.status_panel_sub_before') ?> <strong><?= $e($statusText) ?></strong> <?= $te('assets.status_panel_sub_after') ?></p>
            </div>
            <a class="ap-btn-sm" href="/asset/items/<?= $assetId ?>"><?= $te('common.cancel') ?></a>
        </header>
        <form method="post" action="/asset/items/<?= $assetId ?>" class="ap-card-pad">
            <input type="hidden" name="_csrf" value="<?= $e($csrfToken) ?>">
            <input type="hidden" name="action" value="transition">
            <div class="ap-form-grid">
                <div class="ap-field">
                    <label class="ap-label" for="s-tr"><?= $te('assets.field_transition') ?> <span class="ap-req">*</span></label>
                    <select id="s-tr" name="transition" class="ap-select ap-select-full" required>
                        <?php foreach ($allowedTransitions as $tr): ?>
                            <option value="<?= $e($tr['name']) ?>"<?= $val('transition', '') === $tr['name'] ? ' selected' : '' ?>>
                                <?= $e($lookup('assets.tr_', (string) $tr['name'], (string) $tr['label'])) ?><?= $tr['requires_note'] ? ' ' . $te('assets.reason_required_paren') : '' ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="ap-field ap-form-span-2">
                    <label class="ap-label" for="s-note"><?= $te('assets.field_reason_note') ?></label>
                    <textarea id="s-note" name="note" class="ap-textarea ap-textarea-full" maxlength="500" placeholder="<?= $te('assets.ph_transition_note') ?>"><?= $e($val('note', '')) ?></textarea>
                </div>
            </div>
            <div class="ap-actions ap-mt-16">
                <button type="submit" class="ad-btn ad-btn-primary"><?= $te('assets.btn_confirm_status') ?></button>
                <a class="ad-btn ad-btn-secondary" href="/asset/items/<?= $assetId ?>"><?= $te('common.cancel') ?></a>
            </div>
        </form>
    </section>
<?php elseif ($panel === 'dispose' && $canDispose): ?>
    <section class="ap-card ap-panel-card" aria-label="<?= $te('assets.dispose_panel_title') ?>">
        <header class="ap-card-head">
            <div>
                <h2><?= $te('assets.dispose_panel_title') ?></h2>
                <p><?= $te('assets.dispose_panel_sub_before') ?> <code>DSP-</code> <?= $te('assets.dispose_panel_sub_after') ?></p>
            </div>
            <a class="ap-btn-sm" href="/asset/items/<?= $assetId ?>"><?= $te('common.cancel') ?></a>
        </header>
        <form method="post" action="/asset/items/<?= $assetId ?>" class="ap-card-pad">
            <input type="hidden" name="_csrf" value="<?= $e($csrfToken) ?>">
            <input type="hidden" name="action" value="request_disposal">
            <div class="ap-form-grid">
                <div class="ap-field">
                    <label class="ap-label" for="d-method"><?= $te('assets.field_disposal_method') ?> <span class="ap-req">*</span></label>
                    <select id="d-method" name="disposal_method" class="ap-select ap-select-full" required>
                        <option value=""><?= $te('assets.select_method') ?></option>
                        <?php foreach ($disposalMethods as $m): ?>
                            <option value="<?= $e($m) ?>"<?= $val('disposal_method', '') === $m ? ' selected' : '' ?>><?= $e($lookup('assets.disp_', $m)) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="ap-field ap-form-span-2">
                    <label class="ap-label" for="d-reason"><?= $te('assets.field_justification') ?> <span class="ap-req">*</span></label>
                    <textarea id="d-reason" name="reason" class="ap-textarea ap-textarea-full" maxlength="2000" required placeholder="<?= $te('assets.ph_justification') ?>"><?= $e($val('reason', '')) ?></textarea>
                </div>
            </div>
            <div class="ap-actions ap-mt-16">
                <button type="submit" class="ad-btn ad-btn-primary"><?= $te('assets.btn_submit_disposal') ?></button>
                <a class="ad-btn ad-btn-secondary" href="/asset/items/<?= $assetId ?>"><?= $te('common.cancel') ?></a>
            </div>
        </form>
    </section>
<?php endif; ?>

<?php
$showCustodyTab = (bool) ($canViewCustody ?? true);
$showMaintenanceTab = (bool) ($canViewMaintenance ?? true);
$showAuditTab = (bool) ($canViewAudit ?? true);
$showApprovalsLink = (bool) ($canViewApprovals ?? true);
?>
<nav class="ap-tabs" aria-label="<?= $te('assets.tabs_aria') ?>">
    <a class="ap-tab<?= $tab === 'overview' ? ' is-active' : '' ?>" href="/asset/items/<?= $assetId ?>"><?= $te('assets.tab_overview') ?></a>
    <?php if ($showCustodyTab): ?>
    <a class="ap-tab<?= $tab === 'custody' ? ' is-active' : '' ?>" href="/asset/items/<?= $assetId ?>?tab=custody">
        <?= $te('assets.tab_custody') ?> <span class="ap-tab-count"><?= count($custodyRecords ?? []) ?></span>
    </a>
    <?php endif; ?>
    <?php if ($showMaintenanceTab): ?>
    <a class="ap-tab<?= $tab === 'maintenance' ? ' is-active' : '' ?>" href="/asset/items/<?= $assetId ?>?tab=maintenance">
        <?= $te('assets.tab_maintenance') ?> <span class="ap-tab-count"><?= count($maintenanceRecords ?? []) ?></span>
    </a>
    <?php endif; ?>
    <?php if (!empty($canViewDocuments)): ?>
    <a class="ap-tab<?= $tab === 'documents' ? ' is-active' : '' ?>" href="/asset/items/<?= $assetId ?>?tab=documents">
        <?= $te('assets.tab_documents') ?> <span class="ap-tab-count"><?= (int) ($documentCount ?? 0) ?></span>
    </a>
    <?php endif; ?>
    <a class="ap-tab<?= $tab === 'history' ? ' is-active' : '' ?>" href="/asset/items/<?= $assetId ?>?tab=history">
        <?= $te('assets.tab_history') ?> <span class="ap-tab-count"><?= count($events) ?></span>
    </a>
    <?php if ($showAuditTab): ?>
    <a class="ap-tab<?= $tab === 'audit' ? ' is-active' : '' ?>" href="/asset/items/<?= $assetId ?>?tab=audit">
        <?= $te('assets.tab_audit') ?> <span class="ap-tab-count"><?= count($auditRows) ?></span>
    </a>
    <?php endif; ?>
    <a class="ap-tab<?= $tab === 'label' ? ' is-active' : '' ?>" href="/asset/items/<?= $assetId ?>?tab=label"><?= $te('assets.tab_label') ?></a>
</nav>

<?php if ($tab === 'custody'): ?>
    <?php $cRows = $custodyRecords ?? []; $retQs = rawurlencode('/asset/items/' . $assetId . '?tab=custody'); ?>
    <section class="ap-card">
        <header class="ap-card-head">
            <div>
                <h2><?= $te('assets.cust_title') ?></h2>
                <p><?= $te('assets.cust_immutable_note') ?></p>
            </div>
            <?php if (!empty($canCustody)): ?>
                <div class="ap-row-actions">
                    <a class="ap-btn-sm" href="/asset/custody?panel=assign&amp;asset_id=<?= $assetId ?>&amp;return_to=<?= $retQs ?>"><?= $te('assets.cust_type_assign') ?></a>
                    <a class="ap-btn-sm" href="/asset/custody?panel=transfer&amp;asset_id=<?= $assetId ?>&amp;return_to=<?= $retQs ?>"><?= $te('assets.cust_type_transfer') ?></a>
                    <a class="ap-btn-sm" href="/asset/custody?panel=return&amp;asset_id=<?= $assetId ?>&amp;return_to=<?= $retQs ?>"><?= $te('assets.cust_type_return') ?></a>
                </div>
            <?php endif; ?>
        </header>
        <?php if ($cRows === []): ?>
            <div class="ap-card-pad"><p class="ap-note-muted"><?= $te('assets.cust_empty_asset') ?></p></div>
        <?php else: ?>
            <div class="ap-table-wrap">
                <table class="ap-table">
                    <thead>
                        <tr>
                            <th><?= $te('assets.col_ref') ?></th>
                            <th><?= $te('common.type') ?></th>
                            <th><?= $te('assets.cust_col_movement') ?></th>
                            <th><?= $te('assets.cust_col_date') ?></th>
                            <th><?= $te('assets.field_condition') ?></th>
                            <th><?= $te('assets.cust_col_ack') ?></th>
                            <?php if (!empty($canViewCustody)): ?><th><?= $te('common.actions') ?></th><?php endif; ?>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($cRows as $cr): ?>
                            <?php
                            $cTone = $cr['action_type'] === 'assign' ? 'ok' : ($cr['action_type'] === 'transfer' ? 'info' : 'muted');
                            $fromP = $cr['from_custodian_name'] ?? $cr['from_location_name'] ?? $t('common.unassigned');
                            $toP = $cr['to_custodian_name'] ?? $cr['to_location_name'] ?? $t('common.unassigned');
                            ?>
                            <tr>
                                <td>
                                    <?php if (!empty($canViewCustody)): ?>
                                        <a class="ap-code-link" href="/asset/custody/<?= (int) $cr['id'] ?>/certificate"><span class="ap-code"><?= $e($cr['reference_code']) ?></span></a>
                                    <?php else: ?>
                                        <span class="ap-code"><?= $e($cr['reference_code']) ?></span>
                                    <?php endif; ?>
                                </td>
                                <td><span class="ap-pill ap-pill-<?= $cTone ?>"><?= $e($lookup('assets.cust_type_', (string) $cr['action_type'])) ?></span></td>
                                <td>
                                    <?= $e($fromP) ?> → <strong><?= $e($toP) ?></strong>
                                    <?php if (!empty($cr['reason'])): ?><div class="ap-item-sub"><?= $e($cr['reason']) ?></div><?php endif; ?>
                                </td>
                                <td><?= $e(EthiopianCalendar::formatStoredDate((string) $cr['handover_date_ec'])) ?></td>
                                <td><?= $e($lookup('assets.cond_', (string) $cr['condition_label'])) ?></td>
                                <td><?= !empty($cr['acknowledged_by']) ? $e($cr['acknowledged_by']) : $te('assets.cust_ack_pending') ?></td>
                                <?php if (!empty($canViewCustody)): ?>
                                    <td><a class="ap-btn-sm" href="/asset/custody/<?= (int) $cr['id'] ?>/certificate"><?= $te('assets.cust_btn_certificate') ?></a></td>
                                <?php endif; ?>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>
<?php elseif ($tab === 'maintenance'): ?>
    <?php $mRows = $maintenanceRecords ?? []; $retQs = rawurlencode('/asset/items/' . $assetId . '?tab=maintenance'); ?>
    <section class="ap-card">
        <header class="ap-card-head">
            <div>
                <h2><?= $te('assets.mnt_title') ?></h2>
                <p><?= $te('assets.mnt_subtitle') ?></p>
            </div>
            <?php if (!empty($canMaintenance)): ?>
                <a class="ap-btn-sm" href="/asset/maintenance?panel=create&amp;asset_id=<?= $assetId ?>&amp;return_to=<?= $retQs ?>"><?= $te('assets.mnt_btn_new') ?></a>
            <?php endif; ?>
        </header>
        <?php if ($mRows === []): ?>
            <div class="ap-card-pad"><p class="ap-note-muted"><?= $te('assets.mnt_empty_asset') ?></p></div>
        <?php else: ?>
            <div class="ap-table-wrap">
                <table class="ap-table">
                    <thead>
                        <tr>
                            <th><?= $te('assets.col_ref') ?></th>
                            <th><?= $te('assets.mnt_col_work') ?></th>
                            <th><?= $te('assets.mnt_field_priority') ?></th>
                            <th><?= $te('common.status') ?></th>
                            <th class="ap-num"><?= $te('assets.mnt_col_cost') ?></th>
                            <th><?= $te('common.actions') ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($mRows as $mr): ?>
                            <?php
                            $ms = MaintenanceWorkflow::statusMeta((string) $mr['status']);
                            $mp = MaintenanceWorkflow::priorityMeta((string) $mr['priority']);
                            $mc = $mr['actual_cost_cents'] ?? $mr['estimated_cost_cents'];
                            ?>
                            <tr>
                                <td>
                                    <span class="ap-code"><?= $e($mr['reference_code']) ?></span>
                                    <div class="ap-item-sub"><?= $e(EthiopianCalendar::formatStoredDate((string) $mr['reported_date_ec'])) ?></div>
                                </td>
                                <td><strong><?= $e($mr['title']) ?></strong></td>
                                <td><span class="ap-pill ap-pill-<?= $e($mp['tone']) ?>"><?= $e($lookup('assets.mnt_pri_', (string) $mr['priority'])) ?></span></td>
                                <td><span class="ap-pill ap-pill-<?= $e($ms['tone']) ?>"><?= $e($lookup('assets.mnt_status_', (string) $mr['status'])) ?></span></td>
                                <td class="ap-num"><?= $mc !== null ? $e(EtbMoney::ofMinor((int) $mc)->format()) . ' ' . $e($currency) : '—' ?></td>
                                <td><a class="ap-btn-sm" href="/asset/maintenance?panel=manage&amp;id=<?= (int) $mr['id'] ?>"><?= $te('common.view') ?></a></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>
<?php elseif ($tab === 'documents' && !empty($canViewDocuments)): ?>
    <?php
    $docEntityType = 'asset';
    $docEntityId = $assetId;
    $docReturnTo = '/asset/items/' . $assetId . '?tab=documents';
    $docItems = $assetDocuments ?? [];
    $docCanUpload = !empty($canUploadDocuments);
    $docCanDelete = !empty($canDeleteDocuments);
    $docLocked = !empty($documentsLocked);
    $docTopMargin = false;
    require dirname(__DIR__) . '/components/documents-panel.php';
    ?>
<?php elseif ($tab === 'history'): ?>
    <section class="ap-card">
        <header class="ap-card-head">
            <div>
                <h2><?= $te('assets.history_title') ?></h2>
                <p><?= $te('assets.history_sub', ['code' => (string) $asset['asset_number']]) ?></p>
            </div>
        </header>
        <div class="ap-card-pad">
            <?php if ($events === []): ?>
                <p class="ap-note-muted"><?= $te('assets.history_empty') ?></p>
            <?php else: ?>
                <ul class="ap-timeline">
                    <?php foreach ($events as $ev): ?>
                        <li>
                            <span class="ap-tl-dot" aria-hidden="true"></span>
                            <div>
                                <div class="ap-tl-title"><?= $tm((string) $ev['title']) ?></div>
                                <div class="ap-tl-meta">
                                    <?= $e(EthiopianCalendar::formatUtcTimestamp((string) $ev['occurred_at'], true)) ?>
                                    <?php if (!empty($ev['actor_name'])): ?> · <?= $e($ev['actor_name']) ?><?php endif; ?>
                                    <?php if (!empty($ev['reference_code'])): ?> · <?= $te('assets.ref_colon') ?> <code><?= $e($ev['reference_code']) ?></code><?php endif; ?>
                                </div>
                            </div>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </div>
    </section>
<?php elseif ($tab === 'audit'): ?>
    <section class="ap-card">
        <header class="ap-card-head">
            <div>
                <h2><?= $te('assets.audit_title') ?></h2>
                <p><?= $te('assets.audit_sub', ['code' => (string) $asset['asset_number']]) ?></p>
            </div>
            <a class="ap-btn-sm" href="/asset/audit?q=<?= rawurlencode((string) $asset['asset_number']) ?>&amp;module=assets"><?= $te('assets.audit_open_viewer') ?></a>
        </header>
        <?php if ($auditRows === []): ?>
            <div class="ap-card-pad"><p class="ap-note-muted"><?= $te('assets.audit_empty') ?></p></div>
        <?php else: ?>
            <div class="ap-table-wrap">
                <table class="ap-table">
                    <thead>
                        <tr>
                            <th><?= $te('assets.col_timestamp_ec') ?></th>
                            <th><?= $te('assets.col_actor') ?></th>
                            <th><?= $te('assets.col_operation') ?></th>
                            <th><?= $te('assets.col_summary') ?></th>
                            <th><?= $te('assets.col_outcome') ?></th>
                            <th><?= $te('common.actions') ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($auditRows as $ar): ?>
                            <tr>
                                <td><?= $e(EthiopianCalendar::formatUtcTimestamp((string) $ar['occurred_at'], true)) ?></td>
                                <td><?= $e($ar['actor_name']) ?></td>
                                <td><span class="ap-code"><?= $e($ar['operation']) ?></span></td>
                                <td><?= $tm((string) $ar['summary']) ?></td>
                                <td><span class="ap-pill ap-pill-<?= $ar['outcome'] === 'success' ? 'ok' : 'danger' ?>"><?= $e($lookup('common.outcome_', (string) $ar['outcome'])) ?></span></td>
                                <td><a class="ap-btn-sm" href="/asset/audit?inspect=<?= (int) $ar['id'] ?>"><?= $te('assets.audit_inspect') ?></a></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>
<?php elseif ($tab === 'label'): ?>
    <section class="ap-card ap-card-pad">
        <div class="ap-qr-preview">
            <img class="ap-qr-img" src="/asset/items/<?= $assetId ?>/qr.svg" alt="<?= $te('assets.qr_alt', ['code' => (string) $asset['asset_number']]) ?>" width="148" height="148">
            <span class="ap-code"><?= $e($qrPayload) ?></span>
            <p class="ap-note-muted"><?= $te('assets.qr_payload_note') ?></p>
            <div class="ap-actions">
                <a class="ad-btn ad-btn-primary" href="/asset/items/<?= $assetId ?>/label"><?= $te('assets.btn_open_label') ?></a>
                <a class="ad-btn ad-btn-secondary" href="/asset/items/<?= $assetId ?>/qr.svg" download="<?= $e($asset['asset_number']) ?>-qr.svg"><?= $te('assets.btn_download_svg') ?></a>
            </div>
        </div>
    </section>
<?php else: ?>
    <div class="ap-detail-grid">
        <div>
            <section class="ap-card">
                <header class="ap-card-head">
                    <h2><?= $te('assets.identity_card_title') ?></h2>
                </header>
                <div class="ap-card-pad">
                    <dl class="ap-dl">
                        <div><dt><?= $te('assets.asset_code') ?></dt><dd><span class="ap-code"><?= $e($asset['asset_number']) ?></span></dd></div>
                        <div><dt><?= $te('assets.col_category') ?></dt><dd><?= $e($asset['category_name']) ?> (<?= $e($asset['category_code']) ?>)</dd></div>
                        <?php if (!empty($asset['description'])): ?>
                            <div class="ap-dl-span"><dt><?= $te('assets.field_asset_description') ?></dt><dd><?= nl2br($e($asset['description']), false) ?></dd></div>
                        <?php endif; ?>
                        <div><dt><?= $te('assets.field_brand') ?></dt><dd><?= $e($asset['brand'] ?? '—') ?></dd></div>
                        <div><dt><?= $te('assets.field_model') ?></dt><dd><?= $e($asset['model'] ?? '—') ?></dd></div>
                        <div><dt><?= $te('assets.field_serial') ?></dt><dd><?= $e($asset['serial_number'] ?? '—') ?></dd></div>
                        <div><dt><?= $te('assets.field_condition') ?></dt><dd><?= !empty($asset['condition_label']) ? $e($lookup('assets.cond_', (string) $asset['condition_label'])) : '—' ?></dd></div>
                        <div><dt><?= $te('assets.field_supplier_short') ?></dt><dd><?= $e($asset['supplier_name'] ?? '—') ?></dd></div>
                        <div><dt><?= $te('assets.source_reference') ?></dt><dd><?= $e($asset['source_reference'] ?? $lookup('assets.source_type_', (string) ($asset['source_type'] ?? 'manual'), ucfirst((string) ($asset['source_type'] ?? 'manual')))) ?></dd></div>
                        <div><dt><?= $te('assets.field_acq_date') ?></dt><dd><?= $e(EthiopianCalendar::formatStoredDate($asset['acquisition_date_ec'])) ?></dd></div>
                        <div><dt><?= $te('assets.field_warranty') ?></dt><dd><?= $e(EthiopianCalendar::formatStoredDate($asset['warranty_expiry_ec'])) ?></dd></div>
                        <?php if (!empty($asset['notes'])): ?>
                            <div class="ap-dl-span"><dt><?= $te('common.notes') ?></dt><dd><?= nl2br($e($asset['notes']), false) ?></dd></div>
                        <?php endif; ?>
                    </dl>
                </div>
            </section>

            <section class="ap-card">
                <header class="ap-card-head">
                    <div>
                        <h2><?= $te('assets.dep_card_title') ?></h2>
                        <p><?= $te('assets.dep_card_sub') ?></p>
                    </div>
                    <span class="ap-pill ap-pill-muted">
                        <?= $te($asset['depreciation_method'] === 'straight_line' ? 'assets.dep_straight_line' : 'assets.dep_none') ?>
                    </span>
                </header>
                <div class="ap-card-pad">
                    <div class="ap-rank-top">
                        <span><?= $te('assets.dep_recorded_progress') ?></span>
                        <strong><?= $depPct ?>%</strong>
                    </div>
                    <div class="ap-bar-track" role="progressbar" aria-valuenow="<?= $depPct ?>" aria-valuemin="0" aria-valuemax="100">
                        <div class="ap-bar-fill <?= $e(Snap::widthClass($depPct, 100)) ?>"></div>
                    </div>
                    <div class="ap-dep-grid">
                        <div class="ap-dep-box">
                            <small><?= $te('assets.useful_life_label') ?></small>
                            <strong><?= !empty($asset['useful_life_months']) ? $te('common.months_full', ['count' => number_format((int) $asset['useful_life_months'])]) : $te('common.not_set') ?></strong>
                        </div>
                        <div class="ap-dep-box">
                            <small><?= $te('assets.monthly_charge') ?></small>
                            <strong><?= $e(EtbMoney::ofMinor($metrics['monthly_cents'])->format()) ?> <?= $e($currency) ?></strong>
                        </div>
                        <div class="ap-dep-box">
                            <small><?= $te('assets.annual_charge') ?></small>
                            <strong><?= $e(EtbMoney::ofMinor($metrics['annual_cents'])->format()) ?> <?= $e($currency) ?></strong>
                        </div>
                        <div class="ap-dep-box">
                            <small><?= $te('assets.depreciable_base') ?></small>
                            <strong><?= $e(EtbMoney::ofMinor($metrics['depreciable_cents'])->format()) ?> <?= $e($currency) ?></strong>
                        </div>
                        <div class="ap-dep-box">
                            <small><?= $te('assets.remaining_dep') ?></small>
                            <strong><?= $e(EtbMoney::ofMinor($metrics['remaining_cents'])->format()) ?> <?= $e($currency) ?></strong>
                        </div>
                        <div class="ap-dep-box">
                            <small><?= $te('assets.est_end_life') ?></small>
                            <strong><?= $e($locEra($endDateEc)) ?></strong>
                        </div>
                    </div>
                </div>
            </section>
        </div>

        <div>
            <section class="ap-card">
                <header class="ap-card-head"><h2><?= $te('assets.custody_card_title') ?></h2></header>
                <div class="ap-card-pad">
                    <dl class="ap-dl">
                        <div class="ap-dl-span">
                            <dt><?= $te('assets.col_location') ?></dt>
                            <dd>
                                <?php if (!empty($asset['location_id'])): ?>
                                    <?php if (!empty($canViewLocations)): ?>
                                        <a href="/asset/locations/<?= (int) $asset['location_id'] ?>"><?= $e($asset['location_name']) ?></a>
                                    <?php else: ?>
                                        <a href="/asset/register?location=<?= (int) $asset['location_id'] ?>"><?= $e($asset['location_name']) ?></a>
                                    <?php endif; ?>
                                    <span class="ap-note-muted">(<?= $e($asset['location_code']) ?>)</span>
                                <?php else: ?>
                                    <?= $te('common.unassigned') ?>
                                <?php endif; ?>
                            </dd>
                        </div>
                        <div class="ap-dl-span">
                            <dt><?= $te('assets.current_custodian') ?></dt>
                            <dd><?= $e($asset['custodian_name'] ?? $t('common.unassigned')) ?></dd>
                        </div>
                    </dl>
                    <?php if (!empty($canCustody) || !empty($canMaintenance)): ?>
                        <div class="ap-row-actions ap-mt-12">
                            <?php if (!empty($canCustody)): ?>
                                <a class="ap-btn-sm" href="/asset/custody?panel=<?= !empty($asset['custodian_name']) ? 'transfer' : 'assign' ?>&amp;asset_id=<?= $assetId ?>"><?= $te(!empty($asset['custodian_name']) ? 'assets.cust_type_transfer' : 'assets.cust_type_assign') ?></a>
                                <?php if (!empty($asset['custodian_name'])): ?>
                                    <a class="ap-btn-sm" href="/asset/custody?panel=return&amp;asset_id=<?= $assetId ?>"><?= $te('assets.cust_type_return') ?></a>
                                <?php endif; ?>
                            <?php endif; ?>
                            <?php if (!empty($canMaintenance)): ?>
                                <a class="ap-btn-sm" href="/asset/maintenance?panel=create&amp;asset_id=<?= $assetId ?>"><?= $te('assets.mnt_btn_new') ?></a>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>
                </div>
            </section>

            <section class="ap-card">
                <header class="ap-card-head"><h2><?= $te('assets.qr_card_title') ?></h2></header>
                <div class="ap-card-pad">
                    <div class="ap-qr-preview">
                        <img class="ap-qr-img" src="/asset/items/<?= $assetId ?>/qr.svg" alt="<?= $te('assets.qr_alt', ['code' => (string) $asset['asset_number']]) ?>" width="148" height="148">
                        <span class="ap-code"><?= $e($qrPayload) ?></span>
                        <a class="ap-btn-sm" href="/asset/items/<?= $assetId ?>/label"><?= $te('assets.btn_open_label') ?></a>
                    </div>
                </div>
            </section>

            <?php if ($requests !== []): ?>
                <section class="ap-card">
                    <header class="ap-card-head"><h2><?= $te('assets.linked_requests_title') ?></h2></header>
                    <div class="ap-card-pad">
                        <ul class="ap-timeline">
                            <?php foreach ($requests as $req): ?>
                                <li>
                                    <span class="ap-tl-dot" aria-hidden="true"></span>
                                    <div>
                                        <div class="ap-tl-title">
                                            <?php if ($showApprovalsLink): ?>
                                                <a class="ap-code-link" href="/asset/approvals?panel=decide&amp;id=<?= (int) $req['id'] ?>&amp;status=all"><span class="ap-code"><?= $e($req['reference_code']) ?></span></a>
                                            <?php else: ?>
                                                <span class="ap-code"><?= $e($req['reference_code']) ?></span>
                                            <?php endif; ?>
                                            <span class="ap-pill ap-pill-<?= $req['status'] === 'pending' ? 'warn' : ($req['status'] === 'approved' ? 'ok' : ($req['status'] === 'rejected' ? 'danger' : 'muted')) ?>"><?= $e($lookup('assets.req_status_', (string) $req['status'], ucfirst((string) $req['status']))) ?></span>
                                        </div>
                                        <div class="ap-tl-meta"><?= $e($req['summary'] ?? $req['title']) ?></div>
                                        <div class="ap-tl-meta"><?= $e(EthiopianCalendar::formatUtcTimestamp((string) $req['submitted_at'], true)) ?></div>
                                    </div>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                </section>
            <?php endif; ?>
        </div>
    </div>
<?php endif; ?>
