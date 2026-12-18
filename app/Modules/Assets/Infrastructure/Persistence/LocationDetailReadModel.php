<?php

declare(strict_types=1);

namespace App\Modules\Assets\Infrastructure\Persistence;

use App\Modules\Assets\Domain\AssetStatusWorkflow;
use App\Platform\Units\UnitCatalog;
use PDO;

/**
 * Read-only query model powering the `/asset/locations` inventory summary and
 * `/asset/locations/{id}` detail page (PRD §5.5).
 *
 * Gracefully checks whether the Inventory tables are present so Assets-only
 * schema harnesses do not fail, and never queries restricted modules unless the
 * caller explicitly permits them after server-side Casbin checks.
 */
final class LocationDetailReadModel
{
    public const int DEFAULT_PER_PAGE = 25;
    public const int MAX_PER_PAGE = 100;

    private ?bool $inventoryReady = null;

    public function __construct(private readonly PDO $pdo)
    {
    }

    public function hasInventorySchema(): bool
    {
        if ($this->inventoryReady !== null) {
            return $this->inventoryReady;
        }
        $stmt = $this->pdo->prepare(
            "SELECT COUNT(*) FROM INFORMATION_SCHEMA.TABLES
              WHERE TABLE_SCHEMA = DATABASE()
                AND TABLE_NAME IN ('inventory_items', 'inventory_stock_balances', 'inventory_movements')"
        );
        $stmt->execute();
        $this->inventoryReady = (int) $stmt->fetchColumn() === 3;
        return $this->inventoryReady;
    }

    /**
     * Returns distinct stocked/issued inventory item IDs grouped by `location_id`
     * so hierarchy tree rollups count unique SKUs accurately without double-counting.
     *
     * @return array<int, list<int>>
     */
    public function inventoryItemIdsByLocation(): array
    {
        if (!$this->hasInventorySchema()) {
            return [];
        }
        $rows = $this->pdo->query(
            'SELECT location_id, item_id
               FROM inventory_stock_balances
              WHERE on_hand_qty > 0 OR issued_qty > 0'
        )->fetchAll(PDO::FETCH_ASSOC);

        $map = [];
        foreach ($rows as $row) {
            $locId = (int) $row['location_id'];
            $itemId = (int) $row['item_id'];
            $map[$locId][] = $itemId;
        }
        return $map;
    }

