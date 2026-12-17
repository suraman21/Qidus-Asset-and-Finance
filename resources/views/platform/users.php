<?php

declare(strict_types=1);

/**
 * @var array<string,mixed> $actor
 * @var list<array{
 *     id:int,
 *     username:string,
 *     display_name:string,
 *     email:?string,
 *     status:string,
 *     last_login_at:?string,
 *     created_at:?string,
 *     roles:list<string>
 * }> $accounts
 * @var list<string> $roles
 * @var list<array{name:string,description:string,is_system:bool,user_count:int}> $roleDetails
 * @var array{total:int,active:int,disabled:int,locked:int,super_admins_active:int,roles:int} $summary
 * @var array<string,bool> $permissions
 * @var array<string,mixed> $viewState
 * @var string $csrfToken
 * @var ?array<string,mixed> $flash
 * @var string $environment
 * @var bool $isProduction
 * @var callable(string): string $assetUrl
 * @var string $iconSprite
 * @var string $overviewStylesheet
 * @var string $adminStylesheet
 */

$e = static fn(mixed $value): string => htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$makeInitials = static function (string $name): string {
    $out = '';
    foreach (preg_split('/\s+/u', trim($name), -1, PREG_SPLIT_NO_EMPTY) ?: [] as $part) {
        $out .= mb_strtoupper(mb_substr($part, 0, 1, 'UTF-8'), 'UTF-8');
        if (mb_strlen($out, 'UTF-8') >= 2) {
            break;
        }
    }
    return $out !== '' ? $out : 'U';
};

$actorId = (int)($actor['id'] ?? 0);
$actorDisplay = trim((string)($actor['display_name'] ?? '')) !== '' ? trim((string)$actor['display_name']) : 'Administrator';
$initials = $makeInitials($actorDisplay);

$search = (string)($viewState['q'] ?? '');
$statusFilter = (string)($viewState['status'] ?? '');
$roleFilter = (string)($viewState['role'] ?? '');
$page = max(1, (int)($viewState['page'] ?? 1));
$pageSize = max(1, (int)($viewState['page_size'] ?? 25));
$totalPages = max(1, (int)($viewState['total_pages'] ?? 1));
$filteredTotal = max(0, (int)($viewState['filtered_total'] ?? count($accounts)));
$openPanel = (string)($viewState['open_panel'] ?? '');
$openUserId = (int)($viewState['open_user_id'] ?? 0);
$hasFilters = $search !== '' || $statusFilter !== '' || $roleFilter !== '';

$canViewOverview = (bool)($permissions['overview'] ?? false);
$canViewAccounts = true;
$canCreateAccount = (bool)($permissions['create'] ?? false);
$canUpdateAccount = (bool)($permissions['update'] ?? false);
$canToggleAccess = (bool)($permissions['deactivate'] ?? false);
$canResetPassword = (bool)($permissions['reset'] ?? false);
$canCreateRole = (bool)($permissions['create_role'] ?? false);

$totalAccounts = max(0, (int)($summary['total'] ?? 0));
$activeAccounts = max(0, (int)($summary['active'] ?? 0));
$disabledAccounts = max(0, (int)($summary['disabled'] ?? 0));
$lockedAccounts = max(0, (int)($summary['locked'] ?? 0));
$inactiveAccounts = $disabledAccounts + $lockedAccounts;
$superAdminsActive = max(0, (int)($summary['super_admins_active'] ?? 0));
$totalRoles = max(0, (int)($summary['roles'] ?? count($roleDetails)));
$activePercent = $totalAccounts > 0 ? (int)round(($activeAccounts / $totalAccounts) * 100) : 0;

$rangeStart = $filteredTotal === 0 ? 0 : (($page - 1) * $pageSize) + 1;
$rangeEnd = min($filteredTotal, $page * $pageSize);

$baseQuery = array_filter([
    'q' => $search !== '' ? $search : null,
    'status' => $statusFilter !== '' ? $statusFilter : null,
    'role' => $roleFilter !== '' ? $roleFilter : null,
], static fn(mixed $v): bool => $v !== null);

$buildUrl = static function (array $overrides = [], string $fragment = '') use ($baseQuery): string {
    $params = array_merge($baseQuery, $overrides);
    $params = array_filter($params, static fn(mixed $v): bool => $v !== null && $v !== '');
    if (($params['page'] ?? null) === 1) {
        unset($params['page']);
    }
    $qs = http_build_query($params, '', '&', PHP_QUERY_RFC3986);
    return '/admin/users' . ($qs !== '' ? '?' . $qs : '') . ($fragment !== '' ? '#' . $fragment : '');
};

