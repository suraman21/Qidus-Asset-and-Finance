<?php

declare(strict_types=1);

use App\Modules\Assets\Presentation\Web\AssetWorkspaceContext as Ctx;
use App\Modules\Procurement\Domain\ProcurementRules;
use App\Platform\Calendar\EthiopianCalendar;
use App\Platform\I18n\Translator;
use App\Platform\Money\EtbMoney;

/**
 * Purchase Requests register and creation panel (PRD §5.4).
 *
 * @var array<string, int> $summary
 * @var array{items:list<array<string,mixed>>, total:int, page:int, per_page:int, total_pages:int} $result
 * @var array{q:string, status:string, priority:string} $filters
 * @var string $panel
 * @var list<array<string, mixed>> $suppliers
 * @var list<array<string, mixed>> $locations
 * @var array<string, mixed> $formInput
 * @var array<string, string> $errors
 * @var ?array{tone:string, message:string} $flash
 * @var string $csrfToken
 * @var string $iconSprite
 * @var callable(mixed): string $e
 * @var bool $canCreate
 * @var bool $canExport
 * @var bool $canCreateOrder
 */

$t = static fn (string $k, array $p = []): string => Translator::text($k, $p);
$te = static fn (string $k, array $p = []): string => Translator::e($k, $p);
$tm = static fn (string $msg): string => $e(Translator::message($msg));
$val = static fn (string $k, mixed $fb = ''): string => (string) (array_key_exists($k, $formInput) ? $formInput[$k] : ($fb ?? ''));
$currency = $t('common.currency');
$baseQuery = [
    'q' => $filters['q'] !== '' ? $filters['q'] : null,
    'status' => $filters['status'] !== 'all' ? $filters['status'] : null,
    'priority' => $filters['priority'] !== '' ? $filters['priority'] : null,
];
$hasFilters = array_filter($baseQuery, static fn (mixed $v): bool => $v !== null) !== [];
?>

