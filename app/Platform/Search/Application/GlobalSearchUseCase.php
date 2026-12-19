<?php

declare(strict_types=1);

namespace App\Platform\Search\Application;

use App\Platform\Search\Domain\AmharicNormalizer;
use App\Platform\Search\Domain\SearchCatalog;
use App\Platform\Search\Domain\SearchEngineInterface;
use App\Platform\Search\Domain\SearchQuery;
use App\Platform\Search\Domain\SearchResult;
use App\Platform\Search\Domain\TextNormalizerInterface;

/**
 * Shared application use case for Amharic-normalized, RBAC-scoped global search.
 * Designed for reuse by both the web controller (`/asset/search`) and the
 * upcoming `/api/v1/search` JSON endpoint (Track D PR #30).
 */
final class GlobalSearchUseCase
{
    public const int DEFAULT_PER_PAGE = 20;

    public function __construct(
        private readonly TextNormalizerInterface $normalizer,
        private readonly SearchEngineInterface $engine,
        private readonly SearchIndexer $indexer,
    ) {
    }

    /**
     * @param callable(string, string): bool $allows
     */
    public function execute(
        string $rawQuery,
        ?string $rawModule,
        ?string $rawEntityType,
        int $page,
        callable $allows,
        int $perPage = self::DEFAULT_PER_PAGE,
    ): SearchResult {
        $trimmed = trim($rawQuery);
        if (mb_strlen($trimmed, 'UTF-8') > AmharicNormalizer::MAX_QUERY_LENGTH) {
            $trimmed = trim(mb_substr($trimmed, 0, AmharicNormalizer::MAX_QUERY_LENGTH, 'UTF-8'));
        }

        $qr = $this->normalizer->stripQrEnvelope($trimmed);
        $effective = $qr['query'];
        $strippedQrType = $qr['type'];

        $authorizedTypes = SearchCatalog::authorizedTypes($allows);
        $authorizedModules = SearchCatalog::authorizedModules($authorizedTypes);

        $module = ($rawModule !== null && SearchCatalog::isValidModule($rawModule) && in_array($rawModule, $authorizedModules, true))
            ? $rawModule
            : null;
        $entityType = ($rawEntityType !== null && SearchCatalog::isValidType($rawEntityType) && in_array($rawEntityType, $authorizedTypes, true))
            ? $rawEntityType
            : null;

        // If a QR envelope was scanned and the user picked no explicit filter, keep all
        // authorized types visible while boosting the scanned entity type in ranking.
        $normalizedQuery = $this->normalizer->normalize($effective);
        $normalizedCode = $this->normalizer->normalizeCode($effective);
        $compactCode = $this->normalizer->compactCode($effective);
        $tokens = $this->normalizer->tokenize($effective, AmharicNormalizer::DEFAULT_MAX_TOKENS);
        $hasEthiopic = $this->normalizer->containsEthiopic($effective);

        $query = new SearchQuery(
            rawQuery: $trimmed,
            effectiveQuery: $effective,
            normalizedQuery: $normalizedQuery,
            normalizedCode: $normalizedCode,
            compactCode: $compactCode,
            tokens: $tokens,
            strippedQrType: $strippedQrType,
            module: $entityType !== null ? null : $module,
            entityType: $entityType,
            page: max(1, $page),
            perPage: max(1, min(50, $perPage)),
            hasEthiopic: $hasEthiopic,
        );

        if ($authorizedTypes === [] || $query->isEmpty()) {
            return new SearchResult(
                query: $query,
                hits: [],
                total: 0,
                totalFiltered: 0,
                totalPages: 0,
                countsByType: [],
                countsByModule: [],
                authorizedTypes: $authorizedTypes,
                engineName: $this->engine->name(),
            );
        }

        // Keep only the caller's authorized types fresh before querying.
        $this->indexer->syncIfStale($authorizedTypes);

        return $this->engine->search($query, $allows);
    }

    public function normalizer(): TextNormalizerInterface
    {
        return $this->normalizer;
    }
}
