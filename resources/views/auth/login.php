<?php

use App\Core\Http\AssetUrl;
use App\Platform\Calendar\EthiopianCalendar;
use App\Platform\I18n\Locale;
use App\Platform\I18n\Translator;

$publicRoot = dirname(__DIR__, 3) . '/public';
$esc = static fn (string $v): string => htmlspecialchars($v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$loginStylesheet = $esc(AssetUrl::versioned('/assets/css/login.css', $publicRoot));
$i18nStylesheet = $esc(AssetUrl::versioned('/assets/css/i18n.css', $publicRoot));
$lang = Locale::current();

// Display the current Ethiopian calendar year rather than Gregorian (PRD §13.2).
try {
    if (!class_exists(EthiopianCalendar::class, false)) {
        require_once dirname(__DIR__, 3) . '/app/Platform/Calendar/EthiopianDate.php';
        require_once dirname(__DIR__, 3) . '/app/Platform/Calendar/EthiopianCalendar.php';
    }
    $copyrightYear = EthiopianCalendar::today()->year . ' ' . Translator::text('common.era');
} catch (Throwable) {
    $copyrightYear = date('Y');
}
?>
<!doctype html>
<html lang="<?= $esc($lang) ?>">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#102033">
    <title><?= Translator::e('auth.login_title') ?></title>
    <link rel="stylesheet" href="<?= $loginStylesheet ?>">
    <link rel="stylesheet" href="<?= $i18nStylesheet ?>">
</head>
<body>
    <main class="login-shell">
        <section class="brand-panel" aria-label="<?= Translator::e('common.brand_aria') ?>">
            <a class="brand" href="/" aria-label="<?= Translator::e('common.brand_home_aria') ?>">
                <span class="brand-mark" aria-hidden="true">
                    <svg viewBox="0 0 32 32" role="img">
                        <path d="M6 8.5 16 4l10 4.5v7.2c0 6-4.4 10.4-10 12.3-5.6-1.9-10-6.3-10-12.3V8.5Z" fill="none" stroke="currentColor" stroke-width="2" stroke-linejoin="round"/>
                        <path d="M10 17.2h12M12.5 12.5h7M12.5 21.8h7" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"/>
                    </svg>
                </span>
                <span class="brand-copy"><strong><?= Translator::e('common.brand_short') ?></strong><span><?= Translator::e('common.brand_finance_asset') ?></span></span>
            </a>
            <div class="brand-message">
                <span class="eyebrow"><span class="eyebrow-dot"></span> <?= Translator::e('auth.brand_eyebrow') ?></span>
                <h1><?= Translator::e('auth.brand_headline_1') ?><br><?= Translator::e('auth.brand_headline_2') ?><br><span><?= Translator::e('auth.brand_headline_accent') ?></span></h1>
                <p><?= Translator::e('auth.brand_lead') ?></p>
            </div>
            <div class="brand-footer"><span class="footer-line"></span><span><?= Translator::e('auth.brand_footer') ?></span></div>
            <div class="decor decor-one" aria-hidden="true"></div>
            <div class="decor decor-two" aria-hidden="true"></div>
        </section>

        <section class="form-panel" aria-labelledby="welcome-heading">
            <div class="mobile-brand" aria-hidden="true">
                <span class="brand-mark"><svg viewBox="0 0 32 32"><path d="M6 8.5 16 4l10 4.5v7.2c0 6-4.4 10.4-10 12.3-5.6-1.9-10-6.3-10-12.3V8.5Z" fill="none" stroke="currentColor" stroke-width="2" stroke-linejoin="round"/><path d="M10 17.2h12M12.5 12.5h7M12.5 21.8h7" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg></span>
                <span class="brand-copy"><strong><?= Translator::e('common.brand_short') ?></strong><span><?= Translator::e('common.brand_finance_asset') ?></span></span>
            </div>
            <div class="login-content">
                <div class="auth-lang-bar">
                    <?php
                    $langToggleCsrf = (string) ($csrfToken ?? '');
                    $langToggleVariant = 'auth';
                    $langToggleNext = '/login';
                    require dirname(__DIR__) . '/components/language-toggle.php';
                    ?>
                </div>
                <div class="form-heading">
                    <span class="eyebrow form-eyebrow"><?= Translator::e('auth.workspace_eyebrow') ?></span>
                    <h2 id="welcome-heading"><?= Translator::e('auth.welcome_back') ?></h2>
                    <p><?= Translator::e('auth.login_subtitle') ?></p>
                </div>

                <?php if (!empty($errorMessage)): ?>
                    <div class="form-alert" role="alert"><?= $esc((string) $errorMessage) ?></div>
                <?php endif; ?>
                <form class="login-form" method="post" action="/login" autocomplete="on">
                    <input type="hidden" name="_csrf" value="<?= $esc((string) ($csrfToken ?? '')) ?>">
                    <div class="field">
                        <label for="username"><?= Translator::e('auth.username') ?></label>
                        <input id="username" name="username" type="text" autocomplete="username" required autofocus maxlength="64" value="<?= $esc((string) ($usernameValue ?? '')) ?>" placeholder="<?= Translator::e('auth.username_placeholder') ?>">
                    </div>
                    <div class="field">
                        <div class="label-row"><label for="password"><?= Translator::e('auth.password') ?></label><span class="text-link"><?= Translator::e('auth.password_reset_hint') ?></span></div>
                        <input id="password" name="password" type="password" autocomplete="current-password" required placeholder="<?= Translator::e('auth.password_placeholder') ?>">
                    </div>
                    <button class="submit-button" type="submit"><?= Translator::e('common.sign_in') ?> <span aria-hidden="true">→</span></button>
                </form>

                <div class="security-note">
                    <span class="lock-icon" aria-hidden="true"><svg viewBox="0 0 20 20"><rect x="4.25" y="8.5" width="11.5" height="8" rx="1.8"/><path d="M6.75 8.5V6a3.25 3.25 0 0 1 6.5 0v2.5M10 11.5v2"/></svg></span>
                    <span><?= Translator::e('auth.security_note') ?></span>
                </div>
            </div>
            <footer class="form-footer"><span><?= Translator::e('auth.copyright', ['year' => $copyrightYear]) ?></span><span class="footer-separator">·</span><span><?= Translator::e('common.ethiopian_calendar') ?></span></footer>
        </section>
    </main>
</body>
</html>