<section class="ap-head">
    <div class="ap-head-main">
        <div>
            <h1 class="ap-title"><?= $te('procurement.page_requests_title') ?></h1>
            <p class="ap-subtitle"><?= $te('procurement.page_requests_desc') ?></p>
        </div>
    </div>
    <div class="ap-actions">
        <?php if ($canExport): ?>
            <a class="ad-btn ad-btn-secondary" href="/asset/procurement/export.csv<?= $e(Ctx::queryString($baseQuery)) ?>">
                <svg aria-hidden="true"><use href="<?= $iconSprite ?>#download"></use></svg>
                <span><?= $te('procurement.btn_export_csv') ?></span>
            </a>
        <?php endif; ?>
        <?php if ($canCreateOrder): ?>
            <a class="ad-btn ad-btn-secondary" href="/asset/procurement/orders?panel=new"><?= $te('procurement.btn_issue_po') ?></a>
        <?php endif; ?>
        <?php if ($canCreate): ?>
            <a class="ad-btn ad-btn-primary" href="/asset/procurement?panel=new">
                <svg aria-hidden="true"><use href="<?= $iconSprite ?>#plus"></use></svg>
                <span><?= $te('procurement.btn_new_pr') ?></span>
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
    <section class="ap-card ap-panel-card" aria-label="<?= $te('procurement.panel_new_pr') ?>">
        <header class="ap-card-head">
            <div>
                <h2><?= $te('procurement.panel_new_pr') ?></h2>
                <p><?= $te('procurement.panel_new_pr_sub') ?></p>
            </div>
            <a class="ap-btn-sm" href="/asset/procurement"><?= $te('common.cancel') ?></a>
        </header>
        <form method="post" action="/asset/procurement" class="ap-card-pad">
            <input type="hidden" name="_csrf" value="<?= $e($csrfToken) ?>">
            <input type="hidden" name="action" value="create_request">
            <div class="ap-form-grid ap-form-grid-3">
                <div class="ap-field ap-form-span-2">
                    <label class="ap-label" for="pr-title"><?= $te('procurement.col_title') ?> <span class="ap-req">*</span></label>
                    <input id="pr-title" type="text" name="title" value="<?= $e($val('title')) ?>" class="ap-input ap-input-full" maxlength="180" required placeholder="<?= $te('procurement.ph_pr_title') ?>">
                </div>
                <div class="ap-field">
                    <label class="ap-label" for="pr-dept"><?= $te('procurement.col_department') ?> <span class="ap-req">*</span></label>
                    <input id="pr-dept" type="text" name="requesting_department" value="<?= $e($val('requesting_department')) ?>" class="ap-input ap-input-full" maxlength="140" required placeholder="<?= $te('procurement.ph_department') ?>">
                </div>
                <div class="ap-field">
                    <label class="ap-label" for="pr-priority"><?= $te('procurement.col_priority') ?> <span class="ap-req">*</span></label>
                    <select id="pr-priority" name="priority" class="ap-select ap-select-full" required>
                        <?php $selPrio = $val('priority', 'medium'); ?>
                        <?php foreach (ProcurementRules::PRIORITIES as $prio): ?>
                            <option value="<?= $e($prio) ?>"<?= $selPrio === $prio ? ' selected' : '' ?>><?= $te('procurement.priority_' . $prio) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="ap-field">
                    <label class="ap-label" for="pr-date"><?= $te('procurement.col_request_date') ?> <span class="ap-req">*</span></label>
                    <?php
                    $dpId = 'pr-date';
                    $dpName = 'request_date_ec';
                    $dpValue = $val('request_date_ec');
                    $dpRequired = true;
                    $dpInputClass = 'ap-input ap-input-full';
                    require dirname(__DIR__) . '/components/ethiopian-datepicker.php';
                    ?>
                </div>
                <div class="ap-field">
                    <label class="ap-label" for="pr-needed"><?= $te('procurement.col_needed_by') ?> <span class="ap-muted"><?= $te('common.optional_paren') ?></span></label>
                    <?php
                    $dpId = 'pr-needed';
                    $dpName = 'needed_by_date_ec';
                    $dpValue = $val('needed_by_date_ec');
                    $dpRequired = false;
                    $dpInputClass = 'ap-input ap-input-full';
                    require dirname(__DIR__) . '/components/ethiopian-datepicker.php';
                    ?>
                </div>
                <div class="ap-field">
                    <label class="ap-label" for="pr-sup"><?= $te('procurement.field_preferred_supplier') ?></label>
                    <select id="pr-sup" name="preferred_supplier_id" class="ap-select ap-select-full">
                        <option value=""><?= $te('procurement.opt_any_supplier') ?></option>
                        <?php $selSup = $val('preferred_supplier_id'); ?>
                        <?php foreach ($suppliers as $sup): ?>
                            <option value="<?= (int) $sup['id'] ?>"<?= $selSup === (string) $sup['id'] ? ' selected' : '' ?>><?= $e($sup['name'] . ' (' . $sup['supplier_code'] . ')') ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="ap-field">
                    <label class="ap-label" for="pr-loc"><?= $te('procurement.field_delivery_location') ?></label>
                    <select id="pr-loc" name="target_location_id" class="ap-select ap-select-full">
                        <option value=""><?= $te('procurement.opt_select_location') ?></option>
                        <?php $selLoc = $val('target_location_id'); ?>
                        <?php foreach ($locations as $loc): ?>
                            <option value="<?= (int) $loc['id'] ?>"<?= $selLoc === (string) $loc['id'] ? ' selected' : '' ?>><?= $e($loc['name'] . ' (' . $loc['code'] . ')') ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="ap-field">
                    <label class="ap-label" for="pr-budget"><?= $te('procurement.field_budget_ref') ?></label>
                    <input id="pr-budget" type="text" name="budget_reference" value="<?= $e($val('budget_reference')) ?>" class="ap-input ap-input-full" maxlength="60" placeholder="e.g. BUD-2019-IT">
                </div>
                <div class="ap-field ap-form-span-3">
                    <label class="ap-label" for="pr-reason"><?= $te('procurement.field_reason') ?> <span class="ap-req">*</span></label>
                    <textarea id="pr-reason" name="reason" rows="2" class="ap-textarea ap-textarea-full" maxlength="2000" required placeholder="<?= $te('procurement.ph_reason') ?>"><?= $e($val('reason')) ?></textarea>
                </div>
            </div>
            <div class="ap-form-footer">
                <a class="ap-btn-sm" href="/asset/procurement"><?= $te('common.cancel') ?></a>
                <button type="submit" class="ad-btn ad-btn-primary"><?= $te('procurement.btn_create_draft') ?></button>
            </div>
        </form>
    </section>
