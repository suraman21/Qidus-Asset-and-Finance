<?php

declare(strict_types=1);

namespace App\Modules\Assets\Infrastructure\Repositories;

use App\Modules\Assets\Domain\AssetStatusWorkflow;
use PDO;

final class AssetRepository
{
    public const int DEFAULT_PER_PAGE = 25;
    public const int MAX_PER_PAGE = 100;
    public const int MAX_EXPORT_ROWS = 10000;

    public function __construct(private readonly PDO $pdo)
    {
    }

    /**
     * Global register KPI summary across all non-disposed assets (plus disposed count).
     *
     * @return array{
     *     total_active:int,
     *     in_service:int,
     *     under_repair:int,
     *     missing:int,
     *     retired:int,
     *     disposed:int,
     *     total_cost_cents:int,
     *     total_depreciation_cents:int,
     *     total_nbv_cents:int,
     *     category_count:int,
     *     pending_disposals:int
     * }
     */
    public function summary(): array
    {
        $row = $this->pdo->query(
            "SELECT
                SUM(CASE WHEN status <> 'disposed' THEN 1 ELSE 0 END) AS total_active,
                SUM(CASE WHEN status = 'in_service' THEN 1 ELSE 0 END) AS in_service,
                SUM(CASE WHEN status = 'under_repair' THEN 1 ELSE 0 END) AS under_repair,
                SUM(CASE WHEN status = 'missing' THEN 1 ELSE 0 END) AS missing,
                SUM(CASE WHEN status = 'retired' THEN 1 ELSE 0 END) AS retired,
                SUM(CASE WHEN status = 'disposed' THEN 1 ELSE 0 END) AS disposed,
                COALESCE(SUM(CASE WHEN status <> 'disposed' THEN acquisition_cost_cents ELSE 0 END), 0) AS total_cost_cents,
                COALESCE(SUM(CASE WHEN status <> 'disposed' THEN accumulated_depreciation_cents ELSE 0 END), 0) AS total_depreciation_cents,
                COALESCE(SUM(CASE WHEN status <> 'disposed' THEN GREATEST(0, CAST(acquisition_cost_cents AS SIGNED) - CAST(accumulated_depreciation_cents AS SIGNED)) ELSE 0 END), 0) AS total_nbv_cents,
                COUNT(DISTINCT CASE WHEN status <> 'disposed' THEN category_id END) AS category_count
              FROM assets"
        )->fetch(PDO::FETCH_ASSOC) ?: [];

        $pendingDisposals = (int) $this->pdo->query(
            "SELECT COUNT(*) FROM asset_requests WHERE request_type = 'disposal' AND status = 'pending'"
        )->fetchColumn();

        return [
            'total_active' => (int) ($row['total_active'] ?? 0),
            'in_service' => (int) ($row['in_service'] ?? 0),
            'under_repair' => (int) ($row['under_repair'] ?? 0),
            'missing' => (int) ($row['missing'] ?? 0),
            'retired' => (int) ($row['retired'] ?? 0),
            'disposed' => (int) ($row['disposed'] ?? 0),
            'total_cost_cents' => (int) ($row['total_cost_cents'] ?? 0),
            'total_depreciation_cents' => (int) ($row['total_depreciation_cents'] ?? 0),
            'total_nbv_cents' => (int) ($row['total_nbv_cents'] ?? 0),
            'category_count' => (int) ($row['category_count'] ?? 0),
            'pending_disposals' => $pendingDisposals,
        ];
    }

