<?php

declare(strict_types=1);

namespace App\Platform\Search\Domain;

/**
 * XSS-safe, Amharic homophone-aware server-side match highlighter.
 *
 * Maps each normalized character back to its exact original UTF-8 codepoint
 * index via `TextNormalizerInterface::foldChar()` so searching `ፅህፈት` safely
 * highlights `ጽሕፈት` in `<mark>` tags without altering or unescaping the text.
 */
final class SearchHighlighter
{
    /**
     * @param list<string> $normalizedTokens
     */
    public static function highlight(string $raw, array $normalizedTokens, TextNormalizerInterface $normalizer): string
    {
        if ($raw === '') {
            return '';
        }
        $tokens = [];
        foreach ($normalizedTokens as $tok) {
            $t = trim($tok);
            if ($t !== '') {
                $tokens[] = $t;
            }
        }
        if ($tokens === []) {
            return self::escape($raw);
        }

        // Longest tokens first so adjacent/nested matches merge cleanly.
        usort($tokens, static fn (string $a, string $b): int => mb_strlen($b, 'UTF-8') <=> mb_strlen($a, 'UTF-8'));

        $origChars = preg_split('//u', $raw, -1, PREG_SPLIT_NO_EMPTY);
        if (!is_array($origChars) || $origChars === []) {
            return self::escape($raw);
        }

        $foldedChars = [];
        /** @var list<int> $origIndex */
        $origIndex = [];
        $count = count($origChars);
        for ($i = 0; $i < $count; $i++) {
            $folded = $normalizer->foldChar($origChars[$i]);
            if ($folded === '') {
                continue;
            }
            $foldedChars[] = $folded;
            $origIndex[] = $i;
        }
        if ($foldedChars === []) {
            return self::escape($raw);
        }

        $foldedStr = implode('', $foldedChars);
        $foldedLen = count($foldedChars);

        /** @var list<array{0:int, 1:int}> $spans Inclusive original-char spans */
        $spans = [];
        foreach ($tokens as $tok) {
            $tokLen = mb_strlen($tok, 'UTF-8');
            if ($tokLen === 0 || $tokLen > $foldedLen) {
                continue;
            }
            $offset = 0;
            while ($offset <= $foldedLen - $tokLen) {
                $pos = mb_strpos($foldedStr, $tok, $offset, 'UTF-8');
                if ($pos === false) {
                    break;
                }
                $startOrig = $origIndex[$pos] ?? null;
                $endOrig = $origIndex[$pos + $tokLen - 1] ?? null;
                if ($startOrig !== null && $endOrig !== null) {
                    // Extend over immediately trailing dropped combining marks (e.g. Ethiopic gemination).
                    while ($endOrig + 1 < $count && $normalizer->foldChar($origChars[$endOrig + 1]) === '') {
                        $endOrig++;
                    }
                    $spans[] = [$startOrig, $endOrig];
                }
                $offset = $pos + $tokLen;
                if (count($spans) >= 48) {
                    break 2;
                }
            }
        }

        if ($spans === []) {
            return self::escape($raw);
        }

        usort($spans, static fn (array $a, array $b): int => $a[0] !== $b[0] ? $a[0] <=> $b[0] : $a[1] <=> $b[1]);
        /** @var list<array{0:int, 1:int}> $merged */
        $merged = [];
        foreach ($spans as $span) {
            $lastIdx = count($merged) - 1;
            if ($lastIdx >= 0 && $span[0] <= $merged[$lastIdx][1] + 1) {
                $merged[$lastIdx][1] = max($merged[$lastIdx][1], $span[1]);
            } else {
                $merged[] = $span;
            }
        }

        $out = '';
        $cursor = 0;
        foreach ($merged as [$start, $end]) {
            if ($start > $cursor) {
                $out .= self::escape(implode('', array_slice($origChars, $cursor, $start - $cursor)));
            }
            $out .= '<mark>' . self::escape(implode('', array_slice($origChars, $start, $end - $start + 1))) . '</mark>';
            $cursor = $end + 1;
        }
        if ($cursor < $count) {
            $out .= self::escape(implode('', array_slice($origChars, $cursor)));
        }
        return $out;
    }

    private static function escape(string $text): string
    {
        return htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
