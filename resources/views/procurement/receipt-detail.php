<?php

declare(strict_types=1);

use App\Modules\Procurement\Domain\ProcurementRules;
use App\Platform\Calendar\EthiopianCalendar;
use App\Platform\I18n\Translator;
use App\Platform\Money\EtbMoney;
use App\Platform\Units\UnitCatalog;

/**
 * Goods Received Note (GRN) detail and one-click posting into Fixed Assets / Inventory (AC-14).
 *
 * @var array<string, mixed> $grn
 * @var list<array<string, mixed>> $lines
 * @var list<array<string, mixed>> $locations
 * @var list<array<string, mixed>> $assetCategories
 * @var list<array<string, mixed>> $auditEvents
 * @var array<string, string> $errors
 * @var ?array{tone:string, message:string} $flash
 * @var string $csrfToken
 * @var string $iconSprite
 * @var callable(mixed): string $e
 * @var bool $canPost
 * @var bool $canViewOrders
 * @var bool $canViewRequests
 * @var bool $canViewAssets
 * @var bool $canViewInventory
 * @var bool $canViewAudit
 */

$t = static fn (string $k, array $p = []): string => Translator::text($k, $p);
$te = static fn (string $k, array $p = []): string => Translator::e($k, $p);
$tm = static fn (string $msg): string => $e(Translator::message($msg));
$currency = $t('common.currency');
$grnId = (int) $grn['id'];
?>

<section class="ap-head">
    <div class="ap-head-main">
        <a class="ap-back-btn" href="/asset/procurement/receipts" aria-label="<?= $te('procurement.back_to_receipts') ?>">
            <svg aria-hidden="true"><use href="<?= $iconSprite ?>#arrow-left"></use></svg>
        </a>
        <div>
            <div class="ap-title-row">
                <h1 class="ap-title"><?= $e($grn['grn_number']) ?> · <?= $e($grn['po_number']) ?></h1>
                <span class="ap-pill ap-pill-<?= $e(ProcurementRules::statusTone((string) $grn['order_status'])) ?>"><?= $te('procurement.po_status_' . (string) $grn['order_status']) ?></span>
            </div>
            <p class="ap-subtitle">
                <?= $e($grn['supplier_name']) ?> · <?= $e($grn['location_name']) ?> · <?= $e(EthiopianCalendar::formatStoredDate((string) $grn['received_date_ec'])) ?>
            </p>
        </div>
    </div>
    <div class="ap-actions">
        <?php if ($canViewOrders): ?>
            <a class="ad-btn ad-btn-secondary" href="/asset/procurement/orders/<?= (int) $grn['order_id'] ?>"><?= $te('procurement.btn_view_po') ?></a>
        <?php endif; ?>
        <?php if ($canViewRequests): ?>
            <a class="ad-btn ad-btn-secondary" href="/asset/procurement/requests/<?= (int) $grn['request_id'] ?>"><?= $e($grn['request_number']) ?></a>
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

<section class="ap-card ap-mb-12" aria-label="<?= $te('procurement.sec_grn_details') ?>">
    <header class="ap-card-head"><h2><?= $te('procurement.sec_grn_details') ?></h2></header>
    <div class="ap-card-pad">
        <dl class="ap-dl">
            <div><dt><?= $te('procurement.col_grn_number') ?></dt><dd><span class="ap-code"><?= $e($grn['grn_number']) ?></span></dd></div>
            <div><dt><?= $te('procurement.col_received_date') ?></dt><dd><?= $e(EthiopianCalendar::formatStoredDate((string) $grn['received_date_ec'])) ?></dd></div>
            <div><dt><?= $te('procurement.field_receiving_location') ?></dt><dd><?= $e($grn['location_name']) ?></dd></div>
            <div><dt><?= $te('procurement.field_received_by') ?></dt><dd><?= $e($grn['received_by_name']) ?></dd></div>
            <div><dt><?= $te('procurement.field_delivery_note') ?></dt><dd><?= $e($grn['delivery_note_ref'] ?: '—') ?></dd></div>
            <div><dt><?= $te('procurement.field_invoice_ref') ?></dt><dd><?= $e($grn['invoice_ref'] ?: '—') ?></dd></div>
            <div><dt><?= $te('procurement.field_inspected_by') ?></dt><dd><?= $e($grn['inspected_by_name'] ?: '—') ?></dd></div>
            <?php if (!empty($grn['notes'])): ?>
                <div class="ap-dl-span"><dt><?= $te('common.notes') ?></dt><dd><?= nl2br($e($grn['notes']), false) ?></dd></div>
            <?php endif; ?>
        </dl>
    </div>
</section>