$clearFiltersUrl = $buildUrl(['q' => null, 'status' => null, 'role' => null, 'page' => null]);
$closePanelUrl = $buildUrl(['page' => $page]);
$createToggleUrl = $openPanel === 'create'
    ? $closePanelUrl
    : $buildUrl(['page' => $page, 'panel' => 'create'], 'create-drawer');
$rolesToggleUrl = $openPanel === 'roles'
    ? $closePanelUrl
    : $buildUrl(['page' => $page, 'panel' => 'roles'], 'roles-drawer');

$statusMeta = [
    'active' => ['label' => 'Active', 'class' => 'is-active'],
    'disabled' => ['label' => 'Disabled', 'class' => 'is-disabled'],
    'locked' => ['label' => 'Locked', 'class' => 'is-locked'],
];

$flashMessage = is_array($flash) ? (string)($flash['message'] ?? '') : '';
$flashIsError = is_array($flash) && !empty($flash['error']);

$pageTitle = 'User accounts';
$pageDescription = 'Manage Qidus platform sign-in accounts, role labels, password resets, and access status';
$activeNav = 'users';
$extraStylesheet = $adminStylesheet;
$breadcrumbs = [
    ['label' => 'Qidus Administration', 'href' => $canViewOverview ? '/admin/overview' : null],
    ['label' => 'User accounts', 'href' => null],
];
require dirname(__DIR__) . '/layouts/admin-shell-start.php';
?>
            <section class="sa-heading">
                <div class="sa-heading-copy">
                    <p class="sa-eyebrow"><span aria-hidden="true"></span>Identity &amp; access <b aria-hidden="true">·</b> User management</p>
                    <h1>User accounts</h1>
                    <p class="sa-intro">Create and manage platform sign-in accounts, assign role labels, reset passwords, and control account access. Sign-in uses username and password only.</p>
                </div>
                <div class="sa-heading-controls">
                    <?php if ($canCreateRole): ?>
                        <a class="um-btn um-btn-secondary<?= $openPanel === 'roles' ? ' is-open' : '' ?>" href="<?= $e($rolesToggleUrl) ?>">
                            <svg aria-hidden="true"><use href="<?= $iconSprite ?>#tag"></use></svg>
                            <span><?= $openPanel === 'roles' ? 'Close role form' : 'Add role' ?></span>
                        </a>
                    <?php endif; ?>
                    <?php if ($canCreateAccount): ?>
                        <a class="um-btn um-btn-primary<?= $openPanel === 'create' ? ' is-open' : '' ?>" href="<?= $e($createToggleUrl) ?>">
                            <svg aria-hidden="true"><use href="<?= $iconSprite ?>#user-plus"></use></svg>
                            <span><?= $openPanel === 'create' ? 'Close create form' : 'Create account' ?></span>
                        </a>
                    <?php endif; ?>
                </div>
            </section>

            <section class="sa-stat-grid" aria-label="Account directory summary">
                <article class="sa-stat-card">
                    <div class="sa-stat-top">
                        <span>Total accounts</span>
                        <span class="sa-stat-icon blue" aria-hidden="true"><svg aria-hidden="true"><use href="<?= $iconSprite ?>#users"></use></svg></span>
                    </div>
                    <strong class="sa-stat-main sa-stat-num"><?= number_format($totalAccounts) ?></strong>
                    <p><?= $hasFilters ? number_format($filteredTotal) . ' matching active filters' : 'Registered in identity directory' ?></p>
                    <span class="sa-card-foot"><i class="dot-info" aria-hidden="true"></i>Username sign-in directory</span>
                </article>

                <article class="sa-stat-card">
                    <div class="sa-stat-top">
                        <span>Active accounts</span>
                        <span class="sa-stat-icon green" aria-hidden="true"><svg aria-hidden="true"><use href="<?= $iconSprite ?>#user-check"></use></svg></span>
                    </div>
                    <strong class="sa-stat-main sa-stat-num"><?= number_format($activeAccounts) ?></strong>
                    <p><?= $activePercent ?>% of total directory can authenticate</p>
                    <span class="sa-card-foot"><i class="dot-ok" aria-hidden="true"></i><?= number_format($superAdminsActive) ?> active Super <?= $superAdminsActive === 1 ? 'Administrator' : 'Administrators' ?></span>
                </article>

                <article class="sa-stat-card">
                    <div class="sa-stat-top">
                        <span>Disabled &amp; locked</span>
                        <span class="sa-stat-icon <?= $lockedAccounts > 0 ? 'red' : ($disabledAccounts > 0 ? 'amber' : 'slate') ?>" aria-hidden="true"><svg aria-hidden="true"><use href="<?= $iconSprite ?>#user-minus"></use></svg></span>
                    </div>
                    <strong class="sa-stat-main sa-stat-num"><?= number_format($inactiveAccounts) ?></strong>
                    <p><?= number_format($disabledAccounts) ?> disabled · <?= number_format($lockedAccounts) ?> locked</p>
                    <span class="sa-card-foot"><i class="<?= $lockedAccounts > 0 ? 'dot-bad' : ($disabledAccounts > 0 ? 'dot-warn' : 'dot-muted') ?>" aria-hidden="true"></i><?= $inactiveAccounts === 0 ? 'No restricted accounts' : 'Sign-in blocked until activated' ?></span>
                </article>

                <article class="sa-stat-card">
                    <div class="sa-stat-top">
                        <span>Configured roles</span>
                        <span class="sa-stat-icon violet" aria-hidden="true"><svg aria-hidden="true"><use href="<?= $iconSprite ?>#tag"></use></svg></span>
                    </div>
                    <strong class="sa-stat-main sa-stat-num"><?= number_format($totalRoles) ?></strong>
                    <p>Labels stored in the role catalogue</p>
                    <span class="sa-card-foot"><i class="dot-muted" aria-hidden="true"></i>Default-deny authorization policy</span>
                </article>
            </section>

            <?php if ($flashMessage !== ''): ?>
                <div class="um-flash <?= $flashIsError ? 'is-error' : 'is-success' ?>" role="status" aria-live="polite">
                    <span class="um-flash-icon" aria-hidden="true">
                        <svg aria-hidden="true"><use href="<?= $iconSprite ?>#<?= $flashIsError ? 'alert' : 'check-circle' ?>"></use></svg>
                    </span>
                    <p><?= $e($flashMessage) ?></p>
                    <a class="um-flash-dismiss" href="<?= $e($closePanelUrl) ?>">Dismiss</a>
                </div>
            <?php endif; ?>

            <?php if ($openPanel === 'create' && $canCreateAccount): ?>
                <section id="create-drawer" class="sa-panel um-drawer" aria-labelledby="create-drawer-title">
                    <div class="sa-panel-head">
                        <div class="um-drawer-title-wrap">
                            <span class="sa-stat-icon green" aria-hidden="true"><svg aria-hidden="true"><use href="<?= $iconSprite ?>#user-plus"></use></svg></span>
                            <div>
                                <h2 id="create-drawer-title">Create user account</h2>
                                <p>New accounts are active immediately and receive only the permissions explicitly bound to their assigned roles.</p>
                            </div>
                        </div>
                        <a class="um-btn um-btn-ghost" href="<?= $e($closePanelUrl) ?>">Cancel</a>
                    </div>
                    <form method="post" action="/admin/users" class="um-form">
                        <input type="hidden" name="_csrf" value="<?= $e($csrfToken) ?>">
                        <input type="hidden" name="action" value="create">
                        <div class="um-form-grid">
                            <div class="um-field">
                                <label for="create-display-name">Display name <span class="um-req" aria-hidden="true">*</span></label>
                                <input id="create-display-name" name="display_name" type="text" required maxlength="120" autocomplete="name" placeholder="e.g. Hana Bekele">
                            </div>
                            <div class="um-field">
                                <label for="create-username">Username <span class="um-req" aria-hidden="true">*</span></label>
                                <input id="create-username" name="username" type="text" required minlength="3" maxlength="64" pattern="[A-Za-z0-9._-]{3,64}" autocomplete="username" placeholder="e.g. hana.bekele">
                                <small>3–64 characters: letters, numbers, dots, hyphens, or underscores. Used to sign in.</small>
                            </div>
                            <div class="um-field um-field-span">
                                <label for="create-email">Contact email <span class="um-opt">(optional)</span></label>
                                <input id="create-email" name="email" type="email" maxlength="254" autocomplete="email" placeholder="hana.bekele@example.org">
                                <small>Stored for administrative contact only; never used to sign in.</small>
                            </div>
                            <div class="um-field">
                                <label for="create-password">Initial password <span class="um-req" aria-hidden="true">*</span></label>
                                <input id="create-password" name="password" type="password" required minlength="12" maxlength="72" autocomplete="new-password" placeholder="Minimum 12 characters">
                                <small>At least 12 characters (maximum 72 UTF-8 bytes).</small>
                            </div>
                            <div class="um-field">
                                <label for="create-password-confirm">Confirm password <span class="um-req" aria-hidden="true">*</span></label>
                                <input id="create-password-confirm" name="password_confirmation" type="password" required minlength="12" maxlength="72" autocomplete="new-password" placeholder="Re-enter password">
                            </div>
                        </div>

                        <fieldset class="um-fieldset">
                            <legend>Assign roles <span class="um-req" aria-hidden="true">*</span></legend>
                            <p class="um-fieldset-hint">Select at least one configured role. Assigning <code>super_admin</code> grants full technical administration access.</p>
                            <div class="um-role-grid">
                                <?php foreach ($roleDetails as $roleItem): ?>
                                    <label class="um-role-option<?= $roleItem['name'] === 'super_admin' ? ' is-privileged' : '' ?>">
                                        <input type="checkbox" name="roles[]" value="<?= $e($roleItem['name']) ?>">
                                        <span class="um-role-option-copy">
                                            <strong><?= $e($roleItem['name']) ?><?php if ($roleItem['is_system']): ?><span class="um-mini-tag">System</span><?php endif; ?></strong>
                                            <?php if ($roleItem['description'] !== ''): ?>
                                                <small><?= $e($roleItem['description']) ?></small>
                                            <?php else: ?>
                                                <small>No description</small>
                                            <?php endif; ?>
                                        </span>
                                    </label>
                                <?php endforeach; ?>
                            </div>
                        </fieldset>

                        <div class="um-form-actions">
                            <span class="um-form-note"><span class="um-req" aria-hidden="true">*</span> Required fields</span>
                            <div class="um-form-btns">
                                <a class="um-btn um-btn-secondary" href="<?= $e($closePanelUrl) ?>">Cancel</a>
                                <button type="submit" class="um-btn um-btn-primary">
                                    <svg aria-hidden="true"><use href="<?= $iconSprite ?>#user-plus"></use></svg>
                                    <span>Create account</span>
                                </button>
                            </div>
                        </div>
                    </form>
                </section>
            <?php endif; ?>

            <?php if ($openPanel === 'roles' && $canCreateRole): ?>
                <section id="roles-drawer" class="sa-panel um-drawer" aria-labelledby="roles-drawer-title">
                    <div class="sa-panel-head">
                        <div class="um-drawer-title-wrap">
                            <span class="sa-stat-icon violet" aria-hidden="true"><svg aria-hidden="true"><use href="<?= $iconSprite ?>#tag"></use></svg></span>
                            <div>
                                <h2 id="roles-drawer-title">Add configured role</h2>
                                <p>Register a new role label for account assignment. Authorization remains strictly default-deny until policies are explicitly configured.</p>
                            </div>
                        </div>
                        <a class="um-btn um-btn-ghost" href="<?= $e($closePanelUrl) ?>">Cancel</a>
                    </div>
                    <form method="post" action="/admin/users" class="um-form">
                        <input type="hidden" name="_csrf" value="<?= $e($csrfToken) ?>">
                        <input type="hidden" name="action" value="create_role">
                        <div class="um-form-grid">
                            <div class="um-field">
                                <label for="role-name">Role key <span class="um-req" aria-hidden="true">*</span></label>
                                <input id="role-name" name="role_name" type="text" required minlength="2" maxlength="80" pattern="[a-z][a-z0-9_]{1,79}" placeholder="e.g. platform_auditor">
                                <small>2–80 characters: starts with a lowercase letter, followed by lowercase letters, numbers, or underscores.</small>
                            </div>
                            <div class="um-field">
                                <label for="role-description">Description <span class="um-opt">(optional)</span></label>
                                <input id="role-description" name="role_description" type="text" maxlength="255" placeholder="Short summary of this role's purpose">
                            </div>
                        </div>
                        <div class="um-callout is-info">
                            <svg aria-hidden="true"><use href="<?= $iconSprite ?>#info"></use></svg>
                            <span>Creating a role does not grant any system or business permissions.</span>
                        </div>
                        <div class="um-form-actions">
                            <span class="um-form-note">Role keys are unique and cannot be duplicated.</span>
                            <div class="um-form-btns">
                                <a class="um-btn um-btn-secondary" href="<?= $e($closePanelUrl) ?>">Cancel</a>
                                <button type="submit" class="um-btn um-btn-primary">
                                    <svg aria-hidden="true"><use href="<?= $iconSprite ?>#plus"></use></svg>
                                    <span>Add role</span>
                                </button>
                            </div>
                        </div>
                    </form>
                </section>
            <?php endif; ?>

            <section class="sa-panel um-directory" aria-labelledby="directory-title">
                <div class="sa-panel-head">
                    <div>
                        <h2 id="directory-title">Accounts directory</h2>
                        <p>Select any account row to edit details, update assigned roles, reset the password, or change access status.</p>
                    </div>
                    <span class="sa-panel-tag sa-mono">
                        <?php if ($filteredTotal === 0): ?>
                            0 accounts
                        <?php else: ?>
                            <?= number_format($rangeStart) ?>–<?= number_format($rangeEnd) ?> of <?= number_format($filteredTotal) ?>
                        <?php endif; ?>
                    </span>
                </div>

                <form method="get" action="/admin/users" class="um-toolbar" role="search" aria-label="Filter user accounts">
                    <div class="um-search-wrap">
                        <svg aria-hidden="true"><use href="<?= $iconSprite ?>#user-search"></use></svg>
                        <label class="um-sr-only" for="filter-q">Search by name or username</label>
                        <input id="filter-q" name="q" type="search" value="<?= $e($search) ?>" maxlength="100" placeholder="Search by name or username…">
                    </div>
                    <div class="um-filter-group">
                        <label class="um-sr-only" for="filter-status">Status</label>
                        <select id="filter-status" name="status">
                            <option value="">All statuses</option>
                            <option value="active"<?= $statusFilter === 'active' ? ' selected' : '' ?>>Active</option>
                            <option value="disabled"<?= $statusFilter === 'disabled' ? ' selected' : '' ?>>Disabled</option>
                            <option value="locked"<?= $statusFilter === 'locked' ? ' selected' : '' ?>>Locked</option>
                        </select>
                        <label class="um-sr-only" for="filter-role">Role</label>
                        <select id="filter-role" name="role">
                            <option value="">All roles</option>
                            <?php foreach ($roles as $roleName): ?>
                                <option value="<?= $e($roleName) ?>"<?= $roleFilter === $roleName ? ' selected' : '' ?>><?= $e($roleName) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <button type="submit" class="um-btn um-btn-secondary">Filter</button>
                        <?php if ($hasFilters): ?>
                            <a class="um-btn um-btn-ghost" href="<?= $e($clearFiltersUrl) ?>">Clear</a>
                        <?php endif; ?>
                    </div>
                </form>

                <?php if ($accounts === []): ?>
                    <div class="sa-empty um-empty">
                        <span class="sa-empty-icon slate" aria-hidden="true"><svg aria-hidden="true"><use href="<?= $iconSprite ?>#user-search"></use></svg></span>
                        <strong><?= $hasFilters ? 'No matching accounts' : 'No accounts found' ?></strong>
                        <p><?= $hasFilters ? 'Try broadening your search query or clearing one of the active filters.' : 'Create the first additional platform account using the button above.' ?></p>
                        <?php if ($hasFilters): ?>
                            <a class="um-btn um-btn-secondary um-empty-action" href="<?= $e($clearFiltersUrl) ?>">Clear filters</a>
                        <?php endif; ?>
                    </div>
                <?php else: ?>
                    <div class="um-list-head" aria-hidden="true">
                        <span>Account</span>
                        <span>Status</span>
                        <span>Assigned roles</span>
                        <span>Last sign-in</span>
                        <span class="um-col-right">Action</span>
                    </div>

                    <div class="um-row-list">
                        <?php foreach ($accounts as $account): ?>
                            <?php
                            $id = (int)$account['id'];
                            $displayName = (string)$account['display_name'];
                            $username = (string)$account['username'];
                            $email = $account['email'];
                            $status = (string)$account['status'];
                            $accountRoles = $account['roles'];
                            $lastLogin = $account['last_login_at'];
                            $createdAt = $account['created_at'];
                            $isSelf = $id === $actorId;
                            $isSuper = in_array('super_admin', $accountRoles, true);
                            $isSoleActiveSuper = $isSuper && $status === 'active' && $superAdminsActive <= 1;
                            $badge = $statusMeta[$status] ?? ['label' => ucfirst($status), 'class' => 'is-disabled'];
                            $rowOpen = $openUserId === $id;
                            ?>
                            <details class="um-row" id="account-<?= $id ?>"<?= $rowOpen ? ' open' : '' ?>>
                                <summary class="um-row-summary">
                                    <div class="um-cell-account">
                                        <span class="um-avatar<?= $isSuper ? ' is-super' : '' ?>" aria-hidden="true"><?= $e($makeInitials($displayName)) ?></span>
                                        <div class="um-account-copy">
                                            <div class="um-account-name">
                                                <strong><?= $e($displayName) ?></strong>
                                                <?php if ($isSelf): ?><span class="um-you-badge">You</span><?php endif; ?>
                                            </div>
                                            <span class="um-account-sub">
                                                <span class="sa-mono">@<?= $e($username) ?></span><?php if ($email !== null && $email !== ''): ?> · <?= $e($email) ?><?php endif; ?>
                                            </span>
                                        </div>
                                    </div>

                                    <div class="um-cell-status">
                                        <span class="um-status <?= $e($badge['class']) ?>"><i aria-hidden="true"></i><?= $e($badge['label']) ?></span>
                                    </div>

                                    <div class="um-cell-roles">
                                        <?php if ($accountRoles === []): ?>
                                            <span class="um-role-chip is-empty">No roles</span>
                                        <?php else: ?>
                                            <?php foreach ($accountRoles as $assignedRole): ?>
                                                <span class="um-role-chip<?= $assignedRole === 'super_admin' ? ' is-super' : '' ?>">
                                                    <?php if ($assignedRole === 'super_admin'): ?><svg aria-hidden="true"><use href="<?= $iconSprite ?>#shield"></use></svg><?php endif; ?>
                                                    <?= $e($assignedRole) ?>
                                                </span>
                                            <?php endforeach; ?>
                                        <?php endif; ?>
                                    </div>

                                    <div class="um-cell-login sa-mono">
                                        <?= $lastLogin !== null ? $e($lastLogin) : '<span class="um-muted-text">Never</span>' ?>
                                    </div>

                                    <div class="um-cell-action">
                                        <span class="um-manage-pill">
                                            <span>Manage</span>
                                            <svg class="um-row-chevron" aria-hidden="true"><use href="<?= $iconSprite ?>#chevron"></use></svg>
                                        </span>
                                    </div>
                                </summary>

                                <div class="um-row-body">
                                    <div class="um-workspace-grid">
                                        <section class="um-ws-card" aria-labelledby="edit-title-<?= $id ?>">
                                            <header class="um-ws-head">
                                                <svg aria-hidden="true"><use href="<?= $iconSprite ?>#edit"></use></svg>
                                                <h3 id="edit-title-<?= $id ?>">Account details &amp; roles</h3>
                                            </header>
                                            <?php if ($canUpdateAccount): ?>
                                                <form method="post" action="/admin/users" class="um-ws-form">
                                                    <input type="hidden" name="_csrf" value="<?= $e($csrfToken) ?>">
                                                    <input type="hidden" name="action" value="update">
                                                    <input type="hidden" name="user_id" value="<?= $id ?>">
                                                    <div class="um-field">
                                                        <label for="dn-<?= $id ?>">Display name</label>
                                                        <input id="dn-<?= $id ?>" name="display_name" type="text" required maxlength="120" value="<?= $e($displayName) ?>">
                                                    </div>
                                                    <div class="um-field">
                                                        <label for="un-<?= $id ?>">Username</label>
                                                        <input id="un-<?= $id ?>" name="username" type="text" required minlength="3" maxlength="64" pattern="[A-Za-z0-9._-]{3,64}" value="<?= $e($username) ?>">
                                                    </div>
                                                    <div class="um-field">
                                                        <label for="em-<?= $id ?>">Contact email</label>
                                                        <input id="em-<?= $id ?>" name="email" type="email" maxlength="254" value="<?= $e($email ?? '') ?>" placeholder="Optional">
                                                    </div>
                                                    <fieldset class="um-ws-roles">
                                                        <legend>Roles</legend>
                                                        <div class="um-ws-role-list">
                                                            <?php foreach ($roles as $roleName): ?>
                                                                <label class="um-check-pill<?= $roleName === 'super_admin' ? ' is-privileged' : '' ?>">
                                                                    <input type="checkbox" name="roles[]" value="<?= $e($roleName) ?>"<?= in_array($roleName, $accountRoles, true) ? ' checked' : '' ?>>
                                                                    <span><?= $e($roleName) ?></span>
                                                                </label>
                                                            <?php endforeach; ?>
                                                        </div>
                                                    </fieldset>
                                                    <p class="um-ws-note">Saving changes revokes all active browser sessions for this account.</p>
                                                    <button type="submit" class="um-btn um-btn-primary um-btn-block">Save changes</button>
                                                </form>
                                            <?php else: ?>
                                                <p class="um-ws-note">You do not have permission to edit account details.</p>
                                            <?php endif; ?>
                                        </section>

                                        <section class="um-ws-card" aria-labelledby="pw-title-<?= $id ?>">
                                            <header class="um-ws-head">
                                                <svg aria-hidden="true"><use href="<?= $iconSprite ?>#key"></use></svg>
                                                <h3 id="pw-title-<?= $id ?>">Reset password</h3>
                                            </header>
                                            <?php if ($canResetPassword): ?>
                                                <form method="post" action="/admin/users" class="um-ws-form">
                                                    <input type="hidden" name="_csrf" value="<?= $e($csrfToken) ?>">
                                                    <input type="hidden" name="action" value="reset_password">
                                                    <input type="hidden" name="user_id" value="<?= $id ?>">
                                                    <p class="um-ws-desc">Sets a new password directly and immediately signs the user out of all active sessions.</p>
                                                    <div class="um-field">
                                                        <label for="pw-<?= $id ?>">New password</label>
                                                        <input id="pw-<?= $id ?>" name="password" type="password" required minlength="12" maxlength="72" autocomplete="new-password" placeholder="12–72 characters">
                                                    </div>
                                                    <div class="um-field">
                                                        <label for="pwc-<?= $id ?>">Confirm new password</label>
                                                        <input id="pwc-<?= $id ?>" name="password_confirmation" type="password" required minlength="12" maxlength="72" autocomplete="new-password" placeholder="Re-enter password">
                                                    </div>
                                                    <p class="um-ws-note">At least 12 characters (max 72 UTF-8 bytes). Rate-limited per administrator and target account.</p>
                                                    <button type="submit" class="um-btn um-btn-secondary um-btn-block">Reset password</button>
                                                </form>
                                            <?php else: ?>
                                                <p class="um-ws-note">You do not have permission to reset passwords.</p>
                                            <?php endif; ?>
                                        </section>

                                        <section class="um-ws-card" aria-labelledby="access-title-<?= $id ?>">
                                            <header class="um-ws-head">
                                                <svg aria-hidden="true"><use href="<?= $iconSprite ?>#shield"></use></svg>
                                                <h3 id="access-title-<?= $id ?>">Access &amp; metadata</h3>
                                            </header>
                                            <dl class="um-meta-dl">
                                                <div><dt>Account ID</dt><dd class="sa-mono">#<?= $id ?></dd></div>
                                                <div><dt>Status</dt><dd><?= $e($badge['label']) ?></dd></div>
                                                <div><dt>Created</dt><dd class="sa-mono"><?= $createdAt !== null ? $e($createdAt) : '—' ?></dd></div>
                                                <div><dt>Last sign-in</dt><dd class="sa-mono"><?= $lastLogin !== null ? $e($lastLogin) : 'Never' ?></dd></div>
                                            </dl>
                                            <div class="um-ws-divider"></div>
                                            <h4 class="um-ws-subhead">Sign-in access</h4>
                                            <?php if ($status === 'active' && $isSelf): ?>
                                                <div class="um-callout">
                                                    <svg aria-hidden="true"><use href="<?= $iconSprite ?>#info"></use></svg>
                                                    <span>You cannot deactivate your own active account while signed in.</span>
                                                </div>
                                            <?php elseif ($isSoleActiveSuper): ?>
                                                <div class="um-callout">
                                                    <svg aria-hidden="true"><use href="<?= $iconSprite ?>#info"></use></svg>
                                                    <span>At least one active Super Administrator account must remain enabled.</span>
                                                </div>
                                            <?php elseif ($canToggleAccess): ?>
                                                <form method="post" action="/admin/users" class="um-ws-form">
                                                    <input type="hidden" name="_csrf" value="<?= $e($csrfToken) ?>">
                                                    <input type="hidden" name="user_id" value="<?= $id ?>">
                                                    <?php if ($status === 'active'): ?>
                                                        <input type="hidden" name="action" value="deactivate">
                                                        <p class="um-ws-desc">Deactivating prevents future sign-ins and revokes all active browser sessions immediately.</p>
                                                        <button type="submit" class="um-btn um-btn-danger um-btn-block">
                                                            <svg aria-hidden="true"><use href="<?= $iconSprite ?>#user-minus"></use></svg>
                                                            <span>Deactivate account</span>
                                                        </button>
                                                    <?php else: ?>
                                                        <input type="hidden" name="action" value="activate">
                                                        <p class="um-ws-desc"><?= $status === 'locked' ? 'Clears the locked status and allows this account to sign in again.' : 'Restores sign-in access for this disabled account.' ?></p>
                                                        <button type="submit" class="um-btn um-btn-primary um-btn-block">
                                                            <svg aria-hidden="true"><use href="<?= $iconSprite ?>#user-check"></use></svg>
                                                            <span><?= $status === 'locked' ? 'Unlock &amp; activate' : 'Activate account' ?></span>
                                                        </button>
                                                    <?php endif; ?>
                                                </form>
                                            <?php else: ?>
                                                <p class="um-ws-note">You do not have permission to change account access status.</p>
                                            <?php endif; ?>
                                        </section>
                                    </div>
                                </div>
                            </details>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>

                <div class="um-pagination">
                    <span class="um-page-info">
                        <?php if ($filteredTotal === 0): ?>
                            Showing 0 accounts
                        <?php else: ?>
                            Showing <strong><?= number_format($rangeStart) ?>–<?= number_format($rangeEnd) ?></strong> of <strong><?= number_format($filteredTotal) ?></strong> · Page <?= $page ?> of <?= $totalPages ?>
                        <?php endif; ?>
                    </span>
                    <div class="um-page-btns">
                        <?php if ($page > 1): ?>
                            <a class="um-btn um-btn-secondary um-btn-sm" href="<?= $e($buildUrl(['page' => $page - 1])) ?>">
                                <svg aria-hidden="true"><use href="<?= $iconSprite ?>#arrow-left"></use></svg>
                                <span>Previous</span>
                            </a>
                        <?php else: ?>
                            <span class="um-btn um-btn-secondary um-btn-sm is-disabled" aria-disabled="true">
                                <svg aria-hidden="true"><use href="<?= $iconSprite ?>#arrow-left"></use></svg>
                                <span>Previous</span>
                            </span>
                        <?php endif; ?>

                        <?php if ($page < $totalPages): ?>
                            <a class="um-btn um-btn-secondary um-btn-sm" href="<?= $e($buildUrl(['page' => $page + 1])) ?>">
                                <span>Next</span>
                                <svg aria-hidden="true"><use href="<?= $iconSprite ?>#arrow-right"></use></svg>
                            </a>
                        <?php else: ?>
                            <span class="um-btn um-btn-secondary um-btn-sm is-disabled" aria-disabled="true">
                                <span>Next</span>
                                <svg aria-hidden="true"><use href="<?= $iconSprite ?>#arrow-right"></use></svg>
                            </span>
                        <?php endif; ?>
                    </div>
                </div>
            </section>

            <section id="roles-section" class="sa-panel um-roles-panel" aria-labelledby="roles-title">
                <div class="sa-panel-head">
                    <div>
                        <h2 id="roles-title">Configured roles</h2>
                        <p>Available role labels that can be assigned to accounts. Roles do not grant permissions on their own (default-deny).</p>
                    </div>
                    <div class="um-panel-head-right">
                        <span class="sa-panel-tag sa-mono"><?= number_format($totalRoles) ?> <?= $totalRoles === 1 ? 'role' : 'roles' ?></span>
                        <?php if ($canCreateRole): ?>
                            <a class="um-btn um-btn-secondary um-btn-sm" href="<?= $e($rolesToggleUrl) ?>">
                                <svg aria-hidden="true"><use href="<?= $iconSprite ?>#plus"></use></svg>
                                <span><?= $openPanel === 'roles' ? 'Close form' : 'Add role' ?></span>
                            </a>
                        <?php endif; ?>
                    </div>
                </div>
                <div class="um-roles-table-wrap">
                    <table class="um-roles-table">
                        <thead>
                            <tr>
                                <th scope="col">Role key</th>
                                <th scope="col">Type</th>
                                <th scope="col">Description</th>
                                <th scope="col" class="um-col-right">Assigned accounts</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($roleDetails as $roleItem): ?>
                                <tr>
                                    <td class="sa-mono um-role-key">
                                        <span class="um-role-key-inner">
                                            <?php if ($roleItem['name'] === 'super_admin'): ?><svg aria-hidden="true"><use href="<?= $iconSprite ?>#shield"></use></svg><?php endif; ?>
                                            <span><?= $e($roleItem['name']) ?></span>
                                        </span>
                                    </td>
                                    <td>
                                        <span class="um-type-pill <?= $roleItem['is_system'] ? 'is-system' : 'is-custom' ?>">
                                            <?= $roleItem['is_system'] ? 'System' : 'Custom' ?>
                                        </span>
                                    </td>
                                    <td class="um-role-desc"><?= $roleItem['description'] !== '' ? $e($roleItem['description']) : '<span class="um-muted-text">No description provided</span>' ?></td>
                                    <td class="sa-mono um-col-right"><?= number_format($roleItem['user_count']) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <div class="sa-panel-foot">The <strong>super_admin</strong> system role is reserved for technical platform administration. Business-module permissions are not managed from this screen.</div>
            </section>
<?php require dirname(__DIR__) . '/layouts/admin-shell-end.php';
