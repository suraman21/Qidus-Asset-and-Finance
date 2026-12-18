<?php

declare(strict_types=1);

use App\Modules\Assets\Presentation\Web\AssetWorkspaceContext as Ctx;
use App\Platform\Audit\Domain\AuditCatalog;
use App\Platform\Calendar\EthiopianCalendar;
use App\Platform\I18n\Translator;
use App\Platform\Money\EtbMoney;

/**
 * Activity & Audit Viewer (`/asset/audit`, PRD §5.6, §12.2–§12.3).
 *
 * Strictly displays append-only business audit events and asset lifecycle timeline
 * events (never technical error logs or `security_audit_events`).
 *
 * @var string $tab
 * @var array{total_audit:int, last_7d:int, non_success:int, distinct_actors:int, total_activity:int} $summary
 * @var array{items:list<array<string, mixed>>, total:int, page:int, per_page:int, total_pages:int} $result
 * @var array{q:string, from_ec:string, to_ec:string, module:string, entity_type:string, operation:string, outcome:string, source:string, actor:string, has_diff:bool, event_type:string} $filters
 * @var array<string, string> $errors
 * @var list<string> $allowedModules
 * @var bool $canViewActivity
 * @var array{operations:list<string>, actors:list<string>} $filterOptions
 * @var ?array<string, mixed> $inspectEntry
 * @var list<array{field:string, kind:'added'|'removed'|'changed', before:string, after:string}> $inspectDiff
 * @var ?string $inspectBefore
 * @var ?string $inspectAfter
 * @var int $exportLimit
 * @var ?array{tone:string, message:string} $flash
 * @var string $iconSprite
 * @var callable(mixed): string $e
 */

$te = static fn (string $k, array $p = []): string => Translator::e($k, $p);
$tm = static fn (string $msg): string => $e(Translator::message($msg));
$lookup = static function (string $prefix, string $val): string {
    $key = $prefix . $val;
    $tr = Translator::text($key);
    return $tr !== $key ? $tr : ucwords(str_replace('_', ' ', $val));
};

$isActivity = $tab === AuditCatalog::TAB_ACTIVITY;
$baseQuery = [
    'tab' => $isActivity ? AuditCatalog::TAB_ACTIVITY : null,
    'q' => $filters['q'] !== '' ? $filters['q'] : null,
    'from_ec' => $filters['from_ec'] !== '' ? $filters['from_ec'] : null,
    'to_ec' => $filters['to_ec'] !== '' ? $filters['to_ec'] : null,
    'actor' => $filters['actor'] !== '' ? $filters['actor'] : null,
];
if ($isActivity) {
    $baseQuery['event_type'] = $filters['event_type'] !== '' ? $filters['event_type'] : null;
} else {
    $baseQuery['module'] = $filters['module'] !== '' ? $filters['module'] : null;
    $baseQuery['entity_type'] = $filters['entity_type'] !== '' ? $filters['entity_type'] : null;
    $baseQuery['operation'] = $filters['operation'] !== '' ? $filters['operation'] : null;
    $baseQuery['outcome'] = $filters['outcome'] !== '' ? $filters['outcome'] : null;
    $baseQuery['source'] = $filters['source'] !== '' ? $filters['source'] : null;
    $baseQuery['has_diff'] = $filters['has_diff'] ? '1' : null;
}
$hasActiveFilters = false;
foreach ($baseQuery as $k => $v) {
    if ($k !== 'tab' && $v !== null) {
        $hasActiveFilters = true;
        break;
    }
}
$exportHref = '/asset/audit/export' . Ctx::queryString($baseQuery);
$closeInspectHref = '/asset/audit' . Ctx::queryString([...$baseQuery, 'page' => $result['page'] > 1 ? $result['page'] : null]);
?>

