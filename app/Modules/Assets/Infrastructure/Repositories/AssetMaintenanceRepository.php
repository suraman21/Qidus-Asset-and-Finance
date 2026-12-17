<?php

declare(strict_types=1);

namespace App\Modules\Assets\Infrastructure\Repositories;

use App\Modules\Assets\Domain\MaintenanceWorkflow;
use PDO;

final class AssetMaintenanceRepository
{
    public const int DEFAULT_PER_PAGE = 25;
    public const int MAX_PER_PAGE = 100;

    public function __construct(private readonly PDO $pdo)
    {
    }

    /**
     * @return array{total:int, open:int, reported:int, approved:int, in_progress:int, waiting_for_parts:int, completed:int, cancelled:int, critical_open:int, total_actual_cost_cents:int, total_estimated_open_cents:int}
     */
    public function summary(): array
    {
        $row = $this->pdo->query(
            "SELECT
                COUNT(*) AS total,
                COALESCE(SUM(CASE WHEN status IN ('reported','approved','in_progress','waiting_for_parts') THEN 1 ELSE 0 END), 0) AS open_cnt,
                COALESCE(SUM(CASE WHEN status = 'reported' THEN 1 ELSE 0 END), 0) AS reported,
                COALESCE(SUM(CASE WHEN status = 'approved' THEN 1 ELSE 0 END), 0) AS approved,
                COALESCE(SUM(CASE WHEN status = 'in_progress' THEN 1 ELSE 0 END), 0) AS in_progress,
                COALESCE(SUM(CASE WHEN status = 'waiting_for_parts' THEN 1 ELSE 0 END), 0) AS waiting_for_parts,
                COALESCE(SUM(CASE WHEN status = 'completed' THEN 1 ELSE 0 END), 0) AS completed,
                COALESCE(SUM(CASE WHEN status = 'cancelled' THEN 1 ELSE 0 END), 0) AS cancelled,
                COALESCE(SUM(CASE WHEN status IN ('reported','approved','in_progress','waiting_for_parts') AND priority = 'critical' THEN 1 ELSE 0 END), 0) AS critical_open,
                COALESCE(SUM(CASE WHEN status = 'completed' THEN COALESCE(actual_cost_cents, 0) ELSE 0 END), 0) AS total_actual_cost_cents,
                COALESCE(SUM(CASE WHEN status IN ('reported','approved','in_progress','waiting_for_parts') THEN COALESCE(estimated_cost_cents, 0) ELSE 0 END), 0) AS total_estimated_open_cents
               FROM asset_maintenance_records"
        )->fetch(PDO::FETCH_ASSOC) ?: [];

        return [
            'total' => (int) ($row['total'] ?? 0),
            'open' => (int) ($row['open_cnt'] ?? 0),
            'reported' => (int) ($row['reported'] ?? 0),
            'approved' => (int) ($row['approved'] ?? 0),
            'in_progress' => (int) ($row['in_progress'] ?? 0),
            'waiting_for_parts' => (int) ($row['waiting_for_parts'] ?? 0),
            'completed' => (int) ($row['completed'] ?? 0),
            'cancelled' => (int) ($row['cancelled'] ?? 0),
            'critical_open' => (int) ($row['critical_open'] ?? 0),
            'total_actual_cost_cents' => (int) ($row['total_actual_cost_cents'] ?? 0),
            'total_estimated_open_cents' => (int) ($row['total_estimated_open_cents'] ?? 0),
        ];
    }

    /**
     * @param array{q?:string, status?:string, priority?:string, asset_id?:int, page?:int, per_page?:int} $filters
     * @return array{items:list<array<string, mixed>>, total:int, page:int, per_page:int, total_pages:int}
     */
    public function search(array $filters): array
    {
        $conditions = [];
        $params = [];

        $status = (string) ($filters['status'] ?? '');
        if ($status === 'open') {
            $conditions[] = "m.status IN ('reported','approved','in_progress','waiting_for_parts')";
        } elseif (in_array($status, MaintenanceWorkflow::STATUSES, true)) {
            $conditions[] = 'm.status = :status';
            $params[':status'] = $status;
        }

        $priority = (string) ($filters['priority'] ?? '');
        if (in_array($priority, MaintenanceWorkflow::PRIORITIES, true)) {
            $conditions[] = 'm.priority = :priority';
            $params[':priority'] = $priority;
        }

        $assetId = (int) ($filters['asset_id'] ?? 0);
        if ($assetId > 0) {
            $conditions[] = 'm.asset_id = :asset_id';
            $params[':asset_id'] = $assetId;
        }

        $q = trim((string) ($filters['q'] ?? ''));
        if ($q !== '') {
            $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $q) . '%';
            $conditions[] = "(m.reference_code LIKE :q1 OR a.asset_number LIKE :q2 OR a.name LIKE :q3 OR m.title LIKE :q4 OR COALESCE(m.provider_name, '') LIKE :q5 OR COALESCE(m.finance_reference, '') LIKE :q6)";
            $params[':q1'] = $like;
            $params[':q2'] = $like;
            $params[':q3'] = $like;
            $params[':q4'] = $like;
            $params[':q5'] = $like;
            $params[':q6'] = $like;
        }

