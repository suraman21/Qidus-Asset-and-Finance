<?php

declare(strict_types=1);

use App\Platform\Calendar\EthiopianCalendar;
use App\Platform\I18n\Translator;
use App\Platform\Numbering\ManageNumberingSeriesUseCase;
use App\Platform\Numbering\SequenceNumberGenerator;

/**
 * S-04 Numbering Configuration — editable (with `assets:numbering:edit`) or read-only.
 * Strict CSP (`script-src 'none'`, `style-src 'self'`). Zero inline scripts or styles.
 *
 * @var list<array<string, mixed>> $series
 * @var int $totalSeries
 * @var int $issuedSeriesCount
 * @var int $totalIssuedCount
 * @var ?string $lastUpdatedAt
 * @var list<string> $modules
 * @var string $search
 * @var string $moduleFilter
 * @var bool $canEdit
 * @var bool $canAudit
 * @var bool $canSettings
 * @var array<string, string> $errors
 * @var array<string, mixed> $submittedSeries
 * @var string $fiscalYearLabel
 * @var ?array{tone:string, message:string} $flash
 * @var string $csrfToken
 * @var string $iconSprite
 * @var callable(mixed): string $e
 */

$t = static fn (string $k, array $p = []): string => Translator::text($k, $p);
$te = static fn (string $k, array $p = []): string => Translator::e($k, $p);
$tm = static fn (string $msg): string => $e(Translator::message($msg));

$hasFilters = $search !== '' || $moduleFilter !== '';
$lastUpdatedEc = (is_string($lastUpdatedAt) && trim($lastUpdatedAt) !== '')
    ? EthiopianCalendar::formatUtcTimestamp($lastUpdatedAt, true)
    : '';
$moduleLabels = [
    'Fixed Assets' => $t('assets.num_mod_assets'),
    'Inventory' => $t('assets.num_mod_inventory'),
    'Procurement' => $t('assets.num_mod_procurement'),
    'Shared Platform' => $t('assets.num_mod_platform'),
];
?>

<section class="ap-head">
    <div class="ap-head-main">
        <div>
            <h1 class="ap-title"><?= $te('assets.num_title') ?></h1>
            <p class="ap-subtitle"><?= $te('assets.num_subtitle') ?></p>
            <?php if ($lastUpdatedEc !== ''): ?>
                <p class="ap-set-meta"><?= $te('assets.num_last_updated', ['date' => $lastUpdatedEc]) ?></p>
            <?php endif; ?>
        </div>
        <div class="ap-actions">
            <?php if ($canSettings): ?>
                <a class="ad-btn ad-btn-secondary" href="/asset/settings">
                    <svg aria-hidden="true"><use href="<?= $iconSprite ?>#arrow-left"></use></svg>
                    <span><?= $te('assets.nav_settings') ?></span>
                </a>
            <?php endif; ?>
            <?php if ($canAudit): ?>
                <a class="ad-btn ad-btn-secondary" href="/asset/audit?module=assets&amp;entity_type=numbering_series">
                    <svg aria-hidden="true"><use href="<?= $iconSprite ?>#history"></use></svg>
                    <span><?= $te('assets.num_btn_history') ?></span>
                </a>
            <?php endif; ?>
            <?php if ($canEdit && $series !== []): ?>
                <button type="submit" form="num-config-form" class="ad-btn ad-btn-primary">
                    <svg aria-hidden="true"><use href="<?= $iconSprite ?>#check"></use></svg>
                    <span><?= $te('common.save_changes') ?></span>
                </button>
            <?php endif; ?>
        </div>
    </div>
</section>

<?php if ($flash !== null): ?>
    <div class="ap-flash ap-flash-<?= $e($flash['tone']) ?> ap-mb-16" role="status">
        <svg aria-hidden="true"><use href="<?= $iconSprite ?>#<?= $flash['tone'] === 'ok' ? 'check-circle' : ($flash['tone'] === 'info' ? 'info' : 'alert') ?>"></use></svg>
        <div><?= $tm($flash['message']) ?></div>
    </div>
<?php endif; ?>