<section class="ap-head">
    <div class="ap-head-main">
        <div>
            <h1 class="ap-title"><?= $te('audit.page_title') ?></h1>
            <p class="ap-subtitle"><?= $te('audit.page_subtitle') ?></p>
        </div>
        <div class="ap-head-actions">
            <a class="ad-btn ad-btn-secondary" href="<?= $e($exportHref) ?>" title="<?= $te('audit.export_title', ['limit' => number_format($exportLimit)]) ?>">
                <svg aria-hidden="true"><use href="<?= $iconSprite ?>#download"></use></svg>
                <span><?= $te('audit.btn_export_csv') ?></span>
            </a>
        </div>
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
        <div><?= $tm((string) reset($errors)) ?></div>
    </div>
<?php endif; ?>

<section class="ap-kpi-band" aria-label="<?= $te('audit.kpi_aria') ?>">
    <div class="ap-kpi-cell ap-kpi-hero">
        <span class="ap-kpi-label"><?= $te('audit.kpi_total') ?></span>
        <div class="ap-kpi-value"><?= number_format($summary['total_audit']) ?></div>
        <span class="ap-kpi-sub"><?= $te('audit.kpi_total_sub') ?></span>
    </div>
    <div class="ap-kpi-cell">
        <span class="ap-kpi-label"><?= $te('audit.kpi_last_7d') ?></span>
        <div class="ap-kpi-value"><?= number_format($summary['last_7d']) ?></div>
        <span class="ap-kpi-sub"><?= $te('audit.kpi_last_7d_sub') ?></span>
    </div>
    <div class="ap-kpi-cell">
        <span class="ap-kpi-label"><?= $te('audit.kpi_non_success') ?></span>
        <div class="ap-kpi-value"><?= number_format($summary['non_success']) ?></div>
        <span class="ap-kpi-sub"><?= $te('audit.kpi_non_success_sub') ?></span>
    </div>
    <div class="ap-kpi-cell">
        <span class="ap-kpi-label"><?= $te('audit.kpi_actors') ?></span>
        <div class="ap-kpi-value"><?= number_format($summary['distinct_actors']) ?></div>
        <span class="ap-kpi-sub"><?= $te('audit.kpi_actors_sub', ['activity' => number_format($summary['total_activity'])]) ?></span>
    </div>
</section>

<nav class="ap-tabs" aria-label="<?= $te('audit.tabs_aria') ?>">
    <a class="ap-tab<?= !$isActivity ? ' is-active' : '' ?>" href="/asset/audit">
        <?= $te('audit.tab_audit') ?> <span class="ap-tab-count"><?= number_format($summary['total_audit']) ?></span>
    </a>
    <?php if ($canViewActivity): ?>
        <a class="ap-tab<?= $isActivity ? ' is-active' : '' ?>" href="/asset/audit?tab=activity">
            <?= $te('audit.tab_activity') ?> <span class="ap-tab-count"><?= number_format($summary['total_activity']) ?></span>
        </a>
    <?php endif; ?>
</nav>

