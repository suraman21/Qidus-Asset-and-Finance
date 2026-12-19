<?php

declare(strict_types=1);

use App\Modules\Assets\Presentation\Web\AssetWorkspaceContext as Ctx;
use App\Platform\Calendar\EthiopianCalendar;
use App\Platform\I18n\Translator;
use App\Platform\Reports\Application\RunAssetReportUseCase;
use App\Platform\Reports\Domain\ReportCatalog;
use App\Platform\Reports\Domain\ReportResult;

/**
 * Interactive report preview with Ethiopian date filters, metadata header, KPI band,
 * server-side pagination, print link, and formula-safe CSV export (PRD §14.1).
 *
 * @var array<string, mixed> $def
 * @var array<string, mixed> $filters
 * @var array{categories:list<array{id:int, name:string}>, inv_categories:list<array{id:int, name:string}>, locations:list<array{id:int, name:string}>, suppliers:list<array{id:int, name:string}>} $options
 * @var ReportResult $result
 * @var bool $canExport
 * @var string $generatedEc
 * @var string $actorDisplay
 * @var int $exportLimit
 * @var int $printLimit
 * @var array<string, mixed> $queryParams
 * @var ?array{tone:string, message:string} $flash
 * @var string $iconSprite
 * @var callable(mixed): string $e
 */
$te = static fn (string $k, array $p = []): string => Translator::e($k, $p);
$tm = static fn (string $msg): string => $e(Translator::message($msg));
$slug = (string) $def['slug'];
$fKeys = $def['filters'];
$has = static fn (string $k): bool => in_array($k, $fKeys, true);
$qs = Ctx::queryString($queryParams);
$printHref = '/asset/reports/' . $slug . '/print' . $qs;
$exportHref = '/asset/reports/' . $slug . '/export' . $qs;
$pdfHref = '/asset/reports/' . $slug . '/pdf' . $qs;
$hasActive = $queryParams !== [];

if ($has('date_range')) {
    $fromLbl = $filters['from_ec'] !== '' ? EthiopianCalendar::formatStoredDate((string) $filters['from_ec']) : '';
    $toLbl = $filters['to_ec'] !== '' ? EthiopianCalendar::formatStoredDate((string) $filters['to_ec']) : '';
    if ($fromLbl !== '' && $toLbl !== '') {
        $periodLabel = $fromLbl . ' – ' . $toLbl;
    } elseif ($fromLbl !== '') {
        $periodLabel = Translator::text('reports.period_from', ['date' => $fromLbl]);
    } elseif ($toLbl !== '') {
        $periodLabel = Translator::text('reports.period_to', ['date' => $toLbl]);
    } else {
        $periodLabel = Translator::text('reports.period_all');
    }
} else {
    $periodLabel = Translator::text('reports.period_snapshot', ['time' => $generatedEc]);
}
$firstErr = $result->firstError();
?>

<section class="ap-head">
    <div class="ap-head-main">
        <div>
            <div class="ap-rpt-head-kicker">
                <a class="ap-code-link" href="/asset/reports">← <?= $te('reports.btn_all_reports') ?></a>
                <span class="ap-code"><?= $e($def['code']) ?></span>
                <span class="ap-pill ap-pill-muted"><?= $te('reports.group_' . (string) $def['group']) ?></span>
            </div>
            <h1 class="ap-title"><?= $te((string) $def['title_key']) ?></h1>
            <p class="ap-subtitle"><?= $te((string) $def['desc_key']) ?></p>
        </div>
        <div class="ap-head-actions">
            <a class="ad-btn ad-btn-secondary" href="<?= $e($printHref) ?>" target="_blank" rel="noopener" title="<?= $te('reports.print_title', ['limit' => number_format($printLimit)]) ?>">
                <svg aria-hidden="true"><use href="<?= $iconSprite ?>#printer"></use></svg>
                <span><?= $te('reports.btn_print') ?></span>
            </a>
            <?php if ($canExport): ?>
                <a class="ad-btn ad-btn-secondary" href="<?= $e($pdfHref) ?>" title="<?= $te('reports.pdf_title', ['limit' => number_format($printLimit)]) ?>">
                    <svg aria-hidden="true"><use href="<?= $iconSprite ?>#download"></use></svg>
                    <span><?= $te('reports.btn_download_pdf') ?></span>
                </a>
                <a class="ad-btn ad-btn-primary" href="<?= $e($exportHref) ?>" title="<?= $te('reports.export_title', ['limit' => number_format($exportLimit)]) ?>">
                    <svg aria-hidden="true"><use href="<?= $iconSprite ?>#download"></use></svg>
                    <span><?= $te('reports.btn_export_csv') ?></span>
                </a>
            <?php endif; ?>
        </div>
    </div>
