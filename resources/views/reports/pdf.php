<?php

declare(strict_types=1);

use App\Platform\Calendar\EthiopianCalendar;
use App\Platform\I18n\Locale;
use App\Platform\I18n\Translator;
use App\Platform\Reports\Domain\ReportResult;

/** @var array<string, mixed> $def */
/** @var array<string, mixed> $filters */
/** @var ReportResult $result */
/** @var string $generatedEc */
/** @var string $actorDisplay */
/** @var int $printLimit */
/** @var array<string, string> $orgIdentity */
$e = static fn (mixed $v): string => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$te = static fn (string $key, array $params = []): string => htmlspecialchars(Translator::text($key, $params), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$title = Translator::text((string)$def['title_key']);
$orgName = trim((string)($orgIdentity['name'] ?? '')) ?: Translator::text('common.brand_name');
$orgDepartment = trim((string)($orgIdentity['department'] ?? '')) ?: Translator::text('common.brand_asset_inventory');
$contact = array_values(array_filter([
    trim((string)($orgIdentity['address'] ?? '')),
    trim((string)($orgIdentity['phone'] ?? '')),
    trim((string)($orgIdentity['email'] ?? '')),
], static fn (string $item): bool => $item !== ''));
if (!empty($def['supports_date_range'])) {
    $from = $filters['from_ec'] !== '' ? EthiopianCalendar::formatStoredDate((string)$filters['from_ec']) : '';
    $to = $filters['to_ec'] !== '' ? EthiopianCalendar::formatStoredDate((string)$filters['to_ec']) : '';
    $period = $from !== '' && $to !== '' ? $from . ' – ' . $to
        : ($from !== '' ? Translator::text('reports.period_from', ['date' => $from])
        : ($to !== '' ? Translator::text('reports.period_to', ['date' => $to]) : Translator::text('reports.period_all')));
} else {
    $period = Translator::text('reports.period_snapshot', ['time' => $generatedEc]);
}
?>
<!doctype html>
<html lang="<?= $e(Locale::current()) ?>">
<head>
    <meta charset="utf-8">
    <title><?= $e($title) ?> · <?= $e($orgName) ?></title>
    <style>
        @page { size: A4 landscape; margin: 14mm 12mm 16mm; }
        * { box-sizing: border-box; }
        body { color: #14233b; font-family: NotoEthiopic, sans-serif; font-size: 9pt; line-height: 1.45; }
        .head { border-bottom: 2px solid #2357a5; padding-bottom: 8px; margin-bottom: 12px; }
        .org { color: #36506e; font-size: 10pt; font-weight: bold; }
        .contact { color: #52677f; font-size: 8pt; margin-top: 2px; }
        h1 { font-size: 18pt; margin: 8px 0 2px; }
        .desc { color: #52677f; margin: 0; }
        .code { color: #2357a5; font-weight: bold; }
        .meta { width: 100%; border-collapse: collapse; margin: 8px 0 12px; }
        .meta td { width: 25%; border: 1px solid #d5dfeb; padding: 6px; vertical-align: top; }
        .meta strong { display: block; color: #52677f; font-size: 7.5pt; margin-bottom: 2px; }
        .kpis { width: 100%; border-collapse: separate; border-spacing: 5px; margin: 4px 0 12px; }
        .kpis td { border: 1px solid #d5dfeb; background: #f5f8fc; padding: 7px; }
        .kpis strong { display: block; font-size: 12pt; color: #1c447f; }
        .truncated { border-left: 3px solid #c77a00; padding: 6px 8px; background: #fff8e8; }
        table.data { width: 100%; border-collapse: collapse; table-layout: auto; }
        .data th { background: #edf2f8; color: #243c5b; font-weight: bold; text-align: left; }
        .data th, .data td { border: 1px solid #d5dfeb; padding: 5px 6px; overflow-wrap: anywhere; }
        .num { text-align: right !important; white-space: nowrap; }
        .empty { border: 1px dashed #b7c5d6; color: #52677f; padding: 14px; text-align: center; }
        .foot { border-top: 1px solid #d5dfeb; color: #52677f; margin-top: 10px; padding-top: 6px; font-size: 8pt; }
    </style>
</head>
<body>
<header class="head">
    <div class="org"><?= $e($orgName . ' · ' . $orgDepartment) ?></div>
    <?php if ($contact !== []): ?><div class="contact"><?= $e(implode(' · ', $contact)) ?></div><?php endif; ?>
    <h1><?= $e($title) ?></h1>
    <p class="desc"><?= $te((string)$def['desc_key']) ?></p>
    <p><span class="code"><?= $e($def['code']) ?></span> · <?= $te('reports.group_' . (string)$def['group']) ?></p>
</header>
<table class="meta" aria-label="Report details"><tr>
    <td><strong><?= $te('reports.meta_period') ?></strong><?= $e($period) ?></td>
    <td><strong><?= $te('reports.meta_generated_at') ?></strong><?= $e($generatedEc) ?></td>
    <td><strong><?= $te('reports.meta_prepared_by') ?></strong><?= $e($actorDisplay) ?></td>
    <td><strong><?= $te('reports.meta_filters') ?></strong><?php if ($result->activeFilters === []): ?><?= $te('reports.meta_filters_none') ?><?php else: ?><?php $parts=[]; foreach ($result->activeFilters as $filter) { $parts[] = Translator::text($filter['label_key']) . ': ' . $filter['value']; } ?><?= $e(implode(' · ', $parts)) ?><?php endif; ?></td>
</tr></table>
<?php if ($result->kpis !== []): ?><table class="kpis"><tr><?php foreach ($result->kpis as $kpi): ?><td><?= $te($kpi['label_key']) ?><strong><?= $e($kpi['value']) ?></strong></td><?php endforeach; ?></tr></table><?php endif; ?>
<?php if ($result->truncated): ?><p class="truncated"><?= $te('reports.print_truncated', ['shown' => number_format($printLimit), 'total' => number_format($result->total)]) ?></p><?php endif; ?>
<?php if ($result->rows === []): ?><div class="empty"><?= $te('reports.empty_title') ?></div><?php else: ?>
<table class="data"><thead><tr><?php foreach ($result->columns as $column): ?><th<?= $column['align'] === 'right' ? ' class="num"' : '' ?>><?= $te($column['label_key']) ?></th><?php endforeach; ?></tr></thead>
<tbody><?php foreach ($result->rows as $row): ?><tr><?php foreach ($result->columns as $column): ?><?php $cell=$row[$column['key']] ?? ['text'=>'—']; ?><td<?= $column['align'] === 'right' ? ' class="num"' : '' ?>><?= $e($cell['text'] ?? '—') ?></td><?php endforeach; ?></tr><?php endforeach; ?></tbody></table>
<?php endif; ?>
<footer class="foot"><?= $te('reports.print_row_summary', ['shown' => number_format(count($result->rows)), 'total' => number_format($result->total)]) ?> · <?= $e($orgName . ' · ' . $def['code']) ?></footer>
</body>
</html>