<?php if ($errors !== []): ?>
    <div class="ap-flash ap-flash-danger ap-mb-16" role="alert">
        <svg aria-hidden="true"><use href="<?= $iconSprite ?>#alert"></use></svg>
        <div>
            <strong><?= $te('assets.set_fix_errors') ?></strong>
            <ul class="ap-error-list">
                <?php foreach ($errors as $msg): ?>
                    <li><?= $tm($msg) ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
    </div>
<?php endif; ?>

<section class="ap-num-kpis ap-mb-16" aria-label="<?= $te('assets.num_summary_aria') ?>">
    <article class="ap-num-kpi ap-num-kpi-accent">
        <span class="ap-num-kpi-label"><?= $te('assets.num_kpi_series_label', ['fy' => $fiscalYearLabel]) ?></span>
        <strong class="ap-num-kpi-val"><?= (int) $totalSeries ?></strong>
        <span class="ap-num-kpi-sub"><?= $te('assets.num_kpi_series_sub') ?></span>
    </article>
    <article class="ap-num-kpi">
        <span class="ap-num-kpi-label"><?= $te('assets.num_kpi_format_label') ?></span>
        <strong class="ap-num-kpi-val"><?= $te('assets.num_kpi_format_val') ?></strong>
        <span class="ap-num-kpi-sub"><?= $te('assets.num_kpi_format_sub') ?></span>
    </article>
    <article class="ap-num-kpi">
        <span class="ap-num-kpi-label"><?= $te('assets.num_kpi_reset_label') ?></span>
        <strong class="ap-num-kpi-val"><?= $te('common.never') ?></strong>
        <span class="ap-num-kpi-sub"><?= $te('assets.num_kpi_reset_sub') ?></span>
    </article>
    <article class="ap-num-kpi">
        <span class="ap-num-kpi-label"><?= $te('assets.num_kpi_issued_label') ?></span>
        <strong class="ap-num-kpi-val"><?= (int) $issuedSeriesCount ?> / <?= (int) $totalSeries ?></strong>
        <span class="ap-num-kpi-sub"><?= $te('assets.num_kpi_issued_sub', ['count' => number_format($totalIssuedCount)]) ?></span>
    </article>
</section>

<?php if (!$canEdit): ?>
    <div class="ap-flash ap-flash-info ap-mb-16" role="note">
        <svg aria-hidden="true"><use href="<?= $iconSprite ?>#lock"></use></svg>
        <div><?= $te('assets.num_readonly_notice') ?></div>
    </div>
<?php endif; ?>

