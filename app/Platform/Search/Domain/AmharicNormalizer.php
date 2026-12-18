<?php

declare(strict_types=1);

namespace App\Platform\Search\Domain;

/**
 * Standard Amharic (Ethiopic / Ge'ez) + English search normalizer (AC-16).
 *
 * Applies idempotent, 1-to-1 Ethiopic homophone folding across standard Amharic
 * spelling equivalence classes:
 *   - ሀ-series: ሐ/ኀ/ኸ -> ሀ (all 7 orders), plus 4th-order ሃ/ሓ/ኃ/ኻ -> ሀ
 *   - Labialized ሀ: ሗ/ዃ -> ኋ, ዀ/ዂ/ዄ/ዅ -> ኈ/ኊ/ኌ/ኍ
 *   - ሰ-series: ሠ -> ሰ (all 7 orders), plus ሧ -> ሷ
 *   - አ-series: ዐ -> አ (all 7 orders), plus 4th-order ኣ/ዓ and ኧ -> አ
 *   - ጸ-series: ፀ -> ጸ (all 7 orders), plus ፇ -> ጿ
 *   - Strips Ethiopic combining gemination/vowel marks (U+135D..U+135F) and
 *     zero-width/soft-hyphen characters (U+200B..U+200D, U+FEFF, U+00AD).
 *   - Normalizes Ethiopic punctuation (፠ ፡ ። ፣ ፤ ፥ ፦ ፧ ፨) and ASCII punctuation
 *     to single spaces for token matching, and folds Latin letters to lowercase.
 *   - Strips opaque Qidus QR payload envelopes (`QIDUS:ASSET:`, `QIDUS:CUSTODY:`,
 *     `QIDUS:ITEM:`, `QIDUS:LOCATION:`) when pasted/scanned into search.
 *
 * Open decision OD-17 note: when the existing SSMS TNTSearch tokenizer source is
 * provided and verified, compare its mapping against `HOMOPHONE_MAP` or supply
 * a dedicated `TextNormalizerInterface` implementation.
 */
final class AmharicNormalizer implements TextNormalizerInterface
{
    public const int MAX_QUERY_LENGTH = 120;
    public const int DEFAULT_MAX_TOKENS = 8;

    /** @var array<string, string> Strictly idempotent 1-to-1 Ethiopic homophone folding table (53 entries). */
    private const array HOMOPHONE_MAP = [
        // 4th-order ሃ -> ሀ
        'ሃ' => 'ሀ',
        // ሐ-series (U+1210..U+1216) -> ሀ-series (with ሓ -> ሀ)
        'ሐ' => 'ሀ', 'ሑ' => 'ሁ', 'ሒ' => 'ሂ', 'ሓ' => 'ሀ', 'ሔ' => 'ሄ', 'ሕ' => 'ህ', 'ሖ' => 'ሆ',
        // ኀ-series (U+1280..U+1286) -> ሀ-series (with ኃ -> ሀ)
        'ኀ' => 'ሀ', 'ኁ' => 'ሁ', 'ኂ' => 'ሂ', 'ኃ' => 'ሀ', 'ኄ' => 'ሄ', 'ኅ' => 'ህ', 'ኆ' => 'ሆ',
        // ኸ-series (U+12B8..U+12BE) -> ሀ-series (with ኻ -> ሀ)
        'ኸ' => 'ሀ', 'ኹ' => 'ሁ', 'ኺ' => 'ሂ', 'ኻ' => 'ሀ', 'ኼ' => 'ሄ', 'ኽ' => 'ህ', 'ኾ' => 'ሆ',
        // Labialized ሀ/ሐ/ኀ/ኸ
        'ሗ' => 'ኋ', 'ዃ' => 'ኋ',
        'ዀ' => 'ኈ', 'ዂ' => 'ኊ', 'ዄ' => 'ኌ', 'ዅ' => 'ኍ',
        // ሠ-series (U+1220..U+1226) -> ሰ-series + ሧ -> ሷ
        'ሠ' => 'ሰ', 'ሡ' => 'ሱ', 'ሢ' => 'ሲ', 'ሣ' => 'ሳ', 'ሤ' => 'ሴ', 'ሥ' => 'ስ', 'ሦ' => 'ሶ',
        'ሧ' => 'ሷ',
        // 4th-order ኣ and 8th-order ኧ -> አ
        'ኣ' => 'አ', 'ኧ' => 'አ',
        // ዐ-series (U+12D0..U+12D6) -> አ-series (with ዓ -> አ)
        'ዐ' => 'አ', 'ዑ' => 'ኡ', 'ዒ' => 'ኢ', 'ዓ' => 'አ', 'ዔ' => 'ኤ', 'ዕ' => 'እ', 'ዖ' => 'ኦ',
        // ፀ-series (U+1340..U+1346) -> ጸ-series + ፇ -> ጿ
        'ፀ' => 'ጸ', 'ፁ' => 'ጹ', 'ፂ' => 'ጺ', 'ፃ' => 'ጻ', 'ፄ' => 'ጼ', 'ፅ' => 'ጽ', 'ፆ' => 'ጾ',
        'ፇ' => 'ጿ',
    ];

