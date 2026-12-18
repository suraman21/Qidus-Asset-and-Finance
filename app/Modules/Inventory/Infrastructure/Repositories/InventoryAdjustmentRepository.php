<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Infrastructure\Repositories;

use App\Modules\Inventory\Domain\InventoryRules;
use PDO;

/**
 * Persistence queries for controlled stock adjustment requests (PRD INV-03).
 */
final class InventoryAdjustmentRepository
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    /** @param array<string, mixed> $data */
    public function insert(array $data): int
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO inventory_adjustments
                (reference_code, item_id, location_id, direction, entered_qty, entered_unit, base_qty,
                 reason_code, explanation, status, adjustment_date_ec, adjustment_year, adjustment_month, adjustment_day,
                 stocktake_id, requested_by_user_id, requested_by_name,
                 decided_by_user_id, decided_by_name, decided_at, decision_note, self_approved)
             VALUES
                (:ref, :item_id, :loc_id, :dir, :entered_qty, :entered_unit, :base_qty,
                 :reason, :expl, :status, :date_ec, :y, :m, :d,
                 :stk_id, :req_by, :req_name,
                 :dec_by, :dec_name, :dec_at, :dec_note, :self_app)'
        );
        $stmt->execute([
            ':ref' => $data['reference_code'],
            ':item_id' => $data['item_id'],
            ':loc_id' => $data['location_id'],
            ':dir' => $data['direction'],
            ':entered_qty' => $data['entered_qty'],
            ':entered_unit' => $data['entered_unit'],
            ':base_qty' => $data['base_qty'],
            ':reason' => $data['reason_code'],
            ':expl' => $data['explanation'],
            ':status' => $data['status'] ?? 'pending',
            ':date_ec' => $data['adjustment_date_ec'],
            ':y' => $data['adjustment_year'],
            ':m' => $data['adjustment_month'],
            ':d' => $data['adjustment_day'],
            ':stk_id' => $data['stocktake_id'] ?? null,
            ':req_by' => ($data['requested_by_user_id'] ?? 0) > 0 ? $data['requested_by_user_id'] : null,
            ':req_name' => $data['requested_by_name'] ?? null,
            ':dec_by' => ($data['decided_by_user_id'] ?? 0) > 0 ? $data['decided_by_user_id'] : null,
            ':dec_name' => $data['decided_by_name'] ?? null,
            ':dec_at' => $data['decided_at'] ?? null,
            ':dec_note' => $data['decision_note'] ?? null,
            ':self_app' => !empty($data['self_approved']) ? 1 : 0,
        ]);
        return (int) $this->pdo->lastInsertId();
    }

    /** @return array<string, mixed>|null */
    public function findById(int $id): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT a.*, i.item_code, i.name AS item_name, i.base_unit,
                    l.code AS location_code, l.name AS location_name,
                    s.reference_code AS stocktake_code,
                    COALESCE((SELECT b.on_hand_qty FROM inventory_stock_balances b WHERE b.item_id = a.item_id AND b.location_id = a.location_id LIMIT 1), 0.000) AS current_on_hand
               FROM inventory_adjustments a
               INNER JOIN inventory_items i ON i.id = a.item_id
               INNER JOIN asset_locations l ON l.id = a.location_id
               LEFT JOIN inventory_stocktakes s ON s.id = a.stocktake_id
              WHERE a.id = :id
              LIMIT 1'
        );
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $row : null;
    }

    /** @return array<string, mixed>|null */
    public function lockById(int $id): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM inventory_adjustments WHERE id = :id LIMIT 1 FOR UPDATE');
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $row : null;
    }

    public function recordDecision(
        int $id,
        string $status,
        int $decidedByUserId,
        string $decidedByName,
        ?string $note,
        bool $selfApproved,
        ?int $postedMovementId,
    ): void {
        $stmt = $this->pdo->prepare(
            'UPDATE inventory_adjustments
                SET status = :status,
                    decided_by_user_id = :by,
                    decided_by_name = :by_name,
                    decided_at = UTC_TIMESTAMP(6),
                    decision_note = :note,
                    self_approved = :self_app,
                    posted_movement_id = :mov_id
              WHERE id = :id'
        );
        $stmt->execute([
            ':status' => $status,
            ':by' => $decidedByUserId > 0 ? $decidedByUserId : null,
            ':by_name' => $decidedByName,
            ':note' => $note,
            ':self_app' => $selfApproved ? 1 : 0,
            ':mov_id' => $postedMovementId,
            ':id' => $id,
        ]);
    }

    public function attachPostedMovement(int $id, int $movementId): void
    {
        $stmt = $this->pdo->prepare('UPDATE inventory_adjustments SET posted_movement_id = :mov WHERE id = :id');
        $stmt->execute([':mov' => $movementId, ':id' => $id]);
    }

    /**
     * @param array<string, mixed> $filters
     * @return array{items:list<array<string,mixed>>, total:int, page:int, per_page:int, total_pages:int}
     */
    public function search(array $filters, int $page = 1, int $perPage = 25): array
    {
        $page = max(1, $page);
        $perPage = max(1, min(200, $perPage));
        $conds = [];
        $params = [];

        $status = (string) ($filters['status'] ?? '');
        if (in_array($status, InventoryRules::ADJUSTMENT_STATUSES, true)) {
            $conds[] = 'a.status = :status';
            $params[':status'] = $status;
        }
        $reason = (string) ($filters['reason'] ?? '');
        if (in_array($reason, InventoryRules::ADJUSTMENT_REASONS, true)) {
            $conds[] = 'a.reason_code = :reason';
            $params[':reason'] = $reason;
        }
        $q = trim((string) ($filters['q'] ?? ''));
        if ($q !== '') {
            $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $q) . '%';
            $conds[] = "(a.reference_code LIKE :q1 OR i.item_code LIKE :q2 OR i.name LIKE :q3 OR a.explanation LIKE :q4 OR COALESCE(a.requested_by_name, '') LIKE :q5)";
            $params[':q1'] = $like;
            $params[':q2'] = $like;
            $params[':q3'] = $like;
            $params[':q4'] = $like;
            $params[':q5'] = $like;
        }
        $whereSql = $conds === [] ? '' : 'WHERE ' . implode(' AND ', $conds);

        $cStmt = $this->pdo->prepare(
            "SELECT COUNT(*) FROM inventory_adjustments a INNER JOIN inventory_items i ON i.id = a.item_id {$whereSql}"
        );
        $cStmt->execute($params);
        $total = (int) $cStmt->fetchColumn();
        $totalPages = max(1, (int) ceil($total / $perPage));
        $offset = ($page - 1) * $perPage;

        $sql = "SELECT a.*, i.item_code, i.name AS item_name, i.base_unit,
                       l.code AS location_code, l.name AS location_name,
                       s.reference_code AS stocktake_code
                  FROM inventory_adjustments a
                  INNER JOIN inventory_items i ON i.id = a.item_id
                  INNER JOIN asset_locations l ON l.id = a.location_id
                  LEFT JOIN inventory_stocktakes s ON s.id = a.stocktake_id
                 {$whereSql}
                 ORDER BY FIELD(a.status, 'pending', 'approved', 'rejected', 'cancelled'), a.submitted_at DESC, a.id DESC
                 LIMIT {$perPage} OFFSET {$offset}";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        return [
            'items' => is_array($rows) ? $rows : [],
            'total' => $total,
            'page' => $page,
            'per_page' => $perPage,
            'total_pages' => $totalPages,
        ];
    }

    /** @return array{pending:int, approved:int, rejected:int, cancelled:int} */
    public function summary(): array
    {
        $row = $this->pdo->query(
            "SELECT SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) AS pending,
                    SUM(CASE WHEN status = 'approved' THEN 1 ELSE 0 END) AS approved,
                    SUM(CASE WHEN status = 'rejected' THEN 1 ELSE 0 END) AS rejected,
                    SUM(CASE WHEN status = 'cancelled' THEN 1 ELSE 0 END) AS cancelled
               FROM inventory_adjustments"
        )->fetch(PDO::FETCH_ASSOC) ?: [];
        return [
            'pending' => (int) ($row['pending'] ?? 0),
            'approved' => (int) ($row['approved'] ?? 0),
            'rejected' => (int) ($row['rejected'] ?? 0),
            'cancelled' => (int) ($row['cancelled'] ?? 0),
        ];
    }
}
