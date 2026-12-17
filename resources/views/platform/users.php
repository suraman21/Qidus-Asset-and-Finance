<?php
$e = static fn(mixed $value): string => htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$flashMessage = is_array($flash) ? (string)($flash['message'] ?? '') : '';
$flashError = is_array($flash) && !empty($flash['error']);
$actorName = trim((string)($actor['display_name'] ?? 'Administrator'));
$initials = '';
foreach (preg_split('/\s+/u', $actorName, -1, PREG_SPLIT_NO_EMPTY) ?: [] as $part) {
    $initials .= mb_strtoupper(mb_substr($part, 0, 1, 'UTF-8'), 'UTF-8');
    if (mb_strlen($initials, 'UTF-8') >= 2) { break; }
}
if ($initials === '') { $initials = 'QA'; }
$assetPublicRoot = dirname(__DIR__, 3) . '/public';
$assetUrl = static fn(string $path): string => $e(\App\Core\Http\AssetUrl::versioned($path, $assetPublicRoot));
$iconSprite = $assetUrl('/assets/icons/system.svg');
$loginStylesheet = $assetUrl('/assets/css/login.css');
$adminStylesheet = $assetUrl('/assets/css/admin-users.css');
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#0b1c2b">
    <title>Users &amp; roles · Qidus</title>
    <link rel="stylesheet" href="<?= $loginStylesheet ?>">
    <link rel="stylesheet" href="<?= $adminStylesheet ?>">
