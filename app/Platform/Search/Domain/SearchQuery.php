<?php

declare(strict_types=1);

namespace App\Platform\Search\Domain;

/** Immutable, normalized global search query DTO. */
final readonly class SearchQuery
{
    /** @param list<string> $tokens */
    public function __construct(
        public string $rawQuery,
        public string $effectiveQuery,
        public string $normalizedQuery,
        public string $normalizedCode,
        public string $compactCode,
        public array $tokens,
        public ?string $strippedQrType,
        public ?string $module,
        public ?string $entityType,
        public int $page,
        public int $perPage,
        public bool $hasEthiopic,
    ) {
    }

    public function isEmpty(): bool
    {
        return $this->tokens === [] && $this->normalizedCode === '';
    }
}
