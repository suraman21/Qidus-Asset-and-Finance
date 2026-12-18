<?php

declare(strict_types=1);

namespace App\Modules\Procurement\Infrastructure\Repositories;

use PDO;

/**
 * Persistence gateway for Goods Received Notes (GRN) and posting lines (PRD §5.4, AC-14).
 */
final class GoodsReceiptRepository
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    /** @return array{total:int, pending_post_lines:int, posted_lines:int, discrepancy_receipts:int} */
    public function summary(): array
    {
        $total = (int) $this->pdo->query('SELECT COUNT(*) FROM procurement_receipts')->fetchColumn();
        $lineRow = $this->pdo->query(
            "SELECT
                COALESCE(SUM(CASE WHEN posting_status = 'pending' THEN 1 ELSE 0 END), 0) AS pending_cnt,
                COALESCE(SUM(CASE WHEN posting_status = 'posted' THEN 1 ELSE 0 END), 0) AS posted_cnt,
                COUNT(DISTINCT CASE WHEN damaged_qty > 0 OR missing_qty > 0 THEN receipt_id ELSE NULL END) AS disc_cnt
               FROM procurement_receipt_lines"
        )->fetch(PDO::FETCH_ASSOC) ?: [];

        return [
            'total' => $total,
            'pending_post_lines' => (int) ($lineRow['pending_cnt'] ?? 0),
            'posted_lines' => (int) ($lineRow['posted_cnt'] ?? 0),
            'discrepancy_receipts' => (int) ($lineRow['disc_cnt'] ?? 0),
        ];
    }

    /**
     * @param array{q?:string, posting?:string, discrepancy?:string} $filters
     * @return array{items:list<array<string, mixed>>, total:int, page:int, per_page:int, total_pages:int}
     */
    public function search(array $filters, int $page = 1, int $perPage = 25): array
    {
        $where = [];
        $params = [];
        $q = trim((string) ($filters['q'] ?? ''));
        if ($q !== '') {
            $like = '%' . addcslashes($q, '%_\\') . '%';
            $where[] = '(gr.grn_number LIKE :q1 OR po.po_number LIKE :q2 OR po.supplier_name LIKE :q3 OR gr.delivery_note_ref LIKE :q4 OR gr.invoice_ref LIKE :q5)';
            $params[':q1'] = $like;
            $params[':q2'] = $like;
            $params[':q3'] = $like;
            $params[':q4'] = $like;
            $params[':q5'] = $like;
        }
        $posting = trim((string) ($filters['posting'] ?? ''));
        if ($posting === 'pending') {
            $where[] = "EXISTS (SELECT 1 FROM procurement_receipt_lines rl WHERE rl.receipt_id = gr.id AND rl.posting_status = 'pending')";
        } elseif ($posting === 'posted') {
            $where[] = "NOT EXISTS (SELECT 1 FROM procurement_receipt_lines rl WHERE rl.receipt_id = gr.id AND rl.posting_status = 'pending')";
        }
        $disc = trim((string) ($filters['discrepancy'] ?? ''));
        if ($disc === '1') {
            $where[] = 'EXISTS (SELECT 1 FROM procurement_receipt_lines rl WHERE rl.receipt_id = gr.id AND (rl.damaged_qty > 0 OR rl.missing_qty > 0))';
        }
        $whereSql = $where === [] ? '' : 'WHERE ' . implode(' AND ', $where);

        $cntStmt = $this->pdo->prepare(
            "SELECT COUNT(*) FROM procurement_receipts gr INNER JOIN procurement_orders po ON po.id = gr.order_id {$whereSql}"
        );
        $cntStmt->execute($params);
        $total = (int) $cntStmt->fetchColumn();

        $perPage = max(5, min(100, $perPage));
        $totalPages = max(1, (int) ceil($total / $perPage));
        $page = max(1, min($totalPages, $page));
        $offset = ($page - 1) * $perPage;

        $sql = "SELECT gr.*,
                       po.po_number,
                       po.supplier_name,
                       pr.id AS request_id,
                       pr.request_number,
                       l.name AS location_name,
                       (SELECT COUNT(*) FROM procurement_receipt_lines rl WHERE rl.receipt_id = gr.id) AS line_count,
                       (SELECT COUNT(*) FROM procurement_receipt_lines rl WHERE rl.receipt_id = gr.id AND rl.posting_status = 'pending') AS pending_post_count,
                       (SELECT COUNT(*) FROM procurement_receipt_lines rl WHERE rl.receipt_id = gr.id AND rl.posting_status = 'posted') AS posted_count,
                       (SELECT COALESCE(SUM(rl.damaged_qty + rl.missing_qty), 0) FROM procurement_receipt_lines rl WHERE rl.receipt_id = gr.id) AS discrepancy_qty
                  FROM procurement_receipts gr
            INNER JOIN procurement_orders po ON po.id = gr.order_id
            INNER JOIN procurement_requests pr ON pr.id = po.request_id
            INNER JOIN asset_locations l ON l.id = gr.location_id
                  {$whereSql}
              ORDER BY gr.created_at DESC, gr.id DESC
                 LIMIT :lim OFFSET :off";
        $stmt = $this->pdo->prepare($sql);
        foreach ($params as $k => $v) {
            $stmt->bindValue($k, $v, PDO::PARAM_STR);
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
            'SELECT gr.*,
                    po.po_number,
                    po.supplier_id,
                    po.supplier_name,
                    po.status AS order_status,
                    pr.id AS request_id,
                    pr.request_number,
                    pr.title AS request_title,
                    l.name AS location_name,
                    l.code AS location_code
               FROM procurement_receipts gr
         INNER JOIN procurement_orders po ON po.id = gr.order_id
         INNER JOIN procurement_requests pr ON pr.id = po.request_id
         INNER JOIN asset_locations l ON l.id = gr.location_id
              WHERE gr.id = :id
              LIMIT 1'
        );
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? self::normalize($row) : null;
    }

    /** @param array<string, mixed> $data */
    public function insert(array $data): int
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO procurement_receipts (
                grn_number, order_id, location_id,
                received_date_ec, received_year, received_month, received_day,
                delivery_note_ref, invoice_ref, inspected_by_name, notes,
                received_by_user_id, received_by_name
             ) VALUES (
                :num, :order_id, :loc_id,
                :recv_ec, :recv_y, :recv_m, :recv_d,
                :dn_ref, :inv_ref, :inspected, :notes,
                :actor_id, :actor_name
             )'
        );
        $stmt->execute([
            ':num' => $data['grn_number'],
            ':order_id' => $data['order_id'],
            ':loc_id' => $data['location_id'],
            ':recv_ec' => $data['received_date_ec'],
            ':recv_y' => $data['received_year'],
            ':recv_m' => $data['received_month'],
            ':recv_d' => $data['received_day'],
            ':dn_ref' => $data['delivery_note_ref'],
            ':inv_ref' => $data['invoice_ref'],
            ':inspected' => $data['inspected_by_name'],
            ':notes' => $data['notes'],
            ':actor_id' => $data['received_by_user_id'],
            ':actor_name' => $data['received_by_name'],
        ]);
        return (int) $this->pdo->lastInsertId();
    }

    /** @return list<array<string, mixed>> */
    public function listLines(int $receiptId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT rl.*,
                    ol.line_no,
                    ol.description,
                    ol.ordered_qty,
                    ol.asset_category_id,
                    ol.inventory_item_id,
                    ac.name AS asset_category_name,
                    ac.default_useful_life_months,
                    ii.item_code AS inventory_item_code,
                    ii.name AS inventory_item_name,
                    ii.base_unit AS inventory_base_unit,
                    im.reference_code AS posted_movement_ref,
                    im.base_qty_delta AS posted_base_qty
               FROM procurement_receipt_lines rl
         INNER JOIN procurement_order_lines ol ON ol.id = rl.order_line_id
          LEFT JOIN asset_categories ac ON ac.id = ol.asset_category_id
          LEFT JOIN inventory_items ii ON ii.id = ol.inventory_item_id
          LEFT JOIN inventory_movements im ON im.id = rl.posted_movement_id
              WHERE rl.receipt_id = :id
              ORDER BY ol.line_no ASC, rl.id ASC'
        );
        $stmt->execute([':id' => $receiptId]);
        return array_map(self::normalizeLine(...), $stmt->fetchAll(PDO::FETCH_ASSOC) ?: []);
    }

    /** @return ?array<string, mixed> */
    public function lockLineById(int $lineId, int $receiptId): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT rl.*,
                    ol.description,
                    ol.asset_category_id,
                    ol.inventory_item_id
               FROM procurement_receipt_lines rl
         INNER JOIN procurement_order_lines ol ON ol.id = rl.order_line_id
              WHERE rl.id = :id AND rl.receipt_id = :receipt_id
              FOR UPDATE'
        );
        $stmt->execute([':id' => $lineId, ':receipt_id' => $receiptId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? self::normalizeLine($row) : null;
    }

    /** @param array<string, mixed> $data */
    public function insertLine(array $data): int
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO procurement_receipt_lines (
                receipt_id, order_line_id, item_kind,
                accepted_qty, damaged_qty, missing_qty,
                unit, unit_cost_cents, condition_label, discrepancy_note, posting_status
             ) VALUES (
                :receipt_id, :ol_id, :kind,
                :acc, :dmg, :miss,
                :unit, :unit_cost, :cond, :note, :posting_status
             )'
        );
        $stmt->execute([
            ':receipt_id' => $data['receipt_id'],
            ':ol_id' => $data['order_line_id'],
            ':kind' => $data['item_kind'],
            ':acc' => $data['accepted_qty'],
            ':dmg' => $data['damaged_qty'],
            ':miss' => $data['missing_qty'],
            ':unit' => $data['unit'],
            ':unit_cost' => $data['unit_cost_cents'],
            ':cond' => $data['condition_label'],
            ':note' => $data['discrepancy_note'],
            ':posting_status' => $data['posting_status'],
        ]);
        return (int) $this->pdo->lastInsertId();
    }

    public function markLinePosted(int $lineId, ?int $movementId, ?string $assetIdsJson, int $actorUserId, string $actorName): void
    {
        $stmt = $this->pdo->prepare(
            "UPDATE procurement_receipt_lines
                SET posting_status = 'posted',
                    posted_movement_id = :mov_id,
                    posted_asset_ids_json = :assets_json,
                    posted_at = UTC_TIMESTAMP(6),
                    posted_by_user_id = :actor_id,
                    posted_by_name = :actor_name
              WHERE id = :id"
        );
        $stmt->execute([
            ':mov_id' => $movementId,
            ':assets_json' => $assetIdsJson,
            ':actor_id' => $actorUserId,
            ':actor_name' => mb_substr($actorName, 0, 160, 'UTF-8'),
            ':id' => $lineId,
        ]);
    }

    /** @return list<array<string, mixed>> */
    public function auditEventsFor(int $receiptId, int $limit = 50): array
    {
        $stmt = $this->pdo->prepare(
            "SELECT * FROM business_audit_events
              WHERE entity_type = 'procurement_receipt' AND entity_id = :id
              ORDER BY occurred_at DESC, id DESC
              LIMIT :lim"
        );
        $stmt->bindValue(':id', $receiptId, PDO::PARAM_INT);
        $stmt->bindValue(':lim', max(1, min(200, $limit)), PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    /** @param array<string, mixed> $row
     *  @return array<string, mixed> */
    private static function normalize(array $row): array
    {
        $row['id'] = (int) $row['id'];
        foreach (['order_id', 'request_id', 'location_id', 'supplier_id', 'received_by_user_id', 'line_count', 'pending_post_count', 'posted_count'] as $k) {
            if (array_key_exists($k, $row)) {
                $row[$k] = $row[$k] !== null ? (int) $row[$k] : null;
            }
        }
        return $row;
    }

    /** @param array<string, mixed> $row
     *  @return array<string, mixed> */
    private static function normalizeLine(array $row): array
    {
        $row['id'] = (int) $row['id'];
        $row['receipt_id'] = (int) $row['receipt_id'];
        $row['order_line_id'] = (int) $row['order_line_id'];
        foreach (['line_no', 'asset_category_id', 'inventory_item_id', 'default_useful_life_months', 'posted_movement_id', 'posted_by_user_id'] as $k) {
            if (array_key_exists($k, $row)) {
                $row[$k] = $row[$k] !== null ? (int) $row[$k] : null;
            }
        }
        $row['accepted_qty'] = (string) $row['accepted_qty'];
        $row['damaged_qty'] = (string) $row['damaged_qty'];
        $row['missing_qty'] = (string) $row['missing_qty'];
        $row['unit_cost_cents'] = (int) $row['unit_cost_cents'];
        $postedAssets = [];
        if (is_string($row['posted_asset_ids_json'] ?? null) && $row['posted_asset_ids_json'] !== '') {
            $decoded = json_decode((string) $row['posted_asset_ids_json'], true);
            if (is_array($decoded)) {
                $postedAssets = $decoded;
            }
        }
        $row['posted_assets'] = $postedAssets;
        return $row;
    }
}
