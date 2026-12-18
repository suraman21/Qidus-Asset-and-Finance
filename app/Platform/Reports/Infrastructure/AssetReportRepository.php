<?php

declare(strict_types=1);

namespace App\Platform\Reports\Infrastructure;

use PDO;
use PDOStatement;

/**
 * Read-only SQL repository backing all 11 Asset Department reports (PRD §14).
 *
 * Uses strictly unique PDO named parameters (compatible with ATTR_EMULATE_PREPARES=false),
 * overflow-safe NBV expressions matching AssetRepository, ONLY_FULL_GROUP_BY-safe GROUP BY
 * clauses, and table-existence checks so partial-schema tests degrade gracefully.
 */
final class AssetReportRepository
{
    public const int DEFAULT_PER_PAGE = 50;
    public const int MAX_PER_PAGE = 100;
    public const int PRINT_MAX_ROWS = 1000;
    public const int EXPORT_MAX_ROWS = 10000;

    /** @var array<string, bool> */
    private array $tableCache = [];

    public function __construct(private readonly PDO $pdo)
    {
    }

    /**
     * Loads dropdown filter options for a report definition.
     *
     * @param list<string> $filterKeys
     * @return array{categories:list<array{id:int, name:string}>, inv_categories:list<array{id:int, name:string}>, locations:list<array{id:int, name:string}>, suppliers:list<array{id:int, name:string}>}
     */
    public function listFilterOptions(array $filterKeys): array
    {
        $out = [
            'categories' => [],
            'inv_categories' => [],
            'locations' => [],
            'suppliers' => [],
        ];
        if (in_array('category_id', $filterKeys, true) && $this->tableExists('asset_categories')) {
            $out['categories'] = $this->fetchIdName('SELECT id, name FROM asset_categories ORDER BY sort_order ASC, name ASC');
        }
        if (in_array('inv_category_id', $filterKeys, true) && $this->tableExists('inventory_categories')) {
            $out['inv_categories'] = $this->fetchIdName('SELECT id, name FROM inventory_categories ORDER BY name ASC');
        }
        if (in_array('location_id', $filterKeys, true) && $this->tableExists('asset_locations')) {
            $out['locations'] = $this->fetchIdName('SELECT id, name FROM asset_locations ORDER BY name ASC');
        }
        if (in_array('supplier_id', $filterKeys, true) && $this->tableExists('procurement_suppliers')) {
            $out['suppliers'] = $this->fetchIdName('SELECT id, name FROM procurement_suppliers ORDER BY name ASC');
        }
        return $out;
    }

    /**
     * Executes a report query in paged (`$exportLimit === null`) or capped (`$exportLimit > 0`) mode.
     *
     * @param array<string, mixed> $filters
     * @param array{can_view_assets:bool, can_view_inventory:bool} $caps
     * @return array{items:list<array<string, mixed>>, total:int, page:int, per_page:int, total_pages:int, truncated:bool, totals:array<string, int|float|string>}
     */
    public function query(string $slug, array $filters, int $page, int $perPage, ?int $exportLimit, array $caps): array
    {
        $perPage = max(1, min(self::MAX_PER_PAGE, $perPage));
        $page = max(1, $page);
        if ($exportLimit !== null) {
            $exportLimit = max(1, min(self::EXPORT_MAX_ROWS, $exportLimit));
        }

        return match ($slug) {
            'asset-register' => $this->queryAssetRegister($filters, $page, $perPage, $exportLimit),
            'asset-depreciation' => $this->queryAssetDepreciation($filters, $page, $perPage, $exportLimit),
            'asset-custody' => $this->queryAssetCustody($filters, $page, $perPage, $exportLimit),
            'asset-maintenance' => $this->queryAssetMaintenance($filters, $page, $perPage, $exportLimit),
            'asset-approvals' => $this->queryAssetApprovals($filters, $page, $perPage, $exportLimit),
            'locations-summary' => $this->queryLocationsSummary($filters, $page, $perPage, $exportLimit, $caps),
            'inventory-stock' => $this->queryInventoryStock($filters, $page, $perPage, $exportLimit),
            'inventory-movements' => $this->queryInventoryMovements($filters, $page, $perPage, $exportLimit),
            'procurement-requests' => $this->queryProcurementRequests($filters, $page, $perPage, $exportLimit),
            'procurement-orders' => $this->queryProcurementOrders($filters, $page, $perPage, $exportLimit),
            'procurement-receipts' => $this->queryProcurementReceipts($filters, $page, $perPage, $exportLimit),
            default => $this->emptyResult($perPage),
        };
    }

