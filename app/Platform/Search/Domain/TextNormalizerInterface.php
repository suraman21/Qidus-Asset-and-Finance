<?php

declare(strict_types=1);

namespace App\Platform\Search\Domain;

/**
 * Contract for Amharic/English search text normalization and tokenization.
 *
 * Isolates normalization behind an interface so the exact SSMS tokenizer
 * (OD-17, AC-16) can be swapped in once its source and license are verified
 * without changing callers, controllers, or stored-index consumers.
 */
interface TextNormalizerInterface
{
    /** Produces lowercase, homophone-folded, whitespace-collapsed searchable text. */
    public function normalize(string $text): string;

    /** Produces a normalized, punctuation-preserving identifier (e.g. `AST-000001` -> `ast-000001`). */
    public function normalizeCode(string $code): string;

    /** Produces a punctuation-stripped identifier (e.g. `AST-000001` -> `ast000001`). */
    public function compactCode(string $code): string;

    /**
     * Splits normalized text into deduplicated search tokens, preserving order.
     *
     * @return list<string>
     */
    public function tokenize(string $text, int $maxTokens = 8): array;

    /**
     * Folds a single UTF-8 codepoint for 1-to-1 highlight alignment.
     * Returns `''` for dropped combining/zero-width characters, `' '` for
     * punctuation/separators, or the single folded character otherwise.
     */
    public function foldChar(string $char): string;

    /** Returns true when the string contains any Ethiopic (Ge'ez/Amharic) codepoint. */
    public function containsEthiopic(string $text): bool;

    /**
     * Strips an opaque `QIDUS:<TYPE>:<CODE>` QR envelope if present.
     *
     * @return array{query: string, type: ?string}
     */
    public function stripQrEnvelope(string $raw): array;
}
