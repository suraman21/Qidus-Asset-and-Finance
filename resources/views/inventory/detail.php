<?php

declare(strict_types=1);

use App\Platform\I18n\Translator;
use App\Platform\Units\UnitCatalog;

/**
 * Inventory item detail: stock by location, unit conversions, metadata edit,
 * open reusable issues, recent movements, and audit history (PRD INV-01).
 *
 * @var array<string, mixed> $item
 * @var list<array<string, mixed>> $balances
 * @var list<array<string, mixed>> $conversions
 * @var list<array<string, mixed>> $openIssues
 * @var list<array<string, mixed>> $recentMovements
 * @var list<array<string, mixed>> $auditEvents
 * @var list<array<string, mixed>> $categories
 * @var list<array<string, mixed>> $locations
 * @var string $panel
 * @var array<string, mixed> $formInput
 * @var array<string, string> $errors
 * @var array<string, string> $convErrors
 * @var ?array{tone:string, message:string} $flash
 * @var string $csrfToken
 * @var string $iconSprite
 * @var callable(mixed): string $e
 * @var bool $canEdit
 * @var bool $canDeactivate
 * @var bool $canReceive
 * @var bool $canIssue
 * @var bool $canReturn
 * @var bool $canAdjust
 * @var bool $canViewMovements
 * @var bool $canViewAudit
 */

$t = static fn (string $k, array $p = []): string => Translator::text($k, $p);
$te = static fn (string $k, array $p = []): string => Translator::e($k, $p);
$tm = static fn (string $msg): string => $e(Translator::message($msg));
$val = static fn (string $k, mixed $fb = ''): string => (string) (array_key_exists($k, $formInput) ? $formInput[$k] : ($fb ?? ''));

$itemId = (int) $item['id'];
$baseUnit = (string) $item['base_unit'];
$unitSym = UnitCatalog::symbol($baseUnit);
$isActive = (bool) $item['is_active'];
$isReusable = (string) $item['item_type'] === 'reusable';
$hasMovements = (int) ($item['movement_count'] ?? 0) > 0;
$convMessages = array_filter($convErrors, static fn (string $k): bool => !str_starts_with($k, '_'), ARRAY_FILTER_USE_KEY);
?>

<section class="ap-head">
    <div class="ap-head-main">
        <div>
            <h1 class="ap-title"><?= $e($item['name']) ?></h1>
            <p class="ap-subtitle">
                <code><?= $e($item['item_code']) ?></code>
                <?php if (!empty($item['sku'])): ?> · SKU <?= $e($item['sku']) ?><?php endif; ?>
                · <span class="ap-pill ap-pill-<?= $isReusable ? 'info' : 'muted' ?>"><?= $te('inventory.type_' . (string) $item['item_type']) ?></span>
                · <span class="ap-pill ap-pill-<?= $isActive ? 'ok' : 'muted' ?>"><?= $te($isActive ? 'common.active' : 'common.inactive') ?></span>
            </p>
        </div>
    </div>
    <div class="ap-actions">
        <a class="ad-btn ad-btn-secondary" href="/asset/inventory"><?= $te('inventory.back_to_catalogue') ?></a>
        <?php if ($isActive && $canReceive): ?>
            <a class="ad-btn ad-btn-secondary" href="/asset/inventory/movements?panel=receive&amp;item_id=<?= $itemId ?>"><?= $te('inventory.btn_receive_stock') ?></a>
        <?php endif; ?>
        <?php if ($isActive && $canIssue): ?>
            <a class="ad-btn ad-btn-secondary" href="/asset/inventory/movements?panel=issue&amp;item_id=<?= $itemId ?>"><?= $te('inventory.btn_issue_stock') ?></a>
        <?php endif; ?>
        <?php if ($canAdjust): ?>
            <a class="ad-btn ad-btn-secondary" href="/asset/inventory/adjustments?panel=create&amp;item_id=<?= $itemId ?>"><?= $te('inventory.btn_request_adjustment') ?></a>
        <?php endif; ?>
        <?php if ($canEdit): ?>
            <a class="ad-btn ad-btn-primary" href="/asset/inventory/items/<?= $itemId ?>?panel=edit"><?= $te('inventory.btn_edit_metadata') ?></a>
        <?php endif; ?>
    </div>