</head>
<body class="platform-page">
<div class="platform-shell">
    <aside class="platform-sidebar" aria-label="Main navigation">
        <a class="sidebar-brand" href="/admin/overview" aria-label="Qidus Administration overview">
            <span class="sidebar-brand-mark"><svg aria-hidden="true"><use href="<?= $iconSprite ?>#brand"></use></svg></span>
            <span class="sidebar-brand-copy"><strong>QIDUS ADMINISTRATION</strong><small>Super Administrator</small></span>
            <span class="sidebar-collapse" aria-hidden="true"><svg><use href="<?= $iconSprite ?>#panel"></use></svg></span>
        </a>
        <nav class="sidebar-nav" aria-label="Super Administrator navigation">
            <div class="nav-section-label">Overview</div>
            <a class="nav-item" href="/admin/overview"><svg><use href="<?= $iconSprite ?>#dashboard"></use></svg><span>System overview</span></a>
            <div class="nav-section-label nav-section-system">System management</div>
            <span class="nav-item nav-disabled" aria-disabled="true"><svg><use href="<?= $iconSprite ?>#info"></use></svg><span>System information</span><span class="nav-soon">Planned</span></span>
            <span class="nav-item nav-disabled" aria-disabled="true"><svg><use href="<?= $iconSprite ?>#settings"></use></svg><span>Environment &amp; configuration</span><span class="nav-soon">Planned</span></span>
            <div class="nav-section-label nav-section-system">Identity &amp; access</div>
            <a class="nav-item nav-current" aria-current="page" href="/admin/users"><svg><use href="<?= $iconSprite ?>#users"></use></svg><span>User accounts</span></a>
            <span class="nav-item nav-disabled" aria-disabled="true"><svg><use href="<?= $iconSprite ?>#key"></use></svg><span>Sessions &amp; policies</span><span class="nav-soon">Planned</span></span>
            <div class="nav-section-label nav-section-system">Integrations &amp; operations</div>
            <span class="nav-item nav-disabled" aria-disabled="true"><svg><use href="<?= $iconSprite ?>#link"></use></svg><span>Integrations</span><span class="nav-soon">Planned</span></span>
            <span class="nav-item nav-disabled" aria-disabled="true"><svg><use href="<?= $iconSprite ?>#activity"></use></svg><span>Jobs, logs &amp; diagnostics</span><span class="nav-soon">Planned</span></span>
            <div class="nav-section-label nav-section-system">Recovery &amp; security</div>
            <span class="nav-item nav-disabled" aria-disabled="true"><svg><use href="<?= $iconSprite ?>#database"></use></svg><span>Backup &amp; updates</span><span class="nav-soon">Planned</span></span>
            <span class="nav-item nav-disabled" aria-disabled="true"><svg><use href="<?= $iconSprite ?>#shield"></use></svg><span>Security audit</span><span class="nav-soon">Planned</span></span>
        </nav>
        <div class="sidebar-bottom">
            <div class="sidebar-environment"><span class="icon-calendar"><svg><use href="<?= $iconSprite ?>#calendar"></use></svg></span><span><small>Platform area</small><strong>Identity &amp; access</strong></span><i aria-hidden="true"></i></div>
            <div class="sidebar-profile"><span class="avatar avatar-small"><?= $e($initials) ?></span><span class="profile-copy"><strong><?= $e($actorName) ?></strong><small><?= $e($actor['username'] ?? '') ?></small></span></div>
        </div>
    </aside>

    <div class="platform-main">
        <header class="platform-topbar">
            <div class="breadcrumbs"><svg><use href="<?= $iconSprite ?>#home"></use></svg><span>Qidus</span><b>/</b><span>System</span><b>/</b><strong>User accounts</strong></div>
            <div class="topbar-actions">
                <span class="topbar-context"><span class="context-dot"></span>Platform administration</span>
                <span class="avatar topbar-avatar" aria-hidden="true"><?= $e($initials) ?></span>
                <span class="topbar-user"><strong><?= $e($actorName) ?></strong><small>Administrator</small></span>
                <form method="post" action="/logout"><input type="hidden" name="_csrf" value="<?= $e($csrfToken) ?>"><button type="submit" class="topbar-logout"><svg aria-hidden="true"><use href="<?= $iconSprite ?>#logout"></use></svg><span>Sign out</span></button></form>
            </div>
        </header>

        <main class="platform-content">
            <div class="page-heading">
                <div>
                    <div class="page-eyebrow"><span></span>System <b>·</b> Identity &amp; access</div>
                    <h1>User accounts</h1>
                    <p>Review platform account access. This technical console must not be used to inspect business activity or records.</p>
                </div>
                <a class="button button-primary heading-action" href="#create-account"><svg aria-hidden="true"><use href="<?= $iconSprite ?>#plus"></use></svg>Create account</a>
            </div>

            <?php if ($flashMessage !== ''): ?><div class="notice<?= $flashError ? ' error' : '' ?>" role="status"><svg aria-hidden="true"><use href="<?= $iconSprite ?>#<?= $flashError ? 'alert' : 'check-circle' ?>"></use></svg><span><?= $e($flashMessage) ?></span></div><?php endif; ?>

            <section class="management-grid" aria-label="Account and role setup">
                <article class="panel create-panel" id="create-account">
                    <div class="panel-heading"><span class="panel-icon"><svg><use href="<?= $iconSprite ?>#user-plus"></use></svg></span><div><h2>Create account</h2><p>Add a person who can sign in to Qidus.</p></div></div>
                    <form method="post" action="/admin/users" class="account-create-form">
                        <input type="hidden" name="_csrf" value="<?= $e($csrfToken) ?>"><input type="hidden" name="action" value="create">
                        <div class="form-grid">
                            <div class="field"><label for="new-name">Display name <span>*</span></label><input id="new-name" name="display_name" required maxlength="160" placeholder="Full name" autocomplete="name"></div>
                            <div class="field"><label for="new-username">Username <span>*</span></label><input id="new-username" name="username" required maxlength="64" autocomplete="off" placeholder="username"></div>
                            <div class="field field-wide"><label for="new-email">Email <span class="field-optional">Optional · not used to sign in</span></label><input id="new-email" name="email" type="email" maxlength="254" autocomplete="email" placeholder="name@example.org"></div>
                            <div class="field"><label for="new-password">Initial password <span>*</span></label><input id="new-password" name="password" type="password" required minlength="12" autocomplete="new-password" placeholder="At least 12 characters"></div>
                            <div class="field"><label for="new-password-confirm">Confirm password <span>*</span></label><input id="new-password-confirm" name="password_confirmation" type="password" required minlength="12" autocomplete="new-password" placeholder="Repeat password"></div>
                        </div>
                        <fieldset class="role-fieldset"><legend>Assign configured roles</legend>
                            <?php if ($roles === []): ?><p class="empty-roles">No roles are configured yet.</p><?php else: ?><div class="role-checkboxes"><?php foreach ($roles as $role): ?><label class="role-choice"><input type="checkbox" name="roles[]" value="<?= $e($role) ?>"><span><?= $e($role) ?></span></label><?php endforeach; ?></div><?php endif; ?>
                            <p class="field-hint"><svg aria-hidden="true"><use href="<?= $iconSprite ?>#info"></use></svg>Roles do not grant business permissions by themselves.</p>
                        </fieldset>
                        <div class="form-footer"><span>All fields marked <b>*</b> are required</span><button class="button button-primary" type="submit"><svg aria-hidden="true"><use href="<?= $iconSprite ?>#user-plus"></use></svg>Create account</button></div>
                    </form>
                </article>

                <article class="panel role-panel">
                    <div class="panel-heading"><span class="panel-icon panel-icon-blue"><svg><use href="<?= $iconSprite ?>#users"></use></svg></span><div><h2>Role configuration</h2><p>Create role labels without granting permissions.</p></div></div>
                    <div class="policy-callout"><span><svg><use href="<?= $iconSprite ?>#shield"></use></svg></span><p><strong>Default-deny authorization</strong><br>New roles start with no access policies. Business permissions are intentionally not pre-granted.</p></div>
                    <form method="post" action="/admin/users" class="role-create-form">
                        <input type="hidden" name="_csrf" value="<?= $e($csrfToken) ?>"><input type="hidden" name="action" value="create_role">
                        <div class="field"><label for="role-name">Role key <span>*</span></label><input id="role-name" name="role_name" required maxlength="80" pattern="[a-z][a-z0-9_]{1,79}" placeholder="finance_officer"></div>
                        <div class="field"><label for="role-description">Description</label><input id="role-description" name="role_description" maxlength="255" placeholder="Describe this role"></div>
                        <div class="form-footer"><span>Role key uses lowercase letters and underscores</span><button class="button button-secondary" type="submit"><svg aria-hidden="true"><use href="<?= $iconSprite ?>#plus"></use></svg>Add role</button></div>
                    </form>
                    <div class="configured-roles"><div class="subheading"><h3>Configured roles</h3><span><?= count($roles) ?></span></div>
                        <?php if ($roles === []): ?><p class="empty-roles">No roles have been configured.</p><?php else: ?><div class="role-list"><?php foreach ($roles as $role): ?><span class="role-chip"><svg aria-hidden="true"><use href="<?= $iconSprite ?>#tag"></use></svg><?= $e($role) ?></span><?php endforeach; ?></div><?php endif; ?>
                    </div>
                </article>
            </section>

            <section class="panel accounts-panel" aria-labelledby="accounts-title">
                <div class="accounts-heading"><div class="panel-heading"><span class="panel-icon panel-icon-slate"><svg><use href="<?= $iconSprite ?>#users"></use></svg></span><div><h2 id="accounts-title">Accounts</h2><p>Update account details, reset credentials, or manage sign-in access.</p></div></div><span class="count-badge"><?= count($accounts) ?> on this page</span></div>
                <div class="table-scroll"><table class="account-table"><thead><tr><th scope="col">Account</th><th scope="col">Status</th><th scope="col">Assigned roles</th><th scope="col" class="actions-heading">Manage</th></tr></thead><tbody>
                <?php foreach ($accounts as $account): ?>
                    <tr>
                        <td><div class="account-identity"><span class="avatar account-avatar" aria-hidden="true"><?= $e(mb_strtoupper(mb_substr((string)$account['display_name'], 0, 1, 'UTF-8'), 'UTF-8')) ?></span><span><strong><?= $e($account['display_name']) ?></strong><small>@<?= $e($account['username']) ?><?= !empty($account['email']) ? ' · ' . $e($account['email']) : '' ?></small></span></div></td>
                        <td><span class="status-pill status-<?= $e($account['status']) ?>"><i></i><?= $e(ucfirst((string)$account['status'])) ?></span></td>
                        <td><?php if ($account['roles'] === []): ?><span class="no-roles">No roles assigned</span><?php else: ?><div class="assigned-roles"><?php foreach ($account['roles'] as $role): ?><span class="role-pill"><?= $e($role) ?></span><?php endforeach; ?></div><?php endif; ?></td>
                        <td><details class="account-manage"><summary><svg aria-hidden="true"><use href="<?= $iconSprite ?>#settings"></use></svg><span>Manage</span><svg class="manage-chevron" aria-hidden="true"><use href="<?= $iconSprite ?>#chevron"></use></svg></summary><div class="manage-panel">
                            <form class="manage-form" method="post" action="/admin/users"><h3><svg><use href="<?= $iconSprite ?>#edit"></use></svg>Account details</h3><input type="hidden" name="_csrf" value="<?= $e($csrfToken) ?>"><input type="hidden" name="action" value="update"><input type="hidden" name="user_id" value="<?= (int)$account['id'] ?>"><div class="field"><label>Display name</label><input name="display_name" value="<?= $e($account['display_name']) ?>" required maxlength="160"></div><div class="field"><label>Username</label><input name="username" value="<?= $e($account['username']) ?>" required maxlength="64"></div><div class="field"><label>Email <span class="field-optional">Optional</span></label><input name="email" value="<?= $e($account['email'] ?? '') ?>" type="email" maxlength="254"></div><fieldset class="role-fieldset"><legend>Roles</legend><div class="role-checkboxes"><?php foreach ($roles as $role): ?><label class="role-choice"><input type="checkbox" name="roles[]" value="<?= $e($role) ?>"<?= in_array($role, $account['roles'], true) ? ' checked' : '' ?>><span><?= $e($role) ?></span></label><?php endforeach; ?></div></fieldset><button class="button button-secondary" type="submit">Save account</button></form>
                            <form class="manage-form" method="post" action="/admin/users"><h3><svg><use href="<?= $iconSprite ?>#key"></use></svg>Reset password</h3><p class="manage-help">All existing sessions for this account will be revoked.</p><input type="hidden" name="_csrf" value="<?= $e($csrfToken) ?>"><input type="hidden" name="action" value="reset_password"><input type="hidden" name="user_id" value="<?= (int)$account['id'] ?>"><div class="field"><label>New password</label><input name="password" type="password" required minlength="12" autocomplete="new-password"></div><div class="field"><label>Confirm new password</label><input name="password_confirmation" type="password" required minlength="12" autocomplete="new-password"></div><button class="button button-secondary" type="submit">Reset password &amp; revoke sessions</button></form>
                            <form class="manage-form manage-access-form" method="post" action="/admin/users"><h3><svg><use href="<?= $iconSprite ?>#<?= $account['status'] === 'active' ? 'user-minus' : 'user-check' ?>"></use></svg>Sign-in access</h3><p class="manage-help">Changing access revokes this account’s existing sessions.</p><input type="hidden" name="_csrf" value="<?= $e($csrfToken) ?>"><input type="hidden" name="user_id" value="<?= (int)$account['id'] ?>"><input type="hidden" name="action" value="<?= $account['status'] === 'active' ? 'deactivate' : 'activate' ?>"><button class="button <?= $account['status'] === 'active' ? 'button-danger' : 'button-secondary' ?>" type="submit"><?= $account['status'] === 'active' ? 'Deactivate account' : 'Activate account' ?></button></form>
                        </div></details></td>
                    </tr>
                <?php endforeach; ?>
                <?php if ($accounts === []): ?><tr><td colspan="4"><div class="empty-state"><span><svg><use href="<?= $iconSprite ?>#user-search"></use></svg></span><strong>No accounts on this page</strong><p>Accounts will appear here after they are created.</p></div></td></tr><?php endif; ?>
                </tbody></table></div>
                <footer class="table-footer"><span>Page <?= (int)$page ?> <span class="footer-separator">·</span> <?= count($accounts) ?> account<?= count($accounts) === 1 ? '' : 's' ?> shown</span><nav class="pagination" aria-label="Account pages"><a href="/admin/users?page=<?= max(1, $page - 1) ?>"<?= $page <= 1 ? ' aria-disabled="true" tabindex="-1"' : '' ?>><svg><use href="<?= $iconSprite ?>#arrow-left"></use></svg><span>Previous</span></a><a href="/admin/users?page=<?= $page + 1 ?>">Next<svg><use href="<?= $iconSprite ?>#arrow-right"></use></svg></a></nav></footer>
            </section>
            <footer class="platform-footer"><span>Qidus Administration <span>·</span> Technical control plane</span><span>Access is evaluated on the server for every protected request.</span></footer>
        </main>
    </div>
</div>
</body>
</html>
