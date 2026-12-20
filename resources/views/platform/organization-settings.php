<?php

declare(strict_types=1);

use App\Platform\I18n\Translator;

/** @var array<string,string> $formInput */
/** @var array<string,string> $errors */
/** @var ?array{tone:string,message:string} $flash */
/** @var string $csrfToken */
/** @var callable(string):string $assetUrl */
/** @var callable(mixed):string $e */

$t = static fn (string $key): string => Translator::text($key);
$te = static fn (string $key): string => Translator::e($key);
$val = static fn (string $field): string => (string) ($formInput[$field] ?? '');
$fields = [
    ['org_name', 'admin.organization_settings_org_name', 'admin.organization_settings_org_name_help', 'text', 160],
    ['org_department_name', 'admin.organization_settings_department', 'admin.organization_settings_department_help', 'text', 160],
    ['org_address', 'admin.organization_settings_address', 'admin.organization_settings_address_help', 'text', 200],
    ['org_phone', 'admin.organization_settings_phone', 'admin.organization_settings_phone_help', 'text', 60],
    ['org_email', 'admin.organization_settings_email', 'admin.organization_settings_email_help', 'email', 160],
];

$pageTitle = $t('admin.organization_settings_title');
?>
<section class="sa-heading">
    <div class="sa-heading-copy">
        <p class="sa-eyebrow"><span aria-hidden="true"></span><?= $te('admin.group_identity') ?> <b aria-hidden="true">·</b> <?= $te('admin.organization_settings_eyebrow') ?></p>
        <h1><?= $te('admin.organization_settings_title') ?></h1>
        <p class="sa-intro"><?= $te('admin.organization_settings_desc') ?></p>
    </div>
</section>

<div class="sa-settings-note" role="note">
    <p><?= $te('admin.organization_settings_product_brand_note') ?></p>
</div>

<?php if (is_array($flash)): ?>
    <div class="sa-settings-flash" role="status">
        <?= $e(Translator::message((string) ($flash['message'] ?? ''))) ?>
    </div>
<?php endif; ?>

<?php if ($errors !== []): ?>
    <div class="sa-settings-flash is-error" role="alert">
        <strong><?= $te('admin.organization_settings_fix_errors') ?></strong>
        <ul>
            <?php foreach ($errors as $field => $message): ?>
                <li><?= $e(Translator::message($message)) ?></li>
            <?php endforeach; ?>
        </ul>
    </div>
<?php endif; ?>

<form method="post" action="/admin/settings" class="sa-settings-panel">
    <input type="hidden" name="_csrf" value="<?= $e($csrfToken) ?>">
    <div class="sa-settings-grid">
        <?php foreach ($fields as [$field, $labelKey, $helpKey, $type, $maxLength]): ?>
            <div>
                <label for="system-setting-<?= $e($field) ?>"><strong><?= $te($labelKey) ?></strong></label>
                <input
                    id="system-setting-<?= $e($field) ?>"
                    name="<?= $e($field) ?>"
                    type="<?= $e($type) ?>"
                    value="<?= $e($val($field)) ?>"
                    maxlength="<?= (int) $maxLength ?>"
                    <?= $field === 'org_name' ? 'required' : '' ?>
                    class="sa-settings-input"
                >
                <p><?= $te($helpKey) ?></p>
                <?php if (isset($errors[$field])): ?>
                    <p role="alert"><?= $e(Translator::message($errors[$field])) ?></p>
                <?php endif; ?>
            </div>
        <?php endforeach; ?>
    </div>
    <div class="sa-settings-actions">
        <button type="submit" class="sa-refresh-btn"><?= $te('admin.organization_settings_save') ?></button>
        <a href="/admin/overview"><?= $te('admin.nav_overview') ?></a>
    </div>
</form>
<?php require dirname(__DIR__) . '/layouts/admin-shell-end.php'; ?>
