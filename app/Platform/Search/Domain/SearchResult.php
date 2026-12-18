<?php

declare(strict_types=1);

namespace App\Platform\Search\Domain;

/** Immutable result envelope returned by a `SearchEngineInterface` implementation. */
final readonly class SearchResult
{
    /**
     * @param list<SearchHit> $hits
     * @param array<string, int> $countsByType Counts strictly over authorized matching rows
     * @param array<string, int> $countsByModule Counts strictly over authorized matching rows
     * @param list<string> $authorizedTypes
     */
    public function __construct(
        public SearchQuery $query,
        public array $hits,
        public int $total,
        public int $totalFiltered,
        public int $totalPages,
        public array $countsByType,
        public array $countsByModule,
        public array $authorizedTypes,
        public string $engineName,
    ) {
    }
}
