<?php

declare(strict_types=1);

namespace App\Modules\Assets\Infrastructure\Repositories;

use PDO;

final class AssetCustodyRepository
{
    public const int DEFAULT_PER_PAGE = 25;
    public const int MAX_PER_PAGE = 100;
    public const array ACTION_TYPES = ['assign', 'transfer', 'return'];

    public function __construct(private readonly PDO $pdo)
    {
    }

    /**
     * @return array{total:int, active_assignments:int, transfers:int, returns:int, unacknowledged:int}
     */
    public function summary(): array
    {
        $row = $this->pdo->query(
            "SELECT
                COUNT(*) AS total,
                COALESCE(SUM(CASE WHEN is_current = 1 AND action_type IN ('assign','transfer') THEN 1 ELSE 0 END), 0) AS active_assignments,
                COALESCE(SUM(CASE WHEN action_type = 'transfer' THEN 1 ELSE 0 END), 0) AS transfers,
                COALESCE(SUM(CASE WHEN action_type = 'return' THEN 1 ELSE 0 END), 0) AS returns,
                COALESCE(SUM(CASE WHEN acknowledged_at IS NULL THEN 1 ELSE 0 END), 0) AS unacknowledged
               FROM asset_custody_records"
        )->fetch(PDO::FETCH_ASSOC) ?: [];

        return [
            'total' => (int) ($row['total'] ?? 0),
            'active_assignments' => (int) ($row['active_assignments'] ?? 0),
            'transfers' => (int) ($row['transfers'] ?? 0),
            'returns' => (int) ($row['returns'] ?? 0),
            'unacknowledged' => (int) ($row['unacknowledged'] ?? 0),
        ];
    }

    /**
     * @param array{q?:string, action_type?:string, ack?:string, current_only?:bool, asset_id?:int, page?:int, per_page?:int} $filters
     * @return array{items:list<array<string, mixed>>, total:int, page:int, per_page:int, total_pages:int}
     */
    public function search(array $filters): array
    {
        $conditions = [];
        $params = [];

        $actionType = (string) ($filters['action_type'] ?? '');
        if (in_array($actionType, self::ACTION_TYPES, true)) {
            $conditions[] = 'r.action_type = :action_type';
            $params[':action_type'] = $actionType;
        }

        $ack = (string) ($filters['ack'] ?? '');
        if ($ack === 'yes') {
            $conditions[] = 'r.acknowledged_at IS NOT NULL';
        } elseif ($ack === 'no') {
            $conditions[] = 'r.acknowledged_at IS NULL';
        }

        if (!empty($filters['current_only'])) {
            $conditions[] = 'r.is_current = 1';
        }

        $assetId = (int) ($filters['asset_id'] ?? 0);
        if ($assetId > 0) {
            $conditions[] = 'r.asset_id = :asset_id';
            $params[':asset_id'] = $assetId;
        }

        $q = trim((string) ($filters['q'] ?? ''));
        if ($q !== '') {
            $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $q) . '%';
            $conditions[] = "(r.reference_code LIKE :q1 OR a.asset_number LIKE :q2 OR a.name LIKE :q3 OR COALESCE(r.to_custodian_name, '') LIKE :q4 OR COALESCE(r.from_custodian_name, '') LIKE :q5 OR COALESCE(r.to_department, '') LIKE :q6)";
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
               FROM asset_custody_records r
               JOIN assets a ON a.id = r.asset_id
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
                    a.asset_number, a.name AS asset_name, a.status AS asset_status,
                    fl.code AS from_location_code, fl.name AS from_location_name,
                    tl.code AS to_location_code, tl.name AS to_location_name
                  FROM asset_custody_records r
                  JOIN assets a ON a.id = r.asset_id
             LEFT JOIN asset_locations fl ON fl.id = r.from_location_id
             LEFT JOIN asset_locations tl ON tl.id = r.to_location_id
                {$where}
              ORDER BY r.created_at DESC, r.id DESC
                 LIMIT :limit OFFSET :offset";

        $stmt = $this->pdo->prepare($sql);
        foreach ($params as $k => $v) {
            $stmt->bindValue($k, $v, is_int($v) ? PDO::PARAM_INT : PDO::PARAM_STR);
        }
        $stmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
        $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
        $stmt->execute();

        $items = array_map(self::normalize(...), $stmt->fetchAll(PDO::FETCH_ASSOC));
        return [
            'items' => $items,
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
            'SELECT
                r.*,
                a.asset_number, a.name AS asset_name, a.status AS asset_status,
                fl.code AS from_location_code, fl.name AS from_location_name,
                tl.code AS to_location_code, tl.name AS to_location_name
               FROM asset_custody_records r
               JOIN assets a ON a.id = r.asset_id
          LEFT JOIN asset_locations fl ON fl.id = r.from_location_id
          LEFT JOIN asset_locations tl ON tl.id = r.to_location_id
              WHERE r.id = :id
              LIMIT 1'
        );
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? self::normalize($row) : null;
    }

    /**
     * Loads a completed custody record enriched with asset metadata, category, net book
     * value, and any matching approved AST-03 custody approval request (A-08 certificate).
     *
     * @return ?array<string, mixed>
     */
    public function findForCertificate(int $id): ?array
    {
        if ($id < 1) {
            return null;
        }
        $stmt = $this->pdo->prepare(
            'SELECT
                r.*,
                a.asset_number, a.name AS asset_name, a.status AS asset_status,
                a.serial_number AS asset_serial_number, a.brand AS asset_brand, a.model AS asset_model,
                a.acquisition_cost_cents, a.accumulated_depreciation_cents, a.residual_value_cents,
                c.code AS category_code, c.name AS category_name,
                fl.code AS from_location_code, fl.name AS from_location_name,
                tl.code AS to_location_code, tl.name AS to_location_name
               FROM asset_custody_records r
               JOIN assets a ON a.id = r.asset_id
          LEFT JOIN asset_categories c ON c.id = a.category_id
          LEFT JOIN asset_locations fl ON fl.id = r.from_location_id
          LEFT JOIN asset_locations tl ON tl.id = r.to_location_id
              WHERE r.id = :id
              LIMIT 1'
        );
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!is_array($row)) {
            return null;
        }

