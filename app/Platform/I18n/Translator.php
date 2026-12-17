<?php

declare(strict_types=1);

namespace App\Platform\I18n;

/**
 * Lightweight, dependency-free translation catalog loader with English fallback
 * and safe single-pass parameter substitution.
 */
final class Translator
{
    /** @var array<string, array<string, mixed>> */
    private static array $cache = [];

    private static ?string $langRoot = null;

    /**
     * Resolves a 'domain.key' message for the active (or specified) locale.
     *
     * @param array<string, int|float|string> $params
     */
    public static function text(string $key, array $params = [], ?string $locale = null): string
    {
        $resolvedLocale = $locale !== null ? Locale::normalize($locale) : Locale::current();
        $dot = strpos($key, '.');
        if ($dot === false || $dot === 0 || $dot === strlen($key) - 1) {
            return self::interpolate($key, $params);
        }

        $domain = substr($key, 0, $dot);
        $entry = substr($key, $dot + 1);

        $template = self::lookup($resolvedLocale, $domain, $entry);
        if ($template === null && $resolvedLocale !== Locale::ENGLISH) {
            $template = self::lookup(Locale::ENGLISH, $domain, $entry);
        }
        if ($template === null) {
            return self::interpolate($key, $params);
        }

        return self::interpolate($template, $params);
    }

    /**
     * HTML-escaped shorthand for Translator::text().
     *
     * @param array<string, int|float|string> $params
     */
    public static function e(string $key, array $params = [], ?string $locale = null): string
    {
        return htmlspecialchars(self::text($key, $params, $locale), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    /**
     * Picks singular or plural catalog key based on count, injecting :count by default.
     *
     * @param array<string, int|float|string> $params
     */
    public static function choice(string $singularKey, string $pluralKey, int $count, array $params = [], ?string $locale = null): string
    {
        $params['count'] ??= number_format($count);
        return self::text($count === 1 ? $singularKey : $pluralKey, $params, $locale);
    }

    /**
     * Translates an English domain, validation, or read-model message when Amharic is active.
     * Returns the original string untouched in English or when no translation matches.
     */
    public static function message(string $english, ?string $locale = null): string
    {
        if ($english === '' || !Locale::isAmharic($locale)) {
            return $english;
        }

        $catalog = self::loadDomain(Locale::AMHARIC, 'validation');
        $exact = $catalog['exact'] ?? null;
        if (is_array($exact) && isset($exact[$english]) && is_string($exact[$english])) {
            return $exact[$english];
        }

        $patterns = $catalog['patterns'] ?? null;
        if (is_array($patterns)) {
            foreach ($patterns as $rule) {
                if (!is_array($rule) || !isset($rule['regex'], $rule['replace']) || !is_string($rule['regex']) || !is_string($rule['replace'])) {
                    continue;
                }
                if (preg_match($rule['regex'], $english, $matches) === 1) {
                    $nested = is_array($rule['nested'] ?? null) ? $rule['nested'] : [];
                    $replaceMap = [];
                    foreach ($matches as $idx => $value) {
                        if (!is_int($idx) || $idx === 0) {
                            continue;
                        }
                        $replaceMap[':' . $idx] = in_array($idx, $nested, true)
                            ? self::message($value, Locale::AMHARIC)
                            : $value;
                    }
                    return strtr($rule['replace'], $replaceMap);
                }
            }
        }

        return $english;
    }

    /**
     * Returns a nested list/map entry from a catalog domain (e.g. calendar month names).
     *
     * @return array<int|string, mixed>
     */
    public static function arrayValue(string $key, ?string $locale = null): array
    {
        $resolvedLocale = $locale !== null ? Locale::normalize($locale) : Locale::current();
        $dot = strpos($key, '.');
        if ($dot === false) {
            return [];
        }
        $domain = substr($key, 0, $dot);
        $entry = substr($key, $dot + 1);

        $data = self::loadDomain($resolvedLocale, $domain);
        if (isset($data[$entry]) && is_array($data[$entry])) {
            return $data[$entry];
        }
        if ($resolvedLocale !== Locale::ENGLISH) {
            $fallback = self::loadDomain(Locale::ENGLISH, $domain);
            if (isset($fallback[$entry]) && is_array($fallback[$entry])) {
                return $fallback[$entry];
            }
        }
        return [];
    }

    public static function resetCache(): void
    {
        self::$cache = [];
    }

    private static function lookup(string $locale, string $domain, string $entry): ?string
    {
        $data = self::loadDomain($locale, $domain);
        if (isset($data[$entry]) && is_string($data[$entry])) {
            return $data[$entry];
        }
        return null;
    }

    /** @return array<string, mixed> */
    private static function loadDomain(string $locale, string $domain): array
    {
        if (preg_match('/\A[a-z0-9_]+\z/D', $domain) !== 1) {
            return [];
        }
        $cacheKey = $locale . '/' . $domain;
        if (isset(self::$cache[$cacheKey])) {
            return self::$cache[$cacheKey];
        }
        self::$langRoot ??= dirname(__DIR__, 3) . '/resources/lang';
        $path = self::$langRoot . '/' . $locale . '/' . $domain . '.php';
        if (!is_file($path) || !is_readable($path)) {
            self::$cache[$cacheKey] = [];
            return [];
        }
        $loaded = require $path;
        self::$cache[$cacheKey] = is_array($loaded) ? $loaded : [];
        return self::$cache[$cacheKey];
    }

    /** @param array<string, int|float|string> $params */
    private static function interpolate(string $template, array $params): string
    {
        if ($params === []) {
            return $template;
        }
        $map = [];
        foreach ($params as $name => $value) {
            $map[':' . $name] = (string) $value;
        }
        return strtr($template, $map);
    }
}
