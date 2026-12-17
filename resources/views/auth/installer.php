<?php

use App\Core\Http\AssetUrl;
use App\Platform\I18n\Locale;
use App\Platform\I18n\Translator;

$publicRoot = dirname(__DIR__, 3) . '/public';
$esc = static fn (string $v): string => htmlspecialchars($v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$loginStylesheet = $esc(AssetUrl::versioned('/assets/css/login.css', $publicRoot));
$i18nStylesheet = $esc(AssetUrl::versioned('/assets/css/i18n.css', $publicRoot));
$lang = Locale::current();
?>
<!doctype html>
<html lang="<?= $esc($lang) ?>">
<head>
    <meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#102033"><title><?= Translator::e('auth.install_title') ?></title>
    <link rel="stylesheet" href="<?= $loginStylesheet ?>">
    <link rel="stylesheet" href="<?= $i18nStylesheet ?>">
</head>
<body>
<main class="login-shell">
    <section class="brand-panel" aria-label="<?= Translator::e('common.brand_aria') ?>">
        <a class="brand" href="/login"><span class="brand-mark" aria-hidden="true">Q</span><span class="brand-copy"><strong><?= Translator::e('common.brand_short') ?></strong><span><?= Translator::e('common.brand_finance_asset') ?></span></span></a>
        <div class="brand-message"><span class="eyebrow"><span class="eyebrow-dot"></span> <?= Translator::e('auth.install_eyebrow') ?></span><h1><?= Translator::e('auth.install_headline_1') ?><br><span><?= Translator::e('auth.install_headline_accent') ?></span></h1><p><?= Translator::e('auth.install_lead') ?></p></div>
        <div class="brand-footer"><span class="footer-line"></span><span><?= Translator::e('auth.install_brand_footer') ?></span></div>
    </section>
    <section class="form-panel" aria-labelledby="setup-heading">
        <div class="login-content">
            <div class="auth-lang-bar">
                <?php
                $langToggleCsrf = (string) $csrfToken;
                $langToggleVariant = 'auth';
                $langToggleNext = '/install';
                require dirname(__DIR__) . '/components/language-toggle.php';
                ?>
            </div>
            <div class="form-heading"><span class="eyebrow form-eyebrow"><?= Translator::e('auth.install_form_eyebrow') ?></span><h2 id="setup-heading"><?= Translator::e('auth.install_heading') ?></h2><p><?= Translator::e('auth.install_subtitle') ?></p></div>
            <?php if (!empty($error)): ?><div class="form-alert" role="alert"><?= $esc((string) $error) ?></div><?php endif; ?>
            <form class="login-form" method="post" action="/install" autocomplete="off">
                <input type="hidden" name="_csrf" value="<?= $esc((string) $csrfToken) ?>">
                <div class="field"><label for="install_key"><?= Translator::e('auth.install_key') ?></label><input id="install_key" name="install_key" type="password" required autocomplete="new-password"></div>
                <div class="field"><label for="display_name"><?= Translator::e('auth.admin_name') ?></label><input id="display_name" name="display_name" type="text" required maxlength="160" autocomplete="name"></div>
                <div class="field"><label for="username"><?= Translator::e('auth.username') ?></label><input id="username" name="username" type="text" required maxlength="64" autocomplete="username"></div>
                <div class="field"><label for="email"><?= Translator::e('auth.email') ?> <span class="optional-label"><?= Translator::e('auth.email_optional_note') ?></span></label><input id="email" name="email" type="email" maxlength="254" autocomplete="email"></div>
                <div class="field"><label for="password"><?= Translator::e('auth.password') ?> <span class="optional-label"><?= Translator::e('auth.password_min_note') ?></span></label><input id="password" name="password" type="password" required minlength="12" autocomplete="new-password"></div>
                <div class="field"><label for="password_confirmation"><?= Translator::e('auth.confirm_password') ?></label><input id="password_confirmation" name="password_confirmation" type="password" required minlength="12" autocomplete="new-password"></div>
                <button class="submit-button" type="submit"><?= Translator::e('auth.complete_setup') ?> <span aria-hidden="true">→</span></button>
            </form>
            <div class="security-note"><span class="lock-icon" aria-hidden="true">●</span><span><?= Translator::e('auth.install_security_note') ?></span></div>
        </div>
        <footer class="form-footer"><span><?= Translator::e('common.brand_full') ?></span><span class="footer-separator">·</span><span><?= Translator::e('auth.install_footer_right') ?></span></footer>
    </section>
</main>
</body>
</html>
