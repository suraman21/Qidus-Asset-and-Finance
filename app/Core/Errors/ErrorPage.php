<?php

declare(strict_types=1);

namespace App\Core\Errors;

use App\Core\Http\AssetUrl;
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
        string $helpText = 'If the problem continues, contact your system administrator and provide the reference code above.',
        ?string $signOutCsrf = null,
    ): string {
        $escape = static fn(string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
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
                . '<button type="submit" class="error-action error-action-secondary">Sign out</button>'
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

        return '<!doctype html>'
            . '<html lang="en"><head><meta charset="utf-8">'
            . '<meta name="viewport" content="width=device-width, initial-scale=1">'
            . '<meta name="robots" content="noindex,nofollow">'
            . '<meta name="theme-color" content="#0b1c2b">'
            . '<title>' . $escape($title) . ' · Qidus</title>'
            . '<link rel="stylesheet" href="' . $escape($stylesheet) . '"></head>'
            . '<body class="error-page"><header class="error-header">'
            . '<a class="error-brand" href="/" aria-label="Qidus home"><span class="error-brand-mark" aria-hidden="true">Q</span>'
            . '<span><strong>QIDUS</strong><small>Finance &amp; Asset</small></span></a></header>'
            . '<main class="error-main"><section class="error-card" aria-labelledby="error-title">'
            . '<div class="error-symbol" aria-hidden="true">!</div>'
            . '<p class="error-eyebrow">We couldn’t complete that request</p>'
            . '<h1 id="error-title">' . $escape($title) . '</h1>'
            . '<p class="error-message">' . $escape($message) . '</p>'
            . '<div class="error-reference"><span>Reference code</span><code>' . $escape($referenceCode) . '</code></div>'
            . $actionMarkup
            . '<p class="error-help">' . $escape($helpText) . '</p>'
            . '</section></main><footer class="error-footer">Qidus Finance &amp; Asset <span>·</span> Secure platform</footer>'
            . '</body></html>';
    }
}
