<?php

declare(strict_types=1);

namespace App\Modules\Procurement\Infrastructure\Repositories;

use App\Platform\Units\UnitCatalog;
use PDO;

/**
 * Persistence gateway for Purchase Orders (PO) and order lines (PRD §5.4, OD-15).
 */
final class PurchaseOrderRepository
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    /** @return array{total:int, issued:int, partially_received:int, received:int, closed:int, open_value_cents:int} */
    public function summary(): array
    {
        $row = $this->pdo->query(
            "SELECT
                COUNT(*) AS total,
                COALESCE(SUM(CASE WHEN status = 'issued' THEN 1 ELSE 0 END), 0) AS issued_cnt,
                COALESCE(SUM(CASE WHEN status = 'partially_received' THEN 1 ELSE 0 END), 0) AS partial_cnt,
                COALESCE(SUM(CASE WHEN status = 'received' THEN 1 ELSE 0 END), 0) AS received_cnt,
                COALESCE(SUM(CASE WHEN status = 'closed' THEN 1 ELSE 0 END), 0) AS closed_cnt,
                COALESCE(SUM(CASE WHEN status IN ('issued','partially_received') THEN total_cents ELSE 0 END), 0) AS open_val
               FROM procurement_orders"
        )->fetch(PDO::FETCH_ASSOC) ?: [];

        return [
            'total' => (int) ($row['total'] ?? 0),
            'issued' => (int) ($row['issued_cnt'] ?? 0),
            'partially_received' => (int) ($row['partial_cnt'] ?? 0),
            'received' => (int) ($row['received_cnt'] ?? 0),
            'closed' => (int) ($row['closed_cnt'] ?? 0),
            'open_value_cents' => (int) ($row['open_val'] ?? 0),
        ];
    }

    /**
     * @param array{q?:string, status?:string, supplier_id?:int, payment_status?:string} $filters
     * @return array{items:list<array<string, mixed>>, total:int, page:int, per_page:int, total_pages:int}
     */
    public function search(array $filters, int $page = 1, int $perPage = 25): array
    {
        $where = [];
        $params = [];
        $q = trim((string) ($filters['q'] ?? ''));
        if ($q !== '') {
            $like = '%' . addcslashes($q, '%_\\') . '%';
            $where[] = '(po.po_number LIKE :q1 OR po.supplier_name LIKE :q2 OR pr.request_number LIKE :q3 OR pr.title LIKE :q4 OR po.finance_reference LIKE :q5)';
            $params[':q1'] = $like;
            $params[':q2'] = $like;
            $params[':q3'] = $like;
            $params[':q4'] = $like;
            $params[':q5'] = $like;
        }
        $status = trim((string) ($filters['status'] ?? ''));
        if ($status !== '' && $status !== 'all') {
            $where[] = 'po.status = :status';
            $params[':status'] = $status;
        }
        $supplierId = (int) ($filters['supplier_id'] ?? 0);
        if ($supplierId > 0) {
            $where[] = 'po.supplier_id = :sup_id';
            $params[':sup_id'] = $supplierId;
        }
        $payStatus = trim((string) ($filters['payment_status'] ?? ''));
        if ($payStatus !== '') {
            $where[] = 'po.payment_status = :pay_status';
            $params[':pay_status'] = $payStatus;
        }
        $whereSql = $where === [] ? '' : 'WHERE ' . implode(' AND ', $where);

        $cntStmt = $this->pdo->prepare(
            "SELECT COUNT(*) FROM procurement_orders po INNER JOIN procurement_requests pr ON pr.id = po.request_id {$whereSql}"
        );
        foreach ($params as $k => $v) {
            $cntStmt->bindValue($k, $v, is_int($v) ? PDO::PARAM_INT : PDO::PARAM_STR);
        }
        $cntStmt->execute();
        $total = (int) $cntStmt->fetchColumn();

        $perPage = max(5, min(100, $perPage));
        $totalPages = max(1, (int) ceil($total / $perPage));
        $page = max(1, min($totalPages, $page));
        $offset = ($page - 1) * $perPage;

        $sql = "SELECT po.*,
                       pr.request_number,
                       pr.title AS request_title,
                       l.name AS location_name,
                       (SELECT COUNT(*) FROM procurement_order_lines ol WHERE ol.order_id = po.id) AS line_count,
                       (SELECT COUNT(*) FROM procurement_receipts gr WHERE gr.order_id = po.id) AS receipt_count
                  FROM procurement_orders po
            INNER JOIN procurement_requests pr ON pr.id = po.request_id
            INNER JOIN asset_locations l ON l.id = po.delivery_location_id
                  {$whereSql}
              ORDER BY po.created_at DESC, po.id DESC
                 LIMIT :lim OFFSET :off";
        $stmt = $this->pdo->prepare($sql);
        foreach ($params as $k => $v) {
            $stmt->bindValue($k, $v, is_int($v) ? PDO::PARAM_INT : PDO::PARAM_STR);
        }
        $stmt->bindValue(':lim', $perPage, PDO::PARAM_INT);
        $stmt->bindValue(':off', $offset, PDO::PARAM_INT);
        $stmt->execute();

        return [
            'items' => array_map(self::normalize(...), $stmt->fetchAll(PDO::FETCH_ASSOC) ?: []),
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
            'SELECT po.*,
                    pr.request_number,
                    pr.title AS request_title,
                    pr.requesting_department,
                    l.name AS location_name,
                    l.code AS location_code,
                    s.supplier_code,
                    s.phone AS supplier_phone,
                    s.email AS supplier_email,
                    s.tin_number AS supplier_tin,
                    q.quotation_ref
               FROM procurement_orders po
         INNER JOIN procurement_requests pr ON pr.id = po.request_id
         INNER JOIN asset_locations l ON l.id = po.delivery_location_id
          LEFT JOIN procurement_suppliers s ON s.id = po.supplier_id
          LEFT JOIN procurement_quotations q ON q.id = po.quotation_id
              WHERE po.id = :id
              LIMIT 1'
        );
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? self::normalize($row) : null;
    }

    /** @return ?array<string, mixed> */
    public function lockById(int $id): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM procurement_orders WHERE id = :id FOR UPDATE');
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? self::normalize($row) : null;
    }

    /** @param array<string, mixed> $data */
    public function insert(array $data): int
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO procurement_orders (
                po_number, request_id, supplier_id, supplier_name, quotation_id, delivery_location_id,
                order_date_ec, order_year, order_month, order_day, expected_delivery_ec,
                status, subtotal_cents, tax_cents, total_cents,
                payment_terms, finance_reference, payment_status, notes,
                issued_by_user_id, issued_by_name
             ) VALUES (
                :num, :req_id, :sup_id, :sup_name, :qt_id, :loc_id,
                :ord_ec, :ord_y, :ord_m, :ord_d, :exp_ec,
                :status, :subtotal, :tax, :total,
                :terms, :fin_ref, :pay_status, :notes,
                :issuer_id, :issuer_name
             )'
        );
        $stmt->execute([
            ':num' => $data['po_number'],
            ':req_id' => $data['request_id'],
            ':sup_id' => $data['supplier_id'],
            ':sup_name' => $data['supplier_name'],
            ':qt_id' => $data['quotation_id'],
            ':loc_id' => $data['delivery_location_id'],
            ':ord_ec' => $data['order_date_ec'],
            ':ord_y' => $data['order_year'],
            ':ord_m' => $data['order_month'],
            ':ord_d' => $data['order_day'],
            ':exp_ec' => $data['expected_delivery_ec'],
            ':status' => 'issued',
            ':subtotal' => $data['subtotal_cents'],
            ':tax' => $data['tax_cents'],
            ':total' => $data['total_cents'],
            ':terms' => $data['payment_terms'],
            ':fin_ref' => $data['finance_reference'],
            ':pay_status' => $data['payment_status'],
            ':notes' => $data['notes'],
            ':issuer_id' => $data['issued_by_user_id'],
            ':issuer_name' => $data['issued_by_name'],
        ]);
        return (int) $this->pdo->lastInsertId();
    }

    /** @return list<array<string, mixed>> */
    public function listLines(int $orderId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT ol.*,
                    ac.name AS asset_category_name,
                    ac.code AS asset_category_code,
                    ii.item_code AS inventory_item_code,
                    ii.name AS inventory_item_name,
                    ii.base_unit AS inventory_base_unit
               FROM procurement_order_lines ol
          LEFT JOIN asset_categories ac ON ac.id = ol.asset_category_id
          LEFT JOIN inventory_items ii ON ii.id = ol.inventory_item_id
              WHERE ol.order_id = :id
              ORDER BY ol.line_no ASC, ol.id ASC'
        );
        $stmt->execute([':id' => $orderId]);
        return array_map(self::normalizeLine(...), $stmt->fetchAll(PDO::FETCH_ASSOC) ?: []);
    }

    /** @return list<array<string, mixed>> */
    public function lockLines(int $orderId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT * FROM procurement_order_lines WHERE order_id = :id ORDER BY id ASC FOR UPDATE'
        );
        $stmt->execute([':id' => $orderId]);
        return array_map(self::normalizeLine(...), $stmt->fetchAll(PDO::FETCH_ASSOC) ?: []);
    }

    /** @param array<string, mixed> $data */
    public function insertLine(array $data): int
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO procurement_order_lines (
                order_id, request_line_id, line_no, item_kind, description,
                asset_category_id, inventory_item_id, unit, ordered_qty,
                received_qty, damaged_qty, missing_qty, unit_cost_cents, line_total_cents
             ) VALUES (
                :order_id, :req_line_id, :line_no, :kind, :desc,
                :cat_id, :inv_id, :unit, :qty,
                0.000, 0.000, 0.000, :unit_cost, :total_cost
             )'
        );
        $stmt->execute([
            ':order_id' => $data['order_id'],
            ':req_line_id' => $data['request_line_id'],
            ':line_no' => $data['line_no'],
            ':kind' => $data['item_kind'],
            ':desc' => $data['description'],
            ':cat_id' => $data['asset_category_id'],
            ':inv_id' => $data['inventory_item_id'],
            ':unit' => $data['unit'],
            ':qty' => $data['ordered_qty'],
            ':unit_cost' => $data['unit_cost_cents'],
            ':total_cost' => $data['line_total_cents'],
        ]);
        return (int) $this->pdo->lastInsertId();
    }

    public function updateLineReceiptTotals(int $lineId, string $receivedQty, string $damagedQty, string $missingQty): void
    {
        $stmt = $this->pdo->prepare(
            'UPDATE procurement_order_lines
                SET received_qty = :recv, damaged_qty = :dmg, missing_qty = :miss
              WHERE id = :id'
        );
        $stmt->execute([
            ':recv' => $receivedQty,
            ':dmg' => $damagedQty,
            ':miss' => $missingQty,
            ':id' => $lineId,
        ]);
    }

    public function updateStatus(int $id, string $status, ?string $closeNote = null, bool $setClosedAt = false): void
    {
        $closedSql = $setClosedAt ? ', closed_at = UTC_TIMESTAMP(6)' : '';
        $stmt = $this->pdo->prepare(
            "UPDATE procurement_orders
                SET status = :status,
                    close_note = COALESCE(:note, close_note)
                    {$closedSql}
              WHERE id = :id"
        );
        $stmt->execute([':status' => $status, ':note' => $closeNote, ':id' => $id]);
    }

    public function updateFinanceLink(int $id, ?string $financeRef, string $paymentStatus): void
    {
        $stmt = $this->pdo->prepare(
            'UPDATE procurement_orders
                SET finance_reference = :ref, payment_status = :pay_status
              WHERE id = :id'
        );
        $stmt->execute([':ref' => $financeRef, ':pay_status' => $paymentStatus, ':id' => $id]);
    }

    public function hasReceipts(int $orderId): bool
    {
        $stmt = $this->pdo->prepare('SELECT 1 FROM procurement_receipts WHERE order_id = :id LIMIT 1');
        $stmt->execute([':id' => $orderId]);
        return $stmt->fetchColumn() !== false;
    }

    /** @return list<array<string, mixed>> */
    public function listReceivableOrders(): array
    {
        $sql = "SELECT po.id, po.po_number, po.supplier_name, po.status, po.delivery_location_id,
                       pr.request_number, pr.title AS request_title, l.name AS location_name
                  FROM procurement_orders po
            INNER JOIN procurement_requests pr ON pr.id = po.request_id
            INNER JOIN asset_locations l ON l.id = po.delivery_location_id
                 WHERE po.status IN ('issued', 'partially_received')
                 ORDER BY po.created_at DESC";
        $rows = $this->pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC);
        return is_array($rows) ? array_map(self::normalize(...), $rows) : [];
    }

    /** @return list<array<string, mixed>> */
    public function listLinkedReceipts(int $orderId): array
    {
        $stmt = $this->pdo->prepare(
            "SELECT gr.*,
                    l.name AS location_name,
                    (SELECT COUNT(*) FROM procurement_receipt_lines rl WHERE rl.receipt_id = gr.id AND rl.posting_status = 'pending') AS pending_post_count,
                    (SELECT COALESCE(SUM(rl.damaged_qty + rl.missing_qty), 0) FROM procurement_receipt_lines rl WHERE rl.receipt_id = gr.id) AS discrepancy_qty
               FROM procurement_receipts gr
         INNER JOIN asset_locations l ON l.id = gr.location_id
              WHERE gr.order_id = :id
              ORDER BY gr.created_at DESC, gr.id DESC"
        );
        $stmt->execute([':id' => $orderId]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        foreach ($rows as &$r) {
            $r['id'] = (int) $r['id'];
            $r['pending_post_count'] = (int) $r['pending_post_count'];
            $r['discrepancy_qty'] = (string) $r['discrepancy_qty'];
        }
        unset($r);
        return $rows;
    }

    /** @return list<array<string, mixed>> */
    public function auditEventsFor(int $orderId, int $limit = 50): array
    {
        $stmt = $this->pdo->prepare(
            "SELECT * FROM business_audit_events
              WHERE entity_type = 'procurement_order' AND entity_id = :id
              ORDER BY occurred_at DESC, id DESC
              LIMIT :lim"
        );
        $stmt->bindValue(':id', $orderId, PDO::PARAM_INT);
        $stmt->bindValue(':lim', max(1, min(200, $limit)), PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    /** @param array<string, mixed> $row
     *  @return array<string, mixed> */
    private static function normalize(array $row): array
    {
        $row['id'] = (int) $row['id'];
        foreach (['request_id', 'supplier_id', 'quotation_id', 'delivery_location_id', 'issued_by_user_id'] as $k) {
            if (array_key_exists($k, $row)) {
                $row[$k] = $row[$k] !== null ? (int) $row[$k] : null;
            }
        }
        foreach (['subtotal_cents', 'tax_cents', 'total_cents', 'line_count', 'receipt_count'] as $k) {
            if (array_key_exists($k, $row)) {
                $row[$k] = (int) $row[$k];
            }
        }
        return $row;
    }

    /** @param array<string, mixed> $row
     *  @return array<string, mixed> */
    private static function normalizeLine(array $row): array
    {
        $row['id'] = (int) $row['id'];
        $row['order_id'] = (int) $row['order_id'];
        $row['request_line_id'] = (int) $row['request_line_id'];
        $row['line_no'] = (int) $row['line_no'];
        $row['asset_category_id'] = $row['asset_category_id'] !== null ? (int) $row['asset_category_id'] : null;
        $row['inventory_item_id'] = $row['inventory_item_id'] !== null ? (int) $row['inventory_item_id'] : null;
        $row['ordered_qty'] = (string) $row['ordered_qty'];
        $row['received_qty'] = (string) $row['received_qty'];
        $row['damaged_qty'] = (string) $row['damaged_qty'];
        $row['missing_qty'] = (string) $row['missing_qty'];
        $row['remaining_qty'] = UnitCatalog::sub($row['ordered_qty'], $row['received_qty']);
        $row['unit_cost_cents'] = (int) $row['unit_cost_cents'];
        $row['line_total_cents'] = (int) $row['line_total_cents'];
        return $row;
    }
}
