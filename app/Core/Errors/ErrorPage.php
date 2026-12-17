<?php

declare(strict_types=1);

namespace App\Core\Errors;

use App\Core\Http\AssetUrl;
use App\Platform\I18n\Locale;
use App\Platform\I18n\Translator;
use Throwable;

/** Renders safe, actionable error pages without exposing exception details. */
final class ErrorPage
{
    public static function html(
        string $referenceCode,
        string $title,
        string $message,
        ?string $actionHref,
        ?string $actionLabel,
        ?string $helpText = null,
        ?string $signOutCsrf = null,
        ?string $localeCsrf = null,
    ): string {
        $escape = static fn(string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $hasI18n = class_exists(Locale::class) && class_exists(Translator::class);
        $lang = $hasI18n ? Locale::current() : 'en';
        $t = static function (string $key, string $fallback) use ($hasI18n): string {
            if (!$hasI18n) {
                return $fallback;
            }
            try {
                $val = Translator::text($key);
                return $val !== $key ? $val : $fallback;
            } catch (Throwable) {
                return $fallback;
            }
        };
        $resolvedHelp = ($helpText !== null && $helpText !== '')
            ? $helpText
            : $t('errors.default_help', 'If the problem continues, contact your system administrator and provide the reference code above.');

        $actionParts = [];
        if ($actionHref !== null && $actionLabel !== null) {
            if (!preg_match('~\A/(?!/)[A-Za-z0-9/_?=&.%+-]*\z~D', $actionHref)) {
                $actionHref = '/login';
            }
            $actionParts[] = '<a class="error-action" href="' . $escape($actionHref) . '">' . $escape($actionLabel) . '</a>';
        }
        if ($signOutCsrf !== null && $signOutCsrf !== '') {
            $actionParts[] = '<form method="post" action="/logout">'
                . '<input type="hidden" name="_csrf" value="' . $escape($signOutCsrf) . '">'
                . '<button type="submit" class="error-action error-action-secondary">' . $escape($t('common.sign_out', 'Sign out')) . '</button>'
                . '</form>';
        }
        $actionMarkup = $actionParts !== []
            ? '<div class="error-actions">' . implode('', $actionParts) . '</div>'
            : '';

        $publicRoot = dirname(__DIR__, 3) . '/public';
        try {
            $stylesheet = AssetUrl::versioned('/assets/css/error.css', $publicRoot);
        } catch (Throwable) {
            // Keep the message usable if the optional error stylesheet is missing during deployment.
            $stylesheet = '/assets/css/error.css';
        }
        $i18nLink = '';
        try {
            $i18nCss = AssetUrl::versioned('/assets/css/i18n.css', $publicRoot);
            $i18nLink = '<link rel="stylesheet" href="' . $escape($i18nCss) . '">';
        } catch (Throwable) {
            // Optional during partial deployment.
        }

        $langToggleMarkup = '';
        if ($hasI18n && $localeCsrf !== null && $localeCsrf !== '') {
            $togglePath = dirname(__DIR__, 3) . '/resources/views/components/language-toggle.php';
            if (is_file($togglePath)) {
                try {
                    ob_start();
                    $langToggleCsrf = $localeCsrf;
                    $langToggleVariant = 'dark';
                    $langToggleNext = Locale::currentRequestPath('/');
                    require $togglePath;
                    $langToggleMarkup = (string) ob_get_clean();
                } catch (Throwable) {
                    if (ob_get_level() > 0) {
                        ob_end_clean();
                    }
                    $langToggleMarkup = '';
                }
            }
        }

        return '<!doctype html>'
            . '<html lang="' . $escape($lang) . '"><head><meta charset="utf-8">'
            . '<meta name="viewport" content="width=device-width, initial-scale=1">'
            . '<meta name="robots" content="noindex,nofollow">'
            . '<meta name="theme-color" content="#0b1c2b">'
            . '<title>' . $escape($title) . ' · ' . $escape($t('errors.title_suffix', 'Qidus')) . '</title>'
            . '<link rel="stylesheet" href="' . $escape($stylesheet) . '">' . $i18nLink . '</head>'
            . '<body class="error-page"><header class="error-header">'
            . '<a class="error-brand" href="/" aria-label="' . $escape($t('common.brand_home_aria', 'Qidus home')) . '"><span class="error-brand-mark" aria-hidden="true">Q</span>'
            . '<span><strong>' . $escape($t('common.brand_short', 'QIDUS')) . '</strong><small>' . $escape($t('common.brand_finance_asset', 'Finance & Asset')) . '</small></span></a>'
            . $langToggleMarkup
            . '</header>'
            . '<main class="error-main"><section class="error-card" aria-labelledby="error-title">'
            . '<div class="error-symbol" aria-hidden="true">!</div>'
            . '<p class="error-eyebrow">' . $escape($t('errors.eyebrow', 'We couldn’t complete that request')) . '</p>'
            . '<h1 id="error-title">' . $escape($title) . '</h1>'
            . '<p class="error-message">' . $escape($message) . '</p>'
            . '<div class="error-reference"><span>' . $escape($t('errors.reference_code', 'Reference code')) . '</span><code>' . $escape($referenceCode) . '</code></div>'
            . $actionMarkup
            . '<p class="error-help">' . $escape($resolvedHelp) . '</p>'
            . '</section></main><footer class="error-footer">' . $escape($t('common.brand_full', 'Qidus Finance & Asset')) . ' <span>·</span> ' . $escape($t('common.secure_platform', 'Secure platform')) . '</footer>'
            . '</body></html>';
    }
}