    /** @var array<string, string> */
    private const array QR_TYPE_MAP = [
        'ASSET' => SearchCatalog::TYPE_ASSET,
        'CUSTODY' => SearchCatalog::TYPE_CUSTODY,
        'ITEM' => SearchCatalog::TYPE_INVENTORY_ITEM,
        'INVENTORY' => SearchCatalog::TYPE_INVENTORY_ITEM,
        'LOCATION' => SearchCatalog::TYPE_LOCATION,
    ];

    public function normalize(string $text): string
    {
        $clean = $this->preClean($text);
        if ($clean === '') {
            return '';
        }
        $clean = strtr($clean, self::HOMOPHONE_MAP);
        $clean = mb_strtolower($clean, 'UTF-8');
        $clean = preg_replace('/[^\p{L}\p{N}]+/u', ' ', $clean) ?? $clean;
        return trim($clean);
    }

    public function normalizeCode(string $code): string
    {
        $clean = $this->preClean($code);
        if ($clean === '') {
            return '';
        }
        $clean = strtr($clean, self::HOMOPHONE_MAP);
        $clean = mb_strtolower($clean, 'UTF-8');
        $clean = preg_replace('/\s+/u', '', $clean) ?? $clean;
        return mb_substr($clean, 0, 240, 'UTF-8');
    }

    public function compactCode(string $code): string
    {
        $normalized = $this->normalizeCode($code);
        if ($normalized === '') {
            return '';
        }
        $compact = preg_replace('/[^\p{L}\p{N}]+/u', '', $normalized) ?? $normalized;
        return mb_substr($compact, 0, 240, 'UTF-8');
    }

    public function tokenize(string $text, int $maxTokens = self::DEFAULT_MAX_TOKENS): array
    {
        $normalized = $this->normalize($text);
        if ($normalized === '') {
            return [];
        }
        $parts = preg_split('/\s+/u', $normalized, -1, PREG_SPLIT_NO_EMPTY);
        if (!is_array($parts)) {
            return [];
        }
        $limit = max(1, min(16, $maxTokens));
        $tokens = [];
        $seen = [];
        foreach ($parts as $part) {
            if ($part === '' || isset($seen[$part])) {
                continue;
            }
            $seen[$part] = true;
            $tokens[] = $part;
            if (count($tokens) >= $limit) {
                break;
            }
        }
        return $tokens;
    }

    public function foldChar(string $char): string
    {
        if ($char === '') {
            return '';
        }
        if (preg_match('/\A[\x{135D}-\x{135F}\x{200B}-\x{200D}\x{FEFF}\x{00AD}\x{0300}-\x{036F}]\z/u', $char) === 1) {
            return '';
        }
        if (isset(self::HOMOPHONE_MAP[$char])) {
            return self::HOMOPHONE_MAP[$char];
        }
        if (preg_match('/\A[\p{L}\p{N}]\z/u', $char) === 1) {
            return mb_strtolower($char, 'UTF-8');
        }
        return ' ';
    }

    public function containsEthiopic(string $text): bool
    {
        return $text !== '' && preg_match('/\p{Ethiopic}/u', $text) === 1;
    }

    public function stripQrEnvelope(string $raw): array
    {
        $trimmed = trim($raw);
        if (preg_match('/\AQIDUS:([A-Z_]{2,20}):(.+)\z/iu', $trimmed, $m) === 1) {
            $kind = strtoupper($m[1]);
            $inner = trim($m[2]);
            if (isset(self::QR_TYPE_MAP[$kind]) && $inner !== '') {
                return ['query' => $inner, 'type' => self::QR_TYPE_MAP[$kind]];
            }
        }
        return ['query' => $trimmed, 'type' => null];
    }

    private function preClean(string $text): string
    {
        if ($text === '') {
            return '';
        }
        if (class_exists(\Normalizer::class)) {
            $nfc = \Normalizer::normalize($text, \Normalizer::FORM_C);
            if (is_string($nfc)) {
                $text = $nfc;
            }
        }
        // Strip Ethiopic combining marks (U+135D..U+135F), zero-width chars, soft hyphen, control chars.
        $text = preg_replace('/[\x{135D}-\x{135F}\x{200B}-\x{200D}\x{FEFF}\x{00AD}]+/u', '', $text) ?? $text;
        $text = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]+/u', ' ', $text) ?? $text;
        // Strip Latin combining diacritical marks after checking NFD-to-ASCII for simple accents.
        $text = preg_replace('/[\x{1360}-\x{1368}]+/u', ' ', $text) ?? $text;
        return trim($text);
    }
}
