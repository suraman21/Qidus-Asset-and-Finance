<?php
$e = static fn(mixed $value): string => htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$flashMessage = is_array($flash) ? (string)($flash['message'] ?? '') : '';
$flashError = is_array($flash) && !empty($flash['error']);
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#102033"><title>Account management · Qidus</title>
    <link rel="stylesheet" href="/assets/css/login.css">
    <link rel="stylesheet" href="/assets/css/admin-users.css">
</head>
<body>
<main class="admin-shell">
    <header class="admin-top">
        <div class="admin-brand"><span class="brand-mark" aria-hidden="true">Q</span><span class="brand-copy"><strong>QIDUS</strong><span>Platform identity administration</span></span></div>
        <form method="post" action="/logout"><input type="hidden" name="_csrf" value="<?= $e($csrfToken) ?>"><button type="submit" class="submit-button logout-button">Sign out</button></form>
    </header>
    <?php if ($flashMessage !== ''): ?><div class="notice<?= $flashError ? ' error' : '' ?>" role="status"><?= $e($flashMessage) ?></div><?php endif; ?>
    <section class="admin-content">
        <article class="admin-card">
            <h1>Account management</h1>
            <p>Manage organization sign-in accounts and role assignment. This technical screen does not expose operational Finance, Asset, Inventory, Procurement, or business-report data.</p>
            <form method="post" action="/admin/users">
                <input type="hidden" name="_csrf" value="<?= $e($csrfToken) ?>"><input type="hidden" name="action" value="create">
                <div class="field"><label for="new-name">Display name</label><input id="new-name" name="display_name" required maxlength="160"></div>
                <div class="field"><label for="new-username">Username</label><input id="new-username" name="username" required maxlength="64" autocomplete="off"></div>
                <div class="field"><label for="new-email">Email <span class="optional-label">(optional; not a login identifier)</span></label><input id="new-email" name="email" type="email" maxlength="254"></div>
                <div class="field"><label for="new-password">Initial password</label><input id="new-password" name="password" type="password" required minlength="12" autocomplete="new-password"></div>
                <div class="field"><label for="new-password-confirm">Confirm initial password</label><input id="new-password-confirm" name="password_confirmation" type="password" required minlength="12" autocomplete="new-password"></div>
                <div class="field"><label>Configured roles</label><div class="roles-list">
                    <?php foreach ($roles as $role): ?><label class="role-choice"><input type="checkbox" name="roles[]" value="<?= $e($role) ?>"> <?= $e($role) ?></label><?php endforeach; ?>
                </div><span class="role-help">No business permissions are granted by this initial setup; authorization is default-deny.</span></div>
                <button class="submit-button" type="submit">Create account <span aria-hidden="true">→</span></button>
            </form>
            <hr class="section-divider">
            <h2>Create a role</h2><p>New roles receive no permissions. Add business permissions only after the owner-approved role matrix is implemented.</p>
            <form method="post" action="/admin/users">
                <input type="hidden" name="_csrf" value="<?= $e($csrfToken) ?>"><input type="hidden" name="action" value="create_role">
                <div class="field"><label for="role-name">Role key</label><input id="role-name" name="role_name" required maxlength="80" pattern="[a-z][a-z0-9_]{1,79}" placeholder="finance_officer"></div>
                <div class="field"><label for="role-description">Description</label><input id="role-description" name="role_description" maxlength="255"></div>
                <button class="submit-button" type="submit">Add unprivileged role</button>
            </form>
        </article>
        <article class="admin-card">
            <h2>Existing accounts</h2><p>Resetting a password invalidates the account’s current sessions. The user must sign in again with the new password.</p>
            <div class="table-wrap"><table class="account-table"><thead><tr><th>Account</th><th>Status</th><th>Roles</th><th>Update profile / role</th><th>Reset password</th><th>Access</th></tr></thead><tbody>
            <?php foreach ($accounts as $account): ?>
                <tr>
                    <td><strong><?= $e($account['display_name']) ?></strong><br><span class="table-note">@<?= $e($account['username']) ?></span><br><span class="table-note"><?= $e($account['email'] ?? '') ?></span></td>
                    <td><span class="status-pill status-<?= $e($account['status']) ?>"><?= $e($account['status']) ?></span></td>
                    <td><?php foreach ($account['roles'] as $role): ?><span class="role-pill"><?= $e($role) ?></span><?php endforeach; ?></td>
                    <td><form class="inline-action" method="post" action="/admin/users"><input type="hidden" name="_csrf" value="<?= $e($csrfToken) ?>"><input type="hidden" name="action" value="update"><input type="hidden" name="user_id" value="<?= (int)$account['id'] ?>"><input name="display_name" aria-label="Display name" value="<?= $e($account['display_name']) ?>" required maxlength="160"><input name="username" aria-label="Username" value="<?= $e($account['username']) ?>" required maxlength="64"><input name="email" aria-label="Optional email" value="<?= $e($account['email'] ?? '') ?>" type="email" maxlength="254"><select name="roles[]" aria-label="Roles" multiple size="<?= min(4,max(1,count($roles))) ?>"><?php foreach ($roles as $role): ?><option value="<?= $e($role) ?>"<?= in_array($role,$account['roles'],true)?' selected':'' ?>><?= $e($role) ?></option><?php endforeach; ?></select><button type="submit">Save account</button></form></td>
                    <td><form class="inline-action" method="post" action="/admin/users"><input type="hidden" name="_csrf" value="<?= $e($csrfToken) ?>"><input type="hidden" name="action" value="reset_password"><input type="hidden" name="user_id" value="<?= (int)$account['id'] ?>"><input name="password" type="password" required minlength="12" autocomplete="new-password" placeholder="New password"><input name="password_confirmation" type="password" required minlength="12" autocomplete="new-password" placeholder="Confirm new password"><button type="submit">Reset &amp; revoke sessions</button></form></td>
                    <td><form class="inline-action" method="post" action="/admin/users"><input type="hidden" name="_csrf" value="<?= $e($csrfToken) ?>"><input type="hidden" name="user_id" value="<?= (int)$account['id'] ?>"><input type="hidden" name="action" value="<?= $account['status'] === 'active' ? 'deactivate' : 'activate' ?>"><button class="<?= $account['status'] === 'active' ? 'danger' : '' ?>" type="submit"><?= $account['status'] === 'active' ? 'Deactivate' : 'Activate' ?> account</button></form></td>
                </tr>
            <?php endforeach; ?>
            <?php if ($accounts === []): ?><tr><td colspan="6">No accounts found on this page.</td></tr><?php endif; ?>
            </tbody></table></div>
            <p class="table-note">Page <?= (int)$page ?> · <?= count($accounts) ?> shown · <a href="/admin/users?page=<?= max(1,$page-1) ?>">Previous</a> · <a href="/admin/users?page=<?= $page+1 ?>">Next</a></p>
        </article>
    </section>
</main>
</body>
</html>
