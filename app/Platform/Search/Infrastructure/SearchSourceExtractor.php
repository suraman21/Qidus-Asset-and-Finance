<?php

declare(strict_types=1);

namespace App\Platform\Search\Infrastructure;

use App\Platform\Documents\Domain\DocumentCatalog;
use App\Platform\Search\Domain\SearchCatalog;
use PDO;

/**
 * Extracts normalized-ready projection rows and lightweight freshness watermarks
 * from the canonical MariaDB operational tables for each `SearchCatalog::TYPES` entry.
 */
final class SearchSourceExtractor
{
    /** @var ?array<string, true> */
    private ?array $existingTables = null;

    public function __construct(private readonly PDO $pdo)
    {
    }

    /**
     * Returns a cheap watermark (`count`, `max_id`, `max_stamp`) used to detect
     * inserts, updates, deletes, and soft-deletes without rewriting unchanged types.
     *
     * @return ?array{count:int, max_id:int, max_stamp:string}
     */
    public function watermark(string $entityType): ?array
    {
        $sql = match ($entityType) {
            SearchCatalog::TYPE_ASSET => $this->hasTables(['assets'])
                ? "SELECT COUNT(*) AS c, COALESCE(MAX(id), 0) AS mid, CONCAT_WS('|',
                      COALESCE(MAX(updated_at), ''),
                      COALESCE((SELECT MAX(updated_at) FROM asset_categories), ''),
                      COALESCE((SELECT MAX(updated_at) FROM asset_locations), '')
                   ) AS ms FROM assets"
                : null,
            SearchCatalog::TYPE_LOCATION => $this->hasTables(['asset_locations'])
                ? "SELECT COUNT(*) AS c, COALESCE(MAX(id), 0) AS mid, COALESCE(CAST(MAX(updated_at) AS CHAR), '') AS ms FROM asset_locations"
                : null,
            SearchCatalog::TYPE_CATEGORY => $this->hasTables(['asset_categories'])
                ? "SELECT COUNT(*) AS c, COALESCE(MAX(id), 0) AS mid, COALESCE(CAST(MAX(updated_at) AS CHAR), '') AS ms FROM asset_categories"
                : null,
            SearchCatalog::TYPE_CUSTODY => $this->hasTables(['asset_custody_records', 'assets'])
                ? "SELECT COUNT(*) AS c, COALESCE(MAX(id), 0) AS mid, CONCAT_WS('|',
                      COALESCE(MAX(created_at), ''),
                      COALESCE(MAX(acknowledged_at), ''),
                      COALESCE(SUM(is_current), 0),
                      COALESCE((SELECT MAX(updated_at) FROM assets), '')
                   ) AS ms FROM asset_custody_records"
                : null,
            SearchCatalog::TYPE_MAINTENANCE => $this->hasTables(['asset_maintenance_records', 'assets'])
                ? "SELECT COUNT(*) AS c, COALESCE(MAX(id), 0) AS mid, CONCAT_WS('|',
                      COALESCE(MAX(updated_at), ''),
                      COALESCE((SELECT MAX(updated_at) FROM assets), '')
                   ) AS ms FROM asset_maintenance_records"
                : null,
            SearchCatalog::TYPE_INVENTORY_ITEM => $this->hasTables(['inventory_items'])
                ? "SELECT COUNT(*) AS c, COALESCE(MAX(id), 0) AS mid, CONCAT_WS('|',
                      COALESCE(MAX(updated_at), ''),
                      COALESCE((SELECT MAX(updated_at) FROM inventory_categories), ''),
                      COALESCE((SELECT MAX(updated_at) FROM asset_locations), '')
                   ) AS ms FROM inventory_items"
                : null,
            SearchCatalog::TYPE_INVENTORY_MOVEMENT => $this->hasTables(['inventory_movements', 'inventory_items'])
                ? "SELECT COUNT(*) AS c, COALESCE(MAX(id), 0) AS mid, CONCAT_WS('|',
                      COALESCE(MAX(created_at), ''),
                      COALESCE(MAX(acknowledged_at), ''),
                      COALESCE((SELECT MAX(updated_at) FROM inventory_items), '')
                   ) AS ms FROM inventory_movements"
                : null,
            SearchCatalog::TYPE_SUPPLIER => $this->hasTables(['procurement_suppliers'])
                ? "SELECT COUNT(*) AS c, COALESCE(MAX(id), 0) AS mid, COALESCE(CAST(MAX(updated_at) AS CHAR), '') AS ms FROM procurement_suppliers"
                : null,
            SearchCatalog::TYPE_PURCHASE_REQUEST => $this->hasTables(['procurement_requests'])
                ? "SELECT COUNT(*) AS c, COALESCE(MAX(id), 0) AS mid, COALESCE(CAST(MAX(updated_at) AS CHAR), '') AS ms FROM procurement_requests"
                : null,
            SearchCatalog::TYPE_PURCHASE_ORDER => $this->hasTables(['procurement_orders'])
                ? "SELECT COUNT(*) AS c, COALESCE(MAX(id), 0) AS mid, COALESCE(CAST(MAX(updated_at) AS CHAR), '') AS ms FROM procurement_orders"
                : null,
            SearchCatalog::TYPE_GOODS_RECEIPT => $this->hasTables(['procurement_receipts', 'procurement_orders'])
                ? "SELECT COUNT(*) AS c, COALESCE(MAX(id), 0) AS mid, CONCAT_WS('|',
                      COALESCE(MAX(created_at), ''),
                      COALESCE((SELECT MAX(updated_at) FROM procurement_orders), '')
                   ) AS ms FROM procurement_receipts"
                : null,
            SearchCatalog::TYPE_DOCUMENT => $this->hasTables(['documents'])
                ? "SELECT COUNT(*) AS c, COALESCE(MAX(id), 0) AS mid, COALESCE(CAST(MAX(uploaded_at) AS CHAR), '') AS ms FROM documents WHERE deleted_at IS NULL"
                : null,
            default => null,
        };

        if ($sql === null) {
            return null;
        }

        // Guard subqueries referencing optional companion tables when partial schemas exist.
        if (
            ($entityType === SearchCatalog::TYPE_ASSET && !$this->hasTables(['asset_categories', 'asset_locations']))
            || ($entityType === SearchCatalog::TYPE_INVENTORY_ITEM && !$this->hasTables(['inventory_categories', 'asset_locations']))
        ) {
            return null;
        }

        $row = $this->pdo->query($sql)->fetch(PDO::FETCH_ASSOC);
        if (!is_array($row)) {
            return ['count' => 0, 'max_id' => 0, 'max_stamp' => ''];
        }
        return [
            'count' => (int) ($row['c'] ?? 0),
            'max_id' => (int) ($row['mid'] ?? 0),
            'max_stamp' => mb_substr((string) ($row['ms'] ?? ''), 0, 120, 'UTF-8'),
        ];
    }

    /**
     * Extracts raw projection records for an entire entity type (or a single `$onlyId`).
     *
     * @return list<array{
     *     module: string,
     *     entity_type: string,
     *     entity_id: int,
     *     permission_resource: string,
     *     permission_action: string,
     *     secondary_resource: ?string,
     *     secondary_action: ?string,
     *     code: string,
     *     title: string,
     *     subtitle: string,
     *     status_badge: string,
     *     url_path: string,
     *     extra_codes: list<string>,
     *     body_parts: list<string>,
     *     source_updated_at: string
     * }>
     */
    public function extract(string $entityType, ?int $onlyId = null): array
    {
        return match ($entityType) {
            SearchCatalog::TYPE_ASSET => $this->extractAssets($onlyId),
            SearchCatalog::TYPE_LOCATION => $this->extractLocations($onlyId),
            SearchCatalog::TYPE_CATEGORY => $this->extractCategories($onlyId),
            SearchCatalog::TYPE_CUSTODY => $this->extractCustody($onlyId),
            SearchCatalog::TYPE_MAINTENANCE => $this->extractMaintenance($onlyId),
            SearchCatalog::TYPE_INVENTORY_ITEM => $this->extractInventoryItems($onlyId),
            SearchCatalog::TYPE_INVENTORY_MOVEMENT => $this->extractInventoryMovements($onlyId),
            SearchCatalog::TYPE_SUPPLIER => $this->extractSuppliers($onlyId),
            SearchCatalog::TYPE_PURCHASE_REQUEST => $this->extractPurchaseRequests($onlyId),
            SearchCatalog::TYPE_PURCHASE_ORDER => $this->extractPurchaseOrders($onlyId),
            SearchCatalog::TYPE_GOODS_RECEIPT => $this->extractGoodsReceipts($onlyId),
            SearchCatalog::TYPE_DOCUMENT => $this->extractDocuments($onlyId),
            default => [],
        };
    }

    /** @return list<array<string, mixed>> */
    private function extractAssets(?int $onlyId): array
    {
        if (!$this->hasTables(['assets', 'asset_categories', 'asset_locations'])) {
            return [];
        }
        $rows = $this->fetchRows(
            'SELECT a.id, a.asset_number, a.name, a.description, a.custodian_name, a.serial_number,
                    a.brand, a.model, a.supplier_name, a.status, a.condition_label,
                    a.acquisition_date_ec, a.source_reference, a.notes, a.updated_at,
                    c.code AS category_code, c.name AS category_name,
                    l.code AS location_code, l.name AS location_name
               FROM assets a
          LEFT JOIN asset_categories c ON c.id = a.category_id
          LEFT JOIN asset_locations l ON l.id = a.location_id',
            'a.id',
            $onlyId,
        );
        $out = [];
        foreach ($rows as $r) {
            $id = (int) $r['id'];
            $code = (string) $r['asset_number'];
            $out[] = [
                'module' => SearchCatalog::MODULE_ASSETS,
                'entity_type' => SearchCatalog::TYPE_ASSET,
                'entity_id' => $id,
                'permission_resource' => 'assets:register',
                'permission_action' => 'view',
                'secondary_resource' => null,
                'secondary_action' => null,
                'code' => $code,
                'title' => (string) $r['name'],
                'subtitle' => self::joinMeta([$r['category_name'], $r['location_name'], $r['custodian_name'], $r['serial_number']]),
                'status_badge' => (string) $r['status'],
                'url_path' => '/asset/items/' . $id,
                'extra_codes' => self::nonEmpty([$r['serial_number'], $r['source_reference']]),
                'body_parts' => self::nonEmpty([
                    $code, $r['name'], $r['description'], $r['custodian_name'], $r['serial_number'],
                    $r['brand'], $r['model'], $r['supplier_name'], $r['condition_label'],
                    $r['acquisition_date_ec'], $r['source_reference'], $r['notes'],
                    $r['category_code'], $r['category_name'], $r['location_code'], $r['location_name'],
                ]),
                'source_updated_at' => (string) $r['updated_at'],
            ];
        }
        return $out;
    }

    /** @return list<array<string, mixed>> */
    private function extractLocations(?int $onlyId): array
    {
        if (!$this->hasTables(['asset_locations'])) {
            return [];
        }
        $rows = $this->fetchRows(
            'SELECT l.id, l.code, l.name, l.location_type, l.lead_name, l.description, l.is_active, l.updated_at,
                    p.name AS parent_name, p.code AS parent_code
               FROM asset_locations l
          LEFT JOIN asset_locations p ON p.id = l.parent_id',
            'l.id',
            $onlyId,
        );
        $out = [];
        foreach ($rows as $r) {
            $id = (int) $r['id'];
            $code = (string) $r['code'];
            $out[] = [
                'module' => SearchCatalog::MODULE_ASSETS,
                'entity_type' => SearchCatalog::TYPE_LOCATION,
                'entity_id' => $id,
                'permission_resource' => 'assets:locations',
                'permission_action' => 'view',
                'secondary_resource' => null,
                'secondary_action' => null,
                'code' => $code,
                'title' => (string) $r['name'],
                'subtitle' => self::joinMeta([$r['location_type'], $r['parent_name'], $r['lead_name']]),
                'status_badge' => (int) $r['is_active'] === 1 ? 'active' : 'inactive',
                'url_path' => '/asset/locations/' . $id,
                'extra_codes' => self::nonEmpty([$r['parent_code']]),
                'body_parts' => self::nonEmpty([
                    $code, $r['name'], $r['location_type'], $r['lead_name'], $r['description'], $r['parent_name'], $r['parent_code'],
                ]),
                'source_updated_at' => (string) $r['updated_at'],
            ];
        }
        return $out;
    }

    /** @return list<array<string, mixed>> */
    private function extractCategories(?int $onlyId): array
    {
        if (!$this->hasTables(['asset_categories'])) {
            return [];
        }
        $rows = $this->fetchRows(
            'SELECT id, code, name, description, is_active, updated_at FROM asset_categories',
            'id',
            $onlyId,
        );
        $out = [];
        foreach ($rows as $r) {
            $code = (string) $r['code'];
            $out[] = [
                'module' => SearchCatalog::MODULE_ASSETS,
                'entity_type' => SearchCatalog::TYPE_CATEGORY,
                'entity_id' => (int) $r['id'],
                'permission_resource' => 'assets:categories',
                'permission_action' => 'view',
                'secondary_resource' => null,
                'secondary_action' => null,
                'code' => $code,
                'title' => (string) $r['name'],
                'subtitle' => self::joinMeta([$r['description']]),
                'status_badge' => (int) $r['is_active'] === 1 ? 'active' : 'inactive',
                'url_path' => '/asset/categories',
                'extra_codes' => [],
                'body_parts' => self::nonEmpty([$code, $r['name'], $r['description']]),
                'source_updated_at' => (string) $r['updated_at'],
            ];
        }
        return $out;
    }

    /** @return list<array<string, mixed>> */
    private function extractCustody(?int $onlyId): array
    {
        if (!$this->hasTables(['asset_custody_records', 'assets'])) {
            return [];
        }
        $rows = $this->fetchRows(
            'SELECT c.id, c.reference_code, c.action_type, c.from_custodian_name, c.to_custodian_name,
                    c.to_department, c.handover_date_ec, c.acknowledged_by, c.reason, c.notes, c.created_at,
                    a.asset_number, a.name AS asset_name
               FROM asset_custody_records c
          LEFT JOIN assets a ON a.id = c.asset_id',
            'c.id',
            $onlyId,
        );
        $out = [];
        foreach ($rows as $r) {
            $id = (int) $r['id'];
            $ref = (string) $r['reference_code'];
            $party = self::joinMeta([$r['from_custodian_name'], $r['to_custodian_name']], ' → ');
            $title = self::joinMeta([$r['asset_name'], $r['to_custodian_name'] ?: $r['from_custodian_name']], ' — ');
            $out[] = [
                'module' => SearchCatalog::MODULE_ASSETS,
                'entity_type' => SearchCatalog::TYPE_CUSTODY,
                'entity_id' => $id,
                'permission_resource' => 'assets:custody',
                'permission_action' => 'view',
                'secondary_resource' => null,
                'secondary_action' => null,
                'code' => $ref,
                'title' => $title !== '' ? $title : $ref,
                'subtitle' => self::joinMeta([$r['asset_number'], $party, $r['to_department'], $r['handover_date_ec']]),
                'status_badge' => (string) $r['action_type'],
                'url_path' => '/asset/custody/' . $id . '/certificate',
                'extra_codes' => self::nonEmpty([$r['asset_number']]),
                'body_parts' => self::nonEmpty([
                    $ref, $r['action_type'], $r['from_custodian_name'], $r['to_custodian_name'],
                    $r['to_department'], $r['handover_date_ec'], $r['acknowledged_by'],
                    $r['reason'], $r['notes'], $r['asset_number'], $r['asset_name'],
                ]),
                'source_updated_at' => (string) $r['created_at'],
            ];
        }
        return $out;
    }

    /** @return list<array<string, mixed>> */
    private function extractMaintenance(?int $onlyId): array
    {
        if (!$this->hasTables(['asset_maintenance_records', 'assets'])) {
            return [];
        }
        $rows = $this->fetchRows(
            'SELECT m.id, m.reference_code, m.status, m.priority, m.title, m.problem_description,
                    m.provider_name, m.finance_reference, m.reported_date_ec, m.resolution_notes,
                    m.reported_by_name, m.updated_at, a.asset_number, a.name AS asset_name
               FROM asset_maintenance_records m
          LEFT JOIN assets a ON a.id = m.asset_id',
            'm.id',
            $onlyId,
        );
        $out = [];
        foreach ($rows as $r) {
            $ref = (string) $r['reference_code'];
            $out[] = [
                'module' => SearchCatalog::MODULE_ASSETS,
                'entity_type' => SearchCatalog::TYPE_MAINTENANCE,
                'entity_id' => (int) $r['id'],
                'permission_resource' => 'assets:maintenance',
                'permission_action' => 'view',
                'secondary_resource' => null,
                'secondary_action' => null,
                'code' => $ref,
                'title' => (string) $r['title'],
                'subtitle' => self::joinMeta([$r['asset_number'], $r['asset_name'], $r['provider_name'], $r['reported_date_ec']]),
                'status_badge' => (string) $r['status'],
                'url_path' => '/asset/maintenance?q=' . rawurlencode($ref),
                'extra_codes' => self::nonEmpty([$r['asset_number'], $r['finance_reference']]),
                'body_parts' => self::nonEmpty([
                    $ref, $r['title'], $r['problem_description'], $r['provider_name'], $r['finance_reference'],
                    $r['reported_date_ec'], $r['resolution_notes'], $r['reported_by_name'],
                    $r['asset_number'], $r['asset_name'], $r['priority'],
                ]),
                'source_updated_at' => (string) $r['updated_at'],
            ];
        }
        return $out;
    }

    /** @return list<array<string, mixed>> */
    private function extractInventoryItems(?int $onlyId): array
    {
        if (!$this->hasTables(['inventory_items', 'inventory_categories', 'asset_locations'])) {
            return [];
        }
        $rows = $this->fetchRows(
            'SELECT i.id, i.item_code, i.sku, i.name, i.description, i.item_type, i.base_unit,
                    i.is_active, i.updated_at, ic.name AS category_name, l.name AS location_name
               FROM inventory_items i
          LEFT JOIN inventory_categories ic ON ic.id = i.category_id
          LEFT JOIN asset_locations l ON l.id = i.default_location_id',
            'i.id',
            $onlyId,
        );
        $out = [];
        foreach ($rows as $r) {
            $id = (int) $r['id'];
            $code = (string) $r['item_code'];
            $out[] = [
                'module' => SearchCatalog::MODULE_INVENTORY,
                'entity_type' => SearchCatalog::TYPE_INVENTORY_ITEM,
                'entity_id' => $id,
                'permission_resource' => 'inventory:items',
                'permission_action' => 'view',
                'secondary_resource' => null,
                'secondary_action' => null,
                'code' => $code,
                'title' => (string) $r['name'],
                'subtitle' => self::joinMeta([$r['sku'], $r['category_name'], $r['location_name'], $r['base_unit']]),
                'status_badge' => (int) $r['is_active'] === 1 ? (string) $r['item_type'] : 'inactive',
                'url_path' => '/asset/inventory/items/' . $id,
                'extra_codes' => self::nonEmpty([$r['sku']]),
                'body_parts' => self::nonEmpty([
                    $code, $r['sku'], $r['name'], $r['description'], $r['item_type'],
                    $r['base_unit'], $r['category_name'], $r['location_name'],
                ]),
                'source_updated_at' => (string) $r['updated_at'],
            ];
        }
        return $out;
    }

    /** @return list<array<string, mixed>> */
    private function extractInventoryMovements(?int $onlyId): array
    {
        if (!$this->hasTables(['inventory_movements', 'inventory_items'])) {
            return [];
        }
        $rows = $this->fetchRows(
            'SELECT m.id, m.reference_code, m.movement_type, m.entered_qty, m.entered_unit,
                    m.movement_date_ec, m.supplier_name, m.purchase_reference, m.recipient_name,
                    m.recipient_department, m.purpose, m.notes, m.created_at,
                    i.item_code, i.name AS item_name
               FROM inventory_movements m
          LEFT JOIN inventory_items i ON i.id = m.item_id',
            'm.id',
            $onlyId,
        );
        $out = [];
        foreach ($rows as $r) {
            $ref = (string) $r['reference_code'];
            $qty = rtrim(rtrim((string) $r['entered_qty'], '0'), '.') . ' ' . (string) $r['entered_unit'];
            $title = self::joinMeta([$r['item_name'], $qty], ' — ');
            $out[] = [
                'module' => SearchCatalog::MODULE_INVENTORY,
                'entity_type' => SearchCatalog::TYPE_INVENTORY_MOVEMENT,
                'entity_id' => (int) $r['id'],
                'permission_resource' => 'inventory:movements',
                'permission_action' => 'view',
                'secondary_resource' => null,
                'secondary_action' => null,
                'code' => $ref,
                'title' => $title !== '' ? $title : $ref,
                'subtitle' => self::joinMeta([$r['item_code'], $r['recipient_name'] ?: $r['supplier_name'], $r['movement_date_ec']]),
                'status_badge' => (string) $r['movement_type'],
                'url_path' => '/asset/inventory/movements?q=' . rawurlencode($ref),
                'extra_codes' => self::nonEmpty([$r['item_code'], $r['purchase_reference']]),
                'body_parts' => self::nonEmpty([
                    $ref, $r['movement_type'], $r['item_code'], $r['item_name'], $r['supplier_name'],
                    $r['purchase_reference'], $r['recipient_name'], $r['recipient_department'],
                    $r['purpose'], $r['notes'], $r['movement_date_ec'],
                ]),
                'source_updated_at' => (string) $r['created_at'],
            ];
        }
        return $out;
    }

    /** @return list<array<string, mixed>> */
    private function extractSuppliers(?int $onlyId): array
    {
        if (!$this->hasTables(['procurement_suppliers'])) {
            return [];
        }
        $rows = $this->fetchRows(
            'SELECT id, supplier_code, name, contact_person, phone, email, tin_number, address, notes, is_active, updated_at
               FROM procurement_suppliers',
            'id',
            $onlyId,
        );
        $out = [];
        foreach ($rows as $r) {
            $code = (string) $r['supplier_code'];
            $out[] = [
                'module' => SearchCatalog::MODULE_PROCUREMENT,
                'entity_type' => SearchCatalog::TYPE_SUPPLIER,
                'entity_id' => (int) $r['id'],
                'permission_resource' => 'procurement:suppliers',
                'permission_action' => 'view',
                'secondary_resource' => null,
                'secondary_action' => null,
                'code' => $code,
                'title' => (string) $r['name'],
                'subtitle' => self::joinMeta([$r['contact_person'], $r['phone'], $r['tin_number'] ? 'TIN ' . $r['tin_number'] : null]),
                'status_badge' => (int) $r['is_active'] === 1 ? 'active' : 'inactive',
                'url_path' => '/asset/procurement/suppliers?q=' . rawurlencode($code),
                'extra_codes' => self::nonEmpty([$r['tin_number']]),
                'body_parts' => self::nonEmpty([
                    $code, $r['name'], $r['contact_person'], $r['phone'], $r['email'],
                    $r['tin_number'], $r['address'], $r['notes'],
                ]),
                'source_updated_at' => (string) $r['updated_at'],
            ];
        }
        return $out;
    }

    /** @return list<array<string, mixed>> */
    private function extractPurchaseRequests(?int $onlyId): array
    {
        if (!$this->hasTables(['procurement_requests'])) {
            return [];
        }
        $rows = $this->fetchRows(
            'SELECT id, request_number, title, requesting_department, priority, status, request_date_ec,
                    preferred_supplier_name, reason, budget_reference, finance_reference, notes,
                    requested_by_name, updated_at
               FROM procurement_requests',
            'id',
            $onlyId,
        );
        $out = [];
        foreach ($rows as $r) {
            $id = (int) $r['id'];
            $code = (string) $r['request_number'];
            $out[] = [
                'module' => SearchCatalog::MODULE_PROCUREMENT,
                'entity_type' => SearchCatalog::TYPE_PURCHASE_REQUEST,
                'entity_id' => $id,
                'permission_resource' => 'procurement:requests',
                'permission_action' => 'view',
                'secondary_resource' => null,
                'secondary_action' => null,
                'code' => $code,
                'title' => (string) $r['title'],
                'subtitle' => self::joinMeta([$r['requesting_department'], $r['preferred_supplier_name'], $r['requested_by_name'], $r['request_date_ec']]),
                'status_badge' => (string) $r['status'],
                'url_path' => '/asset/procurement/requests/' . $id,
                'extra_codes' => self::nonEmpty([$r['budget_reference'], $r['finance_reference']]),
                'body_parts' => self::nonEmpty([
                    $code, $r['title'], $r['requesting_department'], $r['priority'], $r['preferred_supplier_name'],
                    $r['reason'], $r['budget_reference'], $r['finance_reference'], $r['notes'],
                    $r['requested_by_name'], $r['request_date_ec'],
                ]),
                'source_updated_at' => (string) $r['updated_at'],
            ];
        }
        return $out;
    }

    /** @return list<array<string, mixed>> */
    private function extractPurchaseOrders(?int $onlyId): array
    {
        if (!$this->hasTables(['procurement_orders'])) {
            return [];
        }
        $rows = $this->fetchRows(
            'SELECT o.id, o.po_number, o.supplier_name, o.order_date_ec, o.status, o.payment_terms,
                    o.finance_reference, o.notes, o.issued_by_name, o.updated_at,
                    r.request_number, r.title AS request_title
               FROM procurement_orders o
          LEFT JOIN procurement_requests r ON r.id = o.request_id',
            'o.id',
            $onlyId,
        );
        $out = [];
        foreach ($rows as $r) {
            $id = (int) $r['id'];
            $code = (string) $r['po_number'];
            $title = self::joinMeta([$r['supplier_name'], $r['request_title']], ' — ');
            $out[] = [
                'module' => SearchCatalog::MODULE_PROCUREMENT,
                'entity_type' => SearchCatalog::TYPE_PURCHASE_ORDER,
                'entity_id' => $id,
                'permission_resource' => 'procurement:orders',
                'permission_action' => 'view',
                'secondary_resource' => null,
                'secondary_action' => null,
                'code' => $code,
                'title' => $title !== '' ? $title : $code,
                'subtitle' => self::joinMeta([$r['request_number'], $r['issued_by_name'], $r['order_date_ec']]),
                'status_badge' => (string) $r['status'],
                'url_path' => '/asset/procurement/orders/' . $id,
                'extra_codes' => self::nonEmpty([$r['request_number'], $r['finance_reference']]),
                'body_parts' => self::nonEmpty([
                    $code, $r['supplier_name'], $r['request_number'], $r['request_title'],
                    $r['payment_terms'], $r['finance_reference'], $r['notes'], $r['issued_by_name'], $r['order_date_ec'],
                ]),
                'source_updated_at' => (string) $r['updated_at'],
            ];
        }
        return $out;
    }

    /** @return list<array<string, mixed>> */
    private function extractGoodsReceipts(?int $onlyId): array
    {
        if (!$this->hasTables(['procurement_receipts', 'procurement_orders'])) {
            return [];
        }
        $rows = $this->fetchRows(
            'SELECT g.id, g.grn_number, g.received_date_ec, g.delivery_note_ref, g.invoice_ref,
                    g.inspected_by_name, g.notes, g.received_by_name, g.created_at,
                    o.po_number, o.supplier_name
               FROM procurement_receipts g
          LEFT JOIN procurement_orders o ON o.id = g.order_id',
            'g.id',
            $onlyId,
        );
        $out = [];
        foreach ($rows as $r) {
            $id = (int) $r['id'];
            $code = (string) $r['grn_number'];
            $title = self::joinMeta([$r['po_number'], $r['supplier_name']], ' — ');
            $out[] = [
                'module' => SearchCatalog::MODULE_PROCUREMENT,
                'entity_type' => SearchCatalog::TYPE_GOODS_RECEIPT,
                'entity_id' => $id,
                'permission_resource' => 'procurement:receipts',
                'permission_action' => 'view',
                'secondary_resource' => null,
                'secondary_action' => null,
                'code' => $code,
                'title' => $title !== '' ? $title : $code,
                'subtitle' => self::joinMeta([$r['delivery_note_ref'], $r['invoice_ref'], $r['received_date_ec']]),
                'status_badge' => 'received',
                'url_path' => '/asset/procurement/receipts/' . $id,
                'extra_codes' => self::nonEmpty([$r['po_number'], $r['delivery_note_ref'], $r['invoice_ref']]),
                'body_parts' => self::nonEmpty([
                    $code, $r['po_number'], $r['supplier_name'], $r['delivery_note_ref'],
                    $r['invoice_ref'], $r['inspected_by_name'], $r['notes'], $r['received_by_name'], $r['received_date_ec'],
                ]),
                'source_updated_at' => (string) $r['created_at'],
            ];
        }
        return $out;
    }

    /** @return list<array<string, mixed>> */
    private function extractDocuments(?int $onlyId): array
    {
        if (!$this->hasTables(['documents'])) {
            return [];
        }
        $sql = 'SELECT id, document_number, module, entity_type, entity_code, category, title, notes,
                       original_filename, extension, uploaded_by_name, uploaded_at
                  FROM documents
                 WHERE deleted_at IS NULL';
        if ($onlyId !== null) {
            $stmt = $this->pdo->prepare($sql . ' AND id = :id');
            $stmt->execute(['id' => $onlyId]);
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        } else {
            $rows = $this->pdo->query($sql . ' ORDER BY id ASC')->fetchAll(PDO::FETCH_ASSOC);
        }
        $out = [];
        foreach ($rows as $r) {
            $docNum = (string) $r['document_number'];
            $parentType = (string) $r['entity_type'];
            $parentRule = DocumentCatalog::ENTITY_TYPES[$parentType]['view'] ?? null;
            $out[] = [
                'module' => SearchCatalog::MODULE_DOCUMENTS,
                'entity_type' => SearchCatalog::TYPE_DOCUMENT,
                'entity_id' => (int) $r['id'],
                'permission_resource' => 'documents:files',
                'permission_action' => 'view',
                'secondary_resource' => is_array($parentRule) ? $parentRule[0] : null,
                'secondary_action' => is_array($parentRule) ? $parentRule[1] : null,
                'code' => $docNum,
                'title' => (string) $r['title'],
                'subtitle' => self::joinMeta([$r['entity_code'], $r['original_filename'], $r['uploaded_by_name']]),
                'status_badge' => (string) $r['category'],
                'url_path' => '/asset/documents?q=' . rawurlencode($docNum),
                'extra_codes' => self::nonEmpty([$r['entity_code'], $r['original_filename']]),
                'body_parts' => self::nonEmpty([
                    $docNum, $r['title'], $r['notes'], $r['original_filename'],
                    $r['entity_code'], $r['category'], $r['module'], $r['uploaded_by_name'], $r['extension'],
                ]),
                'source_updated_at' => (string) $r['uploaded_at'],
            ];
        }
        return $out;
    }

    /** @return list<array<string, mixed>> */
    private function fetchRows(string $baseSql, string $idExpr, ?int $onlyId): array
    {
        if ($onlyId !== null) {
            $stmt = $this->pdo->prepare($baseSql . ' WHERE ' . $idExpr . ' = :id');
            $stmt->execute(['id' => $onlyId]);
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        }
        return $this->pdo->query($baseSql . ' ORDER BY ' . $idExpr . ' ASC')->fetchAll(PDO::FETCH_ASSOC);
    }

    /** @param list<string> $tables */
    private function hasTables(array $tables): bool
    {
        if ($this->existingTables === null) {
            $this->existingTables = [];
            $rows = $this->pdo->query(
                'SELECT TABLE_NAME FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA = DATABASE()'
            )->fetchAll(PDO::FETCH_COLUMN);
            foreach ($rows as $name) {
                $this->existingTables[strtolower((string) $name)] = true;
            }
        }
        foreach ($tables as $t) {
            if (!isset($this->existingTables[strtolower($t)])) {
                return false;
            }
        }
        return true;
    }

    /**
     * @param list<mixed> $parts
     * @return list<string>
     */
    private static function nonEmpty(array $parts): array
    {
        $out = [];
        foreach ($parts as $p) {
            $s = trim((string) ($p ?? ''));
            if ($s !== '') {
                $out[] = $s;
            }
        }
        return $out;
    }

    /** @param list<mixed> $parts */
    private static function joinMeta(array $parts, string $sep = ' · '): string
    {
        return implode($sep, self::nonEmpty($parts));
    }
}
