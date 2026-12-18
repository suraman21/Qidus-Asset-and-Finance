<?php

declare(strict_types=1);

namespace App\Platform\Reports\Domain;

/**
 * Immutable formatted report execution payload shared by preview, print, and CSV export.
 */
final readonly class ReportResult
{
    /**
     * @param list<array{key:string, label_key:string, align:string}> $columns
     * @param list<array<string, array{text:string, kind:string, href:?string, tone:?string}>> $rows
     * @param list<array{label_key:string, value:string, sub_key:?string, hero:bool}> $kpis
     * @param list<list<string|int|float|bool|null>> $csvRows
     * @param list<array{label_key:string, value:string}> $activeFilters
     * @param array<string, string> $errors
     */
    public function __construct(
        public array $columns,
        public array $rows,
        public array $kpis,
        public array $csvRows,
        public array $activeFilters,
        public array $errors,
        public int $total,
        public int $page,
        public int $perPage,
        public int $totalPages,
        public bool $truncated,
    ) {
    }

    public function firstError(): ?string
    {
        foreach ($this->errors as $msg) {
            return $msg;
        }
        return null;
    }
}
