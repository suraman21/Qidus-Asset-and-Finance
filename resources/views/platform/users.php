<?php

declare(strict_types=1);

use App\Platform\I18n\Translator;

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
 * @var ?string $i18nStylesheet
 */

$e = static fn(mixed $value): string => htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$t = static fn(string $key, array $params = []): string => Translator::text($key, $params);
$te = static fn(string $key, array $params = []): string => Translator::e($key, $params);

$roleDisplay = static function (string $name) use ($t): string {
    $key = 'admin.role_name_' . $name;
    $resolved = $t($key);
    return $resolved !== $key ? $resolved : $name;
};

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
$actorDisplay = trim((string)($actor['display_name'] ?? '')) !== '' ? trim((string)$actor['display_name']) : $t('admin.default_admin_name');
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
$canManageSystemSettings = (bool)($permissions['is_super_admin'] ?? false);
$canViewAccounts = true;
$canViewRoles = (bool)($permissions['roles'] ?? false);
$actorIsSuperAdmin = (bool)($permissions['is_super_admin'] ?? true);
$canCreateAccount = (bool)($permissions['create'] ?? false);
$canUpdateAccount = (bool)($permissions['update'] ?? false);
$canToggleAccess = (bool)($permissions['deactivate'] ?? false);
$canResetPassword = (bool)($permissions['reset'] ?? false);

$totalAccounts = max(0, (int)($summary['total'] ?? 0));
$activeAccounts = max(0, (int)($summary['active'] ?? 0));
$disabledAccounts = max(0, (int)($summary['disabled'] ?? 0));
$lockedAccounts = max(0, (int)($summary['locked'] ?? 0));
$superAdminsActive = max(0, (int)($summary['super_admins_active'] ?? 0));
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

$statusMeta = [
    'active' => ['label' => $t('common.active'), 'class' => 'is-active'],
    'disabled' => ['label' => $t('common.disabled'), 'class' => 'is-disabled'],
    'locked' => ['label' => $t('common.locked'), 'class' => 'is-locked'],
];

$flashMessage = is_array($flash) ? Translator::message((string)($flash['message'] ?? '')) : '';
$flashIsError = is_array($flash) && !empty($flash['error']);