    /**
     * Top locations holding active inventory stock for the `/asset/locations` overview card.
     *
     * @return list<array{id:int, code:string, name:string, is_active:bool, in_stock_skus:int, issued_skus:int, low_stock_skus:int}>
     */
    public function topInventoryLocations(int $limit = 5): array
    {
        if (!$this->hasInventorySchema()) {
            return [];
        }
        $lim = max(1, min(20, $limit));
        $stmt = $this->pdo->prepare(
            'SELECT
                l.id, l.code, l.name, l.is_active,
                COUNT(DISTINCT CASE WHEN b.on_hand_qty > 0 THEN b.item_id END) AS in_stock_skus,
                COUNT(DISTINCT CASE WHEN b.issued_qty > 0 THEN b.item_id END) AS issued_skus,
                COUNT(DISTINCT CASE WHEN i.is_active = 1 AND i.min_stock_qty > 0 AND b.on_hand_qty > 0 AND b.on_hand_qty <= i.min_stock_qty THEN b.item_id END) AS low_stock_skus
               FROM inventory_stock_balances b
               INNER JOIN inventory_items i ON i.id = b.item_id
               INNER JOIN asset_locations l ON l.id = b.location_id
              WHERE b.on_hand_qty > 0 OR b.issued_qty > 0
              GROUP BY l.id, l.code, l.name, l.is_active
              ORDER BY in_stock_skus DESC, issued_skus DESC, l.name ASC
              LIMIT :lim'
        );
        $stmt->bindValue(':lim', $lim, PDO::PARAM_INT);
        $stmt->execute();

        $out = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $out[] = [
                'id' => (int) $row['id'],
                'code' => (string) $row['code'],
                'name' => (string) $row['name'],
                'is_active' => (int) $row['is_active'] === 1,
                'in_stock_skus' => (int) $row['in_stock_skus'],
                'issued_skus' => (int) $row['issued_skus'],
                'low_stock_skus' => (int) $row['low_stock_skus'],
            ];
        }
        return $out;
    }

    /**
     * Aggregated KPI and tab-badge counts across `$locationIds` (direct or subtree).
     *
     * @param list<int> $locationIds
     * @return array{
     *     asset_count:int,
     *     in_service_count:int,
     *     under_repair_count:int,
     *     missing_count:int,
     *     retired_count:int,
     *     disposed_count:int,
     *     total_cost_cents:int,
     *     total_nbv_cents:int,
     *     inventory_sku_count:int,
     *     inventory_in_stock_count:int,
     *     inventory_issued_count:int,
     *     inventory_low_stock_count:int,
     *     custody_movement_count:int,
     *     inventory_movement_count:int,
     *     total_movement_count:int
     * }
     */
    public function summaryForLocations(
        array $locationIds,
        bool $includeAssets,
        bool $includeInventory,
        bool $includeCustody,
        bool $includeInvMovements,
    ): array {
        $ids = self::cleanIds($locationIds);
        $out = [
            'asset_count' => 0,
            'in_service_count' => 0,
            'under_repair_count' => 0,
            'missing_count' => 0,
            'retired_count' => 0,
            'disposed_count' => 0,
            'total_cost_cents' => 0,
            'total_nbv_cents' => 0,
            'inventory_sku_count' => 0,
            'inventory_in_stock_count' => 0,
            'inventory_issued_count' => 0,
            'inventory_low_stock_count' => 0,
            'custody_movement_count' => 0,
            'inventory_movement_count' => 0,
            'total_movement_count' => 0,
        ];
        if ($ids === []) {
            return $out;
        }

        if ($includeAssets) {
            $params = [];
            $in = self::inClause('sa', $ids, $params);
            $stmt = $this->pdo->prepare(
                "SELECT
                    COUNT(CASE WHEN status <> 'disposed' THEN id END) AS asset_count,
                    COALESCE(SUM(CASE WHEN status = 'in_service' THEN 1 ELSE 0 END), 0) AS in_service_count,
                    COALESCE(SUM(CASE WHEN status = 'under_repair' THEN 1 ELSE 0 END), 0) AS under_repair_count,
                    COALESCE(SUM(CASE WHEN status = 'missing' THEN 1 ELSE 0 END), 0) AS missing_count,
                    COALESCE(SUM(CASE WHEN status = 'retired' THEN 1 ELSE 0 END), 0) AS retired_count,
                    COALESCE(SUM(CASE WHEN status = 'disposed' THEN 1 ELSE 0 END), 0) AS disposed_count,
                    COALESCE(SUM(CASE WHEN status <> 'disposed' THEN acquisition_cost_cents ELSE 0 END), 0) AS total_cost_cents,
                    COALESCE(SUM(CASE WHEN status <> 'disposed' THEN GREATEST(0, CAST(acquisition_cost_cents AS SIGNED) - CAST(accumulated_depreciation_cents AS SIGNED)) ELSE 0 END), 0) AS total_nbv_cents
                   FROM assets
                  WHERE location_id IN ({$in})"
            );
            $stmt->execute($params);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            if (is_array($row)) {
                $out['asset_count'] = (int) $row['asset_count'];
                $out['in_service_count'] = (int) $row['in_service_count'];
                $out['under_repair_count'] = (int) $row['under_repair_count'];
                $out['missing_count'] = (int) $row['missing_count'];
                $out['retired_count'] = (int) $row['retired_count'];
                $out['disposed_count'] = (int) $row['disposed_count'];
                $out['total_cost_cents'] = (int) $row['total_cost_cents'];
                $out['total_nbv_cents'] = (int) $row['total_nbv_cents'];
            }
        }

        if ($includeInventory && $this->hasInventorySchema()) {
            $params = [];
            $in = self::inClause('si', $ids, $params);
            $stmt = $this->pdo->prepare(
                "SELECT
                    COUNT(DISTINCT CASE WHEN b.on_hand_qty > 0 OR b.issued_qty > 0 THEN b.item_id END) AS sku_count,
                    COUNT(DISTINCT CASE WHEN b.on_hand_qty > 0 THEN b.item_id END) AS in_stock_count,
                    COUNT(DISTINCT CASE WHEN b.issued_qty > 0 THEN b.item_id END) AS issued_count,
                    COUNT(DISTINCT CASE WHEN i.is_active = 1 AND i.min_stock_qty > 0 AND b.on_hand_qty > 0 AND b.on_hand_qty <= i.min_stock_qty THEN b.item_id END) AS low_stock_count
                   FROM inventory_stock_balances b
                   INNER JOIN inventory_items i ON i.id = b.item_id
                  WHERE b.location_id IN ({$in})"
            );
            $stmt->execute($params);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            if (is_array($row)) {
                $out['inventory_sku_count'] = (int) $row['sku_count'];
                $out['inventory_in_stock_count'] = (int) $row['in_stock_count'];
                $out['inventory_issued_count'] = (int) $row['issued_count'];
                $out['inventory_low_stock_count'] = (int) $row['low_stock_count'];
            }
        }

        if ($includeCustody) {
            $params = [];
            $inFrom = self::inClause('scf', $ids, $params);
            $inTo = self::inClause('sct', $ids, $params);
            $stmt = $this->pdo->prepare(
                "SELECT COUNT(*) FROM asset_custody_records
                  WHERE from_location_id IN ({$inFrom}) OR to_location_id IN ({$inTo})"
            );
            $stmt->execute($params);
            $out['custody_movement_count'] = (int) $stmt->fetchColumn();
        }

        if ($includeInvMovements && $this->hasInventorySchema()) {
            $params = [];
            $in = self::inClause('sim', $ids, $params);
            $stmt = $this->pdo->prepare(
                "SELECT COUNT(*) FROM inventory_movements WHERE location_id IN ({$in})"
            );
            $stmt->execute($params);
            $out['inventory_movement_count'] = (int) $stmt->fetchColumn();
        }

        $out['total_movement_count'] = $out['custody_movement_count'] + $out['inventory_movement_count'];
        return $out;
    }

    /**
     * @param list<int> $locationIds
     * @return array{items:list<array<string, mixed>>, total:int, page:int, per_page:int, total_pages:int}
     */
    public function listAssets(array $locationIds, string $statusFilter = 'active', int $page = 1, int $perPage = self::DEFAULT_PER_PAGE): array
    {
        $ids = self::cleanIds($locationIds);
        $perPage = max(1, min(self::MAX_PER_PAGE, $perPage));
        $page = max(1, $page);
        if ($ids === []) {
            return ['items' => [], 'total' => 0, 'page' => 1, 'per_page' => $perPage, 'total_pages' => 1];
        }

        $countParams = [];
        $countIn = self::inClause('lac', $ids, $countParams);
        $statusSql = '';
        if ($statusFilter === 'all') {
            $statusSql = '';
        } elseif ($statusFilter !== '' && $statusFilter !== 'active' && in_array($statusFilter, AssetStatusWorkflow::STATUSES, true)) {
            $statusSql = ' AND a.status = :status';
            $countParams[':status'] = $statusFilter;
        } else {
            $statusSql = " AND a.status <> 'disposed'";
        }

        $countStmt = $this->pdo->prepare("SELECT COUNT(*) FROM assets a WHERE a.location_id IN ({$countIn}){$statusSql}");
        $countStmt->execute($countParams);
        $total = (int) $countStmt->fetchColumn();
        $totalPages = max(1, (int) ceil($total / $perPage));
        $page = min($page, $totalPages);
        $offset = ($page - 1) * $perPage;

        $params = [];
        $in = self::inClause('la', $ids, $params);
        if (isset($countParams[':status'])) {
            $params[':status'] = $countParams[':status'];
        }
        $stmt = $this->pdo->prepare(
            "SELECT
                a.id, a.asset_number, a.name, a.serial_number, a.custodian_name,
                a.status, a.condition_label, a.acquisition_date_ec,
                a.acquisition_cost_cents, a.accumulated_depreciation_cents,
                GREATEST(0, CAST(a.acquisition_cost_cents AS SIGNED) - CAST(a.accumulated_depreciation_cents AS SIGNED)) AS nbv_cents,
                c.name AS category_name, c.color_index AS category_color,
                l.id AS location_id, l.code AS location_code, l.name AS location_name
               FROM assets a
               INNER JOIN asset_categories c ON c.id = a.category_id
               INNER JOIN asset_locations l ON l.id = a.location_id
              WHERE a.location_id IN ({$in}){$statusSql}
              ORDER BY a.asset_number ASC
              LIMIT :lim OFFSET :off"
        );
        self::bindAll($stmt, $params, $perPage, $offset);
        $stmt->execute();

        $items = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $row['id'] = (int) $row['id'];
            $row['location_id'] = (int) $row['location_id'];
            $row['category_color'] = (int) $row['category_color'];
            $row['acquisition_cost_cents'] = (int) $row['acquisition_cost_cents'];
            $row['nbv_cents'] = (int) $row['nbv_cents'];
            $items[] = $row;
        }
        return [
            'items' => $items,
            'total' => $total,
            'page' => $page,
            'per_page' => $perPage,
            'total_pages' => $totalPages,
        ];
    }

    /**
     * @param list<int> $locationIds
     * @return array{items:list<array<string, mixed>>, total:int, page:int, per_page:int, total_pages:int}
     */
    public function listInventoryBalances(array $locationIds, bool $includeZero = false, int $page = 1, int $perPage = self::DEFAULT_PER_PAGE): array
    {
        $ids = self::cleanIds($locationIds);
        $perPage = max(1, min(self::MAX_PER_PAGE, $perPage));
        $page = max(1, $page);
        if ($ids === [] || !$this->hasInventorySchema()) {
            return ['items' => [], 'total' => 0, 'page' => 1, 'per_page' => $perPage, 'total_pages' => 1];
        }

        $zeroSql = $includeZero ? '' : ' AND (b.on_hand_qty > 0 OR b.issued_qty > 0)';

        $countParams = [];
        $countIn = self::inClause('lic', $ids, $countParams);
        $countStmt = $this->pdo->prepare(
            "SELECT COUNT(*) FROM inventory_stock_balances b WHERE b.location_id IN ({$countIn}){$zeroSql}"
        );
        $countStmt->execute($countParams);
        $total = (int) $countStmt->fetchColumn();
        $totalPages = max(1, (int) ceil($total / $perPage));
        $page = min($page, $totalPages);
        $offset = ($page - 1) * $perPage;

        $params = [];
        $in = self::inClause('li', $ids, $params);
        $stmt = $this->pdo->prepare(
            "SELECT
                b.id, b.item_id, b.location_id, b.on_hand_qty, b.issued_qty, b.updated_at,
                i.item_code, i.sku, i.name AS item_name, i.item_type, i.base_unit, i.min_stock_qty, i.is_active AS item_active,
                ic.name AS category_name,
                l.code AS location_code, l.name AS location_name
               FROM inventory_stock_balances b
               INNER JOIN inventory_items i ON i.id = b.item_id
               LEFT JOIN inventory_categories ic ON ic.id = i.category_id
               INNER JOIN asset_locations l ON l.id = b.location_id
              WHERE b.location_id IN ({$in}){$zeroSql}
              ORDER BY i.name ASC, l.name ASC
              LIMIT :lim OFFSET :off"
        );
        self::bindAll($stmt, $params, $perPage, $offset);
        $stmt->execute();

        $items = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $onHand = (string) $row['on_hand_qty'];
            $minStock = (string) $row['min_stock_qty'];
            if (UnitCatalog::compare($onHand, '0') <= 0) {
                $stockStatus = 'out';
            } elseif (UnitCatalog::compare($minStock, '0') > 0 && UnitCatalog::compare($onHand, $minStock) <= 0) {
                $stockStatus = 'low';
            } else {
                $stockStatus = 'ok';
            }
            $row['id'] = (int) $row['id'];
            $row['item_id'] = (int) $row['item_id'];
            $row['location_id'] = (int) $row['location_id'];
            $row['item_active'] = (int) $row['item_active'] === 1;
            $row['stock_status'] = $stockStatus;
            $items[] = $row;
        }
        return [
            'items' => $items,
            'total' => $total,
            'page' => $page,
            'per_page' => $perPage,
            'total_pages' => $totalPages,
        ];
    }

    /**
     * Unified, reverse-chronological movement history combining asset custody handovers
     * and inventory stock movements for `$locationIds`, respecting caller-supplied RBAC flags.
     *
     * @param list<int> $locationIds
     * @return array{items:list<array<string, mixed>>, total:int, page:int, per_page:int, total_pages:int}
     */
    public function listMovements(
        array $locationIds,
        bool $includeCustody,
        bool $includeInvMovements,
        string $kind = 'all',
        int $page = 1,
        int $perPage = self::DEFAULT_PER_PAGE,
    ): array {
        $ids = self::cleanIds($locationIds);
        $perPage = max(1, min(self::MAX_PER_PAGE, $perPage));
        $page = max(1, $page);

        $wantCustody = $includeCustody && ($kind === 'all' || $kind === 'custody');
        $wantInv = $includeInvMovements && $this->hasInventorySchema() && ($kind === 'all' || $kind === 'inventory');
        if ($ids === [] || (!$wantCustody && !$wantInv)) {
            return ['items' => [], 'total' => 0, 'page' => 1, 'per_page' => $perPage, 'total_pages' => 1];
        }

        $total = 0;
        if ($wantCustody) {
            $cp = [];
            $cf = self::inClause('mcf', $ids, $cp);
            $ct = self::inClause('mct', $ids, $cp);
            $cs = $this->pdo->prepare("SELECT COUNT(*) FROM asset_custody_records WHERE from_location_id IN ({$cf}) OR to_location_id IN ({$ct})");
            $cs->execute($cp);
            $total += (int) $cs->fetchColumn();
        }
        if ($wantInv) {
            $ip = [];
            $il = self::inClause('mil', $ids, $ip);
            $is = $this->pdo->prepare("SELECT COUNT(*) FROM inventory_movements WHERE location_id IN ({$il})");
            $is->execute($ip);
            $total += (int) $is->fetchColumn();
        }

        $totalPages = max(1, (int) ceil($total / $perPage));
        $page = min($page, $totalPages);
        $offset = ($page - 1) * $perPage;
        if ($total === 0) {
            return ['items' => [], 'total' => 0, 'page' => 1, 'per_page' => $perPage, 'total_pages' => 1];
        }

        $params = [];
        $branches = [];
        if ($wantCustody) {
            $bf = self::inClause('ucf', $ids, $params);
            $bt = self::inClause('uct', $ids, $params);
            $branches[] = "SELECT
                CAST('custody' AS CHAR(16)) COLLATE utf8mb4_unicode_ci AS kind,
                r.id AS record_id,
                r.reference_code COLLATE utf8mb4_unicode_ci AS reference_code,
                CAST(r.action_type AS CHAR(32)) COLLATE utf8mb4_unicode_ci AS sub_type,
                r.handover_date_ec COLLATE utf8mb4_unicode_ci AS date_ec,
                (CAST(r.handover_year AS UNSIGNED) * 10000 + CAST(r.handover_month AS UNSIGNED) * 100 + CAST(r.handover_day AS UNSIGNED)) AS sort_ymd,
                r.created_at AS occurred_at,
                r.issuing_user_name COLLATE utf8mb4_unicode_ci AS actor_name,
                r.asset_id AS subject_id,
                a.asset_number COLLATE utf8mb4_unicode_ci AS subject_code,
                a.name COLLATE utf8mb4_unicode_ci AS subject_name,
                r.from_location_id AS from_location_id,
                fl.name COLLATE utf8mb4_unicode_ci AS from_location_name,
                r.to_location_id AS to_location_id,
                tl.name COLLATE utf8mb4_unicode_ci AS to_location_name,
                r.from_custodian_name COLLATE utf8mb4_unicode_ci AS from_party,
                r.to_custodian_name COLLATE utf8mb4_unicode_ci AS to_party,
                r.condition_label COLLATE utf8mb4_unicode_ci AS extra_label,
                CAST(NULL AS CHAR(32)) COLLATE utf8mb4_unicode_ci AS qty_text,
                CAST(NULL AS CHAR(16)) COLLATE utf8mb4_unicode_ci AS unit_code,
                CAST(NULL AS CHAR(16)) COLLATE utf8mb4_unicode_ci AS base_unit,
                CAST(NULL AS CHAR(32)) COLLATE utf8mb4_unicode_ci AS delta_text,
                CASE WHEN r.acknowledged_at IS NOT NULL THEN 1 ELSE 0 END AS is_ack,
                r.reason COLLATE utf8mb4_unicode_ci AS note_text
               FROM asset_custody_records r
               INNER JOIN assets a ON a.id = r.asset_id
               LEFT JOIN asset_locations fl ON fl.id = r.from_location_id
               LEFT JOIN asset_locations tl ON tl.id = r.to_location_id
              WHERE r.from_location_id IN ({$bf}) OR r.to_location_id IN ({$bt})";
        }
        if ($wantInv) {
            $bi = self::inClause('uil', $ids, $params);
            $branches[] = "SELECT
                CAST('inventory' AS CHAR(16)) COLLATE utf8mb4_unicode_ci AS kind,
                m.id AS record_id,
                m.reference_code COLLATE utf8mb4_unicode_ci AS reference_code,
                CAST(m.movement_type AS CHAR(32)) COLLATE utf8mb4_unicode_ci AS sub_type,
                m.movement_date_ec COLLATE utf8mb4_unicode_ci AS date_ec,
                (CAST(m.movement_year AS UNSIGNED) * 10000 + CAST(m.movement_month AS UNSIGNED) * 100 + CAST(m.movement_day AS UNSIGNED)) AS sort_ymd,
                m.created_at AS occurred_at,
                COALESCE(m.actor_name, '') COLLATE utf8mb4_unicode_ci AS actor_name,
                m.item_id AS subject_id,
                i.item_code COLLATE utf8mb4_unicode_ci AS subject_code,
                i.name COLLATE utf8mb4_unicode_ci AS subject_name,
                CAST(NULL AS UNSIGNED) AS from_location_id,
                CAST(NULL AS CHAR(140)) COLLATE utf8mb4_unicode_ci AS from_location_name,
                m.location_id AS to_location_id,
                l.name COLLATE utf8mb4_unicode_ci AS to_location_name,
                m.supplier_name COLLATE utf8mb4_unicode_ci AS from_party,
                m.recipient_name COLLATE utf8mb4_unicode_ci AS to_party,
                CAST(m.return_outcome AS CHAR(60)) COLLATE utf8mb4_unicode_ci AS extra_label,
                CAST(m.entered_qty AS CHAR(32)) COLLATE utf8mb4_unicode_ci AS qty_text,
                m.entered_unit COLLATE utf8mb4_unicode_ci AS unit_code,
                i.base_unit COLLATE utf8mb4_unicode_ci AS base_unit,
                CAST(m.base_qty_delta AS CHAR(32)) COLLATE utf8mb4_unicode_ci AS delta_text,
                CASE WHEN m.acknowledged_at IS NOT NULL THEN 1 ELSE 0 END AS is_ack,
                COALESCE(m.purpose, m.purchase_reference) COLLATE utf8mb4_unicode_ci AS note_text
               FROM inventory_movements m
               INNER JOIN inventory_items i ON i.id = m.item_id
               INNER JOIN asset_locations l ON l.id = m.location_id
              WHERE m.location_id IN ({$bi})";
        }

        $inner = implode("\nUNION ALL\n", $branches);
        $sql = "SELECT * FROM (\n{$inner}\n) AS u
                 ORDER BY u.sort_ymd DESC, u.occurred_at DESC, u.record_id DESC
                 LIMIT :lim OFFSET :off";
        $stmt = $this->pdo->prepare($sql);
        self::bindAll($stmt, $params, $perPage, $offset);
        $stmt->execute();

        $scopeSet = array_flip($ids);
        $items = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $row['record_id'] = (int) $row['record_id'];
            $row['subject_id'] = (int) $row['subject_id'];
            $row['from_location_id'] = $row['from_location_id'] !== null ? (int) $row['from_location_id'] : null;
            $row['to_location_id'] = $row['to_location_id'] !== null ? (int) $row['to_location_id'] : null;
            $row['is_ack'] = (int) $row['is_ack'] === 1;
            if ((string) $row['kind'] === 'custody') {
                $inFrom = $row['from_location_id'] !== null && isset($scopeSet[$row['from_location_id']]);
                $inTo = $row['to_location_id'] !== null && isset($scopeSet[$row['to_location_id']]);
                $row['direction'] = ($inFrom && $inTo) ? 'internal' : ($inTo ? 'in' : 'out');
            } else {
                $delta = (string) ($row['delta_text'] ?? '0');
                $row['direction'] = UnitCatalog::compare($delta, '0') >= 0 ? 'in' : 'out';
            }
            $items[] = $row;
        }

        return [
            'items' => $items,
            'total' => $total,
            'page' => $page,
            'per_page' => $perPage,
            'total_pages' => $totalPages,
        ];
    }

    /**
     * @param list<int> $ids
     * @return list<int>
     */
    private static function cleanIds(array $ids): array
    {
        $seen = [];
        $out = [];
        foreach ($ids as $id) {
            $intId = (int) $id;
            if ($intId > 0 && !isset($seen[$intId])) {
                $seen[$intId] = true;
                $out[] = $intId;
            }
        }
        return $out;
    }

    /**
     * @param list<int> $ids
     * @param array<string, int|string> $params
     */
    private static function inClause(string $prefix, array $ids, array &$params): string
    {
        $holders = [];
        foreach ($ids as $idx => $id) {
            $key = ':' . $prefix . '_' . $idx;
            $holders[] = $key;
            $params[$key] = $id;
        }
        return implode(', ', $holders);
    }

    /** @param array<string, int|string> $params */
    private static function bindAll(\PDOStatement $stmt, array $params, int $limit, int $offset): void
    {
        foreach ($params as $key => $val) {
            $stmt->bindValue($key, $val, is_int($val) ? PDO::PARAM_INT : PDO::PARAM_STR);
        }
        $stmt->bindValue(':lim', $limit, PDO::PARAM_INT);
        $stmt->bindValue(':off', $offset, PDO::PARAM_INT);
    }
}