<section class="ap-card" aria-label="<?= $te('procurement.sec_grn_lines') ?>">
    <header class="ap-card-head">
        <div>
            <h2><?= $te('procurement.sec_grn_lines') ?></h2>
            <p><?= $te('procurement.sec_grn_lines_sub') ?></p>
        </div>
    </header>
    <div class="ap-table-wrap">
        <table class="ap-table">
            <thead>
                <tr>
                    <th><?= $te('common.type') ?></th>
                    <th><?= $te('common.description') ?></th>
                    <th class="ap-num"><?= $te('procurement.col_qty_accepted') ?></th>
                    <th class="ap-num"><?= $te('procurement.col_qty_damaged') ?></th>
                    <th class="ap-num"><?= $te('procurement.col_qty_missing') ?></th>
                    <th class="ap-num"><?= $te('procurement.col_unit_cost') ?></th>
                    <th><?= $te('procurement.col_posting') ?></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($lines as $ln): ?>
                    <?php
                    $kind = (string) $ln['item_kind'];
                    $pStatus = (string) $ln['posting_status'];
                    $uSym = UnitCatalog::symbol((string) $ln['unit']);
                    $hasDisc = UnitCatalog::compare(UnitCatalog::add((string) $ln['damaged_qty'], (string) $ln['missing_qty']), '0.000') > 0;
                    ?>
                    <tr>
                        <td><span class="ap-pill ap-pill-info"><?= $te('procurement.kind_' . $kind) ?></span></td>
                        <td>
                            <strong><?= $e($ln['description']) ?></strong>
                            <div class="ap-item-sub">
                                <?= $te('procurement.col_condition') ?>: <?= $e($ln['condition_label']) ?>
                                <?php if ($hasDisc && !empty($ln['discrepancy_note'])): ?>
                                    · <span class="ap-pill ap-pill-danger"><?= $e($ln['discrepancy_note']) ?></span>
                                <?php endif; ?>
                            </div>
                        </td>
                        <td class="ap-num"><strong><?= $e(UnitCatalog::format((string) $ln['accepted_qty']) . ' ' . $uSym) ?></strong></td>
                        <td class="ap-num"><?= $e(UnitCatalog::format((string) $ln['damaged_qty'])) ?></td>
                        <td class="ap-num"><?= $e(UnitCatalog::format((string) $ln['missing_qty'])) ?></td>
                        <td class="ap-num"><?= $e(EtbMoney::ofMinor((int) $ln['unit_cost_cents'])->format()) ?> <?= $e($currency) ?></td>
                        <td>
                            <?php if ($pStatus === 'not_applicable'): ?>
                                <span class="ap-pill ap-pill-muted"><?= $te('procurement.post_not_applicable') ?></span>
                            <?php elseif ($pStatus === 'posted'): ?>
                                <span class="ap-pill ap-pill-ok"><?= $te('procurement.post_posted') ?></span>
                                <?php if ($kind === 'inventory' && !empty($ln['posted_movement_ref'])): ?>
                                    <div class="ap-item-sub">
                                        <code><?= $e($ln['posted_movement_ref']) ?></code>
                                        <?php if ($canViewInventory && !empty($ln['inventory_item_id'])): ?>
                                            · <a href="/asset/inventory/items/<?= (int) $ln['inventory_item_id'] ?>"><?= $e($ln['inventory_item_code'] ?? '') ?></a>
                                        <?php endif; ?>
                                    </div>
                                <?php elseif ($kind === 'asset' && !empty($ln['posted_assets'])): ?>
                                    <div class="ap-item-sub">
                                        <?php foreach ($ln['posted_assets'] as $idx => $pa): ?>
                                            <?php if ($idx > 0): ?>, <?php endif; ?>
                                            <?php if ($canViewAssets): ?>
                                                <a class="ap-code-link" href="/asset/items/<?= (int) $pa['id'] ?>"><?= $e($pa['asset_number']) ?></a>
                                            <?php else: ?>
                                                <code><?= $e($pa['asset_number']) ?></code>
                                            <?php endif; ?>
                                        <?php endforeach; ?>
                                    </div>
                                <?php endif; ?>
                            <?php elseif ($canPost): ?>
                                <form method="post" action="/asset/procurement/receipts/<?= $grnId ?>" class="ap-inline-form">
                                    <input type="hidden" name="_csrf" value="<?= $e($csrfToken) ?>">
                                    <input type="hidden" name="action" value="post_line">
                                    <input type="hidden" name="line_id" value="<?= (int) $ln['id'] ?>">
                                    <select name="location_id" class="ap-select" aria-label="<?= $te('procurement.field_receiving_location') ?>">
                                        <?php foreach ($locations as $loc): ?>
                                            <option value="<?= (int) $loc['id'] ?>"<?= (int) $grn['location_id'] === (int) $loc['id'] ? ' selected' : '' ?>><?= $e($loc['name']) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                    <?php if ($kind === 'asset'): ?>
                                        <select name="asset_category_id" class="ap-select" aria-label="<?= $te('procurement.field_asset_category') ?>">
                                            <?php foreach ($assetCategories as $ac): ?>
                                                <option value="<?= (int) $ac['id'] ?>"<?= (int) ($ln['asset_category_id'] ?? 0) === (int) $ac['id'] ? ' selected' : '' ?>><?= $e($ac['name']) ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    <?php endif; ?>
                                    <button type="submit" class="ap-btn-sm ap-btn-primary-sm">
                                        <?= $te($kind === 'inventory' ? 'procurement.btn_post_inventory' : 'procurement.btn_post_assets') ?>
                                    </button>
                                </form>
                            <?php else: ?>
                                <span class="ap-pill ap-pill-warn"><?= $te('procurement.post_pending') ?></span>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>

<?php if (!empty($canViewDocuments)): ?>
    <?php
    $docEntityType = 'goods_receipt';
    $docEntityId = (int) $grn['id'];
    $docReturnTo = '/asset/procurement/receipts/' . (int) $grn['id'];
    $docItems = $grnDocuments ?? [];
    $docCanUpload = !empty($canUploadDocuments);
    $docCanDelete = !empty($canDeleteDocuments);
    $docLocked = !empty($documentsLocked);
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