        $record = self::normalize($row);
        $record['asset_serial_number'] = $row['asset_serial_number'] !== null ? (string) $row['asset_serial_number'] : null;
        $record['asset_brand'] = $row['asset_brand'] !== null ? (string) $row['asset_brand'] : null;
        $record['asset_model'] = $row['asset_model'] !== null ? (string) $row['asset_model'] : null;
        $record['category_code'] = $row['category_code'] !== null ? (string) $row['category_code'] : null;
        $record['category_name'] = $row['category_name'] !== null ? (string) $row['category_name'] : null;

        $acq = $row['acquisition_cost_cents'] !== null ? (int) $row['acquisition_cost_cents'] : null;
        $acc = $row['accumulated_depreciation_cents'] !== null ? (int) $row['accumulated_depreciation_cents'] : 0;
        $record['acquisition_cost_cents'] = $acq;
        $record['net_book_value_cents'] = $acq !== null ? max(0, $acq - $acc) : null;

        $reqStmt = $this->pdo->prepare(
            "SELECT id, reference_code, requested_by_name, submitted_at, decided_by_name, decided_at, decision_note
               FROM asset_requests
              WHERE request_type = 'custody'
                AND reference_code = :ref
                AND status = 'approved'
              ORDER BY id DESC
              LIMIT 1"
        );
        $reqStmt->execute([':ref' => (string) $record['reference_code']]);
        $approval = $reqStmt->fetch(PDO::FETCH_ASSOC);
        $record['approval'] = is_array($approval) ? [
            'id' => (int) $approval['id'],
            'reference_code' => (string) $approval['reference_code'],
            'requested_by_name' => $approval['requested_by_name'] !== null ? (string) $approval['requested_by_name'] : null,
            'submitted_at' => $approval['submitted_at'] !== null ? (string) $approval['submitted_at'] : null,
            'decided_by_name' => $approval['decided_by_name'] !== null ? (string) $approval['decided_by_name'] : null,
            'decided_at' => $approval['decided_at'] !== null ? (string) $approval['decided_at'] : null,
            'decision_note' => $approval['decision_note'] !== null ? (string) $approval['decision_note'] : null,
        ] : null;

        return $record;
    }

    /** @return list<array<string, mixed>> */
    public function findByAsset(int $assetId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT
                r.*,
                a.asset_number, a.name AS asset_name, a.status AS asset_status,
                fl.code AS from_location_code, fl.name AS from_location_name,
                tl.code AS to_location_code, tl.name AS to_location_name
               FROM asset_custody_records r
               JOIN assets a ON a.id = r.asset_id
          LEFT JOIN asset_locations fl ON fl.id = r.from_location_id
          LEFT JOIN asset_locations tl ON tl.id = r.to_location_id
              WHERE r.asset_id = :id
              ORDER BY r.created_at DESC, r.id DESC
              LIMIT 100'
        );
        $stmt->execute([':id' => $assetId]);
        return array_map(self::normalize(...), $stmt->fetchAll(PDO::FETCH_ASSOC));
    }

    /**
     * Non-disposed assets for dropdown selection in custody and maintenance forms.
     *
     * @return list<array{id:int, asset_number:string, name:string, status:string, custodian_name:?string, location_id:?int, location_name:?string, condition_label:?string}>
     */
    public function listSelectableAssets(bool $includeRetired = true): array
    {
        $where = $includeRetired
            ? "WHERE a.status <> 'disposed'"
            : "WHERE a.status NOT IN ('disposed', 'retired')";
        $stmt = $this->pdo->query(
            "SELECT a.id, a.asset_number, a.name, a.status, a.custodian_name, a.location_id, l.name AS location_name, a.condition_label
               FROM assets a
          LEFT JOIN asset_locations l ON l.id = a.location_id
             {$where}
              ORDER BY a.asset_number ASC
              LIMIT 1000"
        );
        $out = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $out[] = [
                'id' => (int) $row['id'],
                'asset_number' => (string) $row['asset_number'],
                'name' => (string) $row['name'],
                'status' => (string) $row['status'],
                'custodian_name' => $row['custodian_name'] !== null ? (string) $row['custodian_name'] : null,
                'location_id' => $row['location_id'] !== null ? (int) $row['location_id'] : null,
                'location_name' => $row['location_name'] !== null ? (string) $row['location_name'] : null,
                'condition_label' => $row['condition_label'] !== null ? (string) $row['condition_label'] : null,
            ];
        }
        return $out;
    }

    /** @param array<string, mixed> $row
     *  @return array<string, mixed> */
    private static function normalize(array $row): array
    {
        $row['id'] = (int) $row['id'];
        $row['asset_id'] = (int) $row['asset_id'];
        $row['from_location_id'] = $row['from_location_id'] !== null ? (int) $row['from_location_id'] : null;
        $row['to_location_id'] = $row['to_location_id'] !== null ? (int) $row['to_location_id'] : null;
        $row['issuing_user_id'] = $row['issuing_user_id'] !== null ? (int) $row['issuing_user_id'] : null;
        $row['handover_year'] = (int) $row['handover_year'];
        $row['handover_month'] = (int) $row['handover_month'];
        $row['handover_day'] = (int) $row['handover_day'];
        $row['is_current'] = (int) $row['is_current'] === 1;
        return $row;
    }
}