$pageTitle = $t('admin.users_title');
$pageDescription = $t('admin.users_desc');
$activeNav = 'users';
$extraStylesheet = $adminStylesheet;
$breadcrumbs = [
    ['label' => $t('common.brand_admin'), 'href' => $canViewOverview ? '/admin/overview' : null],
    ['label' => $t('admin.nav_users'), 'href' => null],
];
require dirname(__DIR__) . '/layouts/admin-shell-start.php';
?>
            <section class="sa-heading">
                <div class="sa-heading-copy">
                    <p class="sa-eyebrow"><span aria-hidden="true"></span><?= $te('admin.group_identity') ?> <b aria-hidden="true">·</b> <?= $te('admin.users_eyebrow_right') ?></p>
                    <h1><?= $te('admin.users_title') ?></h1>
                    <p class="sa-intro"><?= $te('admin.users_intro') ?></p>
                </div>
                <div class="sa-heading-controls">
                    <?php if ($canCreateAccount): ?>
                        <a class="um-btn um-btn-primary<?= $openPanel === 'create' ? ' is-open' : '' ?>" href="<?= $e($createToggleUrl) ?>">
                            <svg aria-hidden="true"><use href="<?= $iconSprite ?>#user-plus"></use></svg>
                            <span><?= $te($openPanel === 'create' ? 'admin.close_create_form' : 'admin.create_account') ?></span>
                        </a>
                    <?php endif; ?>
                </div>
            </section>

            <section class="sa-stat-grid" aria-label="<?= $te('admin.users_summary_aria') ?>">
                <article class="sa-stat-card">
                    <div class="sa-stat-top">
                        <span><?= $te('admin.stat_total_accounts') ?></span>
                        <span class="sa-stat-icon blue" aria-hidden="true"><svg aria-hidden="true"><use href="<?= $iconSprite ?>#users"></use></svg></span>
                    </div>
                    <strong class="sa-stat-main sa-stat-num"><?= number_format($totalAccounts) ?></strong>
                    <p><?= $hasFilters ? $te('admin.stat_matching_filters', ['count' => number_format($filteredTotal)]) : $te('admin.stat_registered_dir') ?></p>
                    <span class="sa-card-foot"><i class="dot-info" aria-hidden="true"></i><?= $te('admin.stat_dir_foot') ?></span>
                </article>

                <article class="sa-stat-card">
                    <div class="sa-stat-top">
                        <span><?= $te('admin.stat_active_accounts') ?></span>
                        <span class="sa-stat-icon green" aria-hidden="true"><svg aria-hidden="true"><use href="<?= $iconSprite ?>#user-check"></use></svg></span>
                    </div>
                    <strong class="sa-stat-main sa-stat-num"><?= number_format($activeAccounts) ?></strong>
                    <p><?= $te('admin.stat_active_sub', ['pct' => $activePercent]) ?></p>
                    <span class="sa-card-foot"><i class="dot-ok" aria-hidden="true"></i><?= $e(Translator::choice('admin.stat_sa_one', 'admin.stat_sa_many', $superAdminsActive)) ?></span>
                </article>

                <article class="sa-stat-card">
                    <div class="sa-stat-top">
                        <span><?= $te('admin.stat_disabled_accounts') ?></span>
                        <span class="sa-stat-icon <?= $disabledAccounts > 0 ? 'amber' : 'slate' ?>" aria-hidden="true"><svg aria-hidden="true"><use href="<?= $iconSprite ?>#user-minus"></use></svg></span>
                    </div>
                    <strong class="sa-stat-main sa-stat-num"><?= number_format($disabledAccounts) ?></strong>
                    <p><?= $te('admin.stat_disabled_sub') ?></p>
                    <span class="sa-card-foot"><i class="<?= $disabledAccounts > 0 ? 'dot-warn' : 'dot-muted' ?>" aria-hidden="true"></i><?= $te($disabledAccounts === 0 ? 'admin.stat_no_disabled' : 'admin.stat_disabled_blocked') ?></span>
                </article>

                <article class="sa-stat-card">
                    <div class="sa-stat-top">
                        <span><?= $te('admin.stat_locked_accounts') ?></span>
                        <span class="sa-stat-icon <?= $lockedAccounts > 0 ? 'red' : 'slate' ?>" aria-hidden="true"><svg aria-hidden="true"><use href="<?= $iconSprite ?>#alert"></use></svg></span>
                    </div>
                    <strong class="sa-stat-main sa-stat-num"><?= number_format($lockedAccounts) ?></strong>
                    <p><?= $te('admin.stat_locked_sub') ?></p>
                    <span class="sa-card-foot"><i class="<?= $lockedAccounts > 0 ? 'dot-bad' : 'dot-muted' ?>" aria-hidden="true"></i><?= $te($lockedAccounts === 0 ? 'admin.stat_no_locked' : 'admin.stat_locked_manual') ?></span>
                </article>
            </section>

            <?php if ($flashMessage !== ''): ?>
                <div class="um-flash <?= $flashIsError ? 'is-error' : 'is-success' ?>" role="status" aria-live="polite">
                    <span class="um-flash-icon" aria-hidden="true">
                        <svg aria-hidden="true"><use href="<?= $iconSprite ?>#<?= $flashIsError ? 'alert' : 'check-circle' ?>"></use></svg>
                    </span>
                    <p><?= $e($flashMessage) ?></p>
                    <a class="um-flash-dismiss" href="<?= $e($closePanelUrl) ?>"><?= $te('common.dismiss') ?></a>
                </div>
            <?php endif; ?>

            <?php if ($openPanel === 'create' && $canCreateAccount): ?>
                <section id="create-drawer" class="sa-panel um-drawer" aria-labelledby="create-drawer-title">
                    <div class="sa-panel-head">
                        <div class="um-drawer-title-wrap">
                            <span class="sa-stat-icon green" aria-hidden="true"><svg aria-hidden="true"><use href="<?= $iconSprite ?>#user-plus"></use></svg></span>
                            <div>
                                <h2 id="create-drawer-title"><?= $te('admin.create_drawer_title') ?></h2>
                                <p><?= $te('admin.create_drawer_sub') ?></p>
                            </div>
                        </div>
                        <a class="um-btn um-btn-ghost" href="<?= $e($closePanelUrl) ?>"><?= $te('common.cancel') ?></a>
                    </div>
                    <form method="post" action="/admin/users" class="um-form">
                        <input type="hidden" name="_csrf" value="<?= $e($csrfToken) ?>">
                        <input type="hidden" name="action" value="create">
                        <div class="um-form-grid">
                            <div class="um-field">
                                <label for="create-display-name"><?= $te('admin.field_display_name') ?> <span class="um-req" aria-hidden="true">*</span></label>
                                <input id="create-display-name" name="display_name" type="text" required maxlength="120" autocomplete="name" placeholder="<?= $te('admin.ph_display_name') ?>">
                            </div>
                            <div class="um-field">
                                <label for="create-username"><?= $te('admin.field_username') ?> <span class="um-req" aria-hidden="true">*</span></label>
                                <input id="create-username" name="username" type="text" required minlength="3" maxlength="64" pattern="[A-Za-z0-9._-]{3,64}" autocomplete="username" placeholder="<?= $te('admin.ph_username') ?>">
                                <small><?= $te('admin.help_username') ?></small>
                            </div>
                            <div class="um-field um-field-span">
                                <label for="create-email"><?= $te('admin.field_contact_email') ?> <span class="um-opt"><?= $te('common.optional_paren') ?></span></label>
                                <input id="create-email" name="email" type="email" maxlength="254" autocomplete="email" placeholder="<?= $te('admin.ph_email') ?>">
                                <small><?= $te('admin.help_email') ?></small>
                            </div>
                            <div class="um-field">
                                <label for="create-password"><?= $te('admin.field_initial_password') ?> <span class="um-req" aria-hidden="true">*</span></label>
                                <input id="create-password" name="password" type="password" required minlength="12" maxlength="72" autocomplete="new-password" placeholder="<?= $te('admin.ph_password_min') ?>">
                                <small><?= $te('admin.help_password') ?></small>
                            </div>
                            <div class="um-field">
                                <label for="create-password-confirm"><?= $te('admin.field_confirm_password') ?> <span class="um-req" aria-hidden="true">*</span></label>
                                <input id="create-password-confirm" name="password_confirmation" type="password" required minlength="12" maxlength="72" autocomplete="new-password" placeholder="<?= $te('admin.ph_password_confirm') ?>">
                            </div>
                        </div>

                        <fieldset class="um-fieldset">
                            <legend><?= $te('admin.assign_roles') ?> <span class="um-req" aria-hidden="true">*</span></legend>
                            <p class="um-fieldset-hint"><?= $te('admin.assign_roles_hint_before') ?> <code>super_admin</code> <?= $te('admin.assign_roles_hint_after') ?></p>
                            <div class="um-role-grid">
                                <?php foreach ($roleDetails as $roleItem): ?>
                                    <?php if ($roleItem['name'] === 'super_admin' && !$actorIsSuperAdmin) { continue; } ?>
                                    <label class="um-role-option<?= $roleItem['name'] === 'super_admin' ? ' is-privileged' : '' ?>">
                                        <input type="checkbox" name="roles[]" value="<?= $e($roleItem['name']) ?>">
                                        <span class="um-role-option-copy">
                                            <strong><?= $e($roleDisplay($roleItem['name'])) ?><?php if ($roleItem['is_system']): ?><span class="um-mini-tag"><?= $te('admin.system_tag') ?></span><?php endif; ?></strong>
                                            <?php if ($roleItem['description'] !== ''): ?>
                                                <small><?= $e(Translator::message($roleItem['description'])) ?></small>
                                            <?php else: ?>
                                                <small><?= $te('common.no_description') ?></small>
                                            <?php endif; ?>
                                        </span>
                                    </label>
                                <?php endforeach; ?>
                            </div>
                        </fieldset>

                        <div class="um-form-actions">
                            <span class="um-form-note"><span class="um-req" aria-hidden="true">*</span> <?= $te('common.required_fields') ?></span>
                            <div class="um-form-btns">
                                <a class="um-btn um-btn-secondary" href="<?= $e($closePanelUrl) ?>"><?= $te('common.cancel') ?></a>
                                <button type="submit" class="um-btn um-btn-primary">
                                    <svg aria-hidden="true"><use href="<?= $iconSprite ?>#user-plus"></use></svg>
                                    <span><?= $te('admin.create_account') ?></span>
                                </button>
                            </div>
                        </div>
                    </form>
                </section>
            <?php endif; ?>

            <section class="sa-panel um-directory" aria-labelledby="directory-title">
                <div class="sa-panel-head">
                    <div>
                        <h2 id="directory-title"><?= $te('admin.directory_title') ?></h2>
                        <p><?= $te('admin.directory_sub') ?></p>
                    </div>
                    <span class="sa-panel-tag sa-mono">
                        <?php if ($filteredTotal === 0): ?>
                            <?= $te('admin.zero_accounts') ?>
                        <?php else: ?>
                            <?= $te('admin.range_of', ['start' => number_format($rangeStart), 'end' => number_format($rangeEnd), 'total' => number_format($filteredTotal)]) ?>
                        <?php endif; ?>
                    </span>
                </div>

                <form method="get" action="/admin/users" class="um-toolbar" role="search" aria-label="<?= $te('admin.filter_accounts_aria') ?>">
                    <div class="um-search-wrap">
                        <svg aria-hidden="true"><use href="<?= $iconSprite ?>#user-search"></use></svg>
                        <label class="um-sr-only" for="filter-q"><?= $te('admin.search_users_label') ?></label>
                        <input id="filter-q" name="q" type="search" value="<?= $e($search) ?>" maxlength="100" placeholder="<?= $te('admin.search_users_ph') ?>">
                    </div>
                    <div class="um-filter-group">
                        <label class="um-sr-only" for="filter-status"><?= $te('common.status') ?></label>
                        <select id="filter-status" name="status">
                            <option value=""><?= $te('admin.all_statuses') ?></option>
                            <option value="active"<?= $statusFilter === 'active' ? ' selected' : '' ?>><?= $te('common.active') ?></option>
                            <option value="disabled"<?= $statusFilter === 'disabled' ? ' selected' : '' ?>><?= $te('common.disabled') ?></option>
                            <option value="locked"<?= $statusFilter === 'locked' ? ' selected' : '' ?>><?= $te('common.locked') ?></option>
                        </select>
                        <?php if (count($roles) > 1 || $roleFilter !== ''): ?>
                            <label class="um-sr-only" for="filter-role"><?= $te('admin.role_label') ?></label>
                            <select id="filter-role" name="role">
                                <option value=""><?= $te('admin.all_roles') ?></option>
                                <?php foreach ($roles as $roleName): ?>
                                    <option value="<?= $e($roleName) ?>"<?= $roleFilter === $roleName ? ' selected' : '' ?>><?= $e($roleDisplay($roleName)) ?></option>
                                <?php endforeach; ?>
                            </select>
                        <?php endif; ?>
                        <button type="submit" class="um-btn um-btn-secondary"><?= $te('common.filter') ?></button>
                        <?php if ($hasFilters): ?>
                            <a class="um-btn um-btn-ghost" href="<?= $e($clearFiltersUrl) ?>"><?= $te('common.clear') ?></a>
                        <?php endif; ?>
                    </div>
                </form>

                <?php if ($accounts === []): ?>
                    <div class="sa-empty um-empty">
                        <span class="sa-empty-icon slate" aria-hidden="true"><svg aria-hidden="true"><use href="<?= $iconSprite ?>#user-search"></use></svg></span>
                        <strong><?= $te($hasFilters ? 'admin.no_matching_accounts' : 'admin.no_accounts_found') ?></strong>
                        <p><?= $te($hasFilters ? 'admin.no_matching_accounts_msg' : 'admin.no_accounts_found_msg') ?></p>
                        <?php if ($hasFilters): ?>
                            <a class="um-btn um-btn-secondary um-empty-action" href="<?= $e($clearFiltersUrl) ?>"><?= $te('common.clear_filters') ?></a>
                        <?php endif; ?>
                    </div>
                <?php else: ?>
                    <div class="um-list-head" aria-hidden="true">
                        <span><?= $te('admin.col_account') ?></span>
                        <span><?= $te('common.status') ?></span>
                        <span><?= $te('admin.col_assigned_roles') ?></span>
                        <span><?= $te('admin.col_last_signin') ?></span>
                        <span class="um-col-right"><?= $te('common.action') ?></span>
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
                                                <?php if ($isSelf): ?><span class="um-you-badge"><?= $te('admin.you_badge') ?></span><?php endif; ?>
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
                                            <span class="um-role-chip is-empty"><?= $te('admin.no_roles') ?></span>
                                        <?php else: ?>
                                            <?php foreach ($accountRoles as $assignedRole): ?>
                                                <span class="um-role-chip<?= $assignedRole === 'super_admin' ? ' is-super' : '' ?>">
                                                    <?php if ($assignedRole === 'super_admin'): ?><svg aria-hidden="true"><use href="<?= $iconSprite ?>#shield"></use></svg><?php endif; ?>
                                                    <?= $e($roleDisplay($assignedRole)) ?>
                                                </span>
                                            <?php endforeach; ?>
                                        <?php endif; ?>
                                    </div>

                                    <div class="um-cell-login sa-mono">
                                        <?= $lastLogin !== null ? $e($lastLogin) : '<span class="um-muted-text">' . $te('common.never') . '</span>' ?>
                                    </div>

                                    <div class="um-cell-action">
                                        <span class="um-manage-pill">
                                            <span><?= $te('common.manage') ?></span>
                                            <svg class="um-row-chevron" aria-hidden="true"><use href="<?= $iconSprite ?>#chevron"></use></svg>
                                        </span>
                                    </div>
                                </summary>

                                <div class="um-row-body">
                                    <div class="um-workspace-grid">
                                        <section class="um-ws-card" aria-labelledby="edit-title-<?= $id ?>">
                                            <header class="um-ws-head">
                                                <svg aria-hidden="true"><use href="<?= $iconSprite ?>#edit"></use></svg>
                                                <h3 id="edit-title-<?= $id ?>"><?= $te('admin.ws_edit_title') ?></h3>
                                            </header>
                                            <?php if ($canUpdateAccount): ?>
                                                <form method="post" action="/admin/users" class="um-ws-form">
                                                    <input type="hidden" name="_csrf" value="<?= $e($csrfToken) ?>">
                                                    <input type="hidden" name="action" value="update">
                                                    <input type="hidden" name="user_id" value="<?= $id ?>">
                                                    <div class="um-field">
                                                        <label for="dn-<?= $id ?>"><?= $te('admin.field_display_name') ?></label>
                                                        <input id="dn-<?= $id ?>" name="display_name" type="text" required maxlength="120" value="<?= $e($displayName) ?>">
                                                    </div>
                                                    <div class="um-field">
                                                        <label for="un-<?= $id ?>"><?= $te('admin.field_username') ?></label>
                                                        <input id="un-<?= $id ?>" name="username" type="text" required minlength="3" maxlength="64" pattern="[A-Za-z0-9._-]{3,64}" value="<?= $e($username) ?>">
                                                    </div>
                                                    <div class="um-field">
                                                        <label for="em-<?= $id ?>"><?= $te('admin.field_contact_email') ?></label>
                                                        <input id="em-<?= $id ?>" name="email" type="email" maxlength="254" value="<?= $e($email ?? '') ?>" placeholder="<?= $te('common.optional') ?>">
                                                    </div>
                                                    <fieldset class="um-ws-roles">
                                                        <legend><?= $te('admin.ws_roles_legend') ?></legend>
                                                        <div class="um-ws-role-list">
                                                            <?php foreach ($roles as $roleName): ?>
                                                                <?php if ($roleName === 'super_admin' && !$actorIsSuperAdmin) { continue; } ?>
                                                                <label class="um-check-pill<?= $roleName === 'super_admin' ? ' is-privileged' : '' ?>">
                                                                    <input type="checkbox" name="roles[]" value="<?= $e($roleName) ?>"<?= in_array($roleName, $accountRoles, true) ? ' checked' : '' ?>>
                                                                    <span><?= $e($roleDisplay($roleName)) ?></span>
                                                                </label>
                                                            <?php endforeach; ?>
                                                        </div>
                                                    </fieldset>
                                                    <p class="um-ws-note"><?= $te('admin.ws_edit_note') ?></p>
                                                    <button type="submit" class="um-btn um-btn-primary um-btn-block"><?= $te('common.save_changes') ?></button>
                                                </form>
                                            <?php else: ?>
                                                <p class="um-ws-note"><?= $te('admin.ws_no_edit_perm') ?></p>
                                            <?php endif; ?>
                                        </section>

                                        <section class="um-ws-card" aria-labelledby="pw-title-<?= $id ?>">
                                            <header class="um-ws-head">
                                                <svg aria-hidden="true"><use href="<?= $iconSprite ?>#key"></use></svg>
                                                <h3 id="pw-title-<?= $id ?>"><?= $te('admin.ws_reset_title') ?></h3>
                                            </header>
                                            <?php if ($canResetPassword): ?>
                                                <form method="post" action="/admin/users" class="um-ws-form">
                                                    <input type="hidden" name="_csrf" value="<?= $e($csrfToken) ?>">
                                                    <input type="hidden" name="action" value="reset_password">
                                                    <input type="hidden" name="user_id" value="<?= $id ?>">
                                                    <p class="um-ws-desc"><?= $te('admin.ws_reset_desc') ?></p>
                                                    <div class="um-field">
                                                        <label for="pw-<?= $id ?>"><?= $te('admin.field_new_password') ?></label>
                                                        <input id="pw-<?= $id ?>" name="password" type="password" required minlength="12" maxlength="72" autocomplete="new-password" placeholder="<?= $te('admin.ph_password_range') ?>">
                                                    </div>
                                                    <div class="um-field">
                                                        <label for="pwc-<?= $id ?>"><?= $te('admin.field_confirm_new_password') ?></label>
                                                        <input id="pwc-<?= $id ?>" name="password_confirmation" type="password" required minlength="12" maxlength="72" autocomplete="new-password" placeholder="<?= $te('admin.ph_password_confirm') ?>">
                                                    </div>
                                                    <p class="um-ws-note"><?= $te('admin.ws_reset_note') ?></p>
                                                    <button type="submit" class="um-btn um-btn-secondary um-btn-block"><?= $te('admin.ws_reset_title') ?></button>
                                                </form>
                                            <?php else: ?>
                                                <p class="um-ws-note"><?= $te('admin.ws_no_reset_perm') ?></p>
                                            <?php endif; ?>
                                        </section>

                                        <section class="um-ws-card" aria-labelledby="access-title-<?= $id ?>">
                                            <header class="um-ws-head">
                                                <svg aria-hidden="true"><use href="<?= $iconSprite ?>#shield"></use></svg>
                                                <h3 id="access-title-<?= $id ?>"><?= $te('admin.ws_access_title') ?></h3>
                                            </header>
                                            <dl class="um-meta-dl">
                                                <div><dt><?= $te('admin.meta_account_id') ?></dt><dd class="sa-mono">#<?= $id ?></dd></div>
                                                <div><dt><?= $te('common.status') ?></dt><dd><?= $e($badge['label']) ?></dd></div>
                                                <div><dt><?= $te('admin.meta_created') ?></dt><dd class="sa-mono"><?= $createdAt !== null ? $e($createdAt) : '—' ?></dd></div>
                                                <div><dt><?= $te('admin.col_last_signin') ?></dt><dd class="sa-mono"><?= $lastLogin !== null ? $e($lastLogin) : $te('common.never') ?></dd></div>
                                            </dl>
                                            <div class="um-ws-divider"></div>
                                            <h4 class="um-ws-subhead"><?= $te('admin.signin_access') ?></h4>
                                            <?php if ($status === 'active' && $isSelf): ?>
                                                <div class="um-callout">
                                                    <svg aria-hidden="true"><use href="<?= $iconSprite ?>#info"></use></svg>
                                                    <span><?= $te('admin.cannot_deactivate_self') ?></span>
                                                </div>
                                            <?php elseif ($isSoleActiveSuper): ?>
                                                <div class="um-callout">
                                                    <svg aria-hidden="true"><use href="<?= $iconSprite ?>#info"></use></svg>
                                                    <span><?= $te('admin.sole_super_admin_note') ?></span>
                                                </div>
                                            <?php elseif ($canToggleAccess): ?>
                                                <form method="post" action="/admin/users" class="um-ws-form">
                                                    <input type="hidden" name="_csrf" value="<?= $e($csrfToken) ?>">
                                                    <input type="hidden" name="user_id" value="<?= $id ?>">
                                                    <?php if ($status === 'active'): ?>
                                                        <input type="hidden" name="action" value="deactivate">
                                                        <p class="um-ws-desc"><?= $te('admin.deactivate_desc') ?></p>
                                                        <button type="submit" class="um-btn um-btn-danger um-btn-block">
                                                            <svg aria-hidden="true"><use href="<?= $iconSprite ?>#user-minus"></use></svg>
                                                            <span><?= $te('admin.deactivate_btn') ?></span>
                                                        </button>
                                                    <?php else: ?>
                                                        <input type="hidden" name="action" value="activate">
                                                        <p class="um-ws-desc"><?= $te($status === 'locked' ? 'admin.unlock_desc' : 'admin.activate_desc') ?></p>
                                                        <button type="submit" class="um-btn um-btn-primary um-btn-block">
                                                            <svg aria-hidden="true"><use href="<?= $iconSprite ?>#user-check"></use></svg>
                                                            <span><?= $te($status === 'locked' ? 'admin.unlock_btn' : 'admin.activate_btn') ?></span>
                                                        </button>
                                                    <?php endif; ?>
                                                </form>
                                            <?php else: ?>
                                                <p class="um-ws-note"><?= $te('admin.ws_no_toggle_perm') ?></p>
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
                            <?= $te('admin.showing_zero_accounts') ?>
                        <?php else: ?>
                            <?= $te('admin.showing_range_prefix') ?> <strong><?= number_format($rangeStart) ?>–<?= number_format($rangeEnd) ?></strong> <?= $te('admin.showing_range_of') ?> <strong><?= number_format($filteredTotal) ?></strong> · <?= $te('common.page_of', ['page' => $page, 'total' => $totalPages]) ?>
                        <?php endif; ?>
                    </span>
                    <div class="um-page-btns">
                        <?php if ($page > 1): ?>
                            <a class="um-btn um-btn-secondary um-btn-sm" href="<?= $e($buildUrl(['page' => $page - 1])) ?>">
                                <svg aria-hidden="true"><use href="<?= $iconSprite ?>#arrow-left"></use></svg>
                                <span><?= $te('common.previous') ?></span>
                            </a>
                        <?php else: ?>
                            <span class="um-btn um-btn-secondary um-btn-sm is-disabled" aria-disabled="true">
                                <svg aria-hidden="true"><use href="<?= $iconSprite ?>#arrow-left"></use></svg>
                                <span><?= $te('common.previous') ?></span>
                            </span>
                        <?php endif; ?>

                        <?php if ($page < $totalPages): ?>
                            <a class="um-btn um-btn-secondary um-btn-sm" href="<?= $e($buildUrl(['page' => $page + 1])) ?>">
                                <span><?= $te('common.next') ?></span>
                                <svg aria-hidden="true"><use href="<?= $iconSprite ?>#arrow-right"></use></svg>
                            </a>
                        <?php else: ?>
                            <span class="um-btn um-btn-secondary um-btn-sm is-disabled" aria-disabled="true">
                                <span><?= $te('common.next') ?></span>
                                <svg aria-hidden="true"><use href="<?= $iconSprite ?>#arrow-right"></use></svg>
                            </span>
                        <?php endif; ?>
                    </div>
                </div>
            </section>
<?php require dirname(__DIR__) . '/layouts/admin-shell-end.php';