</section>

<?php if ($flash !== null): ?>
    <div class="ap-flash ap-flash-<?= $e($flash['tone']) ?>" role="status">
        <svg aria-hidden="true"><use href="<?= $iconSprite ?>#<?= $flash['tone'] === 'ok' ? 'check-circle' : 'alert' ?>"></use></svg>
        <div><?= $tm($flash['message']) ?></div>
    </div>
<?php endif; ?>

<?php if ($firstErr !== null): ?>
    <div class="ap-flash ap-flash-danger" role="alert">
        <svg aria-hidden="true"><use href="<?= $iconSprite ?>#alert"></use></svg>
        <div><?= $tm($firstErr) ?></div>
    </div>
<?php endif; ?>

<section class="ap-card ap-rpt-meta-card" aria-label="<?= $te('reports.meta_aria') ?>">
    <?php
    $orgId = is_array($orgIdentity ?? null) ? $orgIdentity : [];
    $orgParts = array_values(array_filter([
        trim((string) ($orgId['name'] ?? '')),
        trim((string) ($orgId['department'] ?? '')),
    ], static fn (string $v): bool => $v !== ''));
    ?>
    <dl class="ap-audit-meta ap-rpt-meta-dl">
        <?php if ($orgParts !== []): ?>
            <div>
                <dt><?= $te('reports.meta_organization') ?></dt>
                <dd><?= $e(implode(' · ', $orgParts)) ?></dd>
            </div>
        <?php endif; ?>
        <div>
            <dt><?= $te('reports.meta_period') ?><?= !empty($def['date_label_key']) ? ' · ' . $te((string) $def['date_label_key']) : '' ?></dt>
            <dd><?= $e($periodLabel) ?></dd>
        </div>
        <div>
            <dt><?= $te('reports.meta_generated_at') ?></dt>
            <dd><?= $e($generatedEc) ?></dd>
        </div>
        <div>
            <dt><?= $te('reports.meta_prepared_by') ?></dt>
            <dd><?= $e($actorDisplay) ?></dd>
        </div>
        <div>
            <dt><?= $te('reports.meta_filters') ?></dt>
            <dd>
                <?php if ($result->activeFilters === []): ?>
                    <span class="ap-muted"><?= $te('reports.meta_filters_none') ?></span>
                <?php else: ?>
                    <?php foreach ($result->activeFilters as $af): ?>
                        <span class="ap-pill ap-pill-muted"><?= $te($af['label_key']) ?>: <?= $e($af['value']) ?></span>
                    <?php endforeach; ?>
                <?php endif; ?>
            </dd>
        </div>
    </dl>
</section>

<?php if ($result->kpis !== []): ?>
    <section class="ap-kpi-band" aria-label="<?= $te('reports.totals_aria') ?>">
        <?php foreach ($result->kpis as $kpi): ?>
            <div class="ap-kpi-cell<?= $kpi['hero'] ? ' ap-kpi-hero' : '' ?>">
                <span class="ap-kpi-label"><?= $te($kpi['label_key']) ?></span>
                <div class="ap-kpi-value"><?= $e($kpi['value']) ?></div>
                <?php if ($kpi['sub_key'] !== null): ?>
                    <span class="ap-kpi-sub"><?= $te($kpi['sub_key']) ?></span>
                <?php endif; ?>
            </div>
        <?php endforeach; ?>
    </section>
<?php endif; ?>

