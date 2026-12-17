<?php

declare(strict_types=1);

use App\Platform\I18n\Translator;

/**
 * @var \App\Platform\Monitoring\Application\SystemOverviewSnapshot $snapshot
 * @var string $actorName
 * @var string $csrfToken
 * @var bool $canViewAccounts
 * @var callable(string): string $assetUrl
 * @var string $iconSprite
 * @var string $stylesheet
 * @var ?string $i18nStylesheet
 */

$e = static fn(mixed $value): string => htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$t = static fn(string $key, array $params = []): string => Translator::text($key, $params);
$te = static fn(string $key, array $params = []): string => Translator::e($key, $params);
$tm = static fn(string $english): string => $e(Translator::message($english));

$actorDisplay = trim($actorName) !== '' ? trim($actorName) : $t('admin.default_admin_name');
$initials = '';
foreach (preg_split('/\s+/u', $actorDisplay, -1, PREG_SPLIT_NO_EMPTY) ?: [] as $part) {
    $initials .= mb_strtoupper(mb_substr($part, 0, 1, 'UTF-8'), 'UTF-8');
    if (mb_strlen($initials, 'UTF-8') >= 2) {
        break;
    }
}
if ($initials === '') {
    $initials = 'SA';
}
$num = static fn(?int $value): string => $value === null ? '—' : number_format($value);
$textOrDash = static fn(?string $value): string => ($value === null || $value === '') ? '—' : $value;

$overallMap = [
    'healthy_partial' => ['label' => $t('admin.overall_ok_label'), 'short' => $t('admin.overall_ok_short'), 'tone' => 'ok', 'foot' => $t('admin.overall_ok_foot')],
    'attention' => ['label' => $t('admin.overall_warn_label'), 'short' => $t('admin.overall_warn_short'), 'tone' => 'warn', 'foot' => $t('admin.overall_warn_foot')],
    'degraded' => ['label' => $t('admin.overall_bad_label'), 'short' => $t('admin.overall_bad_short'), 'tone' => 'bad', 'foot' => $t('admin.overall_bad_foot')],
];
$overall = $overallMap[$snapshot->overallStatus] ?? $overallMap['degraded'];

$identity = $snapshot->identity;
$totalAccounts = $identity['total'];
$activeAccounts = $identity['active'];
$activePercent = ($totalAccounts !== null && $activeAccounts !== null && $totalAccounts > 0)
    ? (int)round(($activeAccounts / $totalAccounts) * 100)
    : 0;

$verifiedServices = array_values(array_filter(
    $snapshot->services,
    static fn(array $service): bool => $service['group'] === 'verified',
));
$unmonitoredServices = array_values(array_filter(
    $snapshot->services,
    static fn(array $service): bool => $service['group'] === 'unmonitored',
));

$alertCount = count($snapshot->alerts);
$alertTone = 'neutral';
$alertSummary = $t('admin.no_warnings');
if ($snapshot->criticalAlertCount > 0) {
    $alertTone = 'bad';
    $alertSummary = $t('admin.critical_count', ['count' => $snapshot->criticalAlertCount]);
    if ($snapshot->warningAlertCount > 0) {
        $alertSummary .= ' · ' . Translator::choice('admin.warning_one', 'admin.warning_many', $snapshot->warningAlertCount, ['count' => $snapshot->warningAlertCount]);
    }
} elseif ($snapshot->warningAlertCount > 0) {
    $alertTone = 'warn';
    $alertSummary = Translator::choice('admin.warning_one', 'admin.warning_many', $snapshot->warningAlertCount, ['count' => $snapshot->warningAlertCount]);
} elseif ($alertCount > 0) {
    $alertTone = 'info';
    $alertSummary = $t('admin.informational_count', ['count' => $alertCount]);
}

$serviceIconTone = static fn(string $status): string => match ($status) {
    'operational' => 'green',
    'degraded' => 'amber',
    'unavailable' => 'red',
    default => 'slate',
};

$allowedIcons = [
    'activity', 'alert', 'arrow-right', 'calendar', 'check-circle', 'chevron',
    'dashboard', 'database', 'folder', 'history', 'home', 'info', 'key',
    'link', 'logout', 'pause', 'settings', 'shield', 'tag', 'users',
];
$safeIcon = static fn(string $icon): string => in_array($icon, $allowedIcons, true) ? $icon : 'info';

