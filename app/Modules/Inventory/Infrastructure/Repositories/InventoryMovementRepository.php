<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Infrastructure\Repositories;

use App\Modules\Inventory\Domain\InventoryRules;
use PDO;

/**
 * Append-only immutable stock movement ledger queries (PRD INV-02).
 * Only `returned_qty` (on reusable issue rows) and `acknowledged_by`/`acknowledged_at`
 * are ever updated; movement quantities and types are never modified or deleted.
 */
final class InventoryMovementRepository
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    /** @param array<string, mixed> $data */
    public function insert(array $data): int
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO inventory_movements
                (reference_code, movement_type, item_id, location_id, entered_qty, entered_unit,
                 base_qty_delta, balance_after, unit_cost_cents, total_cost_cents,
                 movement_date_ec, movement_year, movement_month, movement_day,
                 supplier_name, purchase_reference, recipient_name, recipient_department, purpose,
                 condition_label, return_outcome, related_movement_id, adjustment_id, stocktake_id,
                 idempotency_key, notes, actor_user_id, actor_name)
             VALUES
                (:ref, :type, :item_id, :loc_id, :entered_qty, :entered_unit,
                 :base_delta, :bal_after, :unit_cost, :total_cost,
                 :date_ec, :y, :m, :d,
                 :supplier, :po_ref, :recipient, :dept, :purpose,
                 :cond, :outcome, :rel_id, :adj_id, :stk_id,
                 :idem, :notes, :actor_id, :actor_name)'
        );
        $stmt->execute([
            ':ref' => $data['reference_code'],
            ':type' => $data['movement_type'],
            ':item_id' => $data['item_id'],
            ':loc_id' => $data['location_id'],
            ':entered_qty' => $data['entered_qty'],
            ':entered_unit' => $data['entered_unit'],
            ':base_delta' => $data['base_qty_delta'],
            ':bal_after' => $data['balance_after'],
            ':unit_cost' => $data['unit_cost_cents'] ?? null,
            ':total_cost' => $data['total_cost_cents'] ?? null,
            ':date_ec' => $data['movement_date_ec'],
            ':y' => $data['movement_year'],
            ':m' => $data['movement_month'],
            ':d' => $data['movement_day'],
            ':supplier' => $data['supplier_name'] ?? null,
            ':po_ref' => $data['purchase_reference'] ?? null,
            ':recipient' => $data['recipient_name'] ?? null,
            ':dept' => $data['recipient_department'] ?? null,
            ':purpose' => $data['purpose'] ?? null,
            ':cond' => $data['condition_label'] ?? null,
            ':outcome' => $data['return_outcome'] ?? null,
            ':rel_id' => $data['related_movement_id'] ?? null,
            ':adj_id' => $data['adjustment_id'] ?? null,
            ':stk_id' => $data['stocktake_id'] ?? null,
            ':idem' => $data['idempotency_key'] ?? null,
            ':notes' => $data['notes'] ?? null,
            ':actor_id' => ($data['actor_user_id'] ?? 0) > 0 ? $data['actor_user_id'] : null,
            ':actor_name' => $data['actor_name'] ?? null,
        ]);
        return (int) $this->pdo->lastInsertId();
    }

    /** @return array<string, mixed>|null */
    public function findById(int $id): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT m.*, i.item_code, i.name AS item_name, i.item_type, i.base_unit,
                    l.code AS location_code, l.name AS location_name
               FROM inventory_movements m
               INNER JOIN inventory_items i ON i.id = m.item_id
               INNER JOIN asset_locations l ON l.id = m.location_id
              WHERE m.id = :id
              LIMIT 1'
        );
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $row : null;
    }

    /** Locks an original movement row FOR UPDATE inside a transaction (used for returns). @return array<string, mixed>|null */
    public function lockById(int $id): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM inventory_movements WHERE id = :id LIMIT 1 FOR UPDATE');
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $row : null;
    }

    public function updateReturnedQty(int $issueMovementId, string $newReturnedQty): void
    {
        $stmt = $this->pdo->prepare('UPDATE inventory_movements SET returned_qty = :qty WHERE id = :id');
        $stmt->execute([':qty' => $newReturnedQty, ':id' => $issueMovementId]);
    }

    public function markAcknowledged(int $movementId, string $acknowledgedBy): void
    {
        $stmt = $this->pdo->prepare(
            'UPDATE inventory_movements SET acknowledged_by = :by, acknowledged_at = UTC_TIMESTAMP(6) WHERE id = :id'
        );
        $stmt->execute([':by' => $acknowledgedBy, ':id' => $movementId]);
    }

    /**
     * Reusable issue movements that still have unreturned quantity > 0.
     *
     * @return list<array<string, mixed>>
     */
    public function listOpenReusableIssues(?int $itemId = null): array
    {
        $params = [];
        $extra = '';
        if ($itemId !== null && $itemId > 0) {
            $extra = ' AND m.item_id = :item_id';
            $params[':item_id'] = $itemId;
        }
        $sql = "SELECT m.id, m.reference_code, m.item_id, m.location_id,
                       ABS(m.base_qty_delta) AS issued_base_qty, m.returned_qty,
                       (ABS(m.base_qty_delta) - m.returned_qty) AS remaining_qty,
                       m.movement_date_ec, m.recipient_name, m.recipient_department, m.purpose,
                       i.item_code, i.name AS item_name, i.base_unit,
                       l.name AS location_name, l.code AS location_code
                  FROM inventory_movements m
                  INNER JOIN inventory_items i ON i.id = m.item_id
                  INNER JOIN asset_locations l ON l.id = m.location_id
                 WHERE m.movement_type = 'issue'
                   AND i.item_type = 'reusable'
                   AND ABS(m.base_qty_delta) > m.returned_qty
                   {$extra}
                 ORDER BY m.created_at DESC, m.id DESC
                 LIMIT 200";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        return is_array($rows) ? $rows : [];
    }

    /** @return list<array<string, mixed>> */
    public function listRecentForItem(int $itemId, int $limit = 40): array
    {
        $limit = max(1, min(200, $limit));
        $stmt = $this->pdo->prepare(
            "SELECT m.*, l.code AS location_code, l.name AS location_name,
                    rel.reference_code AS related_reference_code
               FROM inventory_movements m
               INNER JOIN asset_locations l ON l.id = m.location_id
               LEFT JOIN inventory_movements rel ON rel.id = m.related_movement_id
              WHERE m.item_id = :id
              ORDER BY m.created_at DESC, m.id DESC
              LIMIT {$limit}"
        );
        $stmt->execute([':id' => $itemId]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        return is_array($rows) ? $rows : [];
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

        $type = (string) ($filters['movement_type'] ?? '');
        if (in_array($type, InventoryRules::MOVEMENT_TYPES, true)) {
            $conds[] = 'm.movement_type = :type';
            $params[':type'] = $type;
        }
        $itemId = (int) ($filters['item_id'] ?? 0);
        if ($itemId > 0) {
            $conds[] = 'm.item_id = :item_id';
            $params[':item_id'] = $itemId;
        }
        $locId = (int) ($filters['location_id'] ?? 0);
        if ($locId > 0) {
            $conds[] = 'm.location_id = :loc_id';
            $params[':loc_id'] = $locId;
        }
        $q = trim((string) ($filters['q'] ?? ''));
        if ($q !== '') {
            $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $q) . '%';
            $conds[] = "(m.reference_code LIKE :q1 OR i.item_code LIKE :q2 OR i.name LIKE :q3 OR COALESCE(m.supplier_name, '') LIKE :q4 OR COALESCE(m.recipient_name, '') LIKE :q5 OR COALESCE(m.purchase_reference, '') LIKE :q6)";
            $params[':q1'] = $like;
            $params[':q2'] = $like;
            $params[':q3'] = $like;
            $params[':q4'] = $like;
            $params[':q5'] = $like;
            $params[':q6'] = $like;
        }
        $whereSql = $conds === [] ? '' : 'WHERE ' . implode(' AND ', $conds);

        $cStmt = $this->pdo->prepare(
            "SELECT COUNT(*) FROM inventory_movements m INNER JOIN inventory_items i ON i.id = m.item_id {$whereSql}"
        );
        $cStmt->execute($params);
        $total = (int) $cStmt->fetchColumn();
        $totalPages = max(1, (int) ceil($total / $perPage));
        $offset = ($page - 1) * $perPage;

        $sql = "SELECT m.*, i.item_code, i.name AS item_name, i.item_type, i.base_unit,
                       l.code AS location_code, l.name AS location_name,
                       rel.reference_code AS related_reference_code
                  FROM inventory_movements m
                  INNER JOIN inventory_items i ON i.id = m.item_id
                  INNER JOIN asset_locations l ON l.id = m.location_id
                  LEFT JOIN inventory_movements rel ON rel.id = m.related_movement_id
                 {$whereSql}
                 ORDER BY m.created_at DESC, m.id DESC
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

    /** @return array{total:int, receipts:int, issues:int, returns:int, unacknowledged:int} */
    public function summary(): array
    {
        $row = $this->pdo->query(
            "SELECT COUNT(*) AS total,
                    SUM(CASE WHEN movement_type = 'receive' THEN 1 ELSE 0 END) AS receipts,
                    SUM(CASE WHEN movement_type = 'issue' THEN 1 ELSE 0 END) AS issues,
                    SUM(CASE WHEN movement_type = 'return' THEN 1 ELSE 0 END) AS returns,
                    SUM(CASE WHEN movement_type = 'issue' AND acknowledged_at IS NULL THEN 1 ELSE 0 END) AS unacknowledged
               FROM inventory_movements"
        )->fetch(PDO::FETCH_ASSOC) ?: [];
        return [
            'total' => (int) ($row['total'] ?? 0),
            'receipts' => (int) ($row['receipts'] ?? 0),
            'issues' => (int) ($row['issues'] ?? 0),
            'returns' => (int) ($row['returns'] ?? 0),
            'unacknowledged' => (int) ($row['unacknowledged'] ?? 0),
        ];
    }
}
