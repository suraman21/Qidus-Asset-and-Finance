<?php

declare(strict_types=1);

namespace App\Modules\Assets\Infrastructure\Repositories;

use PDO;

final class AssetApprovalRepository
{
    public const int DEFAULT_PER_PAGE = 25;
    public const int MAX_PER_PAGE = 100;
    public const array STATUSES = ['pending', 'approved', 'rejected', 'cancelled'];
    public const array REQUEST_TYPES = ['disposal', 'maintenance', 'custody', 'purchase'];

    public function __construct(private readonly PDO $pdo)
    {
    }

    /**
     * @return array{total:int, pending:int, urgent_pending:int, approved:int, rejected:int, cancelled:int, pending_disposal:int, pending_maintenance:int, pending_custody:int, pending_purchase:int}
     */
    public function summary(): array
    {
        $row = $this->pdo->query(
            "SELECT
                COUNT(*) AS total,
                COALESCE(SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END), 0) AS pending,
                COALESCE(SUM(CASE WHEN status = 'pending' AND is_urgent = 1 THEN 1 ELSE 0 END), 0) AS urgent_pending,
                COALESCE(SUM(CASE WHEN status = 'approved' THEN 1 ELSE 0 END), 0) AS approved,
                COALESCE(SUM(CASE WHEN status = 'rejected' THEN 1 ELSE 0 END), 0) AS rejected,
                COALESCE(SUM(CASE WHEN status = 'cancelled' THEN 1 ELSE 0 END), 0) AS cancelled,
                COALESCE(SUM(CASE WHEN status = 'pending' AND request_type = 'disposal' THEN 1 ELSE 0 END), 0) AS pending_disposal,
                COALESCE(SUM(CASE WHEN status = 'pending' AND request_type = 'maintenance' THEN 1 ELSE 0 END), 0) AS pending_maintenance,
                COALESCE(SUM(CASE WHEN status = 'pending' AND request_type = 'custody' THEN 1 ELSE 0 END), 0) AS pending_custody,
                COALESCE(SUM(CASE WHEN status = 'pending' AND request_type = 'purchase' THEN 1 ELSE 0 END), 0) AS pending_purchase
               FROM asset_requests"
        )->fetch(PDO::FETCH_ASSOC) ?: [];

