<?php

declare(strict_types=1);

use App\Core\Http\AssetUrl;
use App\Platform\I18n\Locale;
use App\Platform\I18n\Translator;

/**
 * Reusable CSRF-protected language switcher (English / አማርኛ).
 *
 * Expected local variables:
 * @var string $langToggleCsrf    CSRF token bound to the current session.
 * @var string $langToggleVariant 'compact' (default, topbars), 'auth' (full labels), or 'dark' (navy header).
 * @var string $langToggleNext    Optional return path (defaults to current request URI).
 */
$csrf = isset($langToggleCsrf) && is_string($langToggleCsrf) ? $langToggleCsrf : '';
$variant = isset($langToggleVariant) && is_string($langToggleVariant) ? $langToggleVariant : 'compact';
$next = isset($langToggleNext) && is_string($langToggleNext) && $langToggleNext !== ''
    ? Locale::safeReturnPath($langToggleNext)
    : Locale::currentRequestPath('/');
$current = Locale::current();
$isFull = $variant === 'auth';
$publicRoot = dirname(__DIR__, 3) . '/public';
$iconsHref = AssetUrl::versioned('/assets/icons/system.svg', $publicRoot);
$esc = static fn (string $v): string => htmlspecialchars($v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

$wrapperClass = 'qidus-lang-toggle';
if ($variant === 'auth') {
    $wrapperClass .= ' qidus-lang-toggle--auth';
} elseif ($variant === 'dark') {
    $wrapperClass .= ' qidus-lang-toggle--dark';
}

$enLabel = Translator::text($isFull ? 'common.lang_en_full' : 'common.lang_en_short');
$amLabel = Translator::text($isFull ? 'common.lang_am_full' : 'common.lang_am_short');
?>
<div class="<?= $esc($wrapperClass) ?>" role="group" aria-label="<?= Translator::e('common.language_switcher_aria') ?>">
    <span class="qidus-lang-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><use href="<?= $esc($iconsHref) ?>#globe"/></svg></span>
    <form class="qidus-lang-form" method="post" action="/locale">
        <input type="hidden" name="_csrf" value="<?= $esc($csrf) ?>">
        <input type="hidden" name="locale" value="en">
        <input type="hidden" name="next" value="<?= $esc($next) ?>">
        <button
            type="submit"
            class="qidus-lang-btn qidus-lang-btn-en<?= $current === 'en' ? ' is-active' : '' ?>"
            lang="en"
            aria-label="<?= Translator::e('common.switch_to_en') ?>"
            aria-pressed="<?= $current === 'en' ? 'true' : 'false' ?>"
            <?= $current === 'en' ? 'disabled' : '' ?>
        ><?= $esc($enLabel) ?></button>
    </form>
    <form class="qidus-lang-form" method="post" action="/locale">
        <input type="hidden" name="_csrf" value="<?= $esc($csrf) ?>">
        <input type="hidden" name="locale" value="am">
        <input type="hidden" name="next" value="<?= $esc($next) ?>">
        <button
            type="submit"
            class="qidus-lang-btn qidus-lang-btn-am<?= $current === 'am' ? ' is-active' : '' ?>"
            lang="am"
            aria-label="<?= Translator::e('common.switch_to_am') ?>"
            aria-pressed="<?= $current === 'am' ? 'true' : 'false' ?>"
            <?= $current === 'am' ? 'disabled' : '' ?>
        ><?= $esc($amLabel) ?></button>
    </form>
</div>