$outcomeLabel = static fn(string $outcome): string => match ($outcome) {
    'success' => $t('common.outcome_success'),
    'denied' => $t('common.outcome_denied'),
    default => $t('common.outcome_failure'),
};

$severityLabel = static fn(string $severity): string => match ($severity) {
    'critical' => $t('common.severity_critical'),
    'warning' => $t('common.severity_warning'),
    default => $t('common.severity_info'),
};

$severityIcon = static fn(string $severity): string => match ($severity) {
    'critical', 'warning' => 'alert',
    default => 'info',
};

$dbSubline = $snapshot->databaseStatus === 'connected'
    ? ($snapshot->databaseLatencyMs !== null ? $t('admin.db_latency', ['ms' => $snapshot->databaseLatencyMs]) : $t('admin.db_probe_ok'))
        . ($snapshot->schemaVersion !== null ? ' · ' . $t('admin.db_schema_suffix', ['ver' => $snapshot->schemaVersion]) : '')
    : $t('admin.db_probe_failed');

$accountSubline = $totalAccounts !== null
    ? $t('admin.accounts_sub', [
        'active' => $num($identity['active']),
        'disabled' => $num($identity['disabled']),
        'locked' => $num($identity['locked']),
    ])
    : $t('admin.accounts_unavailable');

$accountFoot = ($identity['roles'] !== null || $identity['super_admins_active'] !== null)
    ? $t($identity['roles'] === 1 ? 'admin.accounts_foot_one' : 'admin.accounts_foot_many', [
        'roles' => $num($identity['roles']),
        'sa' => $num($identity['super_admins_active']),
    ])
    : $t('admin.identity_metadata');

$deniedText = $t($identity['failed_logins_24h'] === 1 ? 'admin.denied_signin_one' : 'admin.denied_signin_many', [
    'count' => $num($identity['failed_logins_24h']),
]);
$blocksText = $t($identity['active_throttles'] === 1 ? 'admin.active_block_one' : 'admin.active_block_many', [
    'count' => $num($identity['active_throttles']),
]);
$signalsSubline = $t('admin.signals_sub', [
    'denied_text' => $deniedText,
    'blocks_text' => $blocksText,
]);