    /** @param array<string, mixed> $f @return array<string, mixed> */
    private function queryAssetRegister(array $f, int $page, int $perPage, ?int $limit): array
    {
        if (!$this->tableExists('assets') || !$this->tableExists('asset_categories')) {
            return $this->emptyResult($perPage);
        }
        $where = ['1 = 1'];
        $params = [];
        if ($f['category_id'] > 0) {
            $where[] = 'a.category_id = :cat_id';
            $params[':cat_id'] = (int) $f['category_id'];
        }
        if ($f['location_id'] > 0) {
            $where[] = 'a.location_id = :loc_id';
            $params[':loc_id'] = (int) $f['location_id'];
        }
        if ($f['status'] !== '') {
            $where[] = 'a.status = :status';
            $params[':status'] = (string) $f['status'];
        }
        self::addEcKeyBounds($where, $params, 'a.acquisition_year', 'a.acquisition_month', 'a.acquisition_day', $f['from_key'], $f['to_key']);
        self::addSearch($where, $params, (string) $f['q'], ['a.asset_number', 'a.name', 'a.custodian_name', 'a.serial_number', 'a.supplier_name'], 'arq');

        $from = 'FROM assets a
                 JOIN asset_categories c ON c.id = a.category_id
                 LEFT JOIN asset_locations l ON l.id = a.location_id
                 WHERE ' . implode(' AND ', $where);
        $nbvExpr = 'GREATEST(0, CAST(a.acquisition_cost_cents AS SIGNED) - CAST(a.accumulated_depreciation_cents AS SIGNED))';

        $totals = $this->fetchTotals(
            "SELECT COUNT(*) AS cnt,
                    COALESCE(SUM(CAST(a.acquisition_cost_cents AS SIGNED)), 0) AS cost_cents,
                    COALESCE(SUM(CAST(a.accumulated_depreciation_cents AS SIGNED)), 0) AS dep_cents,
                    COALESCE(SUM({$nbvExpr}), 0) AS nbv_cents
               {$from}",
            $params,
        );

        return $this->paginate(
            "SELECT a.id, a.asset_number, a.name, c.name AS category_name, l.name AS location_name,
                    a.custodian_name, a.serial_number, a.status, a.condition_label, a.acquisition_date_ec,
                    a.acquisition_cost_cents, a.accumulated_depreciation_cents, {$nbvExpr} AS nbv_cents
               {$from}
              ORDER BY a.asset_number ASC, a.id ASC",
            $params,
            (int) ($totals['cnt'] ?? 0),
            $totals,
            $page,
            $perPage,
            $limit,
        );
    }

    /** @param array<string, mixed> $f @return array<string, mixed> */
    private function queryAssetDepreciation(array $f, int $page, int $perPage, ?int $limit): array
    {
        if (!$this->tableExists('asset_categories') || !$this->tableExists('assets')) {
            return $this->emptyResult($perPage);
        }
        $on = ['a.category_id = c.id'];
        $params = [];
        if ($f['location_id'] > 0) {
            $on[] = 'a.location_id = :loc_id';
            $params[':loc_id'] = (int) $f['location_id'];
        }
        if ($f['status'] !== '') {
            $on[] = 'a.status = :status';
            $params[':status'] = (string) $f['status'];
        }
        self::addEcKeyBounds($on, $params, 'a.acquisition_year', 'a.acquisition_month', 'a.acquisition_day', $f['from_key'], $f['to_key']);
        $nbvExpr = 'GREATEST(0, CAST(a.acquisition_cost_cents AS SIGNED) - CAST(a.accumulated_depreciation_cents AS SIGNED))';
        $onSql = implode(' AND ', $on);

        $grouped = "SELECT c.id, c.code, c.name, c.sort_order,
                           COUNT(a.id) AS asset_count,
                           SUM(CASE WHEN a.status = 'in_service' THEN 1 ELSE 0 END) AS in_service_count,
                           SUM(CASE WHEN a.status = 'under_repair' THEN 1 ELSE 0 END) AS under_repair_count,
                           SUM(CASE WHEN a.status IN ('retired', 'disposed') THEN 1 ELSE 0 END) AS closed_count,
                           COALESCE(SUM(CAST(a.acquisition_cost_cents AS SIGNED)), 0) AS cost_cents,
                           COALESCE(SUM(CAST(a.residual_value_cents AS SIGNED)), 0) AS residual_cents,
                           COALESCE(SUM(CAST(a.accumulated_depreciation_cents AS SIGNED)), 0) AS dep_cents,
                           COALESCE(SUM({$nbvExpr}), 0) AS nbv_cents
                      FROM asset_categories c
                      LEFT JOIN assets a ON {$onSql}
                     GROUP BY c.id, c.code, c.name, c.sort_order
                    HAVING COUNT(a.id) > 0";

        $totals = $this->fetchTotals(
            "SELECT COUNT(*) AS cat_count,
                    COALESCE(SUM(g.asset_count), 0) AS asset_count,
                    COALESCE(SUM(g.cost_cents), 0) AS cost_cents,
                    COALESCE(SUM(g.dep_cents), 0) AS dep_cents,
                    COALESCE(SUM(g.nbv_cents), 0) AS nbv_cents
               FROM ({$grouped}) g",
            $params,
        );

        return $this->paginate(
            "SELECT * FROM ({$grouped}) g ORDER BY g.sort_order ASC, g.name ASC",
            $params,
            (int) ($totals['cat_count'] ?? 0),
            $totals,
            $page,
            $perPage,
            $limit,
        );
    }

