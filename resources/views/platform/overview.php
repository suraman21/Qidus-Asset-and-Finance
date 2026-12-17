<?php
$e = static fn(mixed $value): string => htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$actorName = trim($actorName) !== '' ? $actorName : 'Administrator';
$initials = '';
foreach (preg_split('/\s+/u', $actorName, -1, PREG_SPLIT_NO_EMPTY) ?: [] as $part) {
    $initials .= mb_strtoupper(mb_substr($part, 0, 1, 'UTF-8'), 'UTF-8');
    if (mb_strlen($initials, 'UTF-8') >= 2) { break; }
}
if ($initials === '') { $initials = 'SA'; }
$number = static fn(?int $value): string => $value === null ? '—' : number_format($value);
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#0b1c2b">
    <meta name="description" content="Qidus technical administration overview">
    <title>System overview · Qidus Administration</title>
    <link rel="stylesheet" href="<?= $assetUrl('/assets/css/login.css') ?>">
    <link rel="stylesheet" href="<?= $stylesheet ?>">
</head>
<body class="sa-page">
<div class="sa-shell">
    <aside class="sa-sidebar" aria-label="Super Administrator navigation">
        <a class="sa-brand" href="/admin/overview">
            <span class="sa-brand-mark"><svg aria-hidden="true"><use href="<?= $iconSprite ?>#shield"></use></svg></span>
            <span><strong>Qidus Administration</strong><small>Super Administrator</small></span>
        </a>
        <nav class="sa-nav">
            <p class="sa-group-label">Overview</p>
            <a class="sa-nav-link active" href="/admin/overview" aria-current="page"><svg><use href="<?= $iconSprite ?>#dashboard"></use></svg><span>System overview</span></a>
            <p class="sa-group-label">System management</p>
            <span class="sa-nav-link unavailable" aria-disabled="true"><svg><use href="<?= $iconSprite ?>#info"></use></svg><span>System information</span><small>Planned</small></span>
            <span class="sa-nav-link unavailable" aria-disabled="true"><svg><use href="<?= $iconSprite ?>#settings"></use></svg><span>Environment &amp; configuration</span><small>Planned</small></span>
            <span class="sa-nav-link unavailable" aria-disabled="true"><svg><use href="<?= $iconSprite ?>#activity"></use></svg><span>System health</span><small>Planned</small></span>
            <span class="sa-nav-link unavailable" aria-disabled="true"><svg><use href="<?= $iconSprite ?>#pause"></use></svg><span>Maintenance mode</span><small>Planned</small></span>
            <p class="sa-group-label">Identity &amp; access</p>
            <a class="sa-nav-link" href="/admin/users"><svg><use href="<?= $iconSprite ?>#users"></use></svg><span>User accounts</span></a>
            <span class="sa-nav-link unavailable" aria-disabled="true"><svg><use href="<?= $iconSprite ?>#key"></use></svg><span>Sessions &amp; policies</span><small>Planned</small></span>
            <p class="sa-group-label">Integrations &amp; operations</p>
            <span class="sa-nav-link unavailable" aria-disabled="true"><svg><use href="<?= $iconSprite ?>#link"></use></svg><span>Integrations</span><small>Planned</small></span>
            <span class="sa-nav-link unavailable" aria-disabled="true"><svg><use href="<?= $iconSprite ?>#activity"></use></svg><span>Jobs, logs &amp; diagnostics</span><small>Planned</small></span>
            <p class="sa-group-label">Recovery &amp; security</p>
            <span class="sa-nav-link unavailable" aria-disabled="true"><svg><use href="<?= $iconSprite ?>#database"></use></svg><span>Backup &amp; updates</span><small>Planned</small></span>
            <span class="sa-nav-link unavailable" aria-disabled="true"><svg><use href="<?= $iconSprite ?>#shield"></use></svg><span>Security audit</span><small>Planned</small></span>
        </nav>
        <div class="sa-sidebar-note"><svg><use href="<?= $iconSprite ?>#shield"></use></svg><p><strong>Technical console</strong><br>Business records and operational activity are not displayed here.</p></div>
        <div class="sa-sidebar-user"><span class="sa-avatar"><?= $e($initials) ?></span><span><strong><?= $e($actorName) ?></strong><small>Super Administrator</small></span></div>
    </aside>

    <div class="sa-main">
        <header class="sa-topbar">
            <div class="sa-breadcrumb"><span>Qidus Administration</span><b>/</b><strong>System overview</strong></div>
            <div class="sa-top-actions"><span class="sa-scope"><i></i>Technical administration</span><span class="sa-avatar sa-top-avatar" aria-hidden="true"><?= $e($initials) ?></span><span class="sa-top-name"><?= $e($actorName) ?></span><form method="post" action="/logout"><input type="hidden" name="_csrf" value="<?= $e($csrfToken) ?>"><button type="submit" class="sa-signout"><svg><use href="<?= $iconSprite ?>#logout"></use></svg><span>Sign out</span></button></form></div>
        </header>
        <main class="sa-content">
            <section class="sa-heading">
                <div><p class="sa-eyebrow"><span></span>Overview <b>·</b> Administration</p><h1>System overview</h1><p class="sa-intro">A technical view of the Qidus platform. This console does not display Finance, Asset, Inventory, Procurement or department records.</p></div>
                <div class="sa-heading-state"><span class="sa-state-dot <?= $databaseStatus === 'connected' ? 'ok' : 'unknown' ?>"></span><span><strong><?= $databaseStatus === 'connected' ? 'Identity store connected' : 'Identity store unavailable' ?></strong><small><?= $databaseStatus === 'connected' ? 'Connection check completed for this request' : 'Status could not be verified' ?></small></span></div>
            </section>

            <section class="sa-stat-grid" aria-label="Technical account summary">
                <article class="sa-stat-card"><div class="sa-stat-top"><span>Platform status</span><span class="sa-stat-icon green"><svg><use href="<?= $iconSprite ?>#shield"></use></svg></span></div><strong class="sa-stat-main">Monitoring not configured</strong><p>No platform health probe is wired into this overview yet.</p><span class="sa-card-foot"><i class="muted"></i> Status unknown</span></article>
                <article class="sa-stat-card"><div class="sa-stat-top"><span>Identity database</span><span class="sa-stat-icon blue"><svg><use href="<?= $iconSprite ?>#database"></use></svg></span></div><strong class="sa-stat-main"><?= $databaseStatus === 'connected' ? 'Connected' : 'Unavailable' ?></strong><p>Connection check only; no business tables or records are shown.</p><span class="sa-card-foot"><i class="<?= $databaseStatus === 'connected' ? 'good' : 'bad' ?>"></i><?= $databaseStatus === 'connected' ? 'Reachable' : 'Check failed' ?></span></article>
                <article class="sa-stat-card"><div class="sa-stat-top"><span>Platform accounts</span><span class="sa-stat-icon violet"><svg><use href="<?= $iconSprite ?>#users"></use></svg></span></div><strong class="sa-stat-main"><?= $number($counts['total']) ?></strong><p>Account totals only. No roles, activity or business records.</p><span class="sa-card-foot"><i class="muted"></i> Identity metadata</span></article>
                <article class="sa-stat-card"><div class="sa-stat-top"><span>Jobs &amp; alerts</span><span class="sa-stat-icon amber"><svg><use href="<?= $iconSprite ?>#activity"></use></svg></span></div><strong class="sa-stat-main">Not monitored</strong><p>Job queue and security-event feeds are not connected.</p><span class="sa-card-foot"><i class="muted"></i> Instrumentation pending</span></article>
            </section>

            <section class="sa-content-grid">
                <article class="sa-panel sa-services">
                    <div class="sa-panel-head"><div><h2>Platform services</h2><p>Only verified checks are shown. Unwired checks remain explicitly unknown.</p></div><span class="sa-panel-tag">Technical health</span></div>
                    <div class="sa-service-list">
                        <div class="sa-service-row"><span class="sa-service-icon green"><svg><use href="<?= $iconSprite ?>#database"></use></svg></span><span class="sa-service-copy"><strong>Identity database</strong><small>Connection availability</small></span><span class="sa-status <?= $databaseStatus === 'connected' ? 'operational' : 'unverified' ?>"><i></i><?= $databaseStatus === 'connected' ? 'Reachable' : 'Unavailable' ?></span></div>
                        <div class="sa-service-row"><span class="sa-service-icon slate"><svg><use href="<?= $iconSprite ?>#activity"></use></svg></span><span class="sa-service-copy"><strong>Background jobs</strong><small>Queue health instrumentation</small></span><span class="sa-status unverified"><i></i>Not monitored</span></div>
                        <div class="sa-service-row"><span class="sa-service-icon slate"><svg><use href="<?= $iconSprite ?>#calendar"></use></svg></span><span class="sa-service-copy"><strong>Scheduled tasks</strong><small>Scheduler heartbeat</small></span><span class="sa-status unverified"><i></i>Not monitored</span></div>
                        <div class="sa-service-row"><span class="sa-service-icon slate"><svg><use href="<?= $iconSprite ?>#link"></use></svg></span><span class="sa-service-copy"><strong>Integrations &amp; APIs</strong><small>Availability checks</small></span><span class="sa-status unverified"><i></i>Not monitored</span></div>
                        <div class="sa-service-row"><span class="sa-service-icon slate"><svg><use href="<?= $iconSprite ?>#folder"></use></svg></span><span class="sa-service-copy"><strong>Private storage &amp; backups</strong><small>Capacity and backup verification</small></span><span class="sa-status unverified"><i></i>Not monitored</span></div>
                    </div>
                    <div class="sa-panel-foot">Health probes are not yet implemented for these services. No green state is assumed.</div>
                </article>

                <article class="sa-panel sa-accounts">
                    <div class="sa-panel-head"><div><h2>Account security summary</h2><p>Counts from the platform identity store.</p></div><a href="/admin/users" class="sa-text-link">Manage access <svg><use href="<?= $iconSprite ?>#arrow-right"></use></svg></a></div>
                    <div class="sa-account-count"><strong><?= $number($counts['total']) ?></strong><span>Total platform accounts</span></div>
                    <div class="sa-count-row"><span><i class="count-active"></i>Active</span><strong><?= $number($counts['active']) ?></strong></div>
                    <div class="sa-count-row"><span><i class="count-disabled"></i>Disabled</span><strong><?= $number($counts['disabled']) ?></strong></div>
                    <div class="sa-count-row"><span><i class="count-locked"></i>Locked</span><strong><?= $number($counts['locked']) ?></strong></div>
                    <div class="sa-safety-note"><svg><use href="<?= $iconSprite ?>#info"></use></svg><span>Aggregated identity counts only. Business roles, records and user activity are excluded.</span></div>
                </article>
            </section>

            <section class="sa-bottom-grid">
                <article class="sa-panel sa-activity-panel"><div class="sa-panel-head"><div><h2>Recent technical activity</h2><p>Security and platform event feed</p></div><span class="sa-panel-tag">Unavailable</span></div><div class="sa-empty"><span class="sa-empty-icon"><svg><use href="<?= $iconSprite ?>#history"></use></svg></span><strong>Audit feed not connected</strong><p>Privileged activity is not displayed until a safe, redacted technical event source is available.</p></div></article>
                <article class="sa-panel sa-alert-panel"><div class="sa-panel-head"><div><h2>System alerts</h2><p>Verified operational alerts only</p></div><span class="sa-alert-count">—</span></div><div class="sa-empty"><span class="sa-empty-icon amber"><svg><use href="<?= $iconSprite ?>#alert"></use></svg></span><strong>Alert monitoring not configured</strong><p>No incident count is inferred. Connect a privacy-safe alert source to enable this panel.</p></div></article>
            </section>

            <footer class="sa-footer"><span>Qidus Administration <b>·</b> Technical control plane</span><span>Business records and activity are intentionally excluded.</span></footer>
        </main>
    </div>
</div>
</body>
</html>