$pageTitle = $t('admin.overview_title');
$pageDescription = $t('admin.overview_desc');
$activeNav = 'overview';
$environment = $snapshot->environment;
$isProduction = $snapshot->isProduction;
$canViewOverview = true;
$overviewStylesheet = $stylesheet;
$extraStylesheet = null;
$breadcrumbs = [
    ['label' => $t('common.brand_admin'), 'href' => null],
    ['label' => $t('admin.nav_overview'), 'href' => null],
];
require dirname(__DIR__) . '/layouts/admin-shell-start.php';
?>
            <section class="sa-heading">
                <div class="sa-heading-copy">
                    <p class="sa-eyebrow"><span aria-hidden="true"></span><?= $te('admin.group_overview') ?> <b aria-hidden="true">·</b> <?= $te('admin.overview_eyebrow_right') ?></p>
                    <h1><?= $te('admin.overview_title') ?></h1>
                    <p class="sa-intro"><?= $te('admin.overview_intro') ?></p>
                </div>
                <div class="sa-heading-controls">
                    <div class="sa-heading-state tone-<?= $e($overall['tone']) ?>" role="status">
                        <span class="sa-state-dot tone-<?= $e($overall['tone']) ?>" aria-hidden="true"></span>
                        <span class="sa-heading-state-copy">
                            <strong><?= $e($overall['label']) ?></strong>
                            <small><?= $te('admin.checked_at', ['time' => $snapshot->checkedAtUtc]) ?></small>
                        </span>
                    </div>
                    <a class="sa-refresh-btn" href="/admin/overview" aria-label="<?= $te('admin.refresh_overview_aria') ?>">
                        <svg aria-hidden="true"><use href="<?= $iconSprite ?>#history"></use></svg>
                        <span><?= $te('common.refresh') ?></span>
                    </a>
                </div>
            </section>

            <section class="sa-meta-strip" aria-label="<?= $te('admin.runtime_summary_aria') ?>">
                <dl class="sa-meta-list">
                    <div><dt><?= $te('admin.meta_environment') ?></dt><dd><?= $tm($snapshot->environment) ?></dd></div>
                    <div><dt><?= $te('admin.meta_php') ?></dt><dd><?= $e($snapshot->phpVersion) ?></dd></div>
                    <div><dt><?= $te('admin.meta_db_engine') ?></dt><dd><?= $e($textOrDash($snapshot->databaseEngine)) ?></dd></div>
                    <div><dt><?= $te('admin.meta_schema_version') ?></dt><dd><?= $snapshot->schemaVersion !== null ? 'v' . $e($snapshot->schemaVersion) : '—' ?></dd></div>
                    <div><dt><?= $te('admin.meta_installed') ?></dt><dd><?= $e($textOrDash($snapshot->installedAtUtc)) ?></dd></div>
                    <div><dt><?= $te('admin.meta_session_policy') ?></dt><dd><?= $te('admin.session_policy_value') ?></dd></div>
                </dl>
            </section>

            <section class="sa-stat-grid" aria-label="<?= $te('admin.kpi_aria') ?>">
                <article class="sa-stat-card">
                    <div class="sa-stat-top">
                        <span><?= $te('admin.kpi_health') ?></span>
                        <span class="sa-stat-icon <?= $e($overall['tone'] === 'ok' ? 'green' : ($overall['tone'] === 'warn' ? 'amber' : 'red')) ?>" aria-hidden="true">
                            <svg aria-hidden="true"><use href="<?= $iconSprite ?>#shield"></use></svg>
                        </span>
                    </div>
                    <strong class="sa-stat-main sa-stat-text"><?= $e($overall['short']) ?></strong>
                    <p><?= $te('admin.kpi_health_sub', [
                        'passing' => (int)$snapshot->verifiedChecksPassing,
                        'total' => (int)$snapshot->verifiedChecksTotal,
                        'unmonitored' => (int)$snapshot->unmonitoredServicesCount,
                    ]) ?></p>
                    <span class="sa-card-foot"><i class="dot-<?= $e($overall['tone']) ?>" aria-hidden="true"></i><?= $e($overall['foot']) ?></span>
                </article>

                <article class="sa-stat-card">
                    <div class="sa-stat-top">
                        <span><?= $te('admin.kpi_db') ?></span>
                        <span class="sa-stat-icon <?= $snapshot->databaseStatus === 'connected' ? 'blue' : 'red' ?>" aria-hidden="true">
                            <svg aria-hidden="true"><use href="<?= $iconSprite ?>#database"></use></svg>
                        </span>
                    </div>
                    <strong class="sa-stat-main sa-stat-text"><?= $te($snapshot->databaseStatus === 'connected' ? 'admin.db_connected' : 'common.unavailable') ?></strong>
                    <p><?= $e($dbSubline) ?></p>
                    <span class="sa-card-foot"><i class="dot-<?= $snapshot->databaseStatus === 'connected' ? 'ok' : 'bad' ?>" aria-hidden="true"></i><?= $te($snapshot->databaseStatus === 'connected' ? 'admin.db_reachable' : 'admin.db_check_failed') ?></span>
                </article>

                <article class="sa-stat-card">
                    <div class="sa-stat-top">
                        <span><?= $te('admin.kpi_accounts') ?></span>
                        <span class="sa-stat-icon violet" aria-hidden="true">
                            <svg aria-hidden="true"><use href="<?= $iconSprite ?>#users"></use></svg>
                        </span>
                    </div>
                    <strong class="sa-stat-main sa-stat-num"><?= $e($num($totalAccounts)) ?></strong>
                    <p><?= $e($accountSubline) ?></p>
                    <span class="sa-card-foot"><i class="dot-muted" aria-hidden="true"></i><?= $e($accountFoot) ?></span>
                </article>

                <article class="sa-stat-card">
                    <div class="sa-stat-top">
                        <span><?= $te('admin.kpi_signals') ?></span>
                        <span class="sa-stat-icon <?= $e($alertTone === 'bad' ? 'red' : ($alertTone === 'warn' ? 'amber' : 'slate')) ?>" aria-hidden="true">
                            <svg aria-hidden="true"><use href="<?= $iconSprite ?>#alert"></use></svg>
                        </span>
                    </div>
                    <strong class="sa-stat-main sa-stat-num"><?= (int)$alertCount ?> <span class="sa-stat-unit"><?= $te($alertCount === 1 ? 'admin.alert_one' : 'admin.alert_many') ?></span></strong>
                    <p><?= $e($signalsSubline) ?></p>
                    <span class="sa-card-foot"><i class="dot-<?= $e($alertTone === 'bad' ? 'bad' : ($alertTone === 'warn' ? 'warn' : ($alertTone === 'info' ? 'info' : 'ok'))) ?>" aria-hidden="true"></i><?= $e($alertSummary) ?></span>
                </article>
            </section>

            <section class="sa-content-grid">
                <article class="sa-panel sa-services" aria-labelledby="services-heading">
                    <div class="sa-panel-head">
                        <div>
                            <h2 id="services-heading"><?= $te('admin.services_heading') ?></h2>
                            <p><?= $te('admin.services_sub') ?></p>
                        </div>
                        <span class="sa-panel-tag"><?= $te('admin.passing_tag', [
                            'passing' => (int)$snapshot->verifiedChecksPassing,
                            'total' => (int)$snapshot->verifiedChecksTotal,
                        ]) ?></span>
                    </div>

                    <div class="sa-list-subhead"><?= $te('admin.verified_subhead') ?></div>
                    <div class="sa-service-list">
                        <?php foreach ($verifiedServices as $service): ?>
                            <div class="sa-service-row">
                                <span class="sa-service-icon <?= $e($serviceIconTone($service['status'])) ?>" aria-hidden="true">
                                    <svg aria-hidden="true"><use href="<?= $iconSprite ?>#<?= $e($safeIcon($service['icon'])) ?>"></use></svg>
                                </span>
                                <span class="sa-service-copy">
                                    <strong><?= $tm($service['label']) ?></strong>
                                    <small><?= $tm($service['detail']) ?><?php if ($service['meta'] !== ''): ?> · <span class="sa-service-meta"><?= $tm($service['meta']) ?></span><?php endif; ?></small>
                                </span>
                                <span class="sa-status is-<?= $e($service['status']) ?>">
                                    <i aria-hidden="true"></i><?= $tm($service['status_label']) ?>
                                </span>
                            </div>
                        <?php endforeach; ?>
                    </div>

                    <div class="sa-list-subhead"><?= $te('admin.unmonitored_subhead') ?></div>
                    <div class="sa-service-list">
                        <?php foreach ($unmonitoredServices as $service): ?>
                            <div class="sa-service-row is-muted-row">
                                <span class="sa-service-icon slate" aria-hidden="true">
                                    <svg aria-hidden="true"><use href="<?= $iconSprite ?>#<?= $e($safeIcon($service['icon'])) ?>"></use></svg>
                                </span>
                                <span class="sa-service-copy">
                                    <strong><?= $tm($service['label']) ?></strong>
                                    <small><?= $tm($service['detail']) ?></small>
                                </span>
                                <span class="sa-status is-unverified">
                                    <i aria-hidden="true"></i><?= $tm($service['status_label']) ?>
                                </span>
                            </div>
                        <?php endforeach; ?>
                    </div>

                    <div class="sa-panel-foot"><?= $te('admin.services_foot') ?></div>
                </article>

                <article class="sa-panel sa-accounts" aria-labelledby="accounts-heading">
                    <div class="sa-panel-head">
                        <div>
                            <h2 id="accounts-heading"><?= $te('admin.posture_heading') ?></h2>
                            <p><?= $te('admin.posture_sub') ?></p>
                        </div>
                        <?php if ($canViewAccounts): ?>
                            <a href="/admin/users" class="sa-text-link"><?= $te('admin.manage_access') ?> <svg aria-hidden="true"><use href="<?= $iconSprite ?>#arrow-right"></use></svg></a>
                        <?php endif; ?>
                    </div>

                    <div class="sa-account-hero">
                        <div class="sa-account-total">
                            <strong><?= $e($num($totalAccounts)) ?></strong>
                            <span><?= $te('admin.total_platform_accounts') ?></span>
                        </div>
                        <?php if ($totalAccounts !== null && $activeAccounts !== null && $totalAccounts > 0): ?>
                            <span class="sa-active-share"><?= $te('admin.percent_active', ['pct' => (int)$activePercent]) ?></span>
                        <?php endif; ?>
                    </div>
                    <?php if ($totalAccounts !== null && $activeAccounts !== null && $totalAccounts > 0): ?>
                        <div class="sa-meter-wrap">
                            <progress class="sa-meter" value="<?= (int)$activeAccounts ?>" max="<?= (int)$totalAccounts ?>" aria-label="<?= $te('admin.percent_active_aria', ['pct' => (int)$activePercent]) ?>"></progress>
                        </div>
                    <?php endif; ?>

                    <div class="sa-account-pills">
                        <div class="sa-pill-box">
                            <span class="sa-pill-label"><i class="count-active" aria-hidden="true"></i><?= $te('common.active') ?></span>
                            <strong><?= $e($num($identity['active'])) ?></strong>
                        </div>
                        <div class="sa-pill-box">
                            <span class="sa-pill-label"><i class="count-disabled" aria-hidden="true"></i><?= $te('common.disabled') ?></span>
                            <strong><?= $e($num($identity['disabled'])) ?></strong>
                        </div>
                        <div class="sa-pill-box">
                            <span class="sa-pill-label"><i class="count-locked" aria-hidden="true"></i><?= $te('common.locked') ?></span>
                            <strong><?= $e($num($identity['locked'])) ?></strong>
                        </div>
                    </div>

                    <dl class="sa-kv-list">
                        <div class="sa-kv-row"><dt><?= $te('admin.kv_active_sa') ?></dt><dd><?= $e($num($identity['super_admins_active'])) ?></dd></div>
                        <div class="sa-kv-row"><dt><?= $te('admin.kv_roles') ?></dt><dd><?= $e($num($identity['roles'])) ?></dd></div>
                        <div class="sa-kv-row"><dt><?= $te('admin.kv_policies') ?></dt><dd><?= $e($num($identity['policies'])) ?></dd></div>
                        <div class="sa-kv-row"><dt><?= $te('admin.kv_assignments') ?></dt><dd><?= $e($num($identity['assignments'])) ?></dd></div>
                        <div class="sa-kv-row"><dt><?= $te('admin.kv_active_blocks') ?></dt><dd><?= $e($num($identity['active_throttles'])) ?></dd></div>
                        <div class="sa-kv-row"><dt><?= $te('admin.kv_denied_24h') ?></dt><dd><?= $e($num($identity['failed_logins_24h'])) ?></dd></div>
                        <div class="sa-kv-row"><dt><?= $te('admin.kv_last_signin') ?></dt><dd class="sa-mono"><?= $e($textOrDash($identity['last_login_at_utc'])) ?></dd></div>
                        <div class="sa-kv-row">
                            <dt><?= $te('admin.kv_mfa') ?></dt>
                            <dd><span class="sa-status is-unverified"><i aria-hidden="true"></i><?= $te('admin.not_configured') ?></span></dd>
                        </div>
                    </dl>

                    <div class="sa-safety-note">
                        <svg aria-hidden="true"><use href="<?= $iconSprite ?>#info"></use></svg>
                        <span><?= $te('admin.safety_note') ?></span>
                    </div>
                </article>
            </section>

            <section class="sa-bottom-grid">
                <article class="sa-panel sa-activity-panel" aria-labelledby="activity-heading">
                    <div class="sa-panel-head">
                        <div>
                            <h2 id="activity-heading"><?= $te('admin.activity_heading') ?></h2>
                            <p><?= $te('admin.activity_sub') ?></p>
                        </div>
                        <span class="sa-panel-tag"><?= $snapshot->auditAvailable ? $te('admin.shown_tag', ['count' => count($snapshot->recentActivity)]) : $te('common.unavailable') ?></span>
                    </div>

                    <?php if (!$snapshot->auditAvailable): ?>
                        <div class="sa-empty">
                            <span class="sa-empty-icon amber" aria-hidden="true"><svg aria-hidden="true"><use href="<?= $iconSprite ?>#history"></use></svg></span>
                            <strong><?= $te('admin.audit_unavailable_title') ?></strong>
                            <p><?= $te('admin.audit_unavailable_msg') ?></p>
                        </div>
                    <?php elseif ($snapshot->recentActivity === []): ?>
                        <div class="sa-empty">
                            <span class="sa-empty-icon" aria-hidden="true"><svg aria-hidden="true"><use href="<?= $iconSprite ?>#history"></use></svg></span>
                            <strong><?= $te('admin.activity_empty_title') ?></strong>
                            <p><?= $te('admin.activity_empty_msg') ?></p>
                        </div>
                    <?php else: ?>
                        <div class="sa-table-wrap">
                            <table class="sa-activity-table">
                                <thead>
                                    <tr>
                                        <th scope="col"><?= $te('admin.col_event') ?></th>
                                        <th scope="col"><?= $te('admin.col_actor_target') ?></th>
                                        <th scope="col"><?= $te('admin.col_outcome') ?></th>
                                        <th scope="col"><?= $te('admin.col_timestamp') ?></th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($snapshot->recentActivity as $event): ?>
                                        <tr>
                                            <td>
                                                <div class="sa-event-title"><?= $tm($event['label']) ?></div>
                                                <div class="sa-event-ref sa-mono"><?= $te('common.ref_prefix') ?> <?= $e($event['reference']) ?></div>
                                            </td>
                                            <td class="sa-event-actor">
                                                <?= $tm($event['actor_label']) ?><?php if ($event['target_label'] !== $event['actor_label']): ?><span class="sa-arrow" aria-hidden="true"> → </span><?= $tm($event['target_label']) ?><?php endif; ?>
                                            </td>
                                            <td>
                                                <span class="sa-outcome is-<?= $e($event['outcome']) ?>"><?= $e($outcomeLabel($event['outcome'])) ?></span>
                                            </td>
                                            <td class="sa-mono sa-event-time"><?= $e($event['occurred_at']) ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                        <div class="sa-panel-foot"><?= $te('admin.activity_foot') ?></div>
                    <?php endif; ?>
                </article>

                <article class="sa-panel sa-alert-panel" aria-labelledby="alerts-heading">
                    <div class="sa-panel-head">
                        <div>
                            <h2 id="alerts-heading"><?= $te('admin.alerts_heading') ?></h2>
                            <p><?= $te('admin.alerts_sub') ?></p>
                        </div>
                        <span class="sa-alert-count tone-<?= $e($alertTone) ?>" aria-label="<?= $te('admin.alerts_count_aria', ['count' => (int)$alertCount]) ?>"><?= (int)$alertCount ?></span>
                    </div>

                    <?php if ($snapshot->alerts === []): ?>
                        <div class="sa-empty">
                            <span class="sa-empty-icon green" aria-hidden="true"><svg aria-hidden="true"><use href="<?= $iconSprite ?>#check-circle"></use></svg></span>
                            <strong><?= $te('admin.alerts_empty_title') ?></strong>
                            <p><?= $te('admin.alerts_empty_msg') ?></p>
                        </div>
                    <?php else: ?>
                        <ul class="sa-alert-list">
                            <?php foreach ($snapshot->alerts as $alert): ?>
                                <li class="sa-alert-item is-<?= $e($alert['severity']) ?>">
                                    <span class="sa-alert-icon" aria-hidden="true">
                                        <svg aria-hidden="true"><use href="<?= $iconSprite ?>#<?= $e($severityIcon($alert['severity'])) ?>"></use></svg>
                                    </span>
                                    <div class="sa-alert-body">
                                        <div class="sa-alert-top">
                                            <strong><?= $tm($alert['title']) ?></strong>
                                            <span class="sa-sev-pill is-<?= $e($alert['severity']) ?>"><?= $e($severityLabel($alert['severity'])) ?></span>
                                        </div>
                                        <p><?= $tm($alert['detail']) ?></p>
                                    </div>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                        <div class="sa-panel-foot"><?= $te('admin.alerts_foot') ?></div>
                    <?php endif; ?>
                </article>
            </section>

<?php require dirname(__DIR__) . '/layouts/admin-shell-end.php';