    /**
     * @param array{q?:string, category_id?:int, location_id?:int, status?:string, sort?:string, page?:int, per_page?:int} $filters
     * @return array{
     *     items: list<array<string, mixed>>,
     *     total: int,
     *     page: int,
     *     per_page: int,
     *     total_pages: int,
     *     filtered_cost_cents: int,
     *     filtered_nbv_cents: int,
     *     page_cost_cents: int,
     *     page_nbv_cents: int
     * }
     */
    public function search(array $filters): array
    {
        [$where, $params] = $this->buildWhere($filters);
        $orderBy = $this->buildOrderBy((string) ($filters['sort'] ?? 'number_desc'));

        $perPage = max(5, min(self::MAX_PER_PAGE, (int) ($filters['per_page'] ?? self::DEFAULT_PER_PAGE)));
        $page = max(1, (int) ($filters['page'] ?? 1));

        $countSql = "SELECT
                        COUNT(*) AS cnt,
                        COALESCE(SUM(a.acquisition_cost_cents), 0) AS cost_cents,
                        COALESCE(SUM(GREATEST(0, CAST(a.acquisition_cost_cents AS SIGNED) - CAST(a.accumulated_depreciation_cents AS SIGNED))), 0) AS nbv_cents
                       FROM assets a
                       JOIN asset_categories c ON c.id = a.category_id
                  LEFT JOIN asset_locations l ON l.id = a.location_id
                      {$where}";
        $countStmt = $this->pdo->prepare($countSql);
        $countStmt->execute($params);
        $agg = $countStmt->fetch(PDO::FETCH_ASSOC) ?: ['cnt' => 0, 'cost_cents' => 0, 'nbv_cents' => 0];
        $total = (int) $agg['cnt'];
        $totalPages = max(1, (int) ceil($total / $perPage));
        if ($page > $totalPages) {
            $page = $totalPages;
        }
        $offset = ($page - 1) * $perPage;

        $sql = "SELECT
                    a.id, a.asset_number, a.name, a.brand, a.model, a.serial_number,
                    a.status, a.condition_label, a.custodian_name,
                    a.acquisition_date_ec, a.acquisition_year, a.acquisition_month, a.acquisition_day,
                    a.acquisition_cost_cents, a.accumulated_depreciation_cents,
                    a.residual_value_cents, a.useful_life_months, a.source_reference, a.is_legacy,
                    GREATEST(0, CAST(a.acquisition_cost_cents AS SIGNED) - CAST(a.accumulated_depreciation_cents AS SIGNED)) AS nbv_cents,
                    c.id AS category_id, c.code AS category_code, c.name AS category_name, c.color_index AS category_color,
                    l.id AS location_id, l.code AS location_code, l.name AS location_name
                  FROM assets a
                  JOIN asset_categories c ON c.id = a.category_id
             LEFT JOIN asset_locations l ON l.id = a.location_id
                 {$where}
              ORDER BY {$orderBy}
                 LIMIT :lim OFFSET :off";
        $stmt = $this->pdo->prepare($sql);
        foreach ($params as $k => $v) {
            $stmt->bindValue($k, $v, is_int($v) ? PDO::PARAM_INT : PDO::PARAM_STR);
        }
        $stmt->bindValue(':lim', $perPage, PDO::PARAM_INT);
        $stmt->bindValue(':off', $offset, PDO::PARAM_INT);
        $stmt->execute();

        $items = [];
        $pageCost = 0;
        $pageNbv = 0;
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $normalized = $this->normalizeRow($row);
            $pageCost += $normalized['acquisition_cost_cents'];
            $pageNbv += $normalized['nbv_cents'];
            $items[] = $normalized;
        }

