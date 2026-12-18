<?php

declare(strict_types=1);

use App\Core\Http\AssetUrl;
use App\Platform\Calendar\EthiopianCalendar;
use App\Platform\I18n\Locale;
use App\Platform\I18n\Translator;
use App\Platform\Money\EtbMoney;

/**
 * A-08 Standalone Printable Asset Handover Certificate (A4 portrait or 60×40 mm label).
 * Strict CSP (`script-src 'none'`, `style-src 'self'`). Zero inline scripts or styles.
 * Only completed `asset_custody_records` rows can be rendered here.
 *
 * @var array<string, mixed> $record
 * @var string $format 'a4'|'label'
 * @var array{name:string, department:string, address:string, phone:string, email:string} $orgIdentity
 * @var string $qrPayload
 * @var string $printedEc
 * @var bool $canViewAsset
 * @var bool $canViewDocuments
 * @var bool $canViewApprovals
 * @var string $pageTitle
 * @var string $stylesheet
 * @var string $extraStylesheet
 * @var ?string $i18nStylesheet
 * @var string $iconSprite
 * @var ?string $csrfToken
 * @var callable(mixed): string $e
 */

$t = static fn (string $k, array $p = []): string => Translator::text($k, $p);
$te = static fn (string $k, array $p = []): string => Translator::e($k, $p);
$lookup = static function (string $prefix, string $val, ?string $fallback = null): string {
    $k = $prefix . $val;
    $out = Translator::text($k);
    return $out !== $k ? $out : ($fallback ?? $val);
};

