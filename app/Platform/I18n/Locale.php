<?php

declare(strict_types=1);

namespace App\Platform\I18n;

/**
 * Dependency-free active locale state, validation, cookie builder,
 * and open-redirect-safe return-path sanitizer.
 */
final class Locale
{
    public const string ENGLISH = 'en';
    public const string AMHARIC = 'am';
    public const array SUPPORTED = [self::ENGLISH, self::AMHARIC];

    public const string COOKIE_NAME = 'qidus_locale';
    public const string SESSION_KEY = 'qidus_locale';
    public const int COOKIE_TTL_SECONDS = 31536000; // 365 days

    private static string $current = self::ENGLISH;

    public static function isSupported(mixed $candidate): bool
    {
        return is_string($candidate) && in_array($candidate, self::SUPPORTED, true);
    }

    public static function normalize(mixed $candidate): string
    {
        return self::isSupported($candidate) ? (string) $candidate : self::ENGLISH;
    }

    public static function current(): string
    {
        return self::$current;
    }

    public static function set(string $locale): string
    {
        self::$current = self::normalize($locale);
        return self::$current;
    }

    public static function isAmharic(?string $locale = null): bool
    {
        $resolved = $locale !== null ? self::normalize($locale) : self::$current;
        return $resolved === self::AMHARIC;
    }

    /**
     * Resolves locale from explicit user preference stored in session or cookie.
     * Does not auto-switch on Accept-Language so defaults stay deterministic.
     */
    public static function detectFromGlobals(): string
    {
        if (isset($_SESSION) && is_array($_SESSION) && self::isSupported($_SESSION[self::SESSION_KEY] ?? null)) {
            return (string) $_SESSION[self::SESSION_KEY];
        }
        if (isset($_COOKIE) && is_array($_COOKIE) && self::isSupported($_COOKIE[self::COOKIE_NAME] ?? null)) {
            return (string) $_COOKIE[self::COOKIE_NAME];
        }
        return self::ENGLISH;
    }

    /** Returns an RFC 6265 Set-Cookie header value for the persisted locale preference. */
    public static function buildSetCookieHeader(string $locale, bool $secure): string
    {
        $safe = self::normalize($locale);
        $parts = [
            self::COOKIE_NAME . '=' . $safe,
            'Path=/',
            'Max-Age=' . self::COOKIE_TTL_SECONDS,
            'HttpOnly',
            'SameSite=Lax',
        ];
        if ($secure) {
            $parts[] = 'Secure';
        }
        return implode('; ', $parts);
    }

    /**
     * Returns a strictly relative, same-origin path safe for 303 redirects after toggling locale.
     * Rejects scheme-relative URLs, backslashes, traversal segments, control bytes, and POST-only endpoints.
     */
    public static function safeReturnPath(mixed $candidate, string $fallback = '/'): string
    {
        if (!is_string($candidate)) {
            return $fallback;
        }
        $trimmed = trim($candidate);
        if ($trimmed === '' || strlen($trimmed) > 512) {
            return $fallback;
        }
        if (preg_match('~\A/(?!/)(?!\\\\)[A-Za-z0-9/._?=&+%~-]*\z~D', $trimmed) !== 1) {
            return $fallback;
        }
        $pathOnly = parse_url($trimmed, PHP_URL_PATH);
        if (!is_string($pathOnly) || $pathOnly === '') {
            return $fallback;
        }
        if (str_contains($pathOnly, '..') || str_contains($trimmed, '%0') || stripos($trimmed, '%2f%2f') !== false || stripos($trimmed, '%5c') !== false) {
            return $fallback;
        }
        if (in_array($pathOnly, ['/logout', '/locale'], true)) {
            return $fallback;
        }
        return $trimmed;
    }

    public static function currentRequestPath(string $fallback = '/'): string
    {
        return self::safeReturnPath($_SERVER['REQUEST_URI'] ?? null, $fallback);
    }
}
