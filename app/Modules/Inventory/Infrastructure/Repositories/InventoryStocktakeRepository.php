<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Infrastructure\Repositories;

use App\Modules\Inventory\Domain\InventoryRules;
use PDO;

/**
 * Persistence queries for physical stocktakes and count lines (PRD INV-03).
 */
final class InventoryStocktakeRepository
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    /** @param array<string, mixed> $data */
    public function insert(array $data): int
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO inventory_stocktakes
                (reference_code, location_id, title, count_date_ec, count_year, count_month, count_day,
                 status, notes, created_by_user_id, created_by_name)
             VALUES
                (:ref, :loc_id, :title, :date_ec, :y, :m, :d, \'open\', :notes, :by, :by_name)'
        );
        $stmt->execute([
            ':ref' => $data['reference_code'],
            ':loc_id' => $data['location_id'],
            ':title' => $data['title'],
            ':date_ec' => $data['count_date_ec'],
            ':y' => $data['count_year'],
            ':m' => $data['count_month'],
            ':d' => $data['count_day'],
            ':notes' => $data['notes'] ?? null,
            ':by' => ($data['created_by_user_id'] ?? 0) > 0 ? $data['created_by_user_id'] : null,
            ':by_name' => $data['created_by_name'] ?? null,
        ]);
        return (int) $this->pdo->lastInsertId();
    }

    /**
     * Snapshots system on-hand quantities at `$locationId` into stocktake lines.
     * Scope `'location'` includes items with default location or non-zero balance at the store;
     * scope `'all'` includes every active item in the catalogue.
     */
    public function snapshotLines(int $stocktakeId, int $locationId, string $scope): int
    {
        if ($scope === 'all') {
            $sql = 'INSERT INTO inventory_stocktake_lines (stocktake_id, item_id, system_qty)
                    SELECT :stk_id, i.id, COALESCE(b.on_hand_qty, 0.000)
                      FROM inventory_items i
                      LEFT JOIN inventory_stock_balances b ON b.item_id = i.id AND b.location_id = :loc_id
                     WHERE i.is_active = 1
                     ORDER BY i.id ASC';
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute([':stk_id' => $stocktakeId, ':loc_id' => $locationId]);
            return $stmt->rowCount();
        }

        $sql = 'INSERT INTO inventory_stocktake_lines (stocktake_id, item_id, system_qty)
                SELECT :stk_id, i.id, COALESCE(b.on_hand_qty, 0.000)
                  FROM inventory_items i
                  LEFT JOIN inventory_stock_balances b ON b.item_id = i.id AND b.location_id = :loc_id_join
                 WHERE (i.is_active = 1 AND i.default_location_id = :loc_id_def)
                    OR COALESCE(b.on_hand_qty, 0.000) > 0
                 ORDER BY i.id ASC';
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([
            ':stk_id' => $stocktakeId,
            ':loc_id_join' => $locationId,
            ':loc_id_def' => $locationId,
        ]);
        return $stmt->rowCount();
    }

    /** @return array<string, mixed>|null */
    public function findById(int $id): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT s.*, l.code AS location_code, l.name AS location_name
               FROM inventory_stocktakes s
               INNER JOIN asset_locations l ON l.id = s.location_id
              WHERE s.id = :id
              LIMIT 1'
        );
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $row : null;
    }

    /** @return array<string, mixed>|null */
    public function lockById(int $id): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM inventory_stocktakes WHERE id = :id LIMIT 1 FOR UPDATE');
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $row : null;
    }

    /** @return list<array<string, mixed>> */
    public function listLines(int $stocktakeId, bool $orderByItemId = false): array
    {
        $order = $orderByItemId ? 'sl.item_id ASC' : 'i.name ASC, i.item_code ASC';
        $stmt = $this->pdo->prepare(
            "SELECT sl.*, i.item_code, i.name AS item_name, i.base_unit, i.item_type
               FROM inventory_stocktake_lines sl
               INNER JOIN inventory_items i ON i.id = sl.item_id
              WHERE sl.stocktake_id = :id
              ORDER BY {$order}"
        );
        $stmt->execute([':id' => $stocktakeId]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        return is_array($rows) ? $rows : [];
    }

    public function updateLineCount(int $lineId, int $stocktakeId, ?string $countedQty, ?string $varianceQty, ?string $note): void
    {
        $stmt = $this->pdo->prepare(
            'UPDATE inventory_stocktake_lines
                SET counted_qty = :counted, variance_qty = :variance, note = :note
              WHERE id = :id AND stocktake_id = :stk_id'
        );
        $stmt->execute([
            ':counted' => $countedQty,
            ':variance' => $varianceQty,
            ':note' => $note,
            ':id' => $lineId,
            ':stk_id' => $stocktakeId,
        ]);
    }

    public function markSubmitted(int $id): void
    {
        $stmt = $this->pdo->prepare(
            "UPDATE inventory_stocktakes SET status = 'submitted', submitted_at = UTC_TIMESTAMP(6) WHERE id = :id"
        );
        $stmt->execute([':id' => $id]);
    }

    public function markPosted(int $id, int $actorUserId, string $actorName, bool $selfApproved): void
    {
        $stmt = $this->pdo->prepare(
            "UPDATE inventory_stocktakes
                SET status = 'posted',
                    posted_by_user_id = :by,
                    posted_by_name = :by_name,
                    posted_at = UTC_TIMESTAMP(6),
                    self_approved = :self_app
              WHERE id = :id"
        );
        $stmt->execute([
            ':by' => $actorUserId > 0 ? $actorUserId : null,
            ':by_name' => $actorName,
            ':self_app' => $selfApproved ? 1 : 0,
            ':id' => $id,
        ]);
    }

    public function markCancelled(int $id): void
    {
        $stmt = $this->pdo->prepare("UPDATE inventory_stocktakes SET status = 'cancelled' WHERE id = :id");
        $stmt->execute([':id' => $id]);
    }

    /** @return list<array<string, mixed>> */
    public function listAll(?string $status = null, int $locationId = 0): array
    {
        $conds = [];
        $params = [];
        if ($status !== null && in_array($status, InventoryRules::STOCKTAKE_STATUSES, true)) {
            $conds[] = 's.status = :status';
            $params[':status'] = $status;
        }
        if ($locationId > 0) {
            $conds[] = 's.location_id = :loc_id';
            $params[':loc_id'] = $locationId;
        }
        $whereSql = $conds === [] ? '' : 'WHERE ' . implode(' AND ', $conds);

        $sql = "SELECT s.*, l.code AS location_code, l.name AS location_name,
                       (SELECT COUNT(*) FROM inventory_stocktake_lines sl WHERE sl.stocktake_id = s.id) AS total_lines,
                       (SELECT COUNT(*) FROM inventory_stocktake_lines sl WHERE sl.stocktake_id = s.id AND sl.counted_qty IS NOT NULL) AS counted_lines,
                       (SELECT COUNT(*) FROM inventory_stocktake_lines sl WHERE sl.stocktake_id = s.id AND sl.variance_qty IS NOT NULL AND sl.variance_qty <> 0) AS discrepancy_lines
                  FROM inventory_stocktakes s
                  INNER JOIN asset_locations l ON l.id = s.location_id
                 {$whereSql}
                 ORDER BY FIELD(s.status, 'submitted', 'open', 'posted', 'cancelled'), s.created_at DESC, s.id DESC
                 LIMIT 200";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        return is_array($rows) ? $rows : [];
    }

    /** @return list<array<string, mixed>> */
    public function listGeneratedAdjustments(int $stocktakeId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT a.reference_code, a.direction, a.base_qty, a.decided_by_name, a.decided_at,
                    i.item_code, i.name AS item_name, i.base_unit
               FROM inventory_adjustments a
               INNER JOIN inventory_items i ON i.id = a.item_id
              WHERE a.stocktake_id = :id
              ORDER BY a.id ASC'
        );
        $stmt->execute([':id' => $stocktakeId]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        return is_array($rows) ? $rows : [];
    }
}
