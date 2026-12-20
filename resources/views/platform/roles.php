<?php

declare(strict_types=1);

use App\Platform\Access\PermissionCatalog;
use App\Platform\I18n\Translator;

/**
 * @var array<string,mixed> $actor
 * @var list<string> $actorRoles
 * @var list<array<string,mixed>> $roleList
 * @var ?array<string,mixed> $selectedRole
 * @var array{total_roles:int,builtin_roles:int,custom_roles:int,total_policies:int} $summary
 * @var array<string,bool> $permissions
 * @var bool $openCreate
 * @var string $csrfToken
 * @var ?array<string,mixed> $flash
 * @var string $environment
 * @var bool $isProduction
 * @var callable(string): string $assetUrl
 * @var string $iconSprite
 * @var string $overviewStylesheet
 * @var string $adminStylesheet
 * @var string $i18nStylesheet
 * @var array<string, array{domain:string, label_key:string, actions:list<string>}> $technicalResources
 * @var array<string, array{domain:string, label_key:string, actions:list<string>}> $businessResources
 */

$e = static fn (mixed $v): string => htmlspecialchars((string) $v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$t = static fn (string $k, array $p = []): string => Translator::text($k, $p);
$te = static fn (string $k, array $p = []): string => Translator::e($k, $p);

$roleDisplay = static function (string $name) use ($t): string {
    $key = 'admin.role_name_' . $name;
    $resolved = $t($key);
    return $resolved !== $key ? $resolved : ucwords(str_replace('_', ' ', $name));
};

$actionDisplay = static function (string $action) use ($t): string {
    $key = 'admin.perm_act_' . $action;
    $resolved = $t($key);
    return $resolved !== $key ? $resolved : ucwords(str_replace('_', ' ', $action));
};

$scopeLabel = static function (string $scope) use ($t): string {
    return match ($scope) {
        'technical' => $t('admin.roles_scope_technical'),
        'organization' => $t('admin.roles_scope_organization'),
        'business' => $t('admin.roles_scope_business'),
        default => $t('admin.roles_scope_custom'),
    };
};

$actorDisplay = trim((string) ($actor['display_name'] ?? '')) !== '' ? trim((string) $actor['display_name']) : $t('admin.default_admin_name');
$initials = '';
foreach (preg_split('/\s+/u', $actorDisplay, -1, PREG_SPLIT_NO_EMPTY) ?: [] as $part) {
    $initials .= mb_strtoupper(mb_substr($part, 0, 1, 'UTF-8'), 'UTF-8');
    if (mb_strlen($initials, 'UTF-8') >= 2) {
        break;
    }
}
if ($initials === '') {
    $initials = 'U';
}

$adminRoleLabel = $actorRoles !== []
    ? implode(', ', array_map($roleDisplay, $actorRoles))
    : $t('admin.role_tech_admin');

$canViewOverview = (bool) ($permissions['overview'] ?? false);
$canViewAccounts = (bool) ($permissions['accounts'] ?? false);
$canViewRoles = true;
$canCreateRole = (bool) ($permissions['create'] ?? false);
$canAssignPolicies = (bool) ($permissions['assign'] ?? false);
$isSuperAdmin = (bool) ($permissions['is_super_admin'] ?? false);
$canManageSystemSettings = $isSuperAdmin;

$pageTitle = $t('admin.roles_title');
$pageDescription = $t('admin.roles_desc');
$activeNav = 'roles';
$extraStylesheet = $adminStylesheet;
$breadcrumbs = [
    ['label' => $t('common.brand_admin'), 'href' => null],
    ['label' => $t('admin.nav_roles'), 'href' => null],
];
require dirname(__DIR__) . '/layouts/admin-shell-start.php';

$selectedName = $selectedRole !== null ? (string) $selectedRole['name'] : '';
$selectedLocked = $selectedRole !== null && (bool) $selectedRole['is_locked'];
$selectedIsSystem = $selectedRole !== null && (bool) $selectedRole['is_system'];
$selectedScope = $selectedRole !== null ? (string) $selectedRole['scope'] : 'custom';
$selectedPolicies = $selectedRole !== null ? (array) $selectedRole['policies'] : [];
$canEditSelected = $selectedRole !== null && $canAssignPolicies && !$selectedLocked;
$canEditTechnicalForSelected = $canEditSelected && $isSuperAdmin && $selectedScope !== 'business';
?>
            <section class="sa-heading">
                <div class="sa-heading-copy">
                    <p class="sa-eyebrow"><span aria-hidden="true"></span><?= $te('admin.group_identity') ?> <b aria-hidden="true">·</b> <?= $te('admin.roles_eyebrow_right') ?></p>
                    <h1><?= $te('admin.roles_title') ?></h1>
                    <p class="sa-intro"><?= $te('admin.roles_intro') ?></p>
                </div>
                <div class="sa-heading-controls">
                    <?php if ($canCreateRole): ?>
                        <?php if ($openCreate): ?>
                            <a class="um-btn um-btn-secondary" href="/admin/roles<?= $selectedName !== '' ? '?role=' . rawurlencode($selectedName) : '' ?>"><?= $te('common.cancel') ?></a>
                        <?php else: ?>
                            <a class="um-btn um-btn-primary" href="/admin/roles?panel=create<?= $selectedName !== '' ? '&amp;role=' . rawurlencode($selectedName) : '' ?>">
                                <svg aria-hidden="true"><use href="<?= $iconSprite ?>#plus"></use></svg>
                                <span><?= $te('admin.roles_btn_new') ?></span>
                            </a>
                        <?php endif; ?>
                    <?php endif; ?>
                </div>
            </section>

            <?php if ($flash !== null): ?>
                <?php $flashErr = ($flash['tone'] ?? 'ok') === 'danger'; ?>
                <div class="um-flash <?= $flashErr ? 'is-error' : 'is-success' ?>" role="status" aria-live="polite">
                    <span class="um-flash-icon" aria-hidden="true">
                        <svg aria-hidden="true"><use href="<?= $iconSprite ?>#<?= $flashErr ? 'alert' : 'check' ?>"></use></svg>
                    </span>
                    <p><?= $e((string) ($flash['text'] ?? '')) ?></p>
                </div>
            <?php endif; ?>

            <section class="rp-kpi-grid" aria-label="<?= $te('admin.roles_kpi_aria') ?>">
                <article class="rp-kpi-card">
                    <span class="rp-kpi-label"><?= $te('admin.roles_kpi_total') ?></span>
                    <strong class="rp-kpi-value"><?= number_format($summary['total_roles']) ?></strong>
                </article>
                <article class="rp-kpi-card">
                    <span class="rp-kpi-label"><?= $te('admin.roles_kpi_builtin') ?></span>
                    <strong class="rp-kpi-value"><?= number_format($summary['builtin_roles']) ?></strong>
                </article>
                <article class="rp-kpi-card">
                    <span class="rp-kpi-label"><?= $te('admin.roles_kpi_custom') ?></span>
                    <strong class="rp-kpi-value"><?= number_format($summary['custom_roles']) ?></strong>
                </article>
                <article class="rp-kpi-card">
                    <span class="rp-kpi-label"><?= $te('admin.roles_kpi_policies') ?></span>
                    <strong class="rp-kpi-value"><?= number_format($summary['total_policies']) ?></strong>
                </article>
            </section>

            <?php if ($canCreateRole && $openCreate): ?>
                <section class="rp-panel" id="create-role-panel" aria-labelledby="create-role-heading">
                    <header class="rp-panel-head">
                        <div>
                            <h2 id="create-role-heading"><?= $te('admin.roles_create_title') ?></h2>
                            <p><?= $te('admin.roles_create_sub') ?></p>
                        </div>
                        <a class="rp-icon-btn" href="/admin/roles<?= $selectedName !== '' ? '?role=' . rawurlencode($selectedName) : '' ?>" aria-label="<?= $te('common.close') ?>">×</a>
                    </header>
                    <form class="um-form" method="post" action="/admin/roles">
                        <input type="hidden" name="_csrf" value="<?= $e($csrfToken) ?>">
                        <input type="hidden" name="action" value="create_role">
                        <div class="um-form-grid">
                            <label class="um-field">
                                <span><?= $te('admin.roles_field_key') ?> <span class="um-req" aria-hidden="true">*</span></span>
                                <input type="text" name="role_name" required maxlength="80" pattern="[a-z][a-z0-9_]{1,79}" placeholder="e.g. fleet_coordinator">
                                <small><?= $te('admin.roles_field_key_hint') ?></small>
                            </label>
                            <label class="um-field">
                                <span><?= $te('admin.roles_field_desc') ?></span>
                                <input type="text" name="role_description" maxlength="255" placeholder="<?= $te('admin.roles_field_desc_placeholder') ?>">
                            </label>
                        </div>
                        <div class="um-form-actions">
                            <span class="um-form-note"><?= $te('admin.roles_default_deny_note') ?></span>
                            <div class="um-form-btns">
                                <a class="um-btn um-btn-secondary" href="/admin/roles<?= $selectedName !== '' ? '?role=' . rawurlencode($selectedName) : '' ?>"><?= $te('common.cancel') ?></a>
                                <button type="submit" class="um-btn um-btn-primary"><?= $te('admin.roles_btn_create_submit') ?></button>
                            </div>
                        </div>
                    </form>
                </section>
            <?php endif; ?>

            <section class="rp-layout" aria-label="<?= $te('admin.roles_matrix_aria') ?>">
                <aside class="rp-list-card">
                    <header class="rp-card-head">
                        <h2><?= $te('admin.roles_list_title') ?></h2>
                        <span><?= number_format(count($roleList)) ?></span>
                    </header>
                    <ul class="rp-role-list">
                        <?php foreach ($roleList as $item): ?>
                            <?php $rName = (string) $item['name']; ?>
                            <li>
                                <a class="rp-role-item<?= $rName === $selectedName ? ' is-active' : '' ?>" href="/admin/roles?role=<?= rawurlencode($rName) ?>">
                                    <div class="rp-role-top">
                                        <strong><?= $e($roleDisplay($rName)) ?></strong>
                                        <span class="rp-pill rp-scope-<?= $e((string) $item['scope']) ?>"><?= $e($scopeLabel((string) $item['scope'])) ?></span>
                                    </div>
                                    <div class="rp-role-meta">
                                        <code><?= $e($rName) ?></code>
                                        <span><?= $te('admin.roles_meta_counts', ['policies' => number_format((int) $item['policy_count']), 'users' => number_format((int) $item['user_count'])]) ?></span>
                                        <?php if ($item['status'] === 'planned'): ?>
                                            <span class="um-mini-tag"><?= $te('common.planned') ?></span>
                                        <?php endif; ?>
                                    </div>
                                </a>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                </aside>

                <div class="rp-matrix-card">
                    <?php if ($selectedRole === null): ?>
                        <p class="rp-empty"><?= $te('admin.roles_none_selected') ?></p>
                    <?php else: ?>
                        <header class="rp-matrix-head">
                            <div>
                                <div class="rp-matrix-title-row">
                                    <h2><?= $e($roleDisplay($selectedName)) ?></h2>
                                    <code><?= $e($selectedName) ?></code>
                                    <span class="rp-pill rp-scope-<?= $e($selectedScope) ?>"><?= $e($scopeLabel($selectedScope)) ?></span>
                                    <?php if ($selectedIsSystem): ?>
                                        <span class="um-mini-tag"><?= $te('admin.system_tag') ?></span>
                                    <?php endif; ?>
                                    <?php if ($selectedLocked): ?>
                                        <span class="rp-pill rp-pill-locked"><?= $te('admin.roles_locked_tag') ?></span>
                                    <?php endif; ?>
                                </div>
                                <p class="rp-matrix-desc"><?= $e(Translator::message((string) $selectedRole['description'] !== '' ? (string) $selectedRole['description'] : $t('common.no_description'))) ?></p>
                            </div>
                            <div class="rp-matrix-counts">
                                <span><?= $te('admin.roles_assigned_users', ['count' => number_format((int) $selectedRole['user_count'])]) ?></span>
                                <span><?= $te('admin.roles_granted_policies', ['count' => number_format(count($selectedPolicies))]) ?></span>
                            </div>
                        </header>

                        <?php if ($selectedLocked): ?>
                            <div class="rp-notice rp-notice-warn" role="note">
                                <strong><?= $te('admin.roles_sa_locked_title') ?></strong>
                                <span><?= $te('admin.roles_sa_locked_body') ?></span>
                            </div>
                        <?php elseif ($selectedScope === 'business'): ?>
                            <div class="rp-notice" role="note">
                                <span><?= $te('admin.roles_business_boundary_note') ?></span>
                            </div>
                        <?php endif; ?>

                        <?php if ($canEditSelected): ?>
                        <form method="post" action="/admin/roles">
                            <input type="hidden" name="_csrf" value="<?= $e($csrfToken) ?>">
                            <input type="hidden" name="action" value="save_policies">
                            <input type="hidden" name="role_name" value="<?= $e($selectedName) ?>">
                        <?php endif; ?>

                            <?php foreach ([
                                ['id' => 'technical', 'title' => $t('admin.roles_group_technical'), 'hint' => $t('admin.roles_group_technical_hint'), 'resources' => $technicalResources, 'editable' => $canEditTechnicalForSelected],
                                ['id' => 'business', 'title' => $t('admin.roles_group_business'), 'hint' => $t('admin.roles_group_business_hint'), 'resources' => $businessResources, 'editable' => $canEditSelected],
                            ] as $group): ?>
                                <section class="rp-domain-group">
                                    <div class="rp-domain-head">
                                        <h3><?= $e($group['title']) ?></h3>
                                        <p><?= $e($group['hint']) ?></p>
                                    </div>
                                    <div class="rp-table-wrap">
                                        <table class="rp-table">
                                            <thead>
                                                <tr>
                                                    <th><?= $te('admin.roles_col_resource') ?></th>
                                                    <th><?= $te('admin.roles_col_actions') ?></th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                <?php foreach ($group['resources'] as $resKey => $resDef): ?>
                                                    <tr>
                                                        <td class="rp-res-cell">
                                                            <div class="rp-res-stack">
                                                                <strong><?= $te($resDef['label_key']) ?></strong>
                                                                <code><?= $e($resKey) ?></code>
                                                            </div>
                                                        </td>
                                                        <td class="rp-act-cell">
                                                            <div class="rp-act-list">
                                                                <?php foreach ($resDef['actions'] as $act): ?>
                                                                    <?php
                                                                    $pair = $resKey . '|' . $act;
                                                                    $checked = isset($selectedPolicies[$pair]);
                                                                    ?>
                                                                    <label class="rp-check<?= $checked ? ' is-checked' : '' ?><?= !$group['editable'] ? ' is-disabled' : '' ?>">
                                                                        <input type="checkbox"
                                                                               name="permissions[]"
                                                                               value="<?= $e($pair) ?>"<?= $checked ? ' checked' : '' ?><?= !$group['editable'] ? ' disabled' : '' ?>>
                                                                        <span><?= $e($actionDisplay($act)) ?></span>
                                                                    </label>
                                                                    <?php if (!$group['editable'] && $checked && $canEditSelected): ?>
                                                                        <input type="hidden" name="permissions[]" value="<?= $e($pair) ?>">
                                                                    <?php endif; ?>
                                                                <?php endforeach; ?>
                                                            </div>
                                                        </td>
                                                    </tr>
                                                <?php endforeach; ?>
                                            </tbody>
                                        </table>
                                    </div>
                                </section>
                            <?php endforeach; ?>

                        <?php if ($canEditSelected): ?>
                            <div class="rp-matrix-footer">
                                <span class="um-form-note"><?= $te('admin.roles_save_note') ?></span>
                                <button type="submit" class="um-btn um-btn-primary"><?= $te('admin.roles_btn_save') ?></button>
                            </div>
                        </form>
                        <?php endif; ?>

                        <?php if (!$selectedIsSystem && $canAssignPolicies && (int) $selectedRole['user_count'] === 0): ?>
                            <form class="rp-danger-row" method="post" action="/admin/roles">
                                <input type="hidden" name="_csrf" value="<?= $e($csrfToken) ?>">
                                <input type="hidden" name="action" value="delete_role">
                                <input type="hidden" name="role_name" value="<?= $e($selectedName) ?>">
                                <span><?= $te('admin.roles_delete_hint') ?></span>
                                <button type="submit" class="um-btn um-btn-danger"><?= $te('admin.roles_btn_delete') ?></button>
                            </form>
                        <?php endif; ?>
                    <?php endif; ?>
                </div>
            </section>
<?php require dirname(__DIR__) . '/layouts/admin-shell-end.php'; ?>