        return [
            'total' => (int) ($row['total'] ?? 0),
            'pending' => (int) ($row['pending'] ?? 0),
            'urgent_pending' => (int) ($row['urgent_pending'] ?? 0),
            'approved' => (int) ($row['approved'] ?? 0),
            'rejected' => (int) ($row['rejected'] ?? 0),
            'cancelled' => (int) ($row['cancelled'] ?? 0),
            'pending_disposal' => (int) ($row['pending_disposal'] ?? 0),
            'pending_maintenance' => (int) ($row['pending_maintenance'] ?? 0),
            'pending_custody' => (int) ($row['pending_custody'] ?? 0),
            'pending_purchase' => (int) ($row['pending_purchase'] ?? 0),
        ];
    }

    /**
     * Collects pending approval queues from Inventory and Procurement (without duplicating
     * purchase requests already mirrored as pending rows in `asset_requests`).
     *
     * @return array{
     *     adjustments_count:int,
     *     stocktakes_count:int,
     *     procurement_count:int,
     *     adjustments:list<array<string, mixed>>,
     *     stocktakes:list<array<string, mixed>>,
     *     procurement:list<array<string, mixed>>
     * }
     */
    public function listPendingCrossModule(
        bool $includeAdjustments,
        bool $includeStocktakes,
        bool $includeProcurement,
        bool $hasAssetMirror,
        string $search = '',
    ): array {
        $out = [
            'adjustments_count' => 0,
            'stocktakes_count' => 0,
            'procurement_count' => 0,
            'adjustments' => [],
            'stocktakes' => [],
            'procurement' => [],
        ];
        $q = trim($search);
        $like = $q !== '' ? '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $q) . '%' : null;

        if ($includeAdjustments && $this->tableExists('inventory_adjustments')) {
            $out['adjustments_count'] = (int) $this->pdo->query(
                "SELECT COUNT(*) FROM inventory_adjustments WHERE status = 'pending'"
            )->fetchColumn();

            $params = [];
            $extra = '';
            if ($like !== null) {
                $extra = " AND (a.reference_code LIKE :q1 OR i.item_code LIKE :q2 OR i.name LIKE :q3 OR COALESCE(l.name, '') LIKE :q4 OR COALESCE(a.requested_by_name, '') LIKE :q5)";
                $params = [':q1' => $like, ':q2' => $like, ':q3' => $like, ':q4' => $like, ':q5' => $like];
            }
            $stmt = $this->pdo->prepare(
                "SELECT a.id, a.reference_code, a.direction, a.entered_qty, a.entered_unit, a.reason_code,
                        a.adjustment_date_ec, a.requested_by_user_id, a.requested_by_name, a.submitted_at,
                        i.item_code, i.name AS item_name, l.name AS location_name
                   FROM inventory_adjustments a
                   JOIN inventory_items i ON i.id = a.item_id
              LEFT JOIN asset_locations l ON l.id = a.location_id
                  WHERE a.status = 'pending'{$extra}
               ORDER BY a.submitted_at ASC, a.id ASC
                  LIMIT 50"
            );
            $stmt->execute($params);
            $out['adjustments'] = $stmt->fetchAll(PDO::FETCH_ASSOC);
        }

        if ($includeStocktakes && $this->tableExists('inventory_stocktakes')) {
            $out['stocktakes_count'] = (int) $this->pdo->query(
                "SELECT COUNT(*) FROM inventory_stocktakes WHERE status = 'submitted'"
            )->fetchColumn();

            $params = [];
            $extra = '';
            if ($like !== null) {
                $extra = " AND (s.reference_code LIKE :q1 OR s.title LIKE :q2 OR COALESCE(l.name, '') LIKE :q3 OR COALESCE(s.created_by_name, '') LIKE :q4)";
                $params = [':q1' => $like, ':q2' => $like, ':q3' => $like, ':q4' => $like];
            }
            $stmt = $this->pdo->prepare(
                "SELECT s.id, s.reference_code, s.title, s.count_date_ec,
                        s.created_by_user_id, s.created_by_name, COALESCE(s.submitted_at, s.created_at) AS submitted_at,
                        l.name AS location_name
                   FROM inventory_stocktakes s
              LEFT JOIN asset_locations l ON l.id = s.location_id
                  WHERE s.status = 'submitted'{$extra}
               ORDER BY COALESCE(s.submitted_at, s.created_at) ASC, s.id ASC
                  LIMIT 50"
            );
            $stmt->execute($params);
            $out['stocktakes'] = $stmt->fetchAll(PDO::FETCH_ASSOC);
        }

        if ($includeProcurement && $this->tableExists('procurement_requests')) {
            $mirrorClause = ($hasAssetMirror && $this->tableExists('asset_requests'))
                ? " AND NOT EXISTS (SELECT 1 FROM asset_requests ar WHERE ar.request_type = 'purchase' AND ar.reference_code = pr.request_number AND ar.status = 'pending')"
                : '';

            $out['procurement_count'] = (int) $this->pdo->query(
                "SELECT COUNT(*) FROM procurement_requests pr WHERE pr.status = 'submitted'{$mirrorClause}"
            )->fetchColumn();

            $params = [];
            $extra = '';
            if ($like !== null) {
                $extra = " AND (pr.request_number LIKE :q1 OR pr.title LIKE :q2 OR pr.requesting_department LIKE :q3 OR pr.requested_by_name LIKE :q4)";
                $params = [':q1' => $like, ':q2' => $like, ':q3' => $like, ':q4' => $like];
            }
            $stmt = $this->pdo->prepare(
                "SELECT pr.id, pr.request_number, pr.title, pr.requesting_department, pr.priority,
                        pr.estimated_total_cents, pr.requested_by_user_id, pr.requested_by_name,
                        COALESCE(pr.submitted_at, pr.created_at) AS submitted_at
                   FROM procurement_requests pr
                  WHERE pr.status = 'submitted'{$mirrorClause}{$extra}
               ORDER BY FIELD(pr.priority, 'urgent', 'high', 'medium', 'low'), COALESCE(pr.submitted_at, pr.created_at) ASC, pr.id ASC
                  LIMIT 50"
            );
            $stmt->execute($params);
            $out['procurement'] = $stmt->fetchAll(PDO::FETCH_ASSOC);
        }

        return $out;
    }

    private function tableExists(string $table): bool
    {
        $stmt = $this->pdo->prepare(
            'SELECT 1 FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :t LIMIT 1'
        );
        $stmt->execute([':t' => $table]);
        return $stmt->fetchColumn() !== false;
    }

    /**
     * @param array{q?:string, status?:string, request_type?:string, page?:int, per_page?:int} $filters
     * @return array{items:list<array<string, mixed>>, total:int, page:int, per_page:int, total_pages:int}
     */
    public function search(array $filters): array
    {
        $conditions = [];
        $params = [];

        $status = (string) ($filters['status'] ?? 'pending');
        if ($status === 'all') {
            // Include all statuses.
        } elseif (in_array($status, self::STATUSES, true)) {
            $conditions[] = 'r.status = :status';
            $params[':status'] = $status;
        } else {
            $conditions[] = "r.status = 'pending'";
        }

        $type = (string) ($filters['request_type'] ?? '');
        if (in_array($type, self::REQUEST_TYPES, true)) {
            $conditions[] = 'r.request_type = :request_type';
            $params[':request_type'] = $type;
        }

        $q = trim((string) ($filters['q'] ?? ''));
        if ($q !== '') {
            $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $q) . '%';
            $conditions[] = "(r.reference_code LIKE :q1 OR r.title LIKE :q2 OR COALESCE(r.requested_by_name, '') LIKE :q3 OR COALESCE(a.asset_number, '') LIKE :q4 OR COALESCE(a.name, '') LIKE :q5)";
            $params[':q1'] = $like;
            $params[':q2'] = $like;
            $params[':q3'] = $like;
            $params[':q4'] = $like;
            $params[':q5'] = $like;
        }

        $where = $conditions !== [] ? 'WHERE ' . implode(' AND ', $conditions) : '';
        $countStmt = $this->pdo->prepare(
            "SELECT COUNT(*)
               FROM asset_requests r
          LEFT JOIN assets a ON a.id = r.asset_id
             {$where}"
        );
        $countStmt->execute($params);
        $total = (int) $countStmt->fetchColumn();

        $perPage = max(5, min(self::MAX_PER_PAGE, (int) ($filters['per_page'] ?? self::DEFAULT_PER_PAGE)));
        $totalPages = max(1, (int) ceil($total / $perPage));
        $page = max(1, min($totalPages, (int) ($filters['page'] ?? 1)));
        $offset = ($page - 1) * $perPage;

        $sql = "SELECT
                    r.*,
                    a.asset_number, a.name AS asset_name, a.status AS asset_status
                  FROM asset_requests r
             LEFT JOIN assets a ON a.id = r.asset_id
                {$where}
              ORDER BY FIELD(r.status, 'pending','approved','rejected','cancelled'),
                       r.is_urgent DESC, r.submitted_at DESC, r.id DESC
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
            'SELECT r.*, a.asset_number, a.name AS asset_name, a.status AS asset_status
               FROM asset_requests r
          LEFT JOIN assets a ON a.id = r.asset_id
              WHERE r.id = :id
              LIMIT 1'
        );
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? self::normalize($row) : null;
    }

    /** @param array<string, mixed> $row
     *  @return array<string, mixed> */
    private static function normalize(array $row): array
    {
        $row['id'] = (int) $row['id'];
        $row['asset_id'] = $row['asset_id'] !== null ? (int) $row['asset_id'] : null;
        $row['amount_cents'] = $row['amount_cents'] !== null ? (int) $row['amount_cents'] : null;
        $row['is_urgent'] = (int) ($row['is_urgent'] ?? 0) === 1;
        $row['requested_by_user_id'] = $row['requested_by_user_id'] !== null ? (int) $row['requested_by_user_id'] : null;
        $row['decided_by_user_id'] = $row['decided_by_user_id'] !== null ? (int) $row['decided_by_user_id'] : null;
        return $row;
    }
}