<?php if ($inspectEntry !== null && !$isActivity): ?>
    <section class="ap-card ap-panel-card" aria-label="<?= $te('audit.inspect_title') ?>">
        <header class="ap-card-head">
            <div>
                <h2><?= $te('audit.inspect_title') ?> <span class="ap-code">#<?= (int) $inspectEntry['id'] ?></span></h2>
                <p><?= $tm((string) $inspectEntry['summary']) ?></p>
            </div>
            <a class="ad-btn ad-btn-secondary" href="<?= $e($closeInspectHref) ?>"><?= $te('common.close') ?></a>
        </header>
        <div class="ap-card-pad">
            <dl class="ap-audit-meta">
                <div>
                    <dt><?= $te('audit.col_timestamp') ?></dt>
                    <dd><?= $e(EthiopianCalendar::formatUtcTimestamp((string) $inspectEntry['occurred_at'], true)) ?></dd>
                </div>
                <div>
                    <dt><?= $te('audit.col_actor') ?></dt>
                    <dd><?= $e($inspectEntry['actor_name']) ?></dd>
                </div>
                <div>
                    <dt><?= $te('audit.col_module') ?></dt>
                    <dd><span class="ap-pill ap-pill-muted"><?= $e($lookup('audit.mod_', (string) $inspectEntry['module'])) ?></span></dd>
                </div>
                <div>
                    <dt><?= $te('audit.col_operation') ?></dt>
                    <dd><span class="ap-code"><?= $e($inspectEntry['operation']) ?></span></dd>
                </div>
                <div>
                    <dt><?= $te('audit.col_record') ?></dt>
                    <dd>
                        <span><?= $e($lookup('audit.etype_', (string) $inspectEntry['entity_type'])) ?></span>
                        <?php if (!empty($inspectEntry['entity_code']) && !empty($inspectEntry['entity_url'])): ?>
                            · <a class="ap-code-link" href="<?= $e($inspectEntry['entity_url']) ?>"><?= $e($inspectEntry['entity_code']) ?></a>
                        <?php elseif (!empty($inspectEntry['entity_code'])): ?>
                            · <span class="ap-code"><?= $e($inspectEntry['entity_code']) ?></span>
                        <?php endif; ?>
                    </dd>
                </div>
                <div>
                    <dt><?= $te('audit.col_outcome') ?></dt>
                    <dd><span class="ap-pill ap-pill-<?= $e(AuditCatalog::outcomeTone((string) $inspectEntry['outcome'])) ?>"><?= $e($lookup('common.outcome_', (string) $inspectEntry['outcome'])) ?></span></dd>
                </div>
                <div>
                    <dt><?= $te('audit.col_source') ?></dt>
                    <dd><span class="ap-code"><?= $e($inspectEntry['source']) ?></span></dd>
                </div>
            </dl>

            <h3 class="ap-diff-heading"><?= $te('audit.diff_heading') ?> <span class="ap-tab-count"><?= count($inspectDiff) ?></span></h3>
            <p class="ap-muted ap-diff-note"><?= $te('audit.diff_redaction_note') ?></p>

            <?php if ($inspectDiff === []): ?>
                <p class="ap-note-muted"><?= $te('audit.diff_empty') ?></p>
            <?php else: ?>
                <div class="ap-table-wrap ap-mt-12">
                    <table class="ap-table ap-diff-table">
                        <thead>
                            <tr>
                                <th><?= $te('audit.diff_col_field') ?></th>
                                <th><?= $te('audit.diff_col_change') ?></th>
                                <th><?= $te('audit.diff_col_before') ?></th>
                                <th><?= $te('audit.diff_col_after') ?></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($inspectDiff as $dr): ?>
                                <tr class="ap-diff-row-<?= $e($dr['kind']) ?>">
                                    <td><span class="ap-code"><?= $e($dr['field']) ?></span></td>
                                    <td>
                                        <span class="ap-pill ap-pill-<?= $dr['kind'] === 'added' ? 'ok' : ($dr['kind'] === 'removed' ? 'danger' : 'info') ?>">
                                            <?= $te('audit.diff_kind_' . $dr['kind']) ?>
                                        </span>
                                    </td>
                                    <td class="ap-diff-val ap-diff-before"><?= $e($dr['before']) ?></td>
                                    <td class="ap-diff-val ap-diff-after"><?= $e($dr['after']) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>

            <?php if ($inspectBefore !== null || $inspectAfter !== null): ?>
                <div class="ap-audit-raw-grid ap-mt-12">
                    <details class="ap-audit-details">
                        <summary><?= $te('audit.raw_before') ?></summary>
                        <?php if ($inspectBefore !== null): ?>
                            <pre class="ap-audit-json"><?= $e($inspectBefore) ?></pre>
                        <?php else: ?>
                            <p class="ap-note-muted"><?= $te('audit.raw_none') ?></p>
                        <?php endif; ?>
                    </details>
                    <details class="ap-audit-details">
                        <summary><?= $te('audit.raw_after') ?></summary>
                        <?php if ($inspectAfter !== null): ?>
                            <pre class="ap-audit-json"><?= $e($inspectAfter) ?></pre>
                        <?php else: ?>
                            <p class="ap-note-muted"><?= $te('audit.raw_none') ?></p>
                        <?php endif; ?>
                    </details>
                </div>
            <?php endif; ?>
        </div>
    </section>
<?php endif; ?>

