<?php

declare(strict_types=1);

namespace App\Platform\Search\Domain;

/** Immutable representation of a single authorized global search hit. */
final readonly class SearchHit
{
    public function __construct(
        public string $entityType,
        public int $entityId,
        public string $module,
        public string $permissionResource,
        public string $permissionAction,
        public ?string $secondaryResource,
        public ?string $secondaryAction,
        public string $code,
        public string $title,
        public string $subtitle,
        public string $statusBadge,
        public string $urlPath,
        public string $sourceUpdatedAt,
        public int $score,
    ) {
    }
}
