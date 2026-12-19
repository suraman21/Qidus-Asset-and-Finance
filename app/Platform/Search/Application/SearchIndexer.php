<?php

declare(strict_types=1);

namespace App\Platform\Search\Application;

use App\Platform\Search\Domain\SearchCatalog;
use App\Platform\Search\Infrastructure\SearchIndexRepository;
use App\Platform\Search\Infrastructure\SearchSourceExtractor;
use InvalidArgumentException;

/**
 * Coordinates full rebuilds, watermark-driven incremental syncs, and single-entity
 * refreshes for the shared global search index.
 */
final class SearchIndexer
{
    public function __construct(
        private readonly SearchSourceExtractor $extractor,
        private readonly SearchIndexRepository $repository,
    ) {
    }

    /**
     * Rebuilds all searchable entity types (or a single validated `$onlyType`).
     *
     * @return array<string, int> Map of `entity_type => indexed_row_count`
     */
    public function rebuildAll(?string $onlyType = null): array
    {
        if ($onlyType !== null) {
            if (!SearchCatalog::isValidType($onlyType)) {
                throw new InvalidArgumentException(sprintf('Unknown search entity type "%s".', $onlyType));
            }
            $types = [$onlyType];
        } else {
            $types = SearchCatalog::allTypes();
        }

        $counts = [];
        foreach ($types as $type) {
            $watermark = $this->extractor->watermark($type);
            if ($watermark === null) {
                continue;
            }
            $records = $this->extractor->extract($type);
            $counts[$type] = $this->repository->replaceType($type, $records, $watermark);
        }
        return $counts;
    }

    /**
     * Refreshes only those entity types whose source `(count, max_id, max_stamp)`
     * watermark differs from `search_index_state`.
     *
     * @param list<string> $entityTypes
     * @return array<string, int> Types actually refreshed and their indexed row counts
     */
    public function syncIfStale(array $entityTypes): array
    {
        $states = $this->repository->loadAllStates();
        $refreshed = [];
        foreach ($entityTypes as $type) {
            if (!SearchCatalog::isValidType($type)) {
                continue;
            }
            $current = $this->extractor->watermark($type);
            if ($current === null) {
                continue;
            }
            $prev = $states[$type] ?? null;
            if (
                $prev !== null
                && $prev['count'] === $current['count']
                && $prev['max_id'] === $current['max_id']
                && $prev['max_stamp'] === $current['max_stamp']
            ) {
                continue;
            }
            $records = $this->extractor->extract($type);
            $refreshed[$type] = $this->repository->replaceType($type, $records, $current);
        }
        return $refreshed;
    }

    /** Re-indexes a single entity row, or removes it if deleted/soft-deleted. */
    public function syncEntity(string $entityType, int $entityId): bool
    {
        if (!SearchCatalog::isValidType($entityType) || $entityId <= 0) {
            return false;
        }
        $rows = $this->extractor->extract($entityType, $entityId);
        if ($rows === []) {
            $this->repository->deleteOne($entityType, $entityId);
            return false;
        }
        $this->repository->upsertOne($rows[0]);
        return true;
    }

    public function deleteEntity(string $entityType, int $entityId): void
    {
        if (!SearchCatalog::isValidType($entityType) || $entityId <= 0) {
            return;
        }
        $this->repository->deleteOne($entityType, $entityId);
    }
}
