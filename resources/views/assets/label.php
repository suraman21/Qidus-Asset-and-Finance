<?php

declare(strict_types=1);

use App\Core\Http\AssetUrl;
use App\Platform\I18n\Locale;
use App\Platform\I18n\Translator;

/**
 * Printable QR asset identification label (standalone, strict CSP, no confidential data).
 *
 * @var array<string, mixed> $asset
 * @var string $qrPayload
 * @var string $pageTitle
 * @var string $stylesheet
 * @var string $extraStylesheet
 * @var ?string $i18nStylesheet
 * @var ?string $csrfToken
 * @var callable(mixed): string $e
 */
$assetId = (int) $asset['id'];
$te = static fn (string $k, array $p = []): string => Translator::e($k, $p);
$resolvedI18nCss = (is_string($i18nStylesheet ?? null) && $i18nStylesheet !== '')
    ? $i18nStylesheet
    : htmlspecialchars(AssetUrl::versioned('/assets/css/i18n.css', dirname(__DIR__, 3) . '/public'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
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
<body class="ap-label-page">
    <div class="ap-label-bar">
        <a class="ap-btn-sm" href="/asset/items/<?= $assetId ?>"><?= $te('assets.label_back') ?></a>
        <span><?= $te('assets.label_print_hint_1') ?> <strong>Ctrl+P</strong> <?= $te('assets.label_print_hint_2') ?> <strong>Cmd+P</strong><?= $te('assets.label_print_hint_3') ?></span>
        <?php if (is_string($csrfToken ?? null) && $csrfToken !== ''): ?>
            <?php
            $langToggleCsrf = $csrfToken;
            $langToggleVariant = 'compact';
            $langToggleNext = '/asset/items/' . $assetId . '/label';
            require dirname(__DIR__) . '/components/language-toggle.php';
            ?>
        <?php endif; ?>
    </div>

    <?php if (is_array($stockCandidates ?? null) && is_array($activeLabelTemplates ?? null)): ?>
        <p class="ap-label-print-help"><?= $te('assets.label_print_options_help') ?></p>
        <form class="ap-label-print-options" action="/asset/items/<?= $assetId ?>/label.svg" method="get" target="_blank">
            <label>
                <span><?= $te('assets.label_stock_profile') ?></span>
                <select name="stock_profile_id" required>
                    <option value=""><?= $te('assets.label_choose_stock') ?></option>
                    <?php foreach ($stockCandidates as $candidate): ?>
                        <?php if ($candidate['printable']): ?>
                            <option value="<?= (int) $candidate['profile']['id'] ?>"><?= $e($candidate['profile']['profile_name']) ?> · <?= $e($candidate['profile']['label_width_mm']) ?> × <?= $e($candidate['profile']['label_height_mm']) ?> mm</option>
                        <?php endif; ?>
                    <?php endforeach; ?>
                </select>
            </label>
            <label>
                <span><?= $te('assets.label_template') ?></span>
                <select name="template_id" required>
                    <option value=""><?= $te('assets.label_choose_template') ?></option>
                    <?php foreach ($activeLabelTemplates as $labelTemplate): ?>
                        <option value="<?= (int) $labelTemplate['id'] ?>"><?= $e($labelTemplate['template_name']) ?> · <?= $e($labelTemplate['definition']['width_mm'] ?? '') ?> × <?= $e($labelTemplate['definition']['height_mm'] ?? '') ?> mm</option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label>
                <span><?= $te('assets.label_copies') ?></span>
                <input type="number" name="copies" min="1" max="100" value="1" required>
            </label>
            <?php $printUnavailable = empty(array_filter($stockCandidates, static fn (array $candidate): bool => $candidate['printable'])) || $activeLabelTemplates === []; ?>
            <button class="ap-btn ap-btn-primary" type="submit" <?= $printUnavailable ? 'disabled' : '' ?>><?= $te('assets.label_generate_print') ?></button>
            <button class="ap-btn" type="submit" formaction="/asset/items/<?= $assetId ?>/label.pdf" <?= $printUnavailable ? 'disabled' : '' ?>><?= $te('assets.label_generate_pdf') ?></button>
            <?php if (empty(array_filter($stockCandidates, static fn (array $candidate): bool => $candidate['printable'])) || $activeLabelTemplates === []): ?>
                <p><?= $te('assets.label_no_print_setup') ?></p>
            <?php endif; ?>
        </form>
    <?php endif; ?>

    <article class="ap-label-sheet" aria-label="<?= $te('assets.label_sheet_aria', ['code' => (string) $asset['asset_number']]) ?>">
        <header class="ap-label-hdr">
            <span><?= $te('assets.label_hdr') ?></span>
            <span><?= $e($asset['category_code']) ?></span>
        </header>
        <div class="ap-label-body">
            <img class="ap-label-qr" src="/asset/items/<?= $assetId ?>/qr.svg" alt="<?= $te('assets.qr_alt', ['code' => $qrPayload]) ?>" width="116" height="116">
            <div class="ap-label-info">
                <h1><?= $e($asset['asset_number']) ?></h1>
                <p class="ap-label-name"><?= $e($asset['name']) ?></p>
                <p class="ap-label-meta">
                    <?= $te('assets.label_cat_prefix') ?> <?= $e($asset['category_name']) ?><br>
                    <?= $te('assets.label_loc_prefix') ?> <?= $e($asset['location_name'] ?? Translator::text('common.unassigned')) ?>
                </p>
            </div>
        </div>
        <footer class="ap-label-ftr">
            <span><?= $e($qrPayload) ?></span>
            <span><?= $te('assets.label_ftr') ?></span>
        </footer>
    </article>
</body>
</html>
