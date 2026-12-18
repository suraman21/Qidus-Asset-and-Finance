<?php

declare(strict_types=1);

use App\Core\Http\AssetUrl;
use App\Modules\Assets\Presentation\Web\AssetWorkspaceContext as Ctx;
use App\Platform\Calendar\EthiopianCalendar;
use App\Platform\I18n\Locale;
use App\Platform\I18n\Translator;
use App\Platform\Reports\Domain\ReportResult;

/**
 * Standalone printable report sheet (strict CSP: script-src 'none', zero inline JS/CSS).
 * Browser Print -> Save as PDF supports full Amharic/Ethiopic font shaping natively.
 *
 * @var array<string, mixed> $def
 * @var array<string, mixed> $filters
 * @var ReportResult $result
 * @var bool $canExport
 * @var string $generatedEc
 * @var string $actorDisplay
 * @var int $printLimit
 * @var array<string, mixed> $queryParams
 * @var string $pageTitle
 * @var string $stylesheet
 * @var string $extraStylesheet
 * @var ?string $i18nStylesheet
 * @var ?string $csrfToken
 * @var callable(mixed): string $e
 */
$te = static fn (string $k, array $p = []): string => Translator::e($k, $p);
$slug = (string) $def['slug'];
$qs = Ctx::queryString($queryParams);
$backHref = '/asset/reports/' . $slug . $qs;
$exportHref = '/asset/reports/' . $slug . '/export' . $qs;
$resolvedI18nCss = (is_string($i18nStylesheet ?? null) && $i18nStylesheet !== '')
    ? $i18nStylesheet
    : htmlspecialchars(AssetUrl::versioned('/assets/css/i18n.css', dirname(__DIR__, 3) . '/public'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

if (!empty($def['supports_date_range'])) {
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
?>
<!doctype html>
<html lang="<?= $e(Locale::current()) ?>">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= $e($pageTitle) ?> · <?= $te('errors.title_suffix') ?></title>
    <link rel="stylesheet" href="<?= $stylesheet ?>">
    <link rel="stylesheet" href="<?= $extraStylesheet ?>">
    <link rel="stylesheet" href="<?= $resolvedI18nCss ?>">
</head>
<body class="ap-rpt-print-page">
    <div class="ap-label-bar ap-rpt-print-bar">
        <a class="ap-btn-sm" href="<?= $e($backHref) ?>">← <?= $te('reports.btn_back_preview') ?></a>
        <span><?= $te('assets.label_print_hint_1') ?> <strong>Ctrl+P</strong> <?= $te('assets.label_print_hint_2') ?> <strong>Cmd+P</strong><?= $te('assets.label_print_hint_3') ?></span>
        <?php if ($canExport): ?>
            <a class="ap-btn-sm" href="<?= $e($exportHref) ?>"><?= $te('reports.btn_export_csv') ?></a>
        <?php endif; ?>
        <?php if (is_string($csrfToken ?? null) && $csrfToken !== ''): ?>
            <?php
            $langToggleCsrf = $csrfToken;
            $langToggleVariant = 'compact';
            $langToggleNext = '/asset/reports/' . $slug . '/print';
            require dirname(__DIR__) . '/components/language-toggle.php';
            ?>
        <?php endif; ?>
    </div>

    <?php
    $orgId = is_array($orgIdentity ?? null) ? $orgIdentity : [];
    $orgNameDisplay = trim((string) ($orgId['name'] ?? '')) !== ''
        ? trim((string) $orgId['name'])
        : \App\Platform\I18n\Translator::text('common.brand_name');
    $orgDeptDisplay = trim((string) ($orgId['department'] ?? '')) !== ''
        ? trim((string) $orgId['department'])
        : \App\Platform\I18n\Translator::text('common.brand_asset_inventory');
    $orgContactParts = array_values(array_filter([
        trim((string) ($orgId['address'] ?? '')),
        trim((string) ($orgId['phone'] ?? '')),
        trim((string) ($orgId['email'] ?? '')),
    ], static fn (string $v): bool => $v !== ''));
    ?>
    <article class="ap-rpt-sheet">
        <header class="ap-rpt-sheet-hdr">
            <div>
                <p class="ap-rpt-org"><?= $e($orgNameDisplay . ' · ' . $orgDeptDisplay) ?></p>
                <?php if ($orgContactParts !== []): ?>
                    <p class="ap-rpt-org-contact"><?= $e(implode(' · ', $orgContactParts)) ?></p>
                <?php endif; ?>
                <h1><?= $e($pageTitle) ?></h1>
                <p class="ap-rpt-sheet-desc"><?= $te((string) $def['desc_key']) ?></p>
            </div>
            <div class="ap-rpt-sheet-code">
                <span class="ap-code"><?= $e($def['code']) ?></span>
                <span><?= $te('reports.group_' . (string) $def['group']) ?></span>
            </div>
        </header>

        <dl class="ap-rpt-sheet-meta">
            <div>
                <dt><?= $te('reports.meta_period') ?></dt>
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
                        <?= $te('reports.meta_filters_none') ?>
                    <?php else: ?>
                        <?php
                        $parts = [];
                        foreach ($result->activeFilters as $af) {
                            $parts[] = Translator::text($af['label_key']) . ': ' . $af['value'];
                        }
                        ?>
                        <?= $e(implode(' · ', $parts)) ?>
                    <?php endif; ?>
                </dd>
            </div>
        </dl>

        <?php if ($result->kpis !== []): ?>
            <div class="ap-rpt-kpi-grid">
                <?php foreach ($result->kpis as $kpi): ?>
                    <div class="ap-rpt-kpi-box">
                        <span><?= $te($kpi['label_key']) ?></span>
                        <strong><?= $e($kpi['value']) ?></strong>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <?php if ($result->truncated): ?>
            <p class="ap-rpt-trunc-note">
                <?= $te('reports.print_truncated', ['shown' => number_format($printLimit), 'total' => number_format($result->total)]) ?>
            </p>
        <?php endif; ?>

        <?php if ($result->rows === []): ?>
            <p class="ap-note-muted"><?= $te('reports.empty_title') ?></p>
        <?php else: ?>
            <table class="ap-rpt-table">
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
                                <?php $cell = $row[$col['key']] ?? ['text' => '—', 'kind' => 'text', 'href' => null, 'tone' => null]; ?>
                                <td<?= $col['align'] === 'right' ? ' class="ap-num"' : '' ?>><?= $e($cell['text']) ?></td>
                            <?php endforeach; ?>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>

        <footer class="ap-rpt-sheet-foot">
            <span><?= $te('reports.print_row_summary', ['shown' => number_format(count($result->rows)), 'total' => number_format($result->total)]) ?></span>
            <span><?= $e($orgNameDisplay . ' · ' . $def['code']) ?></span>
        </footer>
    </article>
</body>
</html>