<section class="ap-card" aria-label="<?= $te('reports.table_aria') ?>">
    <form method="get" action="/asset/reports/<?= $e($slug) ?>" class="ap-card-pad ap-audit-filter-form">
        <div class="ap-audit-filters">
            <?php if ($has('q')): ?>
                <div class="ap-field">
                    <label class="ap-label" for="rpt-q"><?= $te('reports.filter_search') ?></label>
                    <input id="rpt-q" type="search" name="q" class="ap-input ap-input-full" value="<?= $e($filters['q']) ?>" placeholder="<?= $te('reports.search_ph') ?>" maxlength="120">
                </div>
            <?php endif; ?>

            <?php if ($has('category_id')): ?>
                <div class="ap-field">
                    <label class="ap-label" for="rpt-cat"><?= $te('reports.col_category') ?></label>
                    <select id="rpt-cat" name="category_id" class="ap-select ap-select-full">
                        <option value=""><?= $te('reports.all_option') ?></option>
                        <?php foreach ($options['categories'] as $opt): ?>
                            <option value="<?= (int) $opt['id'] ?>"<?= (int) $filters['category_id'] === (int) $opt['id'] ? ' selected' : '' ?>><?= $e($opt['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            <?php endif; ?>

            <?php if ($has('inv_category_id')): ?>
                <div class="ap-field">
                    <label class="ap-label" for="rpt-icat"><?= $te('reports.col_category') ?></label>
                    <select id="rpt-icat" name="inv_category_id" class="ap-select ap-select-full">
                        <option value=""><?= $te('reports.all_option') ?></option>
                        <?php foreach ($options['inv_categories'] as $opt): ?>
                            <option value="<?= (int) $opt['id'] ?>"<?= (int) $filters['inv_category_id'] === (int) $opt['id'] ? ' selected' : '' ?>><?= $e($opt['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            <?php endif; ?>

            <?php if ($has('supplier_id')): ?>
                <div class="ap-field">
                    <label class="ap-label" for="rpt-sup"><?= $te('reports.col_supplier') ?></label>
                    <select id="rpt-sup" name="supplier_id" class="ap-select ap-select-full">
                        <option value=""><?= $te('reports.all_option') ?></option>
                        <?php foreach ($options['suppliers'] as $opt): ?>
                            <option value="<?= (int) $opt['id'] ?>"<?= (int) $filters['supplier_id'] === (int) $opt['id'] ? ' selected' : '' ?>><?= $e($opt['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            <?php endif; ?>

            <?php if ($has('location_id')): ?>
                <div class="ap-field">
                    <label class="ap-label" for="rpt-loc"><?= $te('reports.col_location') ?></label>
                    <select id="rpt-loc" name="location_id" class="ap-select ap-select-full">
                        <option value=""><?= $te('reports.all_option') ?></option>
                        <?php foreach ($options['locations'] as $opt): ?>
                            <option value="<?= (int) $opt['id'] ?>"<?= (int) $filters['location_id'] === (int) $opt['id'] ? ' selected' : '' ?>><?= $e($opt['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            <?php endif; ?>

            <?php if ($has('status')): ?>
                <div class="ap-field">
                    <label class="ap-label" for="rpt-st"><?= $te('reports.col_status') ?></label>
                    <select id="rpt-st" name="status" class="ap-select ap-select-full">
                        <option value=""><?= $te('reports.all_option') ?></option>
                        <?php foreach (($def['status_options'] ?? []) as $sv): ?>
                            <option value="<?= $e($sv) ?>"<?= $filters['status'] === $sv ? ' selected' : '' ?>><?= $e(RunAssetReportUseCase::trLookup((string) ($def['status_prefix'] ?? 'reports.st_'), (string) $sv)) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            <?php endif; ?>

            <?php if ($has('priority')): ?>
                <div class="ap-field">
                    <label class="ap-label" for="rpt-prio"><?= $te('reports.col_priority') ?></label>
                    <select id="rpt-prio" name="priority" class="ap-select ap-select-full">
                        <option value=""><?= $te('reports.all_option') ?></option>
                        <?php foreach (($def['priority_options'] ?? []) as $pv): ?>
                            <option value="<?= $e($pv) ?>"<?= $filters['priority'] === $pv ? ' selected' : '' ?>><?= $e(RunAssetReportUseCase::trLookup('reports.prio_', (string) $pv)) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            <?php endif; ?>

            <?php if ($has('action_type')): ?>
                <div class="ap-field">
                    <label class="ap-label" for="rpt-act"><?= $te('reports.col_action') ?></label>
                    <select id="rpt-act" name="action_type" class="ap-select ap-select-full">
                        <option value=""><?= $te('reports.all_option') ?></option>
                        <?php foreach (ReportCatalog::ACTION_TYPES as $v): ?>
                            <option value="<?= $e($v) ?>"<?= $filters['action_type'] === $v ? ' selected' : '' ?>><?= $e(RunAssetReportUseCase::trLookup('reports.act_', $v)) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            <?php endif; ?>

            <?php if ($has('request_type')): ?>
                <div class="ap-field">
                    <label class="ap-label" for="rpt-rt"><?= $te('reports.col_type') ?></label>
                    <select id="rpt-rt" name="request_type" class="ap-select ap-select-full">
                        <option value=""><?= $te('reports.all_option') ?></option>
                        <?php foreach (ReportCatalog::REQUEST_TYPES as $v): ?>
                            <option value="<?= $e($v) ?>"<?= $filters['request_type'] === $v ? ' selected' : '' ?>><?= $e(RunAssetReportUseCase::trLookup('reports.rtype_', $v)) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            <?php endif; ?>

            <?php if ($has('item_type')): ?>
                <div class="ap-field">
                    <label class="ap-label" for="rpt-it"><?= $te('reports.col_type') ?></label>
                    <select id="rpt-it" name="item_type" class="ap-select ap-select-full">
                        <option value=""><?= $te('reports.all_option') ?></option>
                        <?php foreach (ReportCatalog::ITEM_TYPES as $v): ?>
                            <option value="<?= $e($v) ?>"<?= $filters['item_type'] === $v ? ' selected' : '' ?>><?= $e(RunAssetReportUseCase::trLookup('reports.itype_', $v)) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            <?php endif; ?>

            <?php if ($has('stock_status')): ?>
                <div class="ap-field">
                    <label class="ap-label" for="rpt-ss"><?= $te('reports.col_stock_status') ?></label>
                    <select id="rpt-ss" name="stock_status" class="ap-select ap-select-full">
                        <option value=""><?= $te('reports.all_option') ?></option>
                        <?php foreach (ReportCatalog::STOCK_STATUSES as $v): ?>
                            <option value="<?= $e($v) ?>"<?= $filters['stock_status'] === $v ? ' selected' : '' ?>><?= $e(RunAssetReportUseCase::trLookup('reports.st_stock_', $v)) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            <?php endif; ?>

            <?php if ($has('movement_type')): ?>
                <div class="ap-field">
                    <label class="ap-label" for="rpt-mt"><?= $te('reports.col_movement_type') ?></label>
                    <select id="rpt-mt" name="movement_type" class="ap-select ap-select-full">
                        <option value=""><?= $te('reports.all_option') ?></option>
                        <?php foreach (ReportCatalog::MOVEMENT_TYPES as $v): ?>
                            <option value="<?= $e($v) ?>"<?= $filters['movement_type'] === $v ? ' selected' : '' ?>><?= $e(RunAssetReportUseCase::trLookup('reports.mtype_', $v)) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            <?php endif; ?>

            <?php if ($has('payment_status')): ?>
                <div class="ap-field">
                    <label class="ap-label" for="rpt-ps"><?= $te('reports.col_payment_status') ?></label>
                    <select id="rpt-ps" name="payment_status" class="ap-select ap-select-full">
                        <option value=""><?= $te('reports.all_option') ?></option>
                        <?php foreach (ReportCatalog::PAYMENT_STATUSES as $v): ?>
                            <option value="<?= $e($v) ?>"<?= $filters['payment_status'] === $v ? ' selected' : '' ?>><?= $e(RunAssetReportUseCase::trLookup('reports.st_pay_', $v)) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            <?php endif; ?>

            <?php if ($has('posting_status')): ?>
                <div class="ap-field">
                    <label class="ap-label" for="rpt-post"><?= $te('reports.col_posting_status') ?></label>
                    <select id="rpt-post" name="posting_status" class="ap-select ap-select-full">
                        <option value=""><?= $te('reports.all_option') ?></option>
                        <?php foreach (ReportCatalog::POSTING_STATUSES as $v): ?>
                            <option value="<?= $e($v) ?>"<?= $filters['posting_status'] === $v ? ' selected' : '' ?>><?= $e(RunAssetReportUseCase::trLookup('reports.st_post_', $v)) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            <?php endif; ?>

            <?php if ($has('date_range')): ?>
                <div class="ap-field">
                    <label class="ap-label" for="rpt-from-ec"><?= $te('reports.filter_from_ec') ?></label>
                    <?php
                    $dpId = 'rpt-from-ec';
                    $dpName = 'from_ec';
                    $dpValue = (string) $filters['from_ec'];
                    $dpRequired = false;
                    $dpInputClass = 'ap-input ap-input-full';
                    require dirname(__DIR__) . '/components/ethiopian-datepicker.php';
                    ?>
                    <?php if (isset($result->errors['from_ec'])): ?><span class="ap-err"><?= $tm($result->errors['from_ec']) ?></span><?php endif; ?>
                </div>
                <div class="ap-field">
                    <label class="ap-label" for="rpt-to-ec"><?= $te('reports.filter_to_ec') ?></label>
                    <?php
                    $dpId = 'rpt-to-ec';
                    $dpName = 'to_ec';
                    $dpValue = (string) $filters['to_ec'];
                    $dpRequired = false;
                    $dpInputClass = 'ap-input ap-input-full';
                    require dirname(__DIR__) . '/components/ethiopian-datepicker.php';
                    ?>
                    <?php if (isset($result->errors['to_ec'])): ?><span class="ap-err"><?= $tm($result->errors['to_ec']) ?></span><?php endif; ?>
                </div>
            <?php endif; ?>
        </div>

        <div class="ap-audit-filter-actions">
            <div class="ap-actions">
                <button type="submit" class="ap-btn-sm ap-btn-primary-sm"><?= $te('common.filter') ?></button>
                <?php if ($hasActive): ?>
                    <a class="ap-btn-sm" href="/asset/reports/<?= $e($slug) ?>"><?= $te('common.reset') ?></a>
                <?php endif; ?>
                <?php if ($has('current_only')): ?>
                    <label class="ap-audit-check">
                        <input type="checkbox" name="current_only" value="1"<?= !empty($filters['current_only']) ? ' checked' : '' ?>>
                        <span><?= $te('reports.filter_current_only') ?></span>
                    </label>
                <?php endif; ?>
                <?php if ($has('active_only')): ?>
                    <label class="ap-audit-check">
                        <input type="checkbox" name="active_only" value="1"<?= !empty($filters['active_only']) ? ' checked' : '' ?>>
                        <span><?= $te('reports.filter_active_only') ?></span>
                    </label>
                <?php endif; ?>
            </div>
            <span class="ap-muted"><?= $te('reports.audit_log_note') ?></span>
        </div>
    </form>

    <?php if ($result->rows === []): ?>
        <div class="ap-empty">
            <span class="ap-empty-icon" aria-hidden="true"><svg aria-hidden="true"><use href="<?= $iconSprite ?>#<?= $e($def['icon']) ?>"></use></svg></span>
            <h3><?= $te('reports.empty_title') ?></h3>
            <p><?= $te($hasActive ? 'reports.empty_filtered' : 'reports.empty_body') ?></p>
        </div>
    <?php else: ?>
        <div class="ap-table-wrap">
            <table class="ap-table">
                <thead>
                    <tr>
                        <?php foreach ($result->columns as $col): ?>
                            <th<?= $col['align'] === 'right' ? ' class="ap-num"' : '' ?>><?= $te($col['label_key']) ?></th>
                        <?php endforeach; ?>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($result->rows as $row): ?>
                        <tr>
                            <?php foreach ($result->columns as $col): ?>
                                <?php $cell = $row[$col['key']] ?? ['text' => '—', 'kind' => 'muted', 'href' => null, 'tone' => null]; ?>
                                <td<?= $col['align'] === 'right' ? ' class="ap-num ap-nowrap"' : '' ?>>
                                    <?php if ($cell['kind'] === 'link' && $cell['href'] !== null): ?>
                                        <a class="ap-code-link ap-nowrap" href="<?= $e($cell['href']) ?>"><?= $e($cell['text']) ?></a>
                                    <?php elseif ($cell['kind'] === 'code'): ?>
                                        <span class="ap-code ap-nowrap"><?= $e($cell['text']) ?></span>
                                    <?php elseif ($cell['kind'] === 'pill'): ?>
                                        <span class="ap-pill ap-pill-<?= $e($cell['tone'] ?? 'muted') ?>"><?= $e($cell['text']) ?></span>
                                    <?php elseif ($cell['kind'] === 'muted'): ?>
                                        <span class="ap-muted"><?= $e($cell['text']) ?></span>
                                    <?php else: ?>
                                        <?= $e($cell['text']) ?>
                                    <?php endif; ?>
                                </td>
                            <?php endforeach; ?>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>

    <?php if ($result->totalPages > 1): ?>
        <div class="ap-pager">
            <span><?= $te('common.page_of', ['page' => $result->page, 'total' => $result->totalPages]) ?></span>
            <div class="ap-pager-links">
                <?php if ($result->page > 1): ?>
                    <a class="ap-btn-sm" href="/asset/reports/<?= $e($slug) ?><?= $e(Ctx::queryString([...$queryParams, 'page' => $result->page - 1])) ?>"><?= $te('common.previous') ?></a>
                <?php endif; ?>
                <?php if ($result->page < $result->totalPages): ?>
                    <a class="ap-btn-sm" href="/asset/reports/<?= $e($slug) ?><?= $e(Ctx::queryString([...$queryParams, 'page' => $result->page + 1])) ?>"><?= $te('common.next') ?></a>
                <?php endif; ?>
            </div>
        </div>
    <?php endif; ?>
</section>