<?php endif; ?>

<section class="ap-kpi-band" aria-label="<?= $te('procurement.kpi_requests_aria') ?>">
    <div class="ap-kpi-cell">
        <span class="ap-kpi-label"><?= $te('procurement.kpi_draft_returned') ?></span>
        <div class="ap-kpi-value"><?= number_format($summary['draft']) ?></div>
        <span class="ap-kpi-sub"><?= $te('procurement.kpi_awaiting_submit') ?></span>
    </div>
    <div class="ap-kpi-cell">
        <span class="ap-kpi-label"><?= $te('procurement.kpi_pending_approval') ?></span>
        <div class="ap-kpi-value"><?= number_format($summary['submitted']) ?></div>
        <span class="ap-kpi-sub"><?= $te('procurement.kpi_approved_ready', ['count' => number_format($summary['approved'])]) ?></span>
    </div>
    <div class="ap-kpi-cell">
        <span class="ap-kpi-label"><?= $te('procurement.kpi_in_fulfillment') ?></span>
        <div class="ap-kpi-value"><?= number_format($summary['ordered']) ?></div>
        <span class="ap-kpi-sub"><?= $te('procurement.kpi_received_closed', ['count' => number_format($summary['received'])]) ?></span>
    </div>
    <div class="ap-kpi-cell">
        <span class="ap-kpi-label"><?= $te('procurement.kpi_pipeline_value') ?></span>
        <div class="ap-kpi-value"><?= $e(EtbMoney::ofMinor($summary['pending_value_cents'])->formatCompact()) ?> <span class="ap-kpi-unit"><?= $e($currency) ?></span></div>
        <span class="ap-kpi-sub"><?= $te('procurement.kpi_pipeline_sub') ?></span>
    </div>
</section>