$resolvedI18nCss = (is_string($i18nStylesheet ?? null) && $i18nStylesheet !== '')
    ? $i18nStylesheet
    : htmlspecialchars(AssetUrl::versioned('/assets/css/i18n.css', dirname(__DIR__, 3) . '/public'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

$recId = (int) $record['id'];
$assetId = (int) $record['asset_id'];
$ref = (string) $record['reference_code'];
$actionType = (string) $record['action_type'];
$actionLabel = $lookup('assets.cust_type_', $actionType);
$condLabel = $lookup('assets.cond_', (string) $record['condition_label']);
$currency = $t('common.currency');

$orgName = trim((string) ($orgIdentity['name'] ?? '')) !== ''
    ? trim((string) $orgIdentity['name'])
    : $t('common.brand_name');
$orgDept = trim((string) ($orgIdentity['department'] ?? '')) !== ''
    ? trim((string) $orgIdentity['department'])
    : $t('common.brand_asset_inventory');
$orgContactParts = array_values(array_filter([
    trim((string) ($orgIdentity['address'] ?? '')),
    trim((string) ($orgIdentity['phone'] ?? '')),
    trim((string) ($orgIdentity['email'] ?? '')),
], static fn (string $v): bool => $v !== ''));

$handoverDateEc = EthiopianCalendar::formatStoredDate((string) $record['handover_date_ec']);
$handoverYear = (int) ($record['handover_year'] ?? EthiopianCalendar::today()->year);
$appliedEc = EthiopianCalendar::formatUtcTimestamp((string) $record['created_at'], true);
$expectedReturnEc = !empty($record['expected_return_date_ec'])
    ? EthiopianCalendar::formatStoredDate((string) $record['expected_return_date_ec'])
    : '';

$fromLoc = trim((string) ($record['from_location_name'] ?? ''));
$fromCust = trim((string) ($record['from_custodian_name'] ?? ''));
$toLoc = trim((string) ($record['to_location_name'] ?? ''));
$toCust = trim((string) ($record['to_custodian_name'] ?? ''));
$toDept = trim((string) ($record['to_department'] ?? ''));

$fromPrimary = $fromLoc !== '' ? $fromLoc : ($fromCust !== '' ? $fromCust : $t('common.unassigned'));
$fromSecondary = ($fromLoc !== '' && $fromCust !== '') ? $fromCust : '';
$toPrimary = $toLoc !== '' ? $toLoc : ($toCust !== '' ? $toCust : $t('common.unassigned'));
$toSecondaryParts = array_values(array_filter([
    ($toLoc !== '' && $toCust !== '') ? $toCust : '',
    $toDept,
], static fn (string $v): bool => $v !== ''));
$toSecondary = implode(' · ', $toSecondaryParts);

$serialOrModel = trim((string) ($record['asset_serial_number'] ?? ''));
if ($serialOrModel === '') {
    $serialOrModel = trim(implode(' ', array_filter([
        trim((string) ($record['asset_brand'] ?? '')),
        trim((string) ($record['asset_model'] ?? '')),
    ])));
}
if ($serialOrModel === '') {
    $serialOrModel = '—';
}

$nbvCents = $record['net_book_value_cents'] ?? null;
$nbvText = is_int($nbvCents) ? (EtbMoney::ofMinor($nbvCents)->format() . ' ' . $currency) : '—';

$isAcked = !empty($record['acknowledged_at']);
$ackBy = trim((string) ($record['acknowledged_by'] ?? ''));
$ackAtEc = $isAcked ? EthiopianCalendar::formatUtcTimestamp((string) $record['acknowledged_at'], true) : '';

$approval = is_array($record['approval'] ?? null) ? $record['approval'] : null;
$requestedBy = ($approval !== null && !empty($approval['requested_by_name']))
    ? (string) $approval['requested_by_name']
    : (string) $record['issuing_user_name'];
$requestedAtEc = ($approval !== null && !empty($approval['submitted_at']))
    ? EthiopianCalendar::formatUtcTimestamp((string) $approval['submitted_at'], true)
    : $appliedEc;
$approvedBy = ($approval !== null && !empty($approval['decided_by_name']))
    ? (string) $approval['decided_by_name']
    : '';
$approvedAtEc = ($approval !== null && !empty($approval['decided_at']))
    ? EthiopianCalendar::formatUtcTimestamp((string) $approval['decided_at'], true)
    : '';

$sigReleased = $fromCust !== '' ? $fromCust : (string) $record['issuing_user_name'];
$sigReceived = $ackBy !== '' ? $ackBy : ($toCust !== '' ? $toCust : '—');
$sigAuthorized = $approvedBy !== '' ? $approvedBy : (string) $record['issuing_user_name'];

$qrUrl = '/asset/custody/' . $recId . '/qr.svg';
$certUrl = '/asset/custody/' . $recId . '/certificate';
$labelUrl = $certUrl . '?format=label';
$isLabel = $format === 'label';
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
<body class="ap-cert-page<?= $isLabel ? ' ap-cert-page-label' : '' ?>">
    <div class="ap-label-bar ap-cert-bar">
        <a class="ap-btn-sm" href="/asset/custody">← <?= $te('assets.cert_back_custody') ?></a>
        <?php if ($canViewAsset): ?>
            <a class="ap-btn-sm" href="/asset/items/<?= $assetId ?>?tab=custody"><?= $te('assets.cert_view_asset') ?></a>
        <?php endif; ?>
        <div class="ap-cert-seg" role="group" aria-label="<?= $te('assets.cert_format_aria') ?>">
            <a class="ap-btn-sm<?= !$isLabel ? ' is-active' : '' ?>" href="<?= $e($certUrl) ?>"><?= $te('assets.cert_fmt_a4') ?></a>
            <a class="ap-btn-sm<?= $isLabel ? ' is-active' : '' ?>" href="<?= $e($labelUrl) ?>"><?= $te('assets.cert_fmt_label') ?></a>
        </div>
        <span class="ap-cert-hint"><?= $te('assets.cert_print_hint_1') ?> <strong>Ctrl+P</strong> <?= $te('assets.label_print_hint_2') ?> <strong>Cmd+P</strong><?= $te('assets.cert_print_hint_3') ?></span>
        <?php if (is_string($csrfToken ?? null) && $csrfToken !== ''): ?>
            <?php
            $langToggleCsrf = $csrfToken;
            $langToggleVariant = 'compact';
            $langToggleNext = $isLabel ? $labelUrl : $certUrl;
            require dirname(__DIR__) . '/components/language-toggle.php';
            ?>
        <?php endif; ?>
    </div>

    <?php if ($isLabel): ?>
        <article class="ap-cert-sticker ap-cert-sticker-solo" aria-label="<?= $te('assets.cert_label_aria', ['ref' => $ref]) ?>">
            <header class="ap-cert-sticker-hdr">
                <strong><?= $e($orgName) ?> · <?= $te('assets.cert_sticker_dept') ?></strong>
                <span><?= $te('assets.cert_sticker_sub', ['type' => mb_strtoupper($actionLabel, 'UTF-8')]) ?></span>
            </header>
            <dl class="ap-cert-sticker-dl">
                <div><dt><?= $te('assets.cert_lbl_asset') ?></dt><dd class="ap-code"><?= $e($record['asset_number']) ?></dd></div>
                <div><dt><?= $te('assets.cert_lbl_custody') ?></dt><dd class="ap-code"><?= $e($ref) ?></dd></div>
                <div><dt><?= $te('assets.cert_lbl_from') ?></dt><dd><?= $e($fromPrimary) ?></dd></div>
                <div><dt><?= $te('assets.cert_lbl_to') ?></dt><dd><?= $e($toPrimary) ?></dd></div>
                <div><dt><?= $te('assets.cert_lbl_custodian') ?></dt><dd><?= $e($toCust !== '' ? $toCust : ($fromCust !== '' ? $fromCust : '—')) ?></dd></div>
                <div><dt><?= $te('assets.cert_lbl_date') ?></dt><dd><?= $e($handoverDateEc) ?></dd></div>
            </dl>
            <div class="ap-cert-sticker-qr">
                <img src="<?= $e($qrUrl) ?>" alt="<?= $te('assets.qr_alt', ['code' => $qrPayload]) ?>" width="88" height="88">
                <span><?= $e($qrPayload) ?></span>
            </div>
        </article>
    <?php else: ?>
        <div class="ap-cert-layout">
            <article class="ap-cert-sheet" aria-label="<?= $te('assets.cert_sheet_aria', ['ref' => $ref]) ?>">
                <header class="ap-cert-hdr">
                    <div class="ap-cert-brand">
                        <span class="ap-cert-mark" aria-hidden="true">
                            <svg aria-hidden="true"><use href="<?= $iconSprite ?>#brand"></use></svg>
                        </span>
                        <div>
                            <p class="ap-cert-org"><?= $e($orgName) ?></p>
                            <p class="ap-cert-dept"><?= $e($orgDept) ?></p>
                            <?php if ($orgContactParts !== []): ?>
                                <p class="ap-cert-contact"><?= $e(implode(' · ', $orgContactParts)) ?></p>
                            <?php endif; ?>
                        </div>
                    </div>
                    <div class="ap-cert-docmeta">
                        <h1><?= $te('assets.cert_doc_heading') ?></h1>
                        <p class="ap-cert-no"><?= $te('assets.cert_no_prefix') ?> <?= $e($ref) ?></p>
                        <p class="ap-cert-date"><?= $te('assets.cert_date_line', ['date' => $handoverDateEc, 'year' => $handoverYear, 'era' => $t('common.era')]) ?></p>
                    </div>
                </header>

                <dl class="ap-cert-asset-strip">
                    <div>
                        <dt><?= $te('assets.cert_lbl_asset') ?></dt>
                        <dd>
                            <strong><?= $e($record['asset_name']) ?></strong>
                            <?php if (!empty($record['category_name'])): ?>
                                <span class="ap-cert-sub"><?= $e($record['category_name']) ?></span>
                            <?php endif; ?>
                        </dd>
                    </div>
                    <div>
                        <dt><?= $te('assets.cert_lbl_asset_no') ?></dt>
                        <dd><strong class="ap-code"><?= $e($record['asset_number']) ?></strong></dd>
                    </div>
                    <div>
                        <dt><?= $te('assets.cert_lbl_serial') ?></dt>
                        <dd><strong><?= $e($serialOrModel) ?></strong></dd>
                    </div>
                    <div>
                        <dt><?= $te('assets.cert_lbl_book_value') ?></dt>
                        <dd><strong><?= $e($nbvText) ?></strong></dd>
                    </div>
                </dl>

                <div class="ap-cert-parties">
                    <div class="ap-cert-party">
                        <span class="ap-cert-kicker"><?= $te('assets.cert_released_from') ?></span>
                        <strong><?= $e($fromPrimary) ?></strong>
                        <?php if ($fromSecondary !== ''): ?>
                            <span class="ap-cert-sub"><?= $e($fromSecondary) ?></span>
                        <?php endif; ?>
                    </div>
                    <span class="ap-cert-arrow" aria-hidden="true">→</span>
                    <div class="ap-cert-party">
                        <span class="ap-cert-kicker"><?= $te('assets.cert_received_to') ?></span>
                        <strong><?= $e($toPrimary) ?></strong>
                        <?php if ($toSecondary !== ''): ?>
                            <span class="ap-cert-sub"><?= $e($toSecondary) ?></span>
                        <?php endif; ?>
                    </div>
                </div>

                <?php if (!empty($record['reason'])): ?>
                    <section class="ap-cert-reason">
                        <span class="ap-cert-kicker"><?= $te('assets.cert_reason_label') ?></span>
                        <p><?= nl2br($e((string) $record['reason']), false) ?></p>
                    </section>
                <?php endif; ?>

                <dl class="ap-cert-grid">
                    <div>
                        <dt><?= $te('assets.cert_effective_date') ?></dt>
                        <dd>
                            <strong><?= $e($handoverDateEc) ?></strong>
                            <span class="ap-cert-sub"><?= $te('assets.cert_applied_at', ['time' => $appliedEc]) ?></span>
                        </dd>
                    </div>
                    <div>
                        <dt><?= $expectedReturnEc !== '' ? $te('assets.cert_expected_return') : $te('assets.cert_ack_status') ?></dt>
                        <dd>
                            <?php if ($expectedReturnEc !== ''): ?>
                                <strong><?= $e($expectedReturnEc) ?></strong>
                                <span class="ap-cert-sub"><?= $isAcked ? $te('assets.cert_acked_by', ['name' => $ackBy]) : $te('assets.cust_ack_pending') ?></span>
                            <?php elseif ($isAcked): ?>
                                <strong><?= $te('assets.cust_ack_done') ?></strong>
                                <span class="ap-cert-sub"><?= $e($ackBy . ' · ' . $ackAtEc) ?></span>
                            <?php else: ?>
                                <strong><?= $te('assets.cust_ack_pending') ?></strong>
                                <span class="ap-cert-sub"><?= $te('assets.cert_ack_pending_sub') ?></span>
                            <?php endif; ?>
                        </dd>
                    </div>
                    <div>
                        <dt><?= $approval !== null ? $te('assets.cert_requested_by') : $te('assets.cert_recorded_by') ?></dt>
                        <dd>
                            <strong><?= $e($requestedBy) ?></strong>
                            <span class="ap-cert-sub"><?= $e($requestedAtEc) ?></span>
                        </dd>
                    </div>
                    <div>
                        <dt><?= $te('assets.cert_approved_by') ?></dt>
                        <dd>
                            <?php if ($approvedBy !== ''): ?>
                                <strong><?= $e($approvedBy) ?></strong>
                                <span class="ap-cert-sub"><?= $e($approvedAtEc) ?></span>
                            <?php else: ?>
                                <strong><?= $te('assets.cert_direct_record') ?></strong>
                                <span class="ap-cert-sub"><?= $e($actionLabel) ?></span>
                            <?php endif; ?>
                        </dd>
                    </div>
                </dl>

                <section class="ap-cert-cond">
                    <span class="ap-cert-kicker"><?= $te('assets.cert_condition_label') ?></span>
                    <div class="ap-cert-cond-row">
                        <span class="ap-cert-check">
                            <svg aria-hidden="true"><use href="<?= $iconSprite ?>#check-circle"></use></svg>
                            <span><?= $te('assets.cert_condition_val', ['condition' => $condLabel]) ?></span>
                        </span>
                        <span class="ap-cert-check">
                            <svg aria-hidden="true"><use href="<?= $iconSprite ?>#check-circle"></use></svg>
                            <span><?= $te('assets.cert_movement_val', ['type' => $actionLabel]) ?></span>
                        </span>
                    </div>
                    <?php if (!empty($record['notes'])): ?>
                        <p class="ap-cert-notes"><?= nl2br($e((string) $record['notes']), false) ?></p>
                    <?php endif; ?>
                </section>

                <div class="ap-cert-sigs">
                    <div class="ap-cert-sig">
                        <div class="ap-cert-sig-line"><?= $e($sigReleased) ?></div>
                        <strong><?= $te('assets.cert_sig_released') ?></strong>
                        <span><?= $fromSecondary !== '' ? $e($fromPrimary) : $te('assets.cert_sig_released_sub') ?></span>
                    </div>
                    <div class="ap-cert-sig">
                        <div class="ap-cert-sig-line"><?= $e($sigReceived) ?></div>
                        <strong><?= $te('assets.cert_sig_received') ?></strong>
                        <span><?= $isAcked ? $e($ackAtEc) : $te('assets.cert_sig_received_sub') ?></span>
                    </div>
                    <div class="ap-cert-sig">
                        <div class="ap-cert-sig-line"><?= $e($sigAuthorized) ?></div>
                        <strong><?= $te('assets.cert_sig_authorized') ?></strong>
                        <span><?= $approvedBy !== '' ? $te('assets.cert_sig_approver_sub') : $te('assets.cert_sig_issuer_sub') ?></span>
                    </div>
                </div>

                <footer class="ap-cert-ftr">
                    <div class="ap-cert-verify">
                        <img src="<?= $e($qrUrl) ?>" alt="<?= $te('assets.qr_alt', ['code' => $qrPayload]) ?>" width="54" height="54">
                        <div>
                            <strong><?= $te('assets.cert_verify_prefix') ?> · <?= $e($qrPayload) ?></strong>
                            <span><?= $te('assets.cert_verify_sub') ?></span>
                        </div>
                    </div>
                    <p class="ap-cert-legal">
                        <strong><?= $te('assets.cert_legal_title') ?></strong> <?= $te('assets.cert_legal_body') ?><br>
                        <?= $te('assets.cert_printed_line', ['time' => $printedEc]) ?>
                    </p>
                </footer>
            </article>

            <aside class="ap-cert-aside" aria-label="<?= $te('assets.cert_aside_aria') ?>">
                <section class="ap-card ap-card-pad">
                    <div class="ap-cert-aside-head">
                        <h2><?= $te('assets.cert_rec_title') ?></h2>
                        <span class="ap-pill ap-pill-<?= $isAcked ? 'ok' : 'info' ?>"><?= $te($isAcked ? 'assets.cust_ack_done' : 'assets.cert_status_completed') ?></span>
                    </div>
                    <dl class="ap-cert-meta-list">
                        <div><dt><?= $te('assets.cert_rec_number') ?></dt><dd class="ap-code"><?= $e($ref) ?></dd></div>
                        <div>
                            <dt><?= $te('assets.cert_rec_asset') ?></dt>
                            <dd>
                                <?php if ($canViewAsset): ?>
                                    <a class="ap-code-link" href="/asset/items/<?= $assetId ?>?tab=custody"><?= $e($record['asset_number']) ?></a>
                                <?php else: ?>
                                    <span class="ap-code"><?= $e($record['asset_number']) ?></span>
                                <?php endif; ?>
                            </dd>
                        </div>
                        <div><dt><?= $te('common.type') ?></dt><dd><?= $e($actionLabel) ?></dd></div>
                        <div><dt><?= $te('assets.cert_rec_applied') ?></dt><dd><?= $e($appliedEc) ?></dd></div>
                        <div><dt><?= $te('assets.cert_rec_authorized') ?></dt><dd><?= $e($sigAuthorized) ?></dd></div>
                        <?php if ($canViewApprovals && $approval !== null): ?>
                            <div>
                                <dt><?= $te('assets.cert_rec_approval') ?></dt>
                                <dd><a class="ap-code-link" href="/asset/approvals?panel=decide&amp;id=<?= (int) $approval['id'] ?>&amp;status=all"><?= $e($approval['reference_code']) ?></a></dd>
                            </div>
                        <?php endif; ?>
                        <?php if ($canViewDocuments): ?>
                            <div>
                                <dt><?= $te('assets.cert_rec_docs') ?></dt>
                                <dd><a class="ap-code-link" href="/asset/documents?entity_type=asset&amp;q=<?= $e(rawurlencode((string) $record['asset_number'])) ?>"><?= $te('assets.nav_document_centre') ?></a></dd>
                            </div>
                        <?php endif; ?>
                    </dl>
                </section>

                <section class="ap-card ap-card-pad">
                    <div class="ap-cert-aside-head">
                        <h2><?= $te('assets.cert_fmt_label') ?></h2>
                        <a class="ap-btn-sm" href="<?= $e($labelUrl) ?>"><?= $te('assets.cert_open_label') ?></a>
                    </div>
                    <div class="ap-cert-sticker">
                        <header class="ap-cert-sticker-hdr">
                            <strong><?= $e($orgName) ?> · <?= $te('assets.cert_sticker_dept') ?></strong>
                            <span><?= $te('assets.cert_sticker_sub', ['type' => mb_strtoupper($actionLabel, 'UTF-8')]) ?></span>
                        </header>
                        <dl class="ap-cert-sticker-dl">
                            <div><dt><?= $te('assets.cert_lbl_asset') ?></dt><dd class="ap-code"><?= $e($record['asset_number']) ?></dd></div>
                            <div><dt><?= $te('assets.cert_lbl_custody') ?></dt><dd class="ap-code"><?= $e($ref) ?></dd></div>
                            <div><dt><?= $te('assets.cert_lbl_from') ?></dt><dd><?= $e($fromPrimary) ?></dd></div>
                            <div><dt><?= $te('assets.cert_lbl_to') ?></dt><dd><?= $e($toPrimary) ?></dd></div>
                            <div><dt><?= $te('assets.cert_lbl_custodian') ?></dt><dd><?= $e($toCust !== '' ? $toCust : ($fromCust !== '' ? $fromCust : '—')) ?></dd></div>
                            <div><dt><?= $te('assets.cert_lbl_date') ?></dt><dd><?= $e($handoverDateEc) ?></dd></div>
                        </dl>
                        <div class="ap-cert-sticker-qr">
                            <img src="<?= $e($qrUrl) ?>" alt="<?= $te('assets.qr_alt', ['code' => $qrPayload]) ?>" width="72" height="72">
                            <span><?= $te('assets.cert_sticker_scan') ?></span>
                        </div>
                    </div>
                </section>

                <section class="ap-card ap-card-pad">
                    <h2 class="ap-cert-rules-title"><?= $te('assets.cert_rules_title') ?></h2>
                    <ul class="ap-cert-rules">
                        <li><?= $te('assets.cert_rule_1') ?></li>
                        <li><?= $te('assets.cert_rule_2') ?></li>
                        <li><?= $te('assets.cert_rule_3') ?></li>
                        <li><?= $te('assets.cert_rule_4') ?></li>
                    </ul>
                </section>
            </aside>
        </div>
    <?php endif; ?>
</body>
</html>