    /** @param array<string, mixed> $f @return array<string, mixed> */
    private function queryAssetCustody(array $f, int $page, int $perPage, ?int $limit): array
    {
        if (!$this->tableExists('asset_custody_records') || !$this->tableExists('assets')) {
            return $this->emptyResult($perPage);
        }
        $where = ['1 = 1'];
        $params = [];
        if ($f['location_id'] > 0) {
            $where[] = '(r.from_location_id = :floc OR r.to_location_id = :tloc)';
            $params[':floc'] = (int) $f['location_id'];
            $params[':tloc'] = (int) $f['location_id'];
        }
        if ($f['action_type'] !== '') {
            $where[] = 'r.action_type = :act';
            $params[':act'] = (string) $f['action_type'];
        }
        if (!empty($f['current_only'])) {
            $where[] = 'r.is_current = 1';
        }
        self::addEcKeyBounds($where, $params, 'r.handover_year', 'r.handover_month', 'r.handover_day', $f['from_key'], $f['to_key']);
        self::addSearch($where, $params, (string) $f['q'], ['r.reference_code', 'a.asset_number', 'a.name', 'r.from_custodian_name', 'r.to_custodian_name', 'r.to_department'], 'acq');

        $from = 'FROM asset_custody_records r
                 JOIN assets a ON a.id = r.asset_id
                 LEFT JOIN asset_locations fl ON fl.id = r.from_location_id
                 LEFT JOIN asset_locations tl ON tl.id = r.to_location_id
                 WHERE ' . implode(' AND ', $where);

        $totals = $this->fetchTotals(
            "SELECT COUNT(*) AS cnt,
                    COALESCE(SUM(CASE WHEN r.is_current = 1 THEN 1 ELSE 0 END), 0) AS current_cnt,
                    COALESCE(SUM(CASE WHEN r.acknowledged_at IS NULL THEN 1 ELSE 0 END), 0) AS unack_cnt,
                    COUNT(DISTINCT r.asset_id) AS asset_cnt
               {$from}",
            $params,
        );

        return $this->paginate(
            "SELECT r.id, r.reference_code, r.handover_date_ec, r.action_type, r.asset_id,
                    a.asset_number, a.name AS asset_name, r.from_custodian_name, r.to_custodian_name,
                    r.to_department, fl.name AS from_location, tl.name AS to_location,
                    r.condition_label, r.acknowledged_at, r.is_current
               {$from}
              ORDER BY r.handover_year DESC, r.handover_month DESC, r.handover_day DESC, r.id DESC",
            $params,
            (int) ($totals['cnt'] ?? 0),
            $totals,
            $page,
            $perPage,
            $limit,
        );
    }

    /** @param array<string, mixed> $f @return array<string, mixed> */
    private function queryAssetMaintenance(array $f, int $page, int $perPage, ?int $limit): array
    {
        if (!$this->tableExists('asset_maintenance_records') || !$this->tableExists('assets')) {
            return $this->emptyResult($perPage);
        }
        $where = ['1 = 1'];
        $params = [];
        if ($f['status'] !== '') {
            $where[] = 'r.status = :status';
            $params[':status'] = (string) $f['status'];
        }
        if ($f['priority'] !== '') {
            $where[] = 'r.priority = :prio';
            $params[':prio'] = (string) $f['priority'];
        }
        self::addEcKeyBounds($where, $params, 'r.reported_year', 'r.reported_month', 'r.reported_day', $f['from_key'], $f['to_key']);
        self::addSearch($where, $params, (string) $f['q'], ['r.reference_code', 'a.asset_number', 'a.name', 'r.title', 'r.provider_name'], 'amq');

        $from = 'FROM asset_maintenance_records r
                 JOIN assets a ON a.id = r.asset_id
                 WHERE ' . implode(' AND ', $where);

        $totals = $this->fetchTotals(
            "SELECT COUNT(*) AS cnt,
                    COALESCE(SUM(CASE WHEN r.status IN ('reported','approved','in_progress','waiting_for_parts') THEN 1 ELSE 0 END), 0) AS open_cnt,
                    COALESCE(SUM(COALESCE(r.estimated_cost_cents, 0)), 0) AS est_cents,
                    COALESCE(SUM(COALESCE(r.actual_cost_cents, 0)), 0) AS act_cents
               {$from}",
            $params,
        );

        return $this->paginate(
            "SELECT r.id, r.reference_code, r.reported_date_ec, r.asset_id, a.asset_number, a.name AS asset_name,
                    r.title, r.priority, r.status, r.provider_name, r.estimated_cost_cents, r.actual_cost_cents,
                    r.completed_date_ec
               {$from}
              ORDER BY r.reported_year DESC, r.reported_month DESC, r.reported_day DESC, r.id DESC",
            $params,
            (int) ($totals['cnt'] ?? 0),
            $totals,
            $page,
            $perPage,
            $limit,
        );
    }

