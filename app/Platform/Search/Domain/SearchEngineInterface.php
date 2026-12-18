<?php

declare(strict_types=1);

namespace App\Platform\Search\Domain;

/**
 * Pluggable search backend contract (Architecture Baseline §3.4, §6.2, OD-17).
 *
 * Implementations MUST enforce caller authorization via `$allows` on BOTH the
 * result list and any facet/type counts, including secondary parent-entity view
 * checks on polymorphic records (AC-19).
 */
interface SearchEngineInterface
{
    public function name(): string;

    /**
     * @param callable(string, string): bool $allows
     */
    public function search(SearchQuery $query, callable $allows): SearchResult;
}
