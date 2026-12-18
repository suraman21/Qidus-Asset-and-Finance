<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Infrastructure\Repositories;

use App\Modules\Inventory\Domain\InventoryRules;
use PDO;

/**
 * Persistence queries for Inventory categories, items, unit conversions,
 * per-location stock balances (with FOR UPDATE locking), and shared locations.
 */
final class InventoryCatalogRepository
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    /** @return list<array<string, mixed>> */
    public function listCategories(bool $activeOnly = false): array
    {
        $where = $activeOnly ? 'WHERE c.is_active = 1' : '';
        $sql = "SELECT c.id, c.code, c.name, c.description, c.is_active,
                       (SELECT COUNT(*) FROM inventory_items i WHERE i.category_id = c.id) AS item_count
                  FROM inventory_categories c
                  {$where}
                 ORDER BY c.is_active DESC, c.name ASC";
        $rows = $this->pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC);
        return is_array($rows) ? $rows : [];
    }

    public function findCategoryById(int $id): ?array
    {
        $stmt = $this->pdo->prepare('SELECT id, code, name, description, is_active FROM inventory_categories WHERE id = :id LIMIT 1');
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $row : null;
    }

    public function categoryCodeExists(string $code, ?int $ignoreId = null): bool
    {
        if ($ignoreId !== null) {
            $stmt = $this->pdo->prepare('SELECT 1 FROM inventory_categories WHERE code = :code AND id <> :id LIMIT 1');
            $stmt->execute([':code' => $code, ':id' => $ignoreId]);
        } else {
            $stmt = $this->pdo->prepare('SELECT 1 FROM inventory_categories WHERE code = :code LIMIT 1');
            $stmt->execute([':code' => $code]);
        }
        return $stmt->fetchColumn() !== false;
    }

    public function insertCategory(string $code, string $name, ?string $description): int
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO inventory_categories (code, name, description, is_active) VALUES (:code, :name, :desc, 1)'
        );
        $stmt->execute([':code' => $code, ':name' => $name, ':desc' => $description]);
        return (int) $this->pdo->lastInsertId();
    }

    /** Reads shared active locations from asset_locations (PRD §5.5), enriched with hierarchy path. @return list<array<string, mixed>> */
    public function listActiveLocations(): array
    {
        $stmt = $this->pdo->query(
            'SELECT id, parent_id, code, name, location_type, is_active FROM asset_locations ORDER BY name ASC'
        );
        $all = $stmt->fetchAll(PDO::FETCH_ASSOC);
        if (!is_array($all) || $all === []) {
            return [];
        }
        $byId = [];
        foreach ($all as $row) {
            $byId[(int) $row['id']] = $row;
        }
        $out = [];
        foreach ($all as $row) {
            if ((int) $row['is_active'] !== 1) {
                continue;
            }
            $parts = [(string) $row['name']];
            $visited = [(int) $row['id'] => true];
            $pid = $row['parent_id'] !== null ? (int) $row['parent_id'] : null;
            while ($pid !== null && isset($byId[$pid]) && !isset($visited[$pid])) {
                $visited[$pid] = true;
                array_unshift($parts, (string) $byId[$pid]['name']);
                $pid = $byId[$pid]['parent_id'] !== null ? (int) $byId[$pid]['parent_id'] : null;
            }
            $out[] = [
                'id' => (int) $row['id'],
                'parent_id' => $row['parent_id'] !== null ? (int) $row['parent_id'] : null,
                'code' => (string) $row['code'],
                'name' => (string) $row['name'],
                'path' => implode(' / ', $parts),
                'location_type' => $row['location_type'] !== null ? (string) $row['location_type'] : null,
            ];
        }
        usort($out, static fn (array $a, array $b): int => strcasecmp((string) $a['path'], (string) $b['path']));
        return $out;
    }

    public function locationExistsActive(int $id): bool
    {
        $stmt = $this->pdo->prepare('SELECT 1 FROM asset_locations WHERE id = :id AND is_active = 1 LIMIT 1');
        $stmt->execute([':id' => $id]);
        return $stmt->fetchColumn() !== false;
    }

    public function findLocationById(int $id): ?array
    {
        $stmt = $this->pdo->prepare('SELECT id, code, name, is_active FROM asset_locations WHERE id = :id LIMIT 1');
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $row : null;
    }

    public function skuExists(string $sku, ?int $ignoreId = null): bool
    {
        if ($ignoreId !== null) {
            $stmt = $this->pdo->prepare('SELECT 1 FROM inventory_items WHERE sku = :sku AND id <> :id LIMIT 1');
            $stmt->execute([':sku' => $sku, ':id' => $ignoreId]);
        } else {
            $stmt = $this->pdo->prepare('SELECT 1 FROM inventory_items WHERE sku = :sku LIMIT 1');
            $stmt->execute([':sku' => $sku]);
        }
        return $stmt->fetchColumn() !== false;
    }

    /** @return array<string, mixed>|null */
    public function findItemById(int $id): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT i.*, c.name AS category_name, c.code AS category_code,
                    l.name AS default_location_name, l.code AS default_location_code,
                    COALESCE((SELECT SUM(b.on_hand_qty) FROM inventory_stock_balances b WHERE b.item_id = i.id), 0.000) AS total_on_hand,
                    COALESCE((SELECT SUM(b.issued_qty) FROM inventory_stock_balances b WHERE b.item_id = i.id), 0.000) AS total_issued,
                    (SELECT COUNT(*) FROM inventory_movements m WHERE m.item_id = i.id) AS movement_count
               FROM inventory_items i
               LEFT JOIN inventory_categories c ON c.id = i.category_id
               LEFT JOIN asset_locations l ON l.id = i.default_location_id
              WHERE i.id = :id
              LIMIT 1'
        );
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $row : null;
    }

    /** Locks an item row inside an open InnoDB transaction. @return array<string, mixed>|null */
    public function lockItemById(int $id): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM inventory_items WHERE id = :id LIMIT 1 FOR UPDATE');
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $row : null;
    }

    public function hasMovements(int $itemId): bool
    {
        $stmt = $this->pdo->prepare('SELECT 1 FROM inventory_movements WHERE item_id = :id LIMIT 1');
        $stmt->execute([':id' => $itemId]);
        return $stmt->fetchColumn() !== false;
    }

    /** @param array<string, mixed> $data */
    public function insertItem(array $data): int
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO inventory_items
                (item_code, sku, name, description, category_id, item_type, base_unit, min_stock_qty, default_location_id, is_active, created_by)
             VALUES
                (:code, :sku, :name, :desc, :cat_id, :item_type, :base_unit, :min_qty, :loc_id, 1, :created_by)'
        );
        $stmt->execute([
            ':code' => $data['item_code'],
            ':sku' => $data['sku'],
            ':name' => $data['name'],
            ':desc' => $data['description'],
            ':cat_id' => $data['category_id'],
            ':item_type' => $data['item_type'],
            ':base_unit' => $data['base_unit'],
            ':min_qty' => $data['min_stock_qty'],
            ':loc_id' => $data['default_location_id'],
            ':created_by' => $data['created_by'],
        ]);
        return (int) $this->pdo->lastInsertId();
    }

    /** Updates item metadata only — NEVER stock quantities (PRD INV-02). @param array<string, mixed> $data */
    public function updateItemMetadata(int $id, array $data): void
    {
        $stmt = $this->pdo->prepare(
            'UPDATE inventory_items
                SET sku = :sku,
                    name = :name,
                    description = :desc,
                    category_id = :cat_id,
                    item_type = :item_type,
                    base_unit = :base_unit,
                    min_stock_qty = :min_qty,
                    default_location_id = :loc_id
              WHERE id = :id'
        );
        $stmt->execute([
            ':sku' => $data['sku'],
            ':name' => $data['name'],
            ':desc' => $data['description'],
            ':cat_id' => $data['category_id'],
            ':item_type' => $data['item_type'],
            ':base_unit' => $data['base_unit'],
            ':min_qty' => $data['min_stock_qty'],
            ':loc_id' => $data['default_location_id'],
            ':id' => $id,
        ]);
    }

    public function setItemActive(int $id, bool $active): void
    {
        $stmt = $this->pdo->prepare('UPDATE inventory_items SET is_active = :active WHERE id = :id');
        $stmt->execute([':active' => $active ? 1 : 0, ':id' => $id]);
    }

    /**
     * @param array<string, mixed> $filters
     * @return array{items:list<array<string,mixed>>, total:int, page:int, per_page:int, total_pages:int}
     */
    public function searchItems(array $filters, int $page = 1, int $perPage = 25): array
    {
        $page = max(1, $page);
        $perPage = max(1, min(5000, $perPage));
        [$whereSql, $params] = $this->buildItemWhere($filters);

        $countSql = "SELECT COUNT(*)
                       FROM inventory_items i
                       LEFT JOIN (
                           SELECT item_id, SUM(on_hand_qty) AS total_on_hand, SUM(issued_qty) AS total_issued
                             FROM inventory_stock_balances
                            GROUP BY item_id
                       ) bal ON bal.item_id = i.id
                      {$whereSql}";
        $countStmt = $this->pdo->prepare($countSql);
        $countStmt->execute($params);
        $total = (int) $countStmt->fetchColumn();
        $totalPages = max(1, (int) ceil($total / $perPage));
        $offset = ($page - 1) * $perPage;

        $sql = "SELECT i.id, i.item_code, i.sku, i.name, i.item_type, i.base_unit, i.min_stock_qty, i.is_active,
                       c.name AS category_name,
                       l.name AS default_location_name, l.code AS default_location_code,
                       COALESCE(bal.total_on_hand, 0.000) AS total_on_hand,
                       COALESCE(bal.total_issued, 0.000) AS total_issued,
                       (SELECT COUNT(*) FROM inventory_unit_conversions u WHERE u.item_id = i.id) AS conversion_count
                  FROM inventory_items i
                  LEFT JOIN inventory_categories c ON c.id = i.category_id
                  LEFT JOIN asset_locations l ON l.id = i.default_location_id
                  LEFT JOIN (
                      SELECT item_id, SUM(on_hand_qty) AS total_on_hand, SUM(issued_qty) AS total_issued
                        FROM inventory_stock_balances
                       GROUP BY item_id
                  ) bal ON bal.item_id = i.id
                 {$whereSql}
                 ORDER BY i.is_active DESC, i.name ASC, i.id ASC
                 LIMIT {$perPage} OFFSET {$offset}";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        $items = $stmt->fetchAll(PDO::FETCH_ASSOC);

        return [
            'items' => is_array($items) ? $items : [],
            'total' => $total,
            'page' => $page,
            'per_page' => $perPage,
            'total_pages' => $totalPages,
        ];
    }

    /** @param array<string, mixed> $filters @return list<array<string, mixed>> */
    public function exportItems(array $filters, int $limit = 5000): array
    {
        return $this->searchItems($filters, 1, min(5000, max(1, $limit)))['items'];
    }

    /** @return array{0:string, 1:array<string, mixed>} */
    private function buildItemWhere(array $filters): array
    {
        $conds = [];
        $params = [];

        $status = (string) ($filters['status'] ?? 'active');
        if ($status === 'active') {
            $conds[] = 'i.is_active = 1';
        } elseif ($status === 'inactive') {
            $conds[] = 'i.is_active = 0';
        }

        $type = (string) ($filters['item_type'] ?? '');
        if (in_array($type, InventoryRules::ITEM_TYPES, true)) {
            $conds[] = 'i.item_type = :item_type';
            $params[':item_type'] = $type;
        }

        $catId = (int) ($filters['category_id'] ?? 0);
        if ($catId > 0) {
            $conds[] = 'i.category_id = :cat_id';
            $params[':cat_id'] = $catId;
        }

        $locId = (int) ($filters['location_id'] ?? 0);
        if ($locId > 0) {
            $conds[] = '(i.default_location_id = :loc_id_1 OR EXISTS (SELECT 1 FROM inventory_stock_balances b2 WHERE b2.item_id = i.id AND b2.location_id = :loc_id_2 AND (b2.on_hand_qty > 0 OR b2.issued_qty > 0)))';
            $params[':loc_id_1'] = $locId;
            $params[':loc_id_2'] = $locId;
        }

        $stock = (string) ($filters['stock'] ?? '');
        if ($stock === 'low') {
            $conds[] = 'i.min_stock_qty > 0 AND COALESCE(bal.total_on_hand, 0.000) <= i.min_stock_qty AND COALESCE(bal.total_on_hand, 0.000) > 0';
        } elseif ($stock === 'out') {
            $conds[] = 'COALESCE(bal.total_on_hand, 0.000) <= 0';
        } elseif ($stock === 'low_or_out') {
            $conds[] = '((i.min_stock_qty > 0 AND COALESCE(bal.total_on_hand, 0.000) <= i.min_stock_qty) OR COALESCE(bal.total_on_hand, 0.000) <= 0)';
        }

        $q = trim((string) ($filters['q'] ?? ''));
        if ($q !== '') {
            $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $q) . '%';
            $conds[] = "(i.item_code LIKE :q1 OR i.name LIKE :q2 OR COALESCE(i.sku, '') LIKE :q3 OR COALESCE(i.description, '') LIKE :q4)";
            $params[':q1'] = $like;
            $params[':q2'] = $like;
            $params[':q3'] = $like;
            $params[':q4'] = $like;
        }

        return [$conds === [] ? '' : 'WHERE ' . implode(' AND ', $conds), $params];
    }

    /** @return array{active_items:int, low_stock:int, out_of_stock:int, reusable_issued:string, pending_adjustments:int} */
    public function summary(): array
    {
        $sql = 'SELECT COUNT(*) AS active_items,
                       SUM(CASE WHEN i.min_stock_qty > 0 AND COALESCE(bal.on_hand, 0) > 0 AND COALESCE(bal.on_hand, 0) <= i.min_stock_qty THEN 1 ELSE 0 END) AS low_stock,
                       SUM(CASE WHEN COALESCE(bal.on_hand, 0) <= 0 THEN 1 ELSE 0 END) AS out_of_stock,
                       COALESCE(SUM(CASE WHEN i.item_type = \'reusable\' THEN COALESCE(bal.issued, 0) ELSE 0 END), 0.000) AS reusable_issued
                  FROM inventory_items i
                  LEFT JOIN (
                      SELECT item_id, SUM(on_hand_qty) AS on_hand, SUM(issued_qty) AS issued
                        FROM inventory_stock_balances
                       GROUP BY item_id
                  ) bal ON bal.item_id = i.id
                 WHERE i.is_active = 1';
        $row = $this->pdo->query($sql)->fetch(PDO::FETCH_ASSOC) ?: [];
        $pendingAdj = (int) $this->pdo->query("SELECT COUNT(*) FROM inventory_adjustments WHERE status = 'pending'")->fetchColumn();
        return [
            'active_items' => (int) ($row['active_items'] ?? 0),
            'low_stock' => (int) ($row['low_stock'] ?? 0),
            'out_of_stock' => (int) ($row['out_of_stock'] ?? 0),
            'reusable_issued' => (string) ($row['reusable_issued'] ?? '0.000'),
            'pending_adjustments' => $pendingAdj,
        ];
    }

    /** @return list<array<string, mixed>> */
    public function listSelectableActiveItems(): array
    {
        $sql = 'SELECT i.id, i.item_code, i.name, i.item_type, i.base_unit, i.default_location_id,
                       COALESCE((SELECT SUM(b.on_hand_qty) FROM inventory_stock_balances b WHERE b.item_id = i.id), 0.000) AS total_on_hand
                  FROM inventory_items i
                 WHERE i.is_active = 1
                 ORDER BY i.name ASC, i.item_code ASC';
        $rows = $this->pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC);
        return is_array($rows) ? $rows : [];
    }

    /** @return list<array<string, mixed>> */
    public function listConversionsForItem(int $itemId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT id, item_id, from_unit, to_base_factor, created_at
               FROM inventory_unit_conversions
              WHERE item_id = :id
              ORDER BY from_unit ASC'
        );
        $stmt->execute([':id' => $itemId]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        return is_array($rows) ? $rows : [];
    }

    /** @return array<string, string> Map `from_unit => to_base_factor` */
    public function conversionMapForItem(int $itemId): array
    {
        $map = [];
        foreach ($this->listConversionsForItem($itemId) as $row) {
            $map[(string) $row['from_unit']] = (string) $row['to_base_factor'];
        }
        return $map;
    }

    /** @return array<int, array<string, string>> Map `item_id => [from_unit => to_base_factor]` */
    public function allConversionMaps(): array
    {
        $rows = $this->pdo->query('SELECT item_id, from_unit, to_base_factor FROM inventory_unit_conversions')->fetchAll(PDO::FETCH_ASSOC);
        $out = [];
        foreach (is_array($rows) ? $rows : [] as $row) {
            $out[(int) $row['item_id']][(string) $row['from_unit']] = (string) $row['to_base_factor'];
        }
        return $out;
    }

    public function conversionExists(int $itemId, string $fromUnit): bool
    {
        $stmt = $this->pdo->prepare('SELECT 1 FROM inventory_unit_conversions WHERE item_id = :id AND from_unit = :u LIMIT 1');
        $stmt->execute([':id' => $itemId, ':u' => $fromUnit]);
        return $stmt->fetchColumn() !== false;
    }

    public function insertConversion(int $itemId, string $fromUnit, string $factor, int $actorUserId): int
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO inventory_unit_conversions (item_id, from_unit, to_base_factor, created_by)
             VALUES (:id, :u, :f, :by)'
        );
        $stmt->execute([':id' => $itemId, ':u' => $fromUnit, ':f' => $factor, ':by' => $actorUserId > 0 ? $actorUserId : null]);
        return (int) $this->pdo->lastInsertId();
    }

    public function findConversionById(int $conversionId, int $itemId): ?array
    {
        $stmt = $this->pdo->prepare('SELECT id, item_id, from_unit, to_base_factor FROM inventory_unit_conversions WHERE id = :cid AND item_id = :iid LIMIT 1');
        $stmt->execute([':cid' => $conversionId, ':iid' => $itemId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $row : null;
    }

    public function deleteConversion(int $conversionId, int $itemId): void
    {
        $stmt = $this->pdo->prepare('DELETE FROM inventory_unit_conversions WHERE id = :cid AND item_id = :iid');
        $stmt->execute([':cid' => $conversionId, ':iid' => $itemId]);
    }

    /** @return list<array<string, mixed>> */
    public function listBalancesForItem(int $itemId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT b.id, b.item_id, b.location_id, b.on_hand_qty, b.issued_qty, b.updated_at,
                    l.code AS location_code, l.name AS location_name
               FROM inventory_stock_balances b
               INNER JOIN asset_locations l ON l.id = b.location_id
              WHERE b.item_id = :id AND (b.on_hand_qty > 0 OR b.issued_qty > 0)
              ORDER BY l.name ASC'
        );
        $stmt->execute([':id' => $itemId]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        return is_array($rows) ? $rows : [];
    }

    /**
     * Atomically creates (if absent) and row-locks the balance row for `(item_id, location_id)`.
     * MUST be called inside an active InnoDB transaction (PRD INV-02 / Arch §8).
     *
     * @return array{id:int, item_id:int, location_id:int, on_hand_qty:string, issued_qty:string}
     */
    public function lockOrCreateBalance(int $itemId, int $locationId): array
    {
        $ins = $this->pdo->prepare(
            'INSERT IGNORE INTO inventory_stock_balances (item_id, location_id, on_hand_qty, issued_qty)
             VALUES (:item_id, :loc_id, 0.000, 0.000)'
        );
        $ins->execute([':item_id' => $itemId, ':loc_id' => $locationId]);

        $sel = $this->pdo->prepare(
            'SELECT id, item_id, location_id, on_hand_qty, issued_qty
               FROM inventory_stock_balances
              WHERE item_id = :item_id AND location_id = :loc_id
              LIMIT 1
              FOR UPDATE'
        );
        $sel->execute([':item_id' => $itemId, ':loc_id' => $locationId]);
        $row = $sel->fetch(PDO::FETCH_ASSOC);
        return [
            'id' => (int) $row['id'],
            'item_id' => (int) $row['item_id'],
            'location_id' => (int) $row['location_id'],
            'on_hand_qty' => (string) $row['on_hand_qty'],
            'issued_qty' => (string) $row['issued_qty'],
        ];
    }

    public function updateBalance(int $balanceId, string $onHandQty, string $issuedQty): void
    {
        $stmt = $this->pdo->prepare(
            'UPDATE inventory_stock_balances SET on_hand_qty = :on_hand, issued_qty = :issued WHERE id = :id'
        );
        $stmt->execute([':on_hand' => $onHandQty, ':issued' => $issuedQty, ':id' => $balanceId]);
    }

    /** @return list<array<string, mixed>> */
    public function auditEventsForItem(int $itemId, int $limit = 50): array
    {
        $limit = max(1, min(200, $limit));
        $stmt = $this->pdo->prepare(
            "SELECT id, operation, actor_name, summary, outcome, occurred_at
               FROM business_audit_events
              WHERE module = 'inventory' AND entity_type = 'inventory_item' AND entity_id = :id
              ORDER BY occurred_at DESC, id DESC
              LIMIT {$limit}"
        );
        $stmt->execute([':id' => $itemId]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        return is_array($rows) ? $rows : [];
    }
}