    /** @param array<string, mixed> $f @return array<string, mixed> */
    private function queryAssetApprovals(array $f, int $page, int $perPage, ?int $limit): array
    {
        if (!$this->tableExists('asset_requests')) {
            return $this->emptyResult($perPage);
        }
        $where = ['1 = 1'];
        $params = [];
        if ($f['request_type'] !== '') {
            $where[] = 'r.request_type = :rtype';
            $params[':rtype'] = (string) $f['request_type'];
        }
        if ($f['status'] !== '') {
            $where[] = 'r.status = :status';
            $params[':status'] = (string) $f['status'];
        }
        if ($f['from_utc'] !== null) {
            $where[] = 'r.submitted_at >= :from_utc';
            $params[':from_utc'] = (string) $f['from_utc'];
        }
        if ($f['to_utc'] !== null) {
            $where[] = 'r.submitted_at < :to_utc';
            $params[':to_utc'] = (string) $f['to_utc'];
        }
        self::addSearch($where, $params, (string) $f['q'], ['r.reference_code', 'r.title', 'r.requested_by_name', 'r.decided_by_name', 'a.asset_number'], 'apq');

        $from = 'FROM asset_requests r
                 LEFT JOIN assets a ON a.id = r.asset_id
                 WHERE ' . implode(' AND ', $where);

        $totals = $this->fetchTotals(
            "SELECT COUNT(*) AS cnt,
                    COALESCE(SUM(CASE WHEN r.status = 'pending' THEN 1 ELSE 0 END), 0) AS pending_cnt,
                    COALESCE(SUM(CASE WHEN r.status = 'approved' THEN 1 ELSE 0 END), 0) AS approved_cnt,
                    COALESCE(SUM(COALESCE(r.amount_cents, 0)), 0) AS amount_cents
               {$from}",
            $params,
        );

        return $this->paginate(
            "SELECT r.id, r.reference_code, r.submitted_at, r.request_type, r.asset_id, a.asset_number,
                    r.title, r.status, r.is_urgent, r.requested_by_name, r.amount_cents,
                    r.decided_by_name, r.decided_at
               {$from}
              ORDER BY r.submitted_at DESC, r.id DESC",
            $params,
            (int) ($totals['cnt'] ?? 0),
            $totals,
            $page,
            $perPage,
            $limit,
        );
    }