<section class="ap-card ap-mb-16" aria-label="<?= $te('assets.num_table_aria') ?>">
    <header class="ap-card-head">
        <div>
            <h2><?= $te('assets.num_card_title') ?></h2>
            <p><?= $te('assets.num_card_sub_before') ?> <code>SELECT ... FOR UPDATE</code> <?= $te('assets.num_card_sub_after') ?></p>
        </div>
    </header>

    <div class="ap-toolbar">
        <form method="get" action="/asset/numbering" class="ap-filter-row">
            <input type="search" name="q" value="<?= $e($search) ?>" placeholder="<?= $te('assets.num_search_ph') ?>" class="ap-input ap-search-input" aria-label="<?= $te('assets.num_search_ph') ?>">
            <select name="module" class="ap-select" aria-label="<?= $te('assets.num_filter_module') ?>">
                <option value=""><?= $te('assets.num_all_modules') ?></option>
                <?php foreach ($modules as $mod): ?>
                    <option value="<?= $e($mod) ?>"<?= $moduleFilter === $mod ? ' selected' : '' ?>><?= $e($moduleLabels[$mod] ?? $mod) ?></option>
                <?php endforeach; ?>
            </select>
            <button type="submit" class="ad-btn ad-btn-secondary"><?= $te('common.apply') ?></button>
            <?php if ($hasFilters): ?>
                <a class="ap-btn-sm" href="/asset/numbering"><?= $te('common.clear') ?></a>
            <?php endif; ?>
        </form>
    </div>

    <?php if ($series === []): ?>
        <div class="ap-empty">
            <span class="ap-empty-icon" aria-hidden="true"><svg aria-hidden="true"><use href="<?= $iconSprite ?>#hash"></use></svg></span>
            <h3><?= $te('assets.num_empty_title') ?></h3>
            <p><?= $te('assets.num_empty_body') ?></p>
        </div>
    <?php else: ?>
        <?php if ($canEdit): ?>
            <form id="num-config-form" method="post" action="/asset/numbering" novalidate>
                <input type="hidden" name="_csrf" value="<?= $e($csrfToken) ?>">
                <?php if ($search !== ''): ?>
                    <input type="hidden" name="filter_q" value="<?= $e($search) ?>">
                <?php endif; ?>
                <?php if ($moduleFilter !== ''): ?>
                    <input type="hidden" name="filter_module" value="<?= $e($moduleFilter) ?>">
                <?php endif; ?>
        <?php endif; ?>

        <div class="ap-table-wrap">
            <table class="ap-table">
                <thead>
                    <tr>
                        <th><?= $te('assets.col_series') ?></th>
                        <th><?= $te('assets.col_prefix') ?></th>
                        <th><?= $te('assets.num_col_pattern') ?></th>
                        <th><?= $te('assets.col_digits') ?></th>
                        <th><?= $te('assets.col_next_num') ?></th>
                        <th><?= $te('assets.col_last_issued') ?></th>
                        <th><?= $te('assets.num_col_reset') ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($series as $s): ?>
                        <?php
                        $sKey = (string) $s['series_key'];
                        $curPrefix = (string) $s['prefix'];
                        $curDigits = (int) $s['digits'];
                        $curNext = (int) $s['next_number'];
                        $prefixLocked = !empty($s['prefix_locked']);
                        $subRow = is_array($submittedSeries[$sKey] ?? null) ? $submittedSeries[$sKey] : [];
                        $valPrefix = $prefixLocked ? $curPrefix : (string) ($subRow['prefix'] ?? $curPrefix);
                        $valDigits = (string) ($subRow['digits'] ?? (string) $curDigits);
                        $valNext = (string) ($subRow['next_number'] ?? (string) $curNext);
                        $errPrefix = $errors[$sKey . '.prefix'] ?? null;
                        $errDigits = $errors[$sKey . '.digits'] ?? null;
                        $errNext = $errors[$sKey . '.next_number'] ?? null;
                        $sLabelKey = 'assets.series_' . $sKey . '_label';
                        $sDescKey = 'assets.series_' . $sKey . '_desc';
                        $sLabel = Translator::text($sLabelKey);
                        $sDesc = Translator::text($sDescKey);
                        $modName = (string) $s['module'];
                        $patternSample = SequenceNumberGenerator::formatCode($curPrefix, $curDigits, 1);
                        ?>
                        <tr>
                            <td>
                                <strong><?= $sLabel !== $sLabelKey ? $e($sLabel) : $tm((string) $s['label']) ?></strong>
                                <span class="ap-num-mod-tag"><?= $e($moduleLabels[$modName] ?? $modName) ?></span>
                                <div class="ap-item-sub"><?= $sDesc !== $sDescKey ? $e($sDesc) : $tm((string) $s['description']) ?></div>
                            </td>
                            <td>
                                <?php if ($canEdit && !$prefixLocked): ?>
                                    <input
                                        type="text"
                                        name="series[<?= $e($sKey) ?>][prefix]"
                                        value="<?= $e($valPrefix) ?>"
                                        maxlength="8"
                                        class="ap-input ap-num-prefix-input<?= $errPrefix !== null ? ' is-invalid' : '' ?>"
                                        aria-label="<?= $te('assets.num_aria_prefix', ['key' => $sKey]) ?>"
                                        required
                                    >
                                    <div class="ap-item-sub"><?= $te('assets.num_prefix_editable') ?></div>
                                <?php else: ?>
                                    <span class="ap-code"><?= $e($curPrefix) ?></span>
                                    <?php if ($canEdit && $prefixLocked): ?>
                                        <div class="ap-item-sub ap-num-lock-hint">
                                            <svg aria-hidden="true"><use href="<?= $iconSprite ?>#lock"></use></svg>
                                            <span><?= $te('assets.num_prefix_locked') ?></span>
                                        </div>
                                    <?php endif; ?>
                                <?php endif; ?>
                                <?php if ($errPrefix !== null): ?>
                                    <p class="ap-field-err"><?= $tm($errPrefix) ?></p>
                                <?php endif; ?>
                            </td>
                            <td>
                                <span class="ap-code"><?= $e($patternSample) ?></span>
                                <div class="ap-item-sub"><?= $te('assets.num_key_tag', ['key' => $sKey]) ?></div>
                            </td>
                            <td>
                                <?php if ($canEdit): ?>
                                    <select
                                        name="series[<?= $e($sKey) ?>][digits]"
                                        class="ap-select ap-num-digits-select<?= $errDigits !== null ? ' is-invalid' : '' ?>"
                                        aria-label="<?= $te('assets.num_aria_digits', ['key' => $sKey]) ?>"
                                    >
                                        <?php for ($d = ManageNumberingSeriesUseCase::MIN_DIGITS; $d <= ManageNumberingSeriesUseCase::MAX_DIGITS; $d++): ?>
                                            <option value="<?= $d ?>"<?= (string) $d === $valDigits ? ' selected' : '' ?>><?= $d ?></option>
                                        <?php endfor; ?>
                                    </select>
                                <?php else: ?>
                                    <?= $curDigits ?>
                                <?php endif; ?>
                                <?php if ($errDigits !== null): ?>
                                    <p class="ap-field-err"><?= $tm($errDigits) ?></p>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if ($canEdit): ?>
                                    <input
                                        type="number"
                                        name="series[<?= $e($sKey) ?>][next_number]"
                                        value="<?= $e($valNext) ?>"
                                        min="<?= $curNext ?>"
                                        max="<?= ManageNumberingSeriesUseCase::MAX_NEXT_NUMBER ?>"
                                        step="1"
                                        class="ap-input ap-num-next-input<?= $errNext !== null ? ' is-invalid' : '' ?>"
                                        aria-label="<?= $te('assets.num_aria_next', ['key' => $sKey]) ?>"
                                        required
                                    >
                                    <div class="ap-item-sub"><?= $te('assets.num_next_preview', ['code' => (string) $s['next_code']]) ?></div>
                                <?php else: ?>
                                    <span class="ap-code"><?= $e($s['next_code']) ?></span>
                                <?php endif; ?>
                                <?php if ($errNext !== null): ?>
                                    <p class="ap-field-err"><?= $tm($errNext) ?></p>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if ($s['last_issued_code'] !== null): ?>
                                    <span class="ap-code"><?= $e($s['last_issued_code']) ?></span>
                                    <div class="ap-item-sub"><?= $e(EthiopianCalendar::formatUtcTimestamp($s['last_issued_at'], true)) ?></div>
                                <?php else: ?>
                                    <span class="ap-note-muted"><?= $te('assets.fact_none_issued') ?></span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <span class="ap-pill ap-pill-muted"><?= $te('common.never') ?></span>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <footer class="ap-num-foot">
            <span class="ap-note-muted"><?= $te('assets.num_foot_summary', ['shown' => count($series), 'total' => $totalSeries]) ?></span>
            <?php if ($canEdit): ?>
                <div class="ap-actions">
                    <a class="ap-btn-sm" href="/asset/numbering"><?= $te('assets.set_btn_reset') ?></a>
                    <button type="submit" class="ad-btn ad-btn-primary"><?= $te('common.save_changes') ?></button>
                </div>
            <?php endif; ?>
        </footer>

        <?php if ($canEdit): ?>
            </form>
        <?php endif; ?>
    <?php endif; ?>
</section>

<section class="ap-bottom-3" aria-label="<?= $te('assets.num_guarantees_aria') ?>">
    <article class="ap-card ap-card-pad">
        <div class="ap-label"><?= $te('assets.num_g1_title') ?></div>
        <p class="ap-note-muted ap-mt-8"><?= $te('assets.num_g1_body') ?></p>
    </article>
    <article class="ap-card ap-card-pad">
        <div class="ap-label"><?= $te('assets.num_g2_audited_title') ?></div>
        <p class="ap-note-muted ap-mt-8"><?= $te('assets.num_g2_audited_body') ?></p>
    </article>
    <article class="ap-card ap-card-pad">
        <div class="ap-label"><?= $te('assets.num_g3_title') ?></div>
        <p class="ap-note-muted ap-mt-8"><?= $te('assets.num_g3_body') ?></p>
    </article>
</section>