<section class="ap-card" aria-label="<?= $te($isActivity ? 'audit.table_activity_aria' : 'audit.table_audit_aria') ?>">
    <form method="get" action="/asset/audit" class="ap-card-pad ap-audit-filter-form">
        <?php if ($isActivity): ?>
            <input type="hidden" name="tab" value="activity">
        <?php endif; ?>
        <div class="ap-audit-filters">
            <div class="ap-field">
                <label class="ap-label" for="audit-q"><?= $te('audit.filter_search') ?></label>
                <input id="audit-q" type="search" name="q" class="ap-input ap-input-full" value="<?= $e($filters['q']) ?>" placeholder="<?= $te($isActivity ? 'audit.search_activity_ph' : 'audit.search_audit_ph') ?>" maxlength="120">
            </div>

            <?php if (!$isActivity): ?>
                <div class="ap-field">
                    <label class="ap-label" for="audit-mod"><?= $te('audit.col_module') ?></label>
                    <select id="audit-mod" name="module" class="ap-select ap-select-full">
                        <option value=""><?= $te('audit.all_modules') ?></option>
                        <?php foreach ($allowedModules as $m): ?>
                            <option value="<?= $e($m) ?>"<?= $filters['module'] === $m ? ' selected' : '' ?>><?= $e($lookup('audit.mod_', $m)) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="ap-field">
                    <label class="ap-label" for="audit-etype"><?= $te('audit.col_entity_type') ?></label>
                    <select id="audit-etype" name="entity_type" class="ap-select ap-select-full">
                        <option value=""><?= $te('audit.all_entity_types') ?></option>
                        <?php foreach (AuditCatalog::ENTITY_TYPES as $et): ?>
                            <option value="<?= $e($et) ?>"<?= $filters['entity_type'] === $et ? ' selected' : '' ?>><?= $e($lookup('audit.etype_', $et)) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="ap-field">
                    <label class="ap-label" for="audit-op"><?= $te('audit.col_operation') ?></label>
                    <select id="audit-op" name="operation" class="ap-select ap-select-full">
                        <option value=""><?= $te('audit.all_operations') ?></option>
                        <?php foreach ($filterOptions['operations'] as $op): ?>
                            <option value="<?= $e($op) ?>"<?= $filters['operation'] === $op ? ' selected' : '' ?>><?= $e($op) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="ap-field">
                    <label class="ap-label" for="audit-outcome"><?= $te('audit.col_outcome') ?></label>
                    <select id="audit-outcome" name="outcome" class="ap-select ap-select-full">
                        <option value=""><?= $te('audit.all_outcomes') ?></option>
                        <?php foreach (AuditCatalog::OUTCOMES as $oc): ?>
                            <option value="<?= $e($oc) ?>"<?= $filters['outcome'] === $oc ? ' selected' : '' ?>><?= $e($lookup('common.outcome_', $oc)) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            <?php else: ?>
                <div class="ap-field">
                    <label class="ap-label" for="audit-evtype"><?= $te('audit.col_event_type') ?></label>
                    <select id="audit-evtype" name="event_type" class="ap-select ap-select-full">
                        <option value=""><?= $te('audit.all_event_types') ?></option>
                        <?php foreach (AuditCatalog::ACTIVITY_EVENT_TYPES as $evt): ?>
                            <option value="<?= $e($evt) ?>"<?= $filters['event_type'] === $evt ? ' selected' : '' ?>><?= $e($lookup('audit.evt_', $evt)) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            <?php endif; ?>

            <div class="ap-field">
                <label class="ap-label" for="audit-actor"><?= $te('audit.col_actor') ?></label>
                <select id="audit-actor" name="actor" class="ap-select ap-select-full">
                    <option value=""><?= $te('audit.all_actors') ?></option>
                    <?php foreach ($filterOptions['actors'] as $ac): ?>
                        <option value="<?= $e($ac) ?>"<?= $filters['actor'] === $ac ? ' selected' : '' ?>><?= $e($ac) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="ap-field">
                <label class="ap-label" for="audit-from-ec"><?= $te('audit.filter_from_ec') ?></label>
                <?php
                $dpId = 'audit-from-ec';
                $dpName = 'from_ec';
                $dpValue = $filters['from_ec'];
                $dpRequired = false;
                $dpInputClass = 'ap-input ap-input-full';
                require dirname(__DIR__) . '/components/ethiopian-datepicker.php';
                ?>
                <?php if (isset($errors['from_ec'])): ?><span class="ap-err"><?= $tm($errors['from_ec']) ?></span><?php endif; ?>
            </div>

            <div class="ap-field">
                <label class="ap-label" for="audit-to-ec"><?= $te('audit.filter_to_ec') ?></label>
                <?php
                $dpId = 'audit-to-ec';
                $dpName = 'to_ec';
                $dpValue = $filters['to_ec'];
                $dpRequired = false;
                $dpInputClass = 'ap-input ap-input-full';
                require dirname(__DIR__) . '/components/ethiopian-datepicker.php';
                ?>
                <?php if (isset($errors['to_ec'])): ?><span class="ap-err"><?= $tm($errors['to_ec']) ?></span><?php endif; ?>
            </div>
        </div>

        <div class="ap-audit-filter-actions">
            <div class="ap-actions">
                <button type="submit" class="ap-btn-sm ap-btn-primary-sm"><?= $te('common.filter') ?></button>
                <?php if ($hasActiveFilters): ?>
                    <a class="ap-btn-sm" href="/asset/audit<?= $isActivity ? '?tab=activity' : '' ?>"><?= $te('common.reset') ?></a>
                <?php endif; ?>
                <?php if (!$isActivity): ?>
                    <label class="ap-audit-check">
                        <input type="checkbox" name="has_diff" value="1"<?= $filters['has_diff'] ? ' checked' : '' ?>>
                        <span><?= $te('audit.filter_has_diff') ?></span>
                    </label>
                <?php endif; ?>
            </div>
            <span class="ap-muted"><?= $te('audit.scope_badge') ?></span>
        </div>
    </form>

    <?php if ($result['items'] === []): ?>
        <div class="ap-empty">
            <span class="ap-empty-icon" aria-hidden="true"><svg aria-hidden="true"><use href="<?= $iconSprite ?>#history"></use></svg></span>
            <h3><?= $te('audit.empty_title') ?></h3>
            <p><?= $te($hasActiveFilters ? 'audit.empty_filtered' : 'audit.empty_body') ?></p>
        </div>
    <?php elseif (!$isActivity): ?>
        <div class="ap-table-wrap">
            <table class="ap-table">
                <thead>
                    <tr>
                        <th><?= $te('audit.col_timestamp') ?></th>
                        <th><?= $te('audit.col_actor') ?></th>
                        <th><?= $te('audit.col_module') ?></th>
                        <th><?= $te('audit.col_operation') ?></th>
                        <th><?= $te('audit.col_record') ?></th>
                        <th><?= $te('audit.col_summary') ?></th>
                        <th><?= $te('audit.col_outcome') ?></th>
                        <th><?= $te('common.actions') ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php $inspectedId = $inspectEntry !== null ? (int) $inspectEntry['id'] : 0; ?>
                    <?php foreach ($result['items'] as $row): ?>
                        <?php
                        $rid = (int) $row['id'];
                        $inspectHref = '/asset/audit' . Ctx::queryString([
                            ...$baseQuery,
                            'page' => $result['page'] > 1 ? $result['page'] : null,
                            'inspect' => $rid,
                        ]);
                        ?>
                        <tr<?= $rid === $inspectedId ? ' class="ap-row-highlight"' : '' ?>>
                            <td class="ap-nowrap"><?= $e(EthiopianCalendar::formatUtcTimestamp((string) $row['occurred_at'], true)) ?></td>
                            <td><?= $e($row['actor_name']) ?></td>
                            <td><span class="ap-pill ap-pill-muted"><?= $e($lookup('audit.mod_', (string) $row['module'])) ?></span></td>
                            <td><span class="ap-code"><?= $e($row['operation']) ?></span></td>
                            <td>
                                <span class="ap-item-sub"><?= $e($lookup('audit.etype_', (string) $row['entity_type'])) ?></span>
                                <?php if (!empty($row['entity_code']) && !empty($row['entity_url'])): ?>
                                    <div><a class="ap-code-link" href="<?= $e($row['entity_url']) ?>"><?= $e($row['entity_code']) ?></a></div>
                                <?php elseif (!empty($row['entity_code'])): ?>
                                    <div><span class="ap-code"><?= $e($row['entity_code']) ?></span></div>
                                <?php endif; ?>
                            </td>
                            <td><?= $tm((string) $row['summary']) ?></td>
                            <td><span class="ap-pill ap-pill-<?= $e(AuditCatalog::outcomeTone((string) $row['outcome'])) ?>"><?= $e($lookup('common.outcome_', (string) $row['outcome'])) ?></span></td>
                            <td>
                                <a class="ap-btn-sm" href="<?= $e($inspectHref) ?>">
                                    <svg aria-hidden="true"><use href="<?= $iconSprite ?>#eye"></use></svg>
                                    <span><?= $te(!empty($row['has_payload']) ? 'audit.btn_inspect_diff' : 'common.view') ?></span>
                                </a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php else: ?>
        <div class="ap-table-wrap">
            <table class="ap-table">
                <thead>
                    <tr>
                        <th><?= $te('audit.col_timestamp') ?></th>
                        <th><?= $te('audit.col_event_type') ?></th>
                        <th><?= $te('audit.col_asset') ?></th>
                        <th><?= $te('audit.col_title') ?></th>
                        <th><?= $te('audit.col_ref') ?></th>
                        <th><?= $te('audit.col_actor') ?></th>
                        <th><?= $te('audit.col_amount') ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($result['items'] as $row): ?>
                        <tr>
                            <td class="ap-nowrap"><?= $e(EthiopianCalendar::formatUtcTimestamp((string) $row['occurred_at'], true)) ?></td>
                            <td><span class="ap-pill ap-pill-<?= $e(AuditCatalog::eventTypeTone((string) $row['event_type'])) ?>"><?= $e($lookup('audit.evt_', (string) $row['event_type'])) ?></span></td>
                            <td>
                                <?php if (!empty($row['asset_id']) && !empty($row['asset_number'])): ?>
                                    <a class="ap-code-link" href="/asset/items/<?= (int) $row['asset_id'] ?>"><?= $e($row['asset_number']) ?></a>
                                <?php elseif (!empty($row['asset_number'])): ?>
                                    <span class="ap-code"><?= $e($row['asset_number']) ?></span>
                                <?php else: ?>
                                    <span class="ap-muted">—</span>
                                <?php endif; ?>
                            </td>
                            <td><?= $tm((string) $row['title']) ?></td>
                            <td>
                                <?php if (!empty($row['reference_code'])): ?>
                                    <span class="ap-code"><?= $e($row['reference_code']) ?></span>
                                <?php else: ?>
                                    <span class="ap-muted">—</span>
                                <?php endif; ?>
                            </td>
                            <td><?= $e($row['actor_name'] ?? '—') ?></td>
                            <td class="ap-nowrap">
                                <?= $row['amount_cents'] !== null ? $e(EtbMoney::ofMinor((int) $row['amount_cents'])->format(true, true)) : '—' ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>

    <?php if ($result['total_pages'] > 1): ?>
        <div class="ap-pager">
            <span><?= $te('common.page_of', ['page' => $result['page'], 'total' => $result['total_pages']]) ?></span>
            <div class="ap-pager-links">
                <?php if ($result['page'] > 1): ?>
                    <a class="ap-btn-sm" href="/asset/audit<?= $e(Ctx::queryString([...$baseQuery, 'page' => $result['page'] - 1])) ?>"><?= $te('common.previous') ?></a>
                <?php endif; ?>
                <?php if ($result['page'] < $result['total_pages']): ?>
                    <a class="ap-btn-sm" href="/asset/audit<?= $e(Ctx::queryString([...$baseQuery, 'page' => $result['page'] + 1])) ?>"><?= $te('common.next') ?></a>
                <?php endif; ?>
            </div>
        </div>
    <?php endif; ?>
</section>