    /**
     * @param array<string, mixed> $f
     * @param array{can_view_assets:bool, can_view_inventory:bool} $caps
     * @return array<string, mixed>
     */
    private function queryLocationsSummary(array $f, int $page, int $perPage, ?int $limit, array $caps): array
    {
        if (!$this->tableExists('asset_locations')) {
            return $this->emptyResult($perPage);
        }
        $showAst = !empty($caps['can_view_assets']) && $this->tableExists('assets');
        $showInv = !empty($caps['can_view_inventory']) && $this->tableExists('inventory_stock_balances');

        $where = ['1 = 1'];
        $params = [];
        if (!empty($f['active_only'])) {
            $where[] = 'l.is_active = 1';
        }
        self::addSearch($where, $params, (string) $f['q'], ['l.code', 'l.name', 'l.location_type', 'l.lead_name', 'p.name'], 'lcq');

        $astJoin = $showAst
            ? "LEFT JOIN (
                    SELECT location_id,
                           COUNT(*) AS asset_count,
                           COALESCE(SUM(CAST(acquisition_cost_cents AS SIGNED)), 0) AS cost_cents,
                           COALESCE(SUM(GREATEST(0, CAST(acquisition_cost_cents AS SIGNED) - CAST(accumulated_depreciation_cents AS SIGNED))), 0) AS nbv_cents
                      FROM assets
                     WHERE status <> 'disposed' AND location_id IS NOT NULL
                     GROUP BY location_id
               ) ast ON ast.location_id = l.id"
            : '';
        $invJoin = $showInv
            ? "LEFT JOIN (
                    SELECT location_id, COUNT(*) AS stocked_items
                      FROM inventory_stock_balances
                     WHERE on_hand_qty > 0
                     GROUP BY location_id
               ) inv ON inv.location_id = l.id"
            : '';

        $from = "FROM asset_locations l
                 LEFT JOIN asset_locations p ON p.id = l.parent_id
                 {$astJoin}
                 {$invJoin}
                 WHERE " . implode(' AND ', $where);

        $astSel = $showAst
            ? 'COALESCE(ast.asset_count, 0) AS asset_count, COALESCE(ast.cost_cents, 0) AS cost_cents, COALESCE(ast.nbv_cents, 0) AS nbv_cents'
            : 'NULL AS asset_count, NULL AS cost_cents, NULL AS nbv_cents';
        $invSel = $showInv ? 'COALESCE(inv.stocked_items, 0) AS stocked_items' : 'NULL AS stocked_items';

        $totals = $this->fetchTotals(
            "SELECT COUNT(*) AS cnt,
                    COALESCE(SUM(CASE WHEN l.is_active = 1 THEN 1 ELSE 0 END), 0) AS active_cnt,
                    " . ($showAst ? 'COALESCE(SUM(COALESCE(ast.asset_count, 0)), 0) AS asset_count, COALESCE(SUM(COALESCE(ast.nbv_cents, 0)), 0) AS nbv_cents' : '0 AS asset_count, 0 AS nbv_cents') . ",
                    " . ($showInv ? 'COALESCE(SUM(COALESCE(inv.stocked_items, 0)), 0) AS stocked_items' : '0 AS stocked_items') . "
               {$from}",
            $params,
        );
        $totals['show_ast'] = $showAst ? 1 : 0;
        $totals['show_inv'] = $showInv ? 1 : 0;

        return $this->paginate(
            "SELECT l.id, l.code, l.name, l.location_type, p.name AS parent_name, l.lead_name, l.is_active,
                    {$astSel}, {$invSel}
               {$from}
              ORDER BY l.code ASC, l.name ASC",
            $params,
            (int) ($totals['cnt'] ?? 0),
            $totals,
            $page,
            $perPage,
            $limit,
        );
    }

    /** @param array<string, mixed> $f @return array<string, mixed> */
    private function queryInventoryStock(array $f, int $page, int $perPage, ?int $limit): array
    {
        if (!$this->tableExists('inventory_items') || !$this->tableExists('inventory_stock_balances')) {
            return $this->emptyResult($perPage);
        }
        $where = ['i.is_active = 1'];
        $params = [];
        if ($f['inv_category_id'] > 0) {
            $where[] = 'i.category_id = :icat';
            $params[':icat'] = (int) $f['inv_category_id'];
        }
        if ($f['location_id'] > 0) {
            $where[] = 'COALESCE(b.location_id, i.default_location_id) = :loc';
            $params[':loc'] = (int) $f['location_id'];
        }
        if ($f['item_type'] !== '') {
            $where[] = 'i.item_type = :itype';
            $params[':itype'] = (string) $f['item_type'];
        }
        if ($f['stock_status'] === 'out_of_stock') {
            $where[] = 'COALESCE(b.on_hand_qty, 0) <= 0';
        } elseif ($f['stock_status'] === 'low_stock') {
            $where[] = 'i.min_stock_qty > 0 AND COALESCE(b.on_hand_qty, 0) > 0 AND COALESCE(b.on_hand_qty, 0) <= i.min_stock_qty';
        } elseif ($f['stock_status'] === 'ok') {
            $where[] = 'COALESCE(b.on_hand_qty, 0) > 0 AND (i.min_stock_qty = 0 OR COALESCE(b.on_hand_qty, 0) > i.min_stock_qty)';
        }
        self::addSearch($where, $params, (string) $f['q'], ['i.item_code', 'i.sku', 'i.name', 'c.name', 'l.name'], 'isq');

        $from = 'FROM inventory_items i
                 LEFT JOIN inventory_categories c ON c.id = i.category_id
                 LEFT JOIN inventory_stock_balances b ON b.item_id = i.id
                 LEFT JOIN asset_locations l ON l.id = COALESCE(b.location_id, i.default_location_id)
                 WHERE ' . implode(' AND ', $where);

        $statusCase = "CASE
            WHEN COALESCE(b.on_hand_qty, 0) <= 0 THEN 'out_of_stock'
            WHEN i.min_stock_qty > 0 AND COALESCE(b.on_hand_qty, 0) <= i.min_stock_qty THEN 'low_stock'
            ELSE 'ok'
        END";

        $totals = $this->fetchTotals(
            "SELECT COUNT(*) AS cnt,
                    COUNT(DISTINCT i.id) AS item_cnt,
                    COALESCE(SUM(CASE WHEN i.min_stock_qty > 0 AND COALESCE(b.on_hand_qty, 0) > 0 AND COALESCE(b.on_hand_qty, 0) <= i.min_stock_qty THEN 1 ELSE 0 END), 0) AS low_cnt,
                    COALESCE(SUM(CASE WHEN COALESCE(b.on_hand_qty, 0) <= 0 THEN 1 ELSE 0 END), 0) AS out_cnt
               {$from}",
            $params,
        );

        return $this->paginate(
            "SELECT i.id AS item_id, i.item_code, i.name, i.sku, c.name AS category_name, i.item_type,
                    l.name AS location_name, i.base_unit,
                    COALESCE(b.on_hand_qty, 0.000) AS on_hand_qty,
                    COALESCE(b.issued_qty, 0.000) AS issued_qty,
                    i.min_stock_qty,
                    {$statusCase} AS stock_status
               {$from}
              ORDER BY i.item_code ASC, l.name ASC",
            $params,
            (int) ($totals['cnt'] ?? 0),
            $totals,
            $page,
            $perPage,
            $limit,
        );
    }

    /** @param array<string, mixed> $f @return array<string, mixed> */
    private function queryInventoryMovements(array $f, int $page, int $perPage, ?int $limit): array
    {
        if (!$this->tableExists('inventory_movements') || !$this->tableExists('inventory_items')) {
            return $this->emptyResult($perPage);
        }
        $where = ['1 = 1'];
        $params = [];
        if ($f['location_id'] > 0) {
            $where[] = 'm.location_id = :loc';
            $params[':loc'] = (int) $f['location_id'];
        }
        if ($f['movement_type'] !== '') {
            $where[] = 'm.movement_type = :mtype';
            $params[':mtype'] = (string) $f['movement_type'];
        }
        self::addEcKeyBounds($where, $params, 'm.movement_year', 'm.movement_month', 'm.movement_day', $f['from_key'], $f['to_key']);
        self::addSearch($where, $params, (string) $f['q'], ['m.reference_code', 'i.item_code', 'i.name', 'm.supplier_name', 'm.recipient_name', 'm.purchase_reference', 'm.actor_name'], 'imq');

        $from = 'FROM inventory_movements m
                 JOIN inventory_items i ON i.id = m.item_id
                 JOIN asset_locations l ON l.id = m.location_id
                 WHERE ' . implode(' AND ', $where);

        $totals = $this->fetchTotals(
            "SELECT COUNT(*) AS cnt,
                    COALESCE(SUM(CASE WHEN m.movement_type = 'receive' THEN 1 ELSE 0 END), 0) AS recv_cnt,
                    COALESCE(SUM(CASE WHEN m.movement_type = 'issue' THEN 1 ELSE 0 END), 0) AS issue_cnt,
                    COALESCE(SUM(CASE WHEN m.movement_type = 'receive' THEN COALESCE(m.total_cost_cents, 0) ELSE 0 END), 0) AS recv_cost_cents
               {$from}",
            $params,
        );

        return $this->paginate(
            "SELECT m.id, m.reference_code, m.movement_date_ec, m.movement_type, m.item_id, i.item_code, i.name AS item_name,
                    l.name AS location_name, m.entered_qty, m.entered_unit, m.base_qty_delta, i.base_unit,
                    m.balance_after, m.total_cost_cents, m.supplier_name, m.recipient_name, m.purchase_reference, m.actor_name
               {$from}
              ORDER BY m.movement_year DESC, m.movement_month DESC, m.movement_day DESC, m.id DESC",
            $params,
            (int) ($totals['cnt'] ?? 0),
            $totals,
            $page,
            $perPage,
            $limit,
        );
    }

    /** @param array<string, mixed> $f @return array<string, mixed> */
    private function queryProcurementRequests(array $f, int $page, int $perPage, ?int $limit): array
    {
        if (!$this->tableExists('procurement_requests')) {
            return $this->emptyResult($perPage);
        }
        $where = ['1 = 1'];
        $params = [];
        if ($f['status'] !== '') {
            $where[] = 'r.status = :status';
            $params[':status'] = (string) $f['status'];
        }
        if ($f['priority'] !== '') {
            $where[] = 'r.priority = :prio';
            $params[':prio'] = (string) $f['priority'];
        }
        if ($f['location_id'] > 0) {
            $where[] = 'r.target_location_id = :loc';
            $params[':loc'] = (int) $f['location_id'];
        }
        self::addEcKeyBounds($where, $params, 'r.request_year', 'r.request_month', 'r.request_day', $f['from_key'], $f['to_key']);
        self::addSearch($where, $params, (string) $f['q'], ['r.request_number', 'r.title', 'r.requesting_department', 'r.preferred_supplier_name', 'r.requested_by_name'], 'prq');

        $from = 'FROM procurement_requests r
                 LEFT JOIN asset_locations l ON l.id = r.target_location_id
                 WHERE ' . implode(' AND ', $where);

        $totals = $this->fetchTotals(
            "SELECT COUNT(*) AS cnt,
                    COALESCE(SUM(CASE WHEN r.status IN ('draft','submitted','returned') THEN 1 ELSE 0 END), 0) AS open_cnt,
                    COALESCE(SUM(CASE WHEN r.status IN ('approved','ordered','partially_received','received','closed') THEN 1 ELSE 0 END), 0) AS approved_cnt,
                    COALESCE(SUM(CAST(r.estimated_total_cents AS SIGNED)), 0) AS est_cents
               {$from}",
            $params,
        );

        return $this->paginate(
            "SELECT r.id, r.request_number, r.request_date_ec, r.title, r.requesting_department,
                    r.priority, r.status, r.preferred_supplier_name, l.name AS location_name,
                    r.estimated_total_cents, r.requested_by_name, r.needed_by_date_ec, r.self_approved
               {$from}
              ORDER BY r.request_year DESC, r.request_month DESC, r.request_day DESC, r.id DESC",
            $params,
            (int) ($totals['cnt'] ?? 0),
            $totals,
            $page,
            $perPage,
            $limit,
        );
    }

    /** @param array<string, mixed> $f @return array<string, mixed> */
    private function queryProcurementOrders(array $f, int $page, int $perPage, ?int $limit): array
    {
        if (!$this->tableExists('procurement_orders') || !$this->tableExists('procurement_requests')) {
            return $this->emptyResult($perPage);
        }
        $where = ['1 = 1'];
        $params = [];
        if ($f['status'] !== '') {
            $where[] = 'o.status = :status';
            $params[':status'] = (string) $f['status'];
        }
        if ($f['payment_status'] !== '') {
            $where[] = 'o.payment_status = :pstat';
            $params[':pstat'] = (string) $f['payment_status'];
        }
        if ($f['supplier_id'] > 0) {
            $where[] = 'o.supplier_id = :sup';
            $params[':sup'] = (int) $f['supplier_id'];
        }
        if ($f['location_id'] > 0) {
            $where[] = 'o.delivery_location_id = :loc';
            $params[':loc'] = (int) $f['location_id'];
        }
        self::addEcKeyBounds($where, $params, 'o.order_year', 'o.order_month', 'o.order_day', $f['from_key'], $f['to_key']);
        self::addSearch($where, $params, (string) $f['q'], ['o.po_number', 'r.request_number', 'o.supplier_name', 'o.issued_by_name'], 'poq');

        $from = 'FROM procurement_orders o
                 JOIN procurement_requests r ON r.id = o.request_id
                 JOIN asset_locations l ON l.id = o.delivery_location_id
                 WHERE ' . implode(' AND ', $where);

        $totals = $this->fetchTotals(
            "SELECT COUNT(*) AS cnt,
                    COALESCE(SUM(CASE WHEN o.status IN ('issued','partially_received') THEN 1 ELSE 0 END), 0) AS active_cnt,
                    COALESCE(SUM(CASE WHEN o.status <> 'cancelled' THEN CAST(o.tax_cents AS SIGNED) ELSE 0 END), 0) AS tax_cents,
                    COALESCE(SUM(CASE WHEN o.status <> 'cancelled' THEN CAST(o.total_cents AS SIGNED) ELSE 0 END), 0) AS total_cents
               {$from}",
            $params,
        );

        return $this->paginate(
            "SELECT o.id, o.po_number, o.order_date_ec, o.request_id, r.request_number, o.supplier_name,
                    l.name AS location_name, o.status, o.payment_status, o.subtotal_cents, o.tax_cents,
                    o.total_cents, o.expected_delivery_ec, o.issued_by_name
               {$from}
              ORDER BY o.order_year DESC, o.order_month DESC, o.order_day DESC, o.id DESC",
            $params,
            (int) ($totals['cnt'] ?? 0),
            $totals,
            $page,
            $perPage,
            $limit,
        );
    }

    /** @param array<string, mixed> $f @return array<string, mixed> */
    private function queryProcurementReceipts(array $f, int $page, int $perPage, ?int $limit): array
    {
        if (!$this->tableExists('procurement_receipts') || !$this->tableExists('procurement_receipt_lines') || !$this->tableExists('procurement_orders')) {
            return $this->emptyResult($perPage);
        }
        $where = ['1 = 1'];
        $params = [];
        if ($f['location_id'] > 0) {
            $where[] = 'g.location_id = :loc';
            $params[':loc'] = (int) $f['location_id'];
        }
        if ($f['posting_status'] === 'pending') {
            $where[] = 'COALESCE(rl.pending_lines, 0) > 0';
        } elseif ($f['posting_status'] === 'posted') {
            $where[] = 'COALESCE(rl.pending_lines, 0) = 0 AND COALESCE(rl.posted_lines, 0) > 0';
        } elseif ($f['posting_status'] === 'not_applicable') {
            $where[] = 'COALESCE(rl.pending_lines, 0) = 0 AND COALESCE(rl.posted_lines, 0) = 0';
        }
        self::addEcKeyBounds($where, $params, 'g.received_year', 'g.received_month', 'g.received_day', $f['from_key'], $f['to_key']);
        self::addSearch($where, $params, (string) $f['q'], ['g.grn_number', 'o.po_number', 'o.supplier_name', 'g.delivery_note_ref', 'g.received_by_name'], 'grq');

        $from = "FROM procurement_receipts g
                 JOIN procurement_orders o ON o.id = g.order_id
                 JOIN asset_locations l ON l.id = g.location_id
                 LEFT JOIN (
                     SELECT receipt_id,
                            COUNT(*) AS total_lines,
                            COALESCE(SUM(accepted_qty), 0.000) AS accepted_qty,
                            COALESCE(SUM(damaged_qty), 0.000) AS damaged_qty,
                            COALESCE(SUM(missing_qty), 0.000) AS missing_qty,
                            COALESCE(SUM(CASE WHEN posting_status = 'pending' THEN 1 ELSE 0 END), 0) AS pending_lines,
                            COALESCE(SUM(CASE WHEN posting_status = 'posted' THEN 1 ELSE 0 END), 0) AS posted_lines
                       FROM procurement_receipt_lines
                      GROUP BY receipt_id
                 ) rl ON rl.receipt_id = g.id
                 WHERE " . implode(' AND ', $where);

        $postCase = "CASE
            WHEN COALESCE(rl.pending_lines, 0) > 0 THEN 'pending'
            WHEN COALESCE(rl.posted_lines, 0) > 0 THEN 'posted'
            ELSE 'not_applicable'
        END";

        $totals = $this->fetchTotals(
            "SELECT COUNT(*) AS cnt,
                    COALESCE(SUM(CASE WHEN COALESCE(rl.pending_lines, 0) > 0 THEN 1 ELSE 0 END), 0) AS pending_grn,
                    COALESCE(SUM(CASE WHEN COALESCE(rl.damaged_qty, 0) > 0 OR COALESCE(rl.missing_qty, 0) > 0 THEN 1 ELSE 0 END), 0) AS disc_grn,
                    COALESCE(SUM(COALESCE(rl.total_lines, 0)), 0) AS total_lines
               {$from}",
            $params,
        );

        return $this->paginate(
            "SELECT g.id, g.grn_number, g.received_date_ec, g.order_id, o.po_number, o.supplier_name,
                    l.name AS location_name,
                    COALESCE(rl.accepted_qty, 0.000) AS accepted_qty,
                    COALESCE(rl.damaged_qty, 0.000) AS damaged_qty,
                    COALESCE(rl.missing_qty, 0.000) AS missing_qty,
                    {$postCase} AS posting_status,
                    g.delivery_note_ref, g.received_by_name
               {$from}
              ORDER BY g.received_year DESC, g.received_month DESC, g.received_day DESC, g.id DESC",
            $params,
            (int) ($totals['cnt'] ?? 0),
            $totals,
            $page,
            $perPage,
            $limit,
        );
    }

    /**
     * @param array<string, int|string> $params
     * @param array<string, int|float|string> $totals
     * @return array<string, mixed>
     */
    private function paginate(string $selectSql, array $params, int $total, array $totals, int $page, int $perPage, ?int $exportLimit): array
    {
        if ($total === 0) {
            return [
                'items' => [],
                'total' => 0,
                'page' => 1,
                'per_page' => $exportLimit ?? $perPage,
                'total_pages' => 1,
                'truncated' => false,
                'totals' => $totals,
            ];
        }

        if ($exportLimit !== null) {
            $stmt = $this->pdo->prepare($selectSql . ' LIMIT :lim');
            self::bindAll($stmt, $params);
            $stmt->bindValue(':lim', $exportLimit + 1, PDO::PARAM_INT);
            $stmt->execute();
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
            $truncated = count($rows) > $exportLimit;
            if ($truncated) {
                $rows = array_slice($rows, 0, $exportLimit);
            }
            return [
                'items' => $rows,
                'total' => $total,
                'page' => 1,
                'per_page' => $exportLimit,
                'total_pages' => 1,
                'truncated' => $truncated,
                'totals' => $totals,
            ];
        }

        $totalPages = max(1, (int) ceil($total / $perPage));
        $page = min($page, $totalPages);
        $offset = ($page - 1) * $perPage;

        $stmt = $this->pdo->prepare($selectSql . ' LIMIT :lim OFFSET :off');
        self::bindAll($stmt, $params);
        $stmt->bindValue(':lim', $perPage, PDO::PARAM_INT);
        $stmt->bindValue(':off', $offset, PDO::PARAM_INT);
        $stmt->execute();

        return [
            'items' => $stmt->fetchAll(PDO::FETCH_ASSOC),
            'total' => $total,
            'page' => $page,
            'per_page' => $perPage,
            'total_pages' => $totalPages,
            'truncated' => false,
            'totals' => $totals,
        ];
    }

    /** @param array<string, int|string> $params @return array<string, int|float|string> */
    private function fetchTotals(string $sql, array $params): array
    {
        $stmt = $this->pdo->prepare($sql);
        self::bindAll($stmt, $params);
        $stmt->execute();
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!is_array($row)) {
            return [];
        }
        $out = [];
        foreach ($row as $k => $v) {
            $out[(string) $k] = $v === null ? 0 : (is_numeric($v) && !str_contains((string) $v, '.') ? (int) $v : (string) $v);
        }
        return $out;
    }

    /** @return list<array{id:int, name:string}> */
    private function fetchIdName(string $sql): array
    {
        $stmt = $this->pdo->query($sql);
        $rows = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $rows[] = ['id' => (int) $r['id'], 'name' => (string) $r['name']];
        }
        return $rows;
    }

    /** @return array<string, mixed> */
    private function emptyResult(int $perPage): array
    {
        return [
            'items' => [],
            'total' => 0,
            'page' => 1,
            'per_page' => $perPage,
            'total_pages' => 1,
            'truncated' => false,
            'totals' => [],
        ];
    }

    /** @param list<string> $where @param array<string, int|string> $params */
    private static function addEcKeyBounds(array &$where, array &$params, string $y, string $m, string $d, ?int $fromKey, ?int $toKey): void
    {
        if ($fromKey !== null) {
            $where[] = "{$y} IS NOT NULL AND ({$y} * 10000 + {$m} * 100 + {$d}) >= :from_key";
            $params[':from_key'] = $fromKey;
        }
        if ($toKey !== null) {
            $where[] = "{$y} IS NOT NULL AND ({$y} * 10000 + {$m} * 100 + {$d}) <= :to_key";
            $params[':to_key'] = $toKey;
        }
    }

    /** @param list<string> $where @param array<string, int|string> $params @param list<string> $cols */
    private static function addSearch(array &$where, array &$params, string $q, array $cols, string $prefix): void
    {
        if ($q === '' || $cols === []) {
            return;
        }
        $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $q) . '%';
        $parts = [];
        foreach ($cols as $idx => $col) {
            $ph = ':' . $prefix . $idx;
            $parts[] = "{$col} LIKE {$ph}";
            $params[$ph] = $like;
        }
        $where[] = '(' . implode(' OR ', $parts) . ')';
    }

    /** @param array<string, int|string> $params */
    private static function bindAll(PDOStatement $stmt, array $params): void
    {
        foreach ($params as $k => $v) {
            $stmt->bindValue($k, $v, is_int($v) ? PDO::PARAM_INT : PDO::PARAM_STR);
        }
    }

    private function tableExists(string $table): bool
    {
        if (isset($this->tableCache[$table])) {
            return $this->tableCache[$table];
        }
        $stmt = $this->pdo->prepare(
            'SELECT COUNT(*) FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :tbl'
        );
        $stmt->execute([':tbl' => $table]);
        $exists = (int) $stmt->fetchColumn() > 0;
        $this->tableCache[$table] = $exists;
        return $exists;
    }
}