</section>

<?php if ($flash !== null): ?>
    <div class="ap-flash ap-flash-<?= $e($flash['tone']) ?>" role="status">
        <svg aria-hidden="true"><use href="<?= $iconSprite ?>#<?= $flash['tone'] === 'ok' ? 'check-circle' : 'alert' ?>"></use></svg>
        <div><?= $tm($flash['message']) ?></div>
    </div>
<?php endif; ?>

<?php if ($errors !== [] || $convMessages !== []): ?>
    <div class="ap-flash ap-flash-danger" role="alert">
        <svg aria-hidden="true"><use href="<?= $iconSprite ?>#alert"></use></svg>
        <div>
            <ul class="ap-flash-list">
                <?php foreach (array_merge(array_values($errors), array_values($convMessages)) as $msg): ?>
                    <li><?= $tm((string) $msg) ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
    </div>
<?php endif; ?>

<?php if ($panel === 'edit' && $canEdit): ?>
    <section class="ap-card ap-panel-card" aria-label="<?= $te('inventory.panel_edit_item') ?>">
        <header class="ap-card-head">
            <div>
                <h2><?= $te('inventory.panel_edit_item') ?></h2>
                <p><?= $te('inventory.no_direct_qty_note') ?></p>
            </div>
            <a class="ap-btn-sm" href="/asset/inventory/items/<?= $itemId ?>"><?= $te('common.cancel') ?></a>
        </header>
        <form method="post" action="/asset/inventory/items/<?= $itemId ?>" class="ap-card-pad">
            <input type="hidden" name="_csrf" value="<?= $e($csrfToken) ?>">
            <input type="hidden" name="action" value="update_item">
            <div class="ap-form-grid ap-form-grid-3">
                <div class="ap-field ap-form-span-2">
                    <label class="ap-label" for="ed-name"><?= $te('inventory.col_name') ?> <span class="ap-req">*</span></label>
                    <input id="ed-name" type="text" name="name" value="<?= $e($val('name')) ?>" class="ap-input ap-input-full" maxlength="180" required>
                </div>
                <div class="ap-field">
                    <label class="ap-label" for="ed-sku"><?= $te('inventory.col_sku') ?></label>
                    <input id="ed-sku" type="text" name="sku" value="<?= $e($val('sku')) ?>" class="ap-input ap-input-full" maxlength="60">
                </div>
                <div class="ap-field">
                    <label class="ap-label" for="ed-type"><?= $te('inventory.field_tracking_type') ?></label>
                    <select id="ed-type" name="item_type" class="ap-select ap-select-full"<?= $hasMovements ? ' disabled' : '' ?>>
                        <option value="consumable"<?= $val('item_type') === 'consumable' ? ' selected' : '' ?>><?= $te('inventory.type_consumable') ?></option>
                        <option value="reusable"<?= $val('item_type') === 'reusable' ? ' selected' : '' ?>><?= $te('inventory.type_reusable') ?></option>
                    </select>
                </div>
                <div class="ap-field">
                    <label class="ap-label" for="ed-unit"><?= $te('inventory.field_base_unit') ?></label>
                    <select id="ed-unit" name="base_unit" class="ap-select ap-select-full"<?= $hasMovements ? ' disabled' : '' ?>>
                        <?php foreach (UnitCatalog::UNITS as $uCode => $uMeta): ?>
                            <option value="<?= $e($uCode) ?>"<?= $val('base_unit') === $uCode ? ' selected' : '' ?>>
                                <?= $e($t($uMeta['label_key']) . ' (' . $uMeta['symbol'] . ')') ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="ap-field">
                    <label class="ap-label" for="ed-min"><?= $te('inventory.col_min_stock') ?></label>
                    <input id="ed-min" type="text" inputmode="decimal" name="min_stock_qty" value="<?= $e($val('min_stock_qty', '0')) ?>" class="ap-input ap-input-full">
                </div>
                <div class="ap-field">
                    <label class="ap-label" for="ed-cat"><?= $te('inventory.col_category') ?></label>
                    <select id="ed-cat" name="category_id" class="ap-select ap-select-full">
                        <option value=""><?= $te('inventory.opt_no_category') ?></option>
                        <?php foreach ($categories as $cat): ?>
                            <option value="<?= (int) $cat['id'] ?>"<?= (string) $cat['id'] === $val('category_id') ? ' selected' : '' ?>><?= $e($cat['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="ap-field">
                    <label class="ap-label" for="ed-loc"><?= $te('inventory.col_default_loc') ?></label>
                    <select id="ed-loc" name="default_location_id" class="ap-select ap-select-full">
                        <option value=""><?= $te('inventory.opt_no_location') ?></option>
                        <?php foreach ($locations as $loc): ?>
                            <option value="<?= (int) $loc['id'] ?>"<?= (string) $loc['id'] === $val('default_location_id') ? ' selected' : '' ?>><?= $e($loc['name'] . ' (' . $loc['code'] . ')') ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="ap-field">
                    <label class="ap-label" for="ed-desc"><?= $te('common.description') ?></label>
                    <input id="ed-desc" type="text" name="description" value="<?= $e($val('description')) ?>" class="ap-input ap-input-full" maxlength="500">
                </div>
            </div>
            <div class="ap-form-footer">
                <span class="ap-muted"><?= $hasMovements ? $te('inventory.locked_after_movement_note') : '' ?></span>
                <div class="ap-row-actions">
                    <a class="ad-btn ad-btn-secondary" href="/asset/inventory/items/<?= $itemId ?>"><?= $te('common.cancel') ?></a>
                    <button type="submit" class="ad-btn ad-btn-primary"><?= $te('common.save_changes') ?></button>
                </div>
            </div>
        </form>
    </section>
<?php endif; ?>

<section class="ap-kpi-band" aria-label="<?= $te('inventory.kpi_item_aria') ?>">
    <div class="ap-kpi-cell">
        <span class="ap-kpi-label"><?= $te('inventory.col_on_hand') ?></span>
        <div class="ap-kpi-value"><?= $e(UnitCatalog::format((string) $item['total_on_hand'])) ?> <span class="ap-kpi-unit"><?= $e($unitSym) ?></span></div>
        <span class="ap-kpi-sub"><?= $te('inventory.kpi_item_on_hand_sub') ?></span>
    </div>
    <div class="ap-kpi-cell">
        <span class="ap-kpi-label"><?= $te('inventory.col_available') ?></span>
        <div class="ap-kpi-value"><?= $e(UnitCatalog::format((string) $item['total_on_hand'])) ?> <span class="ap-kpi-unit"><?= $e($unitSym) ?></span></div>
        <span class="ap-kpi-sub"><?= $te('inventory.kpi_item_available_sub') ?></span>
    </div>
    <div class="ap-kpi-cell">
        <span class="ap-kpi-label"><?= $te('inventory.col_issued') ?></span>
        <div class="ap-kpi-value"><?= $e(UnitCatalog::format((string) $item['total_issued'])) ?> <span class="ap-kpi-unit"><?= $e($unitSym) ?></span></div>
        <span class="ap-kpi-sub"><?= $te($isReusable ? 'inventory.kpi_item_issued_reusable' : 'inventory.kpi_item_issued_consumable') ?></span>
    </div>
    <div class="ap-kpi-cell">
        <span class="ap-kpi-label"><?= $te('inventory.col_min_stock') ?></span>
        <div class="ap-kpi-value"><?= $e(UnitCatalog::format((string) $item['min_stock_qty'])) ?> <span class="ap-kpi-unit"><?= $e($unitSym) ?></span></div>
        <span class="ap-kpi-sub"><?= $e($t(UnitCatalog::labelKey($baseUnit))) ?></span>
    </div>
</section>

<div class="ap-inv-grid-2">
    <section class="ap-card" aria-label="<?= $te('inventory.sec_stock_by_location') ?>">
        <header class="ap-card-head">
            <div>
                <h2><?= $te('inventory.sec_stock_by_location') ?></h2>
                <p><?= $e($item['description'] ?: $t('inventory.sec_stock_by_location_sub')) ?></p>
            </div>
            <?php if ($canDeactivate): ?>
                <form method="post" action="/asset/inventory/items/<?= $itemId ?>" class="ap-inline-form">
                    <input type="hidden" name="_csrf" value="<?= $e($csrfToken) ?>">
                    <input type="hidden" name="action" value="<?= $isActive ? 'deactivate' : 'reactivate' ?>">
                    <button type="submit" class="ap-btn-sm<?= $isActive ? ' ap-btn-danger' : '' ?>">
                        <?= $te($isActive ? 'inventory.btn_deactivate' : 'inventory.btn_reactivate') ?>
                    </button>
                </form>
            <?php endif; ?>
        </header>
        <?php if ($balances === []): ?>
            <div class="ap-card-pad ap-muted"><?= $te('inventory.empty_balances') ?></div>
        <?php else: ?>
            <div class="ap-table-wrap">
                <table class="ap-table">
                    <thead>
                        <tr>
                            <th><?= $te('inventory.col_location') ?></th>
                            <th class="ap-num"><?= $te('inventory.col_on_hand') ?></th>
                            <th class="ap-num"><?= $te('inventory.col_available') ?></th>
                            <?php if ($isReusable): ?>
                                <th class="ap-num"><?= $te('inventory.col_issued') ?></th>
                            <?php endif; ?>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($balances as $b): ?>
                            <tr>
                                <td>
                                    <?php if (!empty($canViewLocations)): ?>
                                        <a href="/asset/locations/<?= (int) $b['location_id'] ?>?tab=inventory"><?= $e($b['location_name'] . ' (' . $b['location_code'] . ')') ?></a>
                                    <?php else: ?>
                                        <?= $e($b['location_name'] . ' (' . $b['location_code'] . ')') ?>
                                    <?php endif; ?>
                                </td>
                                <td class="ap-num"><?= $e(UnitCatalog::format((string) $b['on_hand_qty']) . ' ' . $unitSym) ?></td>
                                <td class="ap-num"><?= $e(UnitCatalog::format((string) $b['on_hand_qty']) . ' ' . $unitSym) ?></td>
                                <?php if ($isReusable): ?>
                                    <td class="ap-num"><?= $e(UnitCatalog::format((string) $b['issued_qty']) . ' ' . $unitSym) ?></td>
                                <?php endif; ?>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>

    <section class="ap-card" aria-label="<?= $te('inventory.sec_conversions') ?>">
        <header class="ap-card-head">
            <div>
                <h2><?= $te('inventory.sec_conversions') ?></h2>
                <p><?= $te('inventory.sec_conversions_sub', ['unit' => $unitSym]) ?></p>
            </div>
        </header>
        <?php if ($conversions !== []): ?>
            <div class="ap-table-wrap">
                <table class="ap-table">
                    <thead>
                        <tr>
                            <th><?= $te('inventory.col_rule') ?></th>
                            <?php if ($canEdit): ?><th class="ap-num"><?= $te('common.actions') ?></th><?php endif; ?>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($conversions as $c): ?>
                            <tr>
                                <td>1 <?= $e($t(UnitCatalog::labelKey((string) $c['from_unit'])) . ' (' . UnitCatalog::symbol((string) $c['from_unit']) . ')') ?> = <strong><?= $e(UnitCatalog::format((string) $c['to_base_factor']) . ' ' . $unitSym) ?></strong></td>
                                <?php if ($canEdit): ?>
                                    <td class="ap-num">
                                        <form method="post" action="/asset/inventory/items/<?= $itemId ?>" class="ap-inline-form">
                                            <input type="hidden" name="_csrf" value="<?= $e($csrfToken) ?>">
                                            <input type="hidden" name="action" value="remove_conversion">
                                            <input type="hidden" name="conversion_id" value="<?= (int) $c['id'] ?>">
                                            <button type="submit" class="ap-btn-sm ap-btn-danger"><?= $te('common.remove') ?></button>
                                        </form>
                                    </td>
                                <?php endif; ?>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php else: ?>
            <div class="ap-card-pad ap-muted"><?= $te('inventory.empty_conversions') ?></div>
        <?php endif; ?>

        <?php if ($canEdit): ?>
            <form method="post" action="/asset/inventory/items/<?= $itemId ?>" class="ap-card-pad ap-border-top">
                <input type="hidden" name="_csrf" value="<?= $e($csrfToken) ?>">
                <input type="hidden" name="action" value="add_conversion">
                <div class="ap-form-grid ap-form-grid-3">
                    <div class="ap-field">
                        <label class="ap-label" for="cv-unit"><?= $te('inventory.field_from_unit') ?></label>
                        <select id="cv-unit" name="from_unit" class="ap-select ap-select-full" required>
                            <?php $selConv = $convErrors['_from_unit'] ?? 'box'; ?>
                            <?php foreach (UnitCatalog::UNITS as $uCode => $uMeta): ?>
                                <?php if ($uCode === $baseUnit) { continue; } ?>
                                <option value="<?= $e($uCode) ?>"<?= $selConv === $uCode ? ' selected' : '' ?>>
                                    <?= $e($t($uMeta['label_key']) . ' (' . $uMeta['symbol'] . ')') ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="ap-field">
                        <label class="ap-label" for="cv-factor"><?= $te('inventory.field_factor', ['unit' => $unitSym]) ?></label>
                        <input id="cv-factor" type="text" inputmode="decimal" name="to_base_factor" value="<?= $e($convErrors['_factor'] ?? '') ?>" class="ap-input ap-input-full" placeholder="12" required>
                    </div>
                    <div class="ap-field ap-field-end">
                        <button type="submit" class="ad-btn ad-btn-secondary"><?= $te('inventory.btn_add_rule') ?></button>
                    </div>
                </div>
            </form>
        <?php endif; ?>
    </section>
</div>

<?php if ($isReusable && $canViewMovements && $openIssues !== []): ?>
    <section class="ap-card" aria-label="<?= $te('inventory.sec_open_issues') ?>">
        <header class="ap-card-head">
            <div>
                <h2><?= $te('inventory.sec_open_issues') ?></h2>
                <p><?= $te('inventory.sec_open_issues_sub') ?></p>
            </div>
        </header>
        <div class="ap-table-wrap">
            <table class="ap-table">
                <thead>
                    <tr>
                        <th><?= $te('inventory.col_ref') ?></th>
                        <th><?= $te('inventory.col_recipient') ?></th>
                        <th><?= $te('inventory.col_location') ?></th>
                        <th><?= $te('inventory.col_date') ?></th>
                        <th class="ap-num"><?= $te('inventory.col_remaining') ?></th>
                        <?php if ($canReturn): ?><th class="ap-num"><?= $te('common.actions') ?></th><?php endif; ?>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($openIssues as $oi): ?>
                        <tr>
                            <td><code><?= $e($oi['reference_code']) ?></code></td>
                            <td>
                                <?= $e($oi['recipient_name']) ?>
                                <?php if (!empty($oi['recipient_department'])): ?><div class="ap-item-sub"><?= $e($oi['recipient_department']) ?></div><?php endif; ?>
                            </td>
                            <td><?= $e($oi['location_name']) ?></td>
                            <td><?= $e($oi['movement_date_ec']) ?></td>
                            <td class="ap-num"><?= $e(UnitCatalog::format((string) $oi['remaining_qty']) . ' / ' . UnitCatalog::format((string) $oi['issued_base_qty']) . ' ' . $unitSym) ?></td>
                            <?php if ($canReturn): ?>
                                <td class="ap-num">
                                    <a class="ap-btn-sm" href="/asset/inventory/movements?panel=return&amp;issue_id=<?= (int) $oi['id'] ?>"><?= $te('inventory.btn_record_return') ?></a>
                                </td>
                            <?php endif; ?>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </section>
<?php endif; ?>

<?php if ($canViewMovements): ?>
    <section class="ap-card" aria-label="<?= $te('inventory.sec_recent_movements') ?>">
        <header class="ap-card-head">
            <div><h2><?= $te('inventory.sec_recent_movements') ?></h2></div>
            <a class="ap-btn-sm" href="/asset/inventory/movements?item_id=<?= $itemId ?>"><?= $te('inventory.btn_view_all_movements') ?></a>
        </header>
        <?php if ($recentMovements === []): ?>
            <div class="ap-card-pad ap-muted"><?= $te('inventory.empty_movements') ?></div>
        <?php else: ?>
            <div class="ap-table-wrap">
                <table class="ap-table">
                    <thead>
                        <tr>
                            <th><?= $te('inventory.col_ref') ?></th>
                            <th><?= $te('common.type') ?></th>
                            <th><?= $te('inventory.col_location') ?></th>
                            <th><?= $te('inventory.col_date') ?></th>
                            <th class="ap-num"><?= $te('inventory.col_delta') ?></th>
                            <th class="ap-num"><?= $te('inventory.col_balance_after') ?></th>
                            <th><?= $te('inventory.col_party') ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($recentMovements as $m): ?>
                            <?php
                            $mType = (string) $m['movement_type'];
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
                                <td><code><?= $e($m['reference_code']) ?></code></td>
                                <td><span class="ap-pill ap-pill-<?= $tone ?>"><?= $te('inventory.mov_' . $mType) ?></span></td>
                                <td><?= $e($m['location_name']) ?></td>
                                <td><?= $e($m['movement_date_ec']) ?></td>
                                <td class="ap-num"><?= $e($sign . UnitCatalog::format($delta) . ' ' . $unitSym) ?></td>
                                <td class="ap-num"><?= $e(UnitCatalog::format((string) $m['balance_after']) . ' ' . $unitSym) ?></td>
                                <td><?= $e($m['recipient_name'] ?: ($m['supplier_name'] ?: ($m['actor_name'] ?: '—'))) ?></td>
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
    $docEntityType = 'inventory_item';
    $docEntityId = (int) $item['id'];
    $docReturnTo = '/asset/inventory/items/' . (int) $item['id'];
    $docItems = $itemDocuments ?? [];
    $docCanUpload = !empty($canUploadDocuments);
    $docCanDelete = !empty($canDeleteDocuments);
    require dirname(__DIR__) . '/components/documents-panel.php';
    ?>
<?php endif; ?>

<?php if ($canViewAudit && $auditEvents !== []): ?>
    <section class="ap-card" aria-label="<?= $te('inventory.sec_audit') ?>">
        <header class="ap-card-head"><div><h2><?= $te('inventory.sec_audit') ?></h2></div></header>
        <div class="ap-table-wrap">
            <table class="ap-table">
                <thead>
                    <tr>
                        <th><?= $te('inventory.col_operation') ?></th>
                        <th><?= $te('inventory.col_summary') ?></th>
                        <th><?= $te('inventory.col_actor') ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($auditEvents as $ev): ?>
                        <tr>
                            <td><code><?= $e($ev['operation']) ?></code></td>
                            <td><?= $e($ev['summary']) ?></td>
                            <td><?= $e($ev['actor_name'] ?: '—') ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </section>
<?php endif; ?>
