<?php

declare(strict_types=1);

/**
 * @var \App\Platform\Monitoring\Application\SystemOverviewSnapshot $snapshot
 * @var string $actorName
 * @var string $csrfToken
 * @var bool $canViewAccounts
 * @var callable(string): string $assetUrl
 * @var string $iconSprite
 * @var string $stylesheet
 */

$e = static fn(mixed $value): string => htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$actorDisplay = trim($actorName) !== '' ? trim($actorName) : 'Administrator';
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
    'healthy_partial' => ['label' => 'Verified checks OK', 'short' => 'Verified OK', 'tone' => 'ok', 'foot' => 'Partial monitoring'],
    'attention' => ['label' => 'Attention needed', 'short' => 'Attention', 'tone' => 'warn', 'foot' => 'Warnings active'],
    'degraded' => ['label' => 'Action required', 'short' => 'Degraded', 'tone' => 'bad', 'foot' => 'Critical check failed'],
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
$alertSummary = 'No warnings';
if ($snapshot->criticalAlertCount > 0) {
    $alertTone = 'bad';
    $alertSummary = $snapshot->criticalAlertCount . ' critical';
    if ($snapshot->warningAlertCount > 0) {
        $alertSummary .= ' · ' . $snapshot->warningAlertCount . ' warning' . ($snapshot->warningAlertCount === 1 ? '' : 's');
    }
} elseif ($snapshot->warningAlertCount > 0) {
    $alertTone = 'warn';
    $alertSummary = $snapshot->warningAlertCount . ' warning' . ($snapshot->warningAlertCount === 1 ? '' : 's');
} elseif ($alertCount > 0) {
    $alertTone = 'info';
    $alertSummary = $alertCount . ' informational';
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

$plannedNavGroups = [
    [
        'title' => 'System management',
        'icon' => 'settings',
        'items' => [
            ['label' => 'System information', 'icon' => 'info'],
            ['label' => 'Environment & config', 'icon' => 'settings'],
            ['label' => 'System health', 'icon' => 'activity'],
            ['label' => 'Maintenance mode', 'icon' => 'pause'],
        ],
    ],
    [
        'title' => 'Integrations',
        'icon' => 'link',
        'items' => [
            ['label' => 'Integration registry', 'icon' => 'link'],
            ['label' => 'API clients & webhooks', 'icon' => 'key'],
            ['label' => 'SSMS & services', 'icon' => 'settings'],
        ],
    ],
    [
        'title' => 'System operations',
        'icon' => 'activity',
        'items' => [
            ['label' => 'Jobs & scheduled tasks', 'icon' => 'calendar'],
            ['label' => 'Application logs', 'icon' => 'history'],
            ['label' => 'Diagnostics & database', 'icon' => 'database'],
            ['label' => 'Storage management', 'icon' => 'folder'],
        ],
    ],
    [
        'title' => 'Backup & updates',
        'icon' => 'database',
        'items' => [
            ['label' => 'Backup & restore', 'icon' => 'database'],
            ['label' => 'Updates & migrations', 'icon' => 'check-circle'],
        ],
    ],
    [
        'title' => 'Security',
        'icon' => 'shield',
        'items' => [
            ['label' => 'Security dashboard', 'icon' => 'shield'],
            ['label' => 'Login history', 'icon' => 'history'],
            ['label' => 'Security audit', 'icon' => 'history'],
            ['label' => 'Access policies', 'icon' => 'key'],
        ],
    ],
    [
        'title' => 'Support',
        'icon' => 'info',
        'items' => [
            ['label' => 'Diagnostic reports', 'icon' => 'folder'],
            ['label' => 'Docs & notices', 'icon' => 'info'],
        ],
    ],
    [
        'title' => 'My account',
        'icon' => 'key',
        'items' => [
            ['label' => 'Security & MFA', 'icon' => 'key'],
            ['label' => 'Own sessions', 'icon' => 'users'],
        ],
    ],
];

$outcomeLabel = static fn(string $outcome): string => match ($outcome) {
    'success' => 'Success',
    'denied' => 'Denied',
    default => 'Failure',
};

$severityLabel = static fn(string $severity): string => match ($severity) {
    'critical' => 'Critical',
    'warning' => 'Warning',
    default => 'Info',
};

$severityIcon = static fn(string $severity): string => match ($severity) {
    'critical', 'warning' => 'alert',
    default => 'info',
};

$dbSubline = $snapshot->databaseStatus === 'connected'
    ? ($snapshot->databaseLatencyMs !== null ? 'Latency ' . $snapshot->databaseLatencyMs . ' ms' : 'Probe succeeded')
        . ($snapshot->schemaVersion !== null ? ' · schema v' . $snapshot->schemaVersion : '')
    : 'Connection probe failed for this request.';

$accountSubline = $totalAccounts !== null
    ? $num($identity['active']) . ' active · ' . $num($identity['disabled']) . ' disabled · ' . $num($identity['locked']) . ' locked'
    : 'Identity counts unavailable.';

$accountFoot = ($identity['roles'] !== null || $identity['super_admins_active'] !== null)
    ? $num($identity['roles']) . ($identity['roles'] === 1 ? ' role' : ' roles') . ' · ' . $num($identity['super_admins_active']) . ' active SA'
    : 'Identity metadata';

$signalsSubline = $num($identity['failed_logins_24h']) . ' denied sign-in'
    . ($identity['failed_logins_24h'] === 1 ? '' : 's')
    . ' (24h) · '
    . $num($identity['active_throttles']) . ' active block'
    . ($identity['active_throttles'] === 1 ? '' : 's');
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#0b1c2b">
    <meta name="description" content="Qidus technical administration system overview">
    <title>System overview · Qidus Administration</title>
    <link rel="stylesheet" href="<?= $assetUrl('/assets/css/login.css') ?>">
    <link rel="stylesheet" href="<?= $stylesheet ?>">
</head>
<body class="sa-page">
<a class="sa-skip-link" href="#main-content">Skip to main content</a>
<div class="sa-shell">
    <aside class="sa-sidebar" aria-label="Super Administrator navigation">
        <a class="sa-brand" href="/admin/overview">
            <span class="sa-brand-mark" aria-hidden="true"><svg aria-hidden="true"><use href="<?= $iconSprite ?>#shield"></use></svg></span>
            <span class="sa-brand-copy">
                <strong>Qidus Administration</strong>
                <small>Technical control plane</small>
            </span>
        </a>

        <nav class="sa-nav" aria-label="Primary administration">
            <p class="sa-group-label">Overview</p>
            <a class="sa-nav-link active" href="/admin/overview" aria-current="page">
                <svg aria-hidden="true"><use href="<?= $iconSprite ?>#dashboard"></use></svg>
                <span>System overview</span>
            </a>

            <p class="sa-group-label">Identity &amp; access</p>
            <?php if ($canViewAccounts): ?>
                <a class="sa-nav-link" href="/admin/users">
                    <svg aria-hidden="true"><use href="<?= $iconSprite ?>#users"></use></svg>
                    <span>User accounts</span>
                </a>
            <?php else: ?>
                <span class="sa-nav-link unavailable" aria-disabled="true">
                    <svg aria-hidden="true"><use href="<?= $iconSprite ?>#users"></use></svg>
                    <span>User accounts</span>
                    <small>Restricted</small>
                </span>
            <?php endif; ?>

            <p class="sa-group-label sa-group-divider">Planned sections</p>
            <div class="sa-planned-groups">
                <details class="sa-nav-group">
                    <summary class="sa-nav-summary">
                        <svg aria-hidden="true"><use href="<?= $iconSprite ?>#key"></use></svg>
                        <span>More identity &amp; access</span>
                        <small>4</small>
                        <svg class="sa-chevron" aria-hidden="true"><use href="<?= $iconSprite ?>#chevron"></use></svg>
                    </summary>
                    <div class="sa-nav-sublist">
                        <span class="sa-nav-subitem" aria-disabled="true"><svg aria-hidden="true"><use href="<?= $iconSprite ?>#users"></use></svg><span>Sessions &amp; devices</span><small>Planned</small></span>
                        <span class="sa-nav-subitem" aria-disabled="true"><svg aria-hidden="true"><use href="<?= $iconSprite ?>#tag"></use></svg><span>Platform roles</span><small>Planned</small></span>
                        <span class="sa-nav-subitem" aria-disabled="true"><svg aria-hidden="true"><use href="<?= $iconSprite ?>#shield"></use></svg><span>Permission catalogue</span><small>Planned</small></span>
                        <span class="sa-nav-subitem" aria-disabled="true"><svg aria-hidden="true"><use href="<?= $iconSprite ?>#key"></use></svg><span>Authentication policies</span><small>Planned</small></span>
                    </div>
                </details>
                <?php foreach ($plannedNavGroups as $group): ?>
                    <details class="sa-nav-group">
                        <summary class="sa-nav-summary">
                            <svg aria-hidden="true"><use href="<?= $iconSprite ?>#<?= $e($group['icon']) ?>"></use></svg>
                            <span><?= $e($group['title']) ?></span>
                            <small><?= count($group['items']) ?></small>
                            <svg class="sa-chevron" aria-hidden="true"><use href="<?= $iconSprite ?>#chevron"></use></svg>
                        </summary>
                        <div class="sa-nav-sublist">
                            <?php foreach ($group['items'] as $item): ?>
                                <span class="sa-nav-subitem" aria-disabled="true">
                                    <svg aria-hidden="true"><use href="<?= $iconSprite ?>#<?= $e($item['icon']) ?>"></use></svg>
                                    <span><?= $e($item['label']) ?></span>
                                    <small>Planned</small>
                                </span>
                            <?php endforeach; ?>
                        </div>
                    </details>
                <?php endforeach; ?>
            </div>
        </nav>

        <div class="sa-sidebar-footer">
            <div class="sa-sidebar-note">
                <svg aria-hidden="true"><use href="<?= $iconSprite ?>#shield"></use></svg>
                <p><strong>Technical console</strong><br>Business records and operational activity are not displayed here.</p>
            </div>
            <div class="sa-sidebar-user">
                <span class="sa-avatar" aria-hidden="true"><?= $e($initials) ?></span>
                <span class="sa-sidebar-user-copy">
                    <strong><?= $e($actorDisplay) ?></strong>
                    <small>Technical administrator</small>
                </span>
            </div>
        </div>
    </aside>

    <div class="sa-main">
        <header class="sa-topbar">
            <div class="sa-breadcrumb">
                <svg aria-hidden="true"><use href="<?= $iconSprite ?>#home"></use></svg>
                <span>Qidus Administration</span>
                <b aria-hidden="true">/</b>
                <strong>System overview</strong>
            </div>
            <div class="sa-top-actions">
                <span class="sa-env-pill <?= $snapshot->isProduction ? 'is-prod' : 'is-nonprod' ?>">
                    <i aria-hidden="true"></i><?= $e($snapshot->environment) ?>
                </span>
                <span class="sa-scope">
                    <i aria-hidden="true"></i>Technical only
                </span>
                <span class="sa-avatar sa-top-avatar" aria-hidden="true"><?= $e($initials) ?></span>
                <span class="sa-top-name"><?= $e($actorDisplay) ?></span>
                <form method="post" action="/logout">
                    <input type="hidden" name="_csrf" value="<?= $e($csrfToken) ?>">
                    <button type="submit" class="sa-signout" aria-label="Sign out">
                        <svg aria-hidden="true"><use href="<?= $iconSprite ?>#logout"></use></svg>
                        <span>Sign out</span>
                    </button>
                </form>
            </div>
        </header>

        <main id="main-content" class="sa-content">
            <section class="sa-heading">
                <div class="sa-heading-copy">
                    <p class="sa-eyebrow"><span aria-hidden="true"></span>Overview <b aria-hidden="true">·</b> Technical administration</p>
                    <h1>System overview</h1>
                    <p class="sa-intro">Technical snapshot of the Qidus platform. This console does not display Finance, Asset, Inventory, Procurement, or department records.</p>
                </div>
                <div class="sa-heading-controls">
                    <div class="sa-heading-state tone-<?= $e($overall['tone']) ?>" role="status">
                        <span class="sa-state-dot tone-<?= $e($overall['tone']) ?>" aria-hidden="true"></span>
                        <span class="sa-heading-state-copy">
                            <strong><?= $e($overall['label']) ?></strong>
                            <small>Checked <?= $e($snapshot->checkedAtUtc) ?></small>
                        </span>
                    </div>
                    <a class="sa-refresh-btn" href="/admin/overview" aria-label="Refresh system overview">
                        <svg aria-hidden="true"><use href="<?= $iconSprite ?>#history"></use></svg>
                        <span>Refresh</span>
                    </a>
                </div>
            </section>

            <section class="sa-meta-strip" aria-label="Runtime environment summary">
                <dl class="sa-meta-list">
                    <div><dt>Environment</dt><dd><?= $e($snapshot->environment) ?></dd></div>
                    <div><dt>PHP runtime</dt><dd><?= $e($snapshot->phpVersion) ?></dd></div>
                    <div><dt>Database engine</dt><dd><?= $e($textOrDash($snapshot->databaseEngine)) ?></dd></div>
                    <div><dt>Schema version</dt><dd><?= $snapshot->schemaVersion !== null ? 'v' . $e($snapshot->schemaVersion) : '—' ?></dd></div>
                    <div><dt>Installed</dt><dd><?= $e($textOrDash($snapshot->installedAtUtc)) ?></dd></div>
                    <div><dt>Session policy</dt><dd>30m idle · 8h max</dd></div>
                </dl>
            </section>

            <section class="sa-stat-grid" aria-label="Key technical indicators">
                <article class="sa-stat-card">
                    <div class="sa-stat-top">
                        <span>Platform health</span>
                        <span class="sa-stat-icon <?= $e($overall['tone'] === 'ok' ? 'green' : ($overall['tone'] === 'warn' ? 'amber' : 'red')) ?>" aria-hidden="true">
                            <svg aria-hidden="true"><use href="<?= $iconSprite ?>#shield"></use></svg>
                        </span>
                    </div>
                    <strong class="sa-stat-main sa-stat-text"><?= $e($overall['short']) ?></strong>
                    <p><?= (int)$snapshot->verifiedChecksPassing ?> of <?= (int)$snapshot->verifiedChecksTotal ?> verified checks passing · <?= (int)$snapshot->unmonitoredServicesCount ?> not yet wired.</p>
                    <span class="sa-card-foot"><i class="dot-<?= $e($overall['tone']) ?>" aria-hidden="true"></i><?= $e($overall['foot']) ?></span>
                </article>

                <article class="sa-stat-card">
                    <div class="sa-stat-top">
                        <span>Identity database</span>
                        <span class="sa-stat-icon <?= $snapshot->databaseStatus === 'connected' ? 'blue' : 'red' ?>" aria-hidden="true">
                            <svg aria-hidden="true"><use href="<?= $iconSprite ?>#database"></use></svg>
                        </span>
                    </div>
                    <strong class="sa-stat-main sa-stat-text"><?= $snapshot->databaseStatus === 'connected' ? 'Connected' : 'Unavailable' ?></strong>
                    <p><?= $e($dbSubline) ?></p>
                    <span class="sa-card-foot"><i class="dot-<?= $snapshot->databaseStatus === 'connected' ? 'ok' : 'bad' ?>" aria-hidden="true"></i><?= $snapshot->databaseStatus === 'connected' ? 'Reachable' : 'Check failed' ?></span>
                </article>

                <article class="sa-stat-card">
                    <div class="sa-stat-top">
                        <span>Platform accounts</span>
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
                        <span>Security signals</span>
                        <span class="sa-stat-icon <?= $e($alertTone === 'bad' ? 'red' : ($alertTone === 'warn' ? 'amber' : 'slate')) ?>" aria-hidden="true">
                            <svg aria-hidden="true"><use href="<?= $iconSprite ?>#alert"></use></svg>
                        </span>
                    </div>
                    <strong class="sa-stat-main sa-stat-num"><?= (int)$alertCount ?> <span class="sa-stat-unit"><?= $alertCount === 1 ? 'alert' : 'alerts' ?></span></strong>
                    <p><?= $e($signalsSubline) ?></p>
                    <span class="sa-card-foot"><i class="dot-<?= $e($alertTone === 'bad' ? 'bad' : ($alertTone === 'warn' ? 'warn' : ($alertTone === 'info' ? 'info' : 'ok'))) ?>" aria-hidden="true"></i><?= $e($alertSummary) ?></span>
                </article>
            </section>

            <section class="sa-content-grid">
                <article class="sa-panel sa-services" aria-labelledby="services-heading">
                    <div class="sa-panel-head">
                        <div>
                            <h2 id="services-heading">Platform services</h2>
                            <p>Live verification probes and planned components not yet instrumented.</p>
                        </div>
                        <span class="sa-panel-tag"><?= (int)$snapshot->verifiedChecksPassing ?> / <?= (int)$snapshot->verifiedChecksTotal ?> passing</span>
                    </div>

                    <div class="sa-list-subhead">Verified on this request</div>
                    <div class="sa-service-list">
                        <?php foreach ($verifiedServices as $service): ?>
                            <div class="sa-service-row">
                                <span class="sa-service-icon <?= $e($serviceIconTone($service['status'])) ?>" aria-hidden="true">
                                    <svg aria-hidden="true"><use href="<?= $iconSprite ?>#<?= $e($safeIcon($service['icon'])) ?>"></use></svg>
                                </span>
                                <span class="sa-service-copy">
                                    <strong><?= $e($service['label']) ?></strong>
                                    <small><?= $e($service['detail']) ?><?php if ($service['meta'] !== ''): ?> · <span class="sa-service-meta"><?= $e($service['meta']) ?></span><?php endif; ?></small>
                                </span>
                                <span class="sa-status is-<?= $e($service['status']) ?>">
                                    <i aria-hidden="true"></i><?= $e($service['status_label']) ?>
                                </span>
                            </div>
                        <?php endforeach; ?>
                    </div>

                    <div class="sa-list-subhead">Not yet monitored</div>
                    <div class="sa-service-list">
                        <?php foreach ($unmonitoredServices as $service): ?>
                            <div class="sa-service-row is-muted-row">
                                <span class="sa-service-icon slate" aria-hidden="true">
                                    <svg aria-hidden="true"><use href="<?= $iconSprite ?>#<?= $e($safeIcon($service['icon'])) ?>"></use></svg>
                                </span>
                                <span class="sa-service-copy">
                                    <strong><?= $e($service['label']) ?></strong>
                                    <small><?= $e($service['detail']) ?></small>
                                </span>
                                <span class="sa-status is-unverified">
                                    <i aria-hidden="true"></i><?= $e($service['status_label']) ?>
                                </span>
                            </div>
                        <?php endforeach; ?>
                    </div>

                    <div class="sa-panel-foot">Unwired components remain explicitly marked as not monitored. No healthy state is assumed.</div>
                </article>

                <article class="sa-panel sa-accounts" aria-labelledby="accounts-heading">
                    <div class="sa-panel-head">
                        <div>
                            <h2 id="accounts-heading">Account security posture</h2>
                            <p>Aggregated counts from the platform identity store.</p>
                        </div>
                        <?php if ($canViewAccounts): ?>
                            <a href="/admin/users" class="sa-text-link">Manage access <svg aria-hidden="true"><use href="<?= $iconSprite ?>#arrow-right"></use></svg></a>
                        <?php endif; ?>
                    </div>

                    <div class="sa-account-hero">
                        <div class="sa-account-total">
                            <strong><?= $e($num($totalAccounts)) ?></strong>
                            <span>Total platform accounts</span>
                        </div>
                        <?php if ($totalAccounts !== null && $activeAccounts !== null && $totalAccounts > 0): ?>
                            <span class="sa-active-share"><?= (int)$activePercent ?>% active</span>
                        <?php endif; ?>
                    </div>
                    <?php if ($totalAccounts !== null && $activeAccounts !== null && $totalAccounts > 0): ?>
                        <div class="sa-meter-wrap">
                            <progress class="sa-meter" value="<?= (int)$activeAccounts ?>" max="<?= (int)$totalAccounts ?>" aria-label="<?= (int)$activePercent ?> percent of platform accounts are active"></progress>
                        </div>
                    <?php endif; ?>

                    <div class="sa-account-pills">
                        <div class="sa-pill-box">
                            <span class="sa-pill-label"><i class="count-active" aria-hidden="true"></i>Active</span>
                            <strong><?= $e($num($identity['active'])) ?></strong>
                        </div>
                        <div class="sa-pill-box">
                            <span class="sa-pill-label"><i class="count-disabled" aria-hidden="true"></i>Disabled</span>
                            <strong><?= $e($num($identity['disabled'])) ?></strong>
                        </div>
                        <div class="sa-pill-box">
                            <span class="sa-pill-label"><i class="count-locked" aria-hidden="true"></i>Locked</span>
                            <strong><?= $e($num($identity['locked'])) ?></strong>
                        </div>
                    </div>

                    <dl class="sa-kv-list">
                        <div class="sa-kv-row"><dt>Active Super Administrators</dt><dd><?= $e($num($identity['super_admins_active'])) ?></dd></div>
                        <div class="sa-kv-row"><dt>Configured roles</dt><dd><?= $e($num($identity['roles'])) ?></dd></div>
                        <div class="sa-kv-row"><dt>Access policies (Casbin)</dt><dd><?= $e($num($identity['policies'])) ?></dd></div>
                        <div class="sa-kv-row"><dt>Role assignments</dt><dd><?= $e($num($identity['assignments'])) ?></dd></div>
                        <div class="sa-kv-row"><dt>Active sign-in blocks</dt><dd><?= $e($num($identity['active_throttles'])) ?></dd></div>
                        <div class="sa-kv-row"><dt>Denied sign-ins (24h)</dt><dd><?= $e($num($identity['failed_logins_24h'])) ?></dd></div>
                        <div class="sa-kv-row"><dt>Most recent sign-in</dt><dd class="sa-mono"><?= $e($textOrDash($identity['last_login_at_utc'])) ?></dd></div>
                        <div class="sa-kv-row">
                            <dt>MFA enforcement</dt>
                            <dd><span class="sa-status is-unverified"><i aria-hidden="true"></i>Not configured</span></dd>
                        </div>
                    </dl>

                    <div class="sa-safety-note">
                        <svg aria-hidden="true"><use href="<?= $iconSprite ?>#info"></use></svg>
                        <span>Aggregated identity metadata only. Personal details, business records, and user activity are excluded.</span>
                    </div>
                </article>
            </section>

            <section class="sa-bottom-grid">
                <article class="sa-panel sa-activity-panel" aria-labelledby="activity-heading">
                    <div class="sa-panel-head">
                        <div>
                            <h2 id="activity-heading">Recent technical activity</h2>
                            <p>Latest allowlisted identity events (up to 10 · database server time).</p>
                        </div>
                        <span class="sa-panel-tag"><?= $snapshot->auditAvailable ? count($snapshot->recentActivity) . ' shown' : 'Unavailable' ?></span>
                    </div>

                    <?php if (!$snapshot->auditAvailable): ?>
                        <div class="sa-empty">
                            <span class="sa-empty-icon amber" aria-hidden="true"><svg aria-hidden="true"><use href="<?= $iconSprite ?>#history"></use></svg></span>
                            <strong>Audit feed unavailable</strong>
                            <p>Recent events could not be read from the security audit table for this request.</p>
                        </div>
                    <?php elseif ($snapshot->recentActivity === []): ?>
                        <div class="sa-empty">
                            <span class="sa-empty-icon" aria-hidden="true"><svg aria-hidden="true"><use href="<?= $iconSprite ?>#history"></use></svg></span>
                            <strong>No technical events recorded yet</strong>
                            <p>Allowlisted identity and platform security events will appear here once recorded.</p>
                        </div>
                    <?php else: ?>
                        <div class="sa-table-wrap">
                            <table class="sa-activity-table">
                                <thead>
                                    <tr>
                                        <th scope="col">Event</th>
                                        <th scope="col">Actor / target</th>
                                        <th scope="col">Outcome</th>
                                        <th scope="col">Timestamp</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($snapshot->recentActivity as $event): ?>
                                        <tr>
                                            <td>
                                                <div class="sa-event-title"><?= $e($event['label']) ?></div>
                                                <div class="sa-event-ref sa-mono">Ref <?= $e($event['reference']) ?></div>
                                            </td>
                                            <td class="sa-event-actor">
                                                <?= $e($event['actor_label']) ?><?php if ($event['target_label'] !== $event['actor_label']): ?><span class="sa-arrow" aria-hidden="true"> → </span><?= $e($event['target_label']) ?><?php endif; ?>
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
                        <div class="sa-panel-foot">Only allowlisted identity events are shown. Raw event payloads and client network addresses are omitted.</div>
                    <?php endif; ?>
                </article>

                <article class="sa-panel sa-alert-panel" aria-labelledby="alerts-heading">
                    <div class="sa-panel-head">
                        <div>
                            <h2 id="alerts-heading">System alerts</h2>
                            <p>Derived strictly from verified runtime and identity checks.</p>
                        </div>
                        <span class="sa-alert-count tone-<?= $e($alertTone) ?>" aria-label="<?= (int)$alertCount ?> alerts"><?= (int)$alertCount ?></span>
                    </div>

                    <?php if ($snapshot->alerts === []): ?>
                        <div class="sa-empty">
                            <span class="sa-empty-icon green" aria-hidden="true"><svg aria-hidden="true"><use href="<?= $iconSprite ?>#check-circle"></use></svg></span>
                            <strong>No active alerts</strong>
                            <p>All verified runtime and identity checks completed without warnings. Unmonitored services are excluded.</p>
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
                                            <strong><?= $e($alert['title']) ?></strong>
                                            <span class="sa-sev-pill is-<?= $e($alert['severity']) ?>"><?= $e($severityLabel($alert['severity'])) ?></span>
                                        </div>
                                        <p><?= $e($alert['detail']) ?></p>
                                    </div>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                        <div class="sa-panel-foot">Alerts cover verified identity and runtime checks only; job, backup, and integration alerts are pending.</div>
                    <?php endif; ?>
                </article>
            </section>

            <footer class="sa-footer">
                <span>Qidus Administration <b aria-hidden="true">·</b> Technical control plane</span>
                <span>Business records and operational activity are intentionally excluded.</span>
            </footer>
        </main>
    </div>
</div>
</body>
</html>
