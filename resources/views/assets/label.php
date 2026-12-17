<?php

declare(strict_types=1);

/**
 * Printable QR asset identification label (standalone, strict CSP, no confidential data).
 *
 * @var array<string, mixed> $asset
 * @var string $qrPayload
 * @var string $pageTitle
 * @var string $stylesheet
 * @var string $extraStylesheet
 * @var callable(mixed): string $e
 */
$assetId = (int) $asset['id'];
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= $e($pageTitle) ?> · Qidus</title>
    <link rel="stylesheet" href="<?= $stylesheet ?>">
    <link rel="stylesheet" href="<?= $extraStylesheet ?>">
</head>
<body class="ap-label-page">
    <div class="ap-label-bar">
        <a class="ap-btn-sm" href="/asset/items/<?= $assetId ?>">← Back to asset</a>
        <span>Press <strong>Ctrl+P</strong> (or <strong>Cmd+P</strong>) to print this label or save as PDF.</span>
    </div>

    <article class="ap-label-sheet" aria-label="Asset label for <?= $e($asset['asset_number']) ?>">
        <header class="ap-label-hdr">
            <span>QIDUS · FIXED ASSET</span>
            <span><?= $e($asset['category_code']) ?></span>
        </header>
        <div class="ap-label-body">
            <img class="ap-label-qr" src="/asset/items/<?= $assetId ?>/qr.svg" alt="QR code <?= $e($qrPayload) ?>" width="116" height="116">
            <div class="ap-label-info">
                <h1><?= $e($asset['asset_number']) ?></h1>
                <p class="ap-label-name"><?= $e($asset['name']) ?></p>
                <p class="ap-label-meta">
                    Category: <?= $e($asset['category_name']) ?><br>
                    Location: <?= $e($asset['location_name'] ?? 'Unassigned') ?>
                </p>
            </div>
        </div>
        <footer class="ap-label-ftr">
            <span><?= $e($qrPayload) ?></span>
            <span>Property tag · Do not remove</span>
        </footer>
    </article>
</body>
</html>
