<?php

declare(strict_types=1);

namespace App\Platform\Audit\Domain;

/**
 * Pure before/after JSON diff and defensive secret-redaction helper (PRD §12.3).
 *
 * Ensures sensitive keys are masked before rendering in the UI or exporting to CSV
 * while preserving non-secret integrity hashes such as document `sha256` checksums.
 */
final class AuditDiff
{
    public const string REDACTED = '[REDACTED]';
    private const int MAX_DEPTH = 6;
    private const int MAX_VALUE_LEN = 2000;

    private const string SECRET_KEY_REGEX = '/(?:password|passwd|pwd|secret|token|api_?key|authorization|auth_header|cookie|session_?id|csrf|private_?key|passphrase|pin_?code|\botp\b|cvv|card_?number|password_hash|token_hash|access_key|signing_key)/i';

    public static function isSensitiveKey(string $key): bool
    {
        return preg_match(self::SECRET_KEY_REGEX, $key) === 1;
    }

    /**
     * Recursively masks any array/object entry whose key indicates a secret.
     */
    public static function redact(mixed $value, int $depth = 0): mixed
    {
        if (!is_array($value) || $depth > self::MAX_DEPTH) {
            return $value;
        }
        $out = [];
        foreach ($value as $k => $v) {
            if (is_string($k) && self::isSensitiveKey($k)) {
                $out[$k] = self::REDACTED;
                continue;
            }
            $out[$k] = is_array($v) ? self::redact($v, $depth + 1) : $v;
        }
        return $out;
    }

    /**
     * Safely decodes a JSON audit payload into a redacted associative array.
     *
     * @return ?array<string, mixed>
     */
    public static function decodeJson(?string $json): ?array
    {
        if ($json === null || trim($json) === '') {
            return null;
        }
        $decoded = json_decode($json, true);
        if (!is_array($decoded)) {
            return null;
        }
        /** @var array<string, mixed> $redacted */
        $redacted = self::redact($decoded);
        return $redacted;
    }

    public static function hasPayload(?string $beforeJson, ?string $afterJson): bool
    {
        return ($beforeJson !== null && trim($beforeJson) !== '' && trim($beforeJson) !== 'null')
            || ($afterJson !== null && trim($afterJson) !== '' && trim($afterJson) !== 'null');
    }

    /**
     * Computes a sorted list of changed, added, and removed fields between two redacted payloads.
     *
     * @param ?array<string, mixed> $before
     * @param ?array<string, mixed> $after
     * @return list<array{field:string, kind:'added'|'removed'|'changed', before:string, after:string}>
     */
    public static function compute(?array $before, ?array $after): array
    {
        /** @var ?array<string, mixed> $safeBefore */
        $safeBefore = $before !== null ? self::redact($before) : null;
        /** @var ?array<string, mixed> $safeAfter */
        $safeAfter = $after !== null ? self::redact($after) : null;
        $flatBefore = $safeBefore !== null ? self::flatten($safeBefore) : [];
        $flatAfter = $safeAfter !== null ? self::flatten($safeAfter) : [];
        $keys = array_values(array_unique(array_merge(array_keys($flatBefore), array_keys($flatAfter))));
        sort($keys, SORT_STRING);

        $rows = [];
        foreach ($keys as $key) {
            $inBefore = array_key_exists($key, $flatBefore);
            $inAfter = array_key_exists($key, $flatAfter);
            if ($inBefore && $inAfter) {
                $bVal = self::stringify($flatBefore[$key]);
                $aVal = self::stringify($flatAfter[$key]);
                if ($bVal === $aVal) {
                    continue;
                }
                $rows[] = ['field' => $key, 'kind' => 'changed', 'before' => $bVal, 'after' => $aVal];
            } elseif ($inAfter) {
                $rows[] = ['field' => $key, 'kind' => 'added', 'before' => '—', 'after' => self::stringify($flatAfter[$key])];
            } else {
                $rows[] = ['field' => $key, 'kind' => 'removed', 'before' => self::stringify($flatBefore[$key]), 'after' => '—'];
            }
        }
        return $rows;
    }

    /** @return list<array{field:string, kind:'added'|'removed'|'changed', before:string, after:string}> */
    public static function computeFromJson(?string $beforeJson, ?string $afterJson): array
    {
        return self::compute(self::decodeJson($beforeJson), self::decodeJson($afterJson));
    }

    /** Returns pretty-printed redacted JSON, or null if absent/empty. */
    public static function formatPayload(?string $json): ?string
    {
        $decoded = self::decodeJson($json);
        if ($decoded === null) {
            return null;
        }
        $encoded = json_encode($decoded, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
        return is_string($encoded) ? $encoded : null;
    }

    /** Returns a compact redacted change summary string suitable for CSV cells. */
    public static function summarizeForCsv(?string $beforeJson, ?string $afterJson, int $maxLen = 4000): string
    {
        $rows = self::computeFromJson($beforeJson, $afterJson);
        if ($rows === []) {
            return '';
        }
        $parts = [];
        foreach ($rows as $r) {
            $parts[] = match ($r['kind']) {
                'added' => '+' . $r['field'] . '=' . $r['after'],
                'removed' => '-' . $r['field'] . '=' . $r['before'],
                'changed' => $r['field'] . ': ' . $r['before'] . ' -> ' . $r['after'],
            };
        }
        $text = implode('; ', $parts);
        if (mb_strlen($text, 'UTF-8') > $maxLen) {
            return mb_substr($text, 0, max(1, $maxLen - 1), 'UTF-8') . '…';
        }
        return $text;
    }

    /**
     * Flattens nested associative arrays into dot-separated keys while preserving
     * indexed lists as compact JSON strings.
     *
     * @param array<mixed> $data
     * @return array<string, mixed>
     */
    private static function flatten(array $data, string $prefix = '', int $depth = 0): array
    {
        $out = [];
        foreach ($data as $k => $v) {
            $keyStr = (string) $k;
            $full = $prefix === '' ? $keyStr : ($prefix . '.' . $keyStr);
            if (is_array($v) && $v !== [] && !array_is_list($v) && $depth < self::MAX_DEPTH) {
                foreach (self::flatten($v, $full, $depth + 1) as $subK => $subV) {
                    $out[$subK] = $subV;
                }
            } else {
                $out[$full] = $v;
            }
        }
        return $out;
    }

    private static function stringify(mixed $value): string
    {
        if ($value === null) {
            return '—';
        }
        if (is_bool($value)) {
            return $value ? 'true' : 'false';
        }
        if (is_int($value) || is_float($value)) {
            return (string) $value;
        }
        if (is_array($value)) {
            $enc = json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
            $text = is_string($enc) ? $enc : '[]';
        } else {
            $text = (string) $value;
        }
        if ($text === '') {
            return '(empty)';
        }
        if (mb_strlen($text, 'UTF-8') > self::MAX_VALUE_LEN) {
            return mb_substr($text, 0, self::MAX_VALUE_LEN - 1, 'UTF-8') . '…';
        }
        return $text;
    }
}