        $where = $conditions !== [] ? 'WHERE ' . implode(' AND ', $conditions) : '';
        $countStmt = $this->pdo->prepare(
            "SELECT COUNT(*)
               FROM asset_maintenance_records m
               JOIN assets a ON a.id = m.asset_id
             {$where}"
        );
        $countStmt->execute($params);
        $total = (int) $countStmt->fetchColumn();

        $perPage = max(5, min(self::MAX_PER_PAGE, (int) ($filters['per_page'] ?? self::DEFAULT_PER_PAGE)));
        $totalPages = max(1, (int) ceil($total / $perPage));
        $page = max(1, min($totalPages, (int) ($filters['page'] ?? 1)));
        $offset = ($page - 1) * $perPage;

        $sql = "SELECT
                    m.*,
                    a.asset_number, a.name AS asset_name, a.status AS asset_status
                  FROM asset_maintenance_records m
                  JOIN assets a ON a.id = m.asset_id
                {$where}
              ORDER BY FIELD(m.status, 'in_progress','waiting_for_parts','reported','approved','completed','cancelled'),
                       FIELD(m.priority, 'critical','high','medium','low'),
                       m.created_at DESC, m.id DESC
                 LIMIT :limit OFFSET :offset";

        $stmt = $this->pdo->prepare($sql);
        foreach ($params as $k => $v) {
            $stmt->bindValue($k, $v, is_int($v) ? PDO::PARAM_INT : PDO::PARAM_STR);
        }
        $stmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
        $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
        $stmt->execute();

        return [
            'items' => array_map(self::normalize(...), $stmt->fetchAll(PDO::FETCH_ASSOC)),
            'total' => $total,
            'page' => $page,
            'per_page' => $perPage,
            'total_pages' => $totalPages,
        ];
    }

    /** @return ?array<string, mixed> */
    public function findById(int $id): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT m.*, a.asset_number, a.name AS asset_name, a.status AS asset_status
               FROM asset_maintenance_records m
               JOIN assets a ON a.id = m.asset_id
              WHERE m.id = :id
              LIMIT 1'
        );
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? self::normalize($row) : null;
    }

    /** @return list<array<string, mixed>> */
    public function findByAsset(int $assetId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT m.*, a.asset_number, a.name AS asset_name, a.status AS asset_status
               FROM asset_maintenance_records m
               JOIN assets a ON a.id = m.asset_id
              WHERE m.asset_id = :id
              ORDER BY m.created_at DESC, m.id DESC
              LIMIT 100'
        );
        $stmt->execute([':id' => $assetId]);
        return array_map(self::normalize(...), $stmt->fetchAll(PDO::FETCH_ASSOC));
    }

    public function hasActiveWork(int $assetId, ?int $excludeId = null): bool
    {
        if ($excludeId !== null) {
            $stmt = $this->pdo->prepare(
                "SELECT COUNT(*) FROM asset_maintenance_records
                  WHERE asset_id = :asset_id AND id <> :exclude_id AND status IN ('in_progress','waiting_for_parts')"
            );
            $stmt->execute([':asset_id' => $assetId, ':exclude_id' => $excludeId]);
        } else {
            $stmt = $this->pdo->prepare(
                "SELECT COUNT(*) FROM asset_maintenance_records
                  WHERE asset_id = :asset_id AND status IN ('in_progress','waiting_for_parts')"
            );
            $stmt->execute([':asset_id' => $assetId]);
        }
        return (int) $stmt->fetchColumn() > 0;
    }

    /** @param array<string, mixed> $row
     *  @return array<string, mixed> */
    private static function normalize(array $row): array
    {
        $row['id'] = (int) $row['id'];
        $row['asset_id'] = (int) $row['asset_id'];
        $row['estimated_cost_cents'] = $row['estimated_cost_cents'] !== null ? (int) $row['estimated_cost_cents'] : null;
        $row['actual_cost_cents'] = $row['actual_cost_cents'] !== null ? (int) $row['actual_cost_cents'] : null;
        $row['reported_year'] = (int) $row['reported_year'];
        $row['reported_month'] = (int) $row['reported_month'];
        $row['reported_day'] = (int) $row['reported_day'];
        $row['reported_by_user_id'] = $row['reported_by_user_id'] !== null ? (int) $row['reported_by_user_id'] : null;
        $row['updated_by_user_id'] = $row['updated_by_user_id'] !== null ? (int) $row['updated_by_user_id'] : null;
        return $row;
    }
}