<section class="ap-card" aria-label="<?= $te('procurement.requests_list_aria') ?>">
    <div class="ap-toolbar">
        <form method="get" action="/asset/procurement" class="ap-filters">
            <input type="search" name="q" value="<?= $e($filters['q']) ?>" placeholder="<?= $te('procurement.search_requests_ph') ?>" class="ap-input ap-search-input" aria-label="<?= $te('procurement.search_requests_ph') ?>">
            <select name="status" class="ap-select" aria-label="<?= $te('common.status') ?>">
                <option value="all"<?= $filters['status'] === 'all' ? ' selected' : '' ?>><?= $te('procurement.opt_all_statuses') ?></option>
                <option value="open"<?= $filters['status'] === 'open' ? ' selected' : '' ?>><?= $te('procurement.opt_open_only') ?></option>
                <?php foreach (ProcurementRules::REQUEST_STATUSES as $st): ?>
                    <option value="<?= $e($st) ?>"<?= $filters['status'] === $st ? ' selected' : '' ?>><?= $te('procurement.pr_status_' . $st) ?></option>
                <?php endforeach; ?>
            </select>
            <select name="priority" class="ap-select" aria-label="<?= $te('procurement.col_priority') ?>">
                <option value=""><?= $te('procurement.opt_all_priorities') ?></option>
                <?php foreach (ProcurementRules::PRIORITIES as $prio): ?>
                    <option value="<?= $e($prio) ?>"<?= $filters['priority'] === $prio ? ' selected' : '' ?>><?= $te('procurement.priority_' . $prio) ?></option>
                <?php endforeach; ?>
            </select>
            <button type="submit" class="ad-btn ad-btn-secondary"><?= $te('common.apply') ?></button>
            <?php if ($hasFilters): ?>
                <a class="ap-btn-sm" href="/asset/procurement"><?= $te('common.clear') ?></a>
            <?php endif; ?>
        </form>
    </div>

    <?php if ($result['items'] === []): ?>
        <div class="ap-empty">
            <span class="ap-empty-icon" aria-hidden="true"><svg aria-hidden="true"><use href="<?= $iconSprite ?>#shopping-cart"></use></svg></span>
            <h3><?= $te('procurement.empty_requests_title') ?></h3>
            <p><?= $te('procurement.empty_requests_body') ?></p>
        </div>
    <?php else: ?>
        <div class="ap-table-wrap">
            <table class="ap-table">
                <thead>
                    <tr>
                        <th><?= $te('procurement.col_pr_number') ?></th>
                        <th><?= $te('procurement.col_title') ?></th>
                        <th><?= $te('procurement.col_department') ?></th>
                        <th><?= $te('procurement.col_priority') ?></th>
                        <th class="ap-num"><?= $te('procurement.col_lines') ?></th>
                        <th class="ap-num"><?= $te('procurement.col_estimated_total') ?></th>
                        <th><?= $te('common.status') ?></th>
                        <th class="ap-num"><?= $te('common.actions') ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($result['items'] as $r): ?>
                        <?php $st = (string) $r['status']; $prPrio = (string) $r['priority']; ?>
                        <tr>
                            <td>
                                <a class="ap-code-link" href="/asset/procurement/requests/<?= (int) $r['id'] ?>"><?= $e($r['request_number']) ?></a>
                                <div class="ap-item-sub"><?= $e(EthiopianCalendar::formatStoredDate((string) $r['request_date_ec'])) ?></div>
                            </td>
                            <td>
                                <strong><?= $e($r['title']) ?></strong>
                                <div class="ap-item-sub"><?= $e($r['requested_by_name']) ?><?php if (!empty($r['preferred_supplier_name'])): ?> · <?= $e($r['preferred_supplier_name']) ?><?php endif; ?></div>
                            </td>
                            <td><?= $e($r['requesting_department']) ?></td>
                            <td><span class="ap-pill ap-pill-<?= $e(ProcurementRules::statusTone($prPrio)) ?>"><?= $te('procurement.priority_' . $prPrio) ?></span></td>
                            <td class="ap-num"><?= number_format((int) $r['line_count']) ?></td>
                            <td class="ap-num"><?= $e(EtbMoney::ofMinor((int) $r['estimated_total_cents'])->format()) ?> <?= $e($currency) ?></td>
                            <td>
                                <span class="ap-pill ap-pill-<?= $e(ProcurementRules::statusTone($st)) ?>"><?= $te('procurement.pr_status_' . $st) ?></span>
                                <?php if (!empty($r['self_approved'])): ?>
                                    <div class="ap-item-sub"><span class="ap-pill ap-pill-warn"><?= $te('inventory.badge_self_approved') ?></span></div>
                                <?php endif; ?>
                            </td>
                            <td class="ap-num">
                                <a class="ap-btn-sm" href="/asset/procurement/requests/<?= (int) $r['id'] ?>"><?= $te('common.view') ?></a>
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
                        <a class="ap-btn-sm" href="/asset/procurement<?= $e(Ctx::queryString([...$baseQuery, 'page' => $result['page'] - 1])) ?>"><?= $te('common.previous') ?></a>
                    <?php endif; ?>
                    <?php if ($result['page'] < $result['total_pages']): ?>
                        <a class="ap-btn-sm" href="/asset/procurement<?= $e(Ctx::queryString([...$baseQuery, 'page' => $result['page'] + 1])) ?>"><?= $te('common.next') ?></a>
                    <?php endif; ?>
                </div>
            </div>
        <?php endif; ?>
    <?php endif; ?>
</section>