        return [
            'items' => $items,
            'total' => $total,
            'page' => $page,
            'per_page' => $perPage,
            'total_pages' => $totalPages,
            'filtered_cost_cents' => (int) $agg['cost_cents'],
            'filtered_nbv_cents' => (int) $agg['nbv_cents'],
            'page_cost_cents' => $pageCost,
            'page_nbv_cents' => $pageNbv,
        ];
    }

    /**
     * @param array{q?:string, category_id?:int, location_id?:int, status?:string, sort?:string} $filters
     * @return list<array<string, mixed>>
     */
    public function searchForExport(array $filters): array
    {
        [$where, $params] = $this->buildWhere($filters);
        $orderBy = $this->buildOrderBy((string) ($filters['sort'] ?? 'number_asc'));

        $sql = "SELECT
                    a.id, a.asset_number, a.name, a.brand, a.model, a.serial_number, a.supplier_name,
                    a.status, a.condition_label, a.custodian_name,
                    a.acquisition_date_ec, a.warranty_expiry_ec, a.depreciation_method,
                    a.acquisition_cost_cents, a.accumulated_depreciation_cents,
                    a.residual_value_cents, a.useful_life_months, a.source_type, a.source_reference, a.is_legacy,
                    GREATEST(0, CAST(a.acquisition_cost_cents AS SIGNED) - CAST(a.accumulated_depreciation_cents AS SIGNED)) AS nbv_cents,
                    c.id AS category_id, c.code AS category_code, c.name AS category_name, c.color_index AS category_color,
                    l.id AS location_id, l.code AS location_code, l.name AS location_name
                  FROM assets a
                  JOIN asset_categories c ON c.id = a.category_id
             LEFT JOIN asset_locations l ON l.id = a.location_id
                 {$where}
              ORDER BY {$orderBy}
                 LIMIT " . self::MAX_EXPORT_ROWS;
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        $out = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $out[] = $this->normalizeRow($row);
        }
        return $out;
    }

    /** @return ?array<string, mixed> */
    public function findById(int $id): ?array
    {
        $stmt = $this->pdo->prepare(
            "SELECT
                a.*,
                GREATEST(0, CAST(a.acquisition_cost_cents AS SIGNED) - CAST(a.accumulated_depreciation_cents AS SIGNED)) AS nbv_cents,
                c.code AS category_code, c.name AS category_name, c.color_index AS category_color,
                l.code AS location_code, l.name AS location_name, l.location_type AS location_type,
                u.display_name AS created_by_name
               FROM assets a
               JOIN asset_categories c ON c.id = a.category_id
          LEFT JOIN asset_locations l ON l.id = a.location_id
          LEFT JOIN users u ON u.id = a.created_by
              WHERE a.id = :id
              LIMIT 1"
        );
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!is_array($row)) {
            return null;
        }
        return $this->normalizeRow($row);
    }

    /** @return list<array<string, mixed>> */
    public function findEvents(int $assetId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT id, event_type, title, reference_code, actor_name, amount_cents, occurred_at
               FROM asset_events
              WHERE asset_id = :id
              ORDER BY occurred_at DESC, id DESC
              LIMIT 100'
        );
        $stmt->execute([':id' => $assetId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /** @return list<array<string, mixed>> */
    public function findRequests(int $assetId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT id, request_type, reference_code, title, summary, reason, disposal_method,
                    status, stage_label, amount_cents, requested_by_name, submitted_at, decided_at
               FROM asset_requests
              WHERE asset_id = :id
              ORDER BY submitted_at DESC, id DESC
              LIMIT 50'
        );
        $stmt->execute([':id' => $assetId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /** @return list<array<string, mixed>> */
    public function findAuditTrail(int $assetId): array
    {
        $stmt = $this->pdo->prepare(
            "SELECT id, actor_name, operation, entity_code, summary, outcome, source, occurred_at
               FROM business_audit_events
              WHERE entity_type = 'asset' AND entity_id = :id
              ORDER BY occurred_at DESC, id DESC
              LIMIT 100"
        );
        $stmt->execute([':id' => $assetId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function hasPendingDisposal(int $assetId): bool
    {
        $stmt = $this->pdo->prepare(
            "SELECT COUNT(*) FROM asset_requests
              WHERE asset_id = :id AND request_type = 'disposal' AND status = 'pending'"
        );
        $stmt->execute([':id' => $assetId]);
        return (int) $stmt->fetchColumn() > 0;
    }

    /** @param array<string, mixed> $filters
     *  @return array{0:string, 1:array<string, int|string>} */
    private function buildWhere(array $filters): array
    {
        $conditions = [];
        $params = [];

        $status = (string) ($filters['status'] ?? '');
        if ($status === '' || $status === 'active') {
            $conditions[] = "a.status <> 'disposed'";
        } elseif ($status === 'all') {
            // Include disposed records too.
        } elseif (in_array($status, AssetStatusWorkflow::STATUSES, true)) {
            $conditions[] = 'a.status = :status';
            $params[':status'] = $status;
        } else {
            $conditions[] = "a.status <> 'disposed'";
        }

        $categoryId = (int) ($filters['category_id'] ?? 0);
        if ($categoryId > 0) {
            $conditions[] = 'a.category_id = :category_id';
            $params[':category_id'] = $categoryId;
        }

        $locationId = (int) ($filters['location_id'] ?? 0);
        if ($locationId > 0) {
            $conditions[] = 'a.location_id = :location_id';
            $params[':location_id'] = $locationId;
        }

        $q = trim((string) ($filters['q'] ?? ''));
        if ($q !== '') {
            $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $q) . '%';
            $conditions[] = "(a.asset_number LIKE :q1 OR a.name LIKE :q2 OR COALESCE(a.serial_number, '') LIKE :q3 OR COALESCE(a.custodian_name, '') LIKE :q4 OR COALESCE(a.model, '') LIKE :q5 OR COALESCE(a.brand, '') LIKE :q6)";
            $params[':q1'] = $like;
            $params[':q2'] = $like;
            $params[':q3'] = $like;
            $params[':q4'] = $like;
            $params[':q5'] = $like;
            $params[':q6'] = $like;
        }

        return [$conditions !== [] ? 'WHERE ' . implode(' AND ', $conditions) : '', $params];
    }

    private function buildOrderBy(string $sort): string
    {
        return match ($sort) {
            'number_asc' => 'a.asset_number ASC',
            'name_asc' => 'a.name ASC',
            'cost_desc' => 'a.acquisition_cost_cents DESC, a.id DESC',
            'cost_asc' => 'a.acquisition_cost_cents ASC, a.id DESC',
            'nbv_desc' => 'nbv_cents DESC, a.id DESC',
            'nbv_asc' => 'nbv_cents ASC, a.id DESC',
            'acquired_desc' => 'a.acquisition_year DESC, a.acquisition_month DESC, a.acquisition_day DESC, a.id DESC',
            'acquired_asc' => 'a.acquisition_year ASC, a.acquisition_month ASC, a.acquisition_day ASC, a.id ASC',
            default => 'a.id DESC',
        };
    }

    /** @param array<string, mixed> $row
     *  @return array<string, mixed> */
    private function normalizeRow(array $row): array
    {
        $row['id'] = (int) $row['id'];
        $row['category_id'] = (int) $row['category_id'];
        $row['category_color'] = (int) ($row['category_color'] ?? 0);
        $row['location_id'] = $row['location_id'] !== null ? (int) $row['location_id'] : null;
        $row['acquisition_cost_cents'] = (int) $row['acquisition_cost_cents'];
        $row['accumulated_depreciation_cents'] = (int) $row['accumulated_depreciation_cents'];
        $row['residual_value_cents'] = (int) $row['residual_value_cents'];
        $row['useful_life_months'] = $row['useful_life_months'] !== null ? (int) $row['useful_life_months'] : null;
        $row['nbv_cents'] = (int) $row['nbv_cents'];
        $row['is_legacy'] = (int) ($row['is_legacy'] ?? 0) === 1;
        return $row;
    }
}
