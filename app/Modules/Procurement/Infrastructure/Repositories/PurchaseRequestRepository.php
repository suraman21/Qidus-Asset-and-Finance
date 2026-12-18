<?php

declare(strict_types=1);

namespace App\Modules\Procurement\Infrastructure\Repositories;

use App\Platform\Units\UnitCatalog;
use PDO;

/**
 * Persistence gateway for Purchase Requests, line items, and supplier quotations.
 */
final class PurchaseRequestRepository
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    /** @return array{total:int, draft:int, submitted:int, approved:int, ordered:int, received:int, pending_value_cents:int} */
    public function summary(): array
    {
        $row = $this->pdo->query(
            "SELECT
                COUNT(*) AS total,
                COALESCE(SUM(CASE WHEN status IN ('draft','returned') THEN 1 ELSE 0 END), 0) AS draft_cnt,
                COALESCE(SUM(CASE WHEN status = 'submitted' THEN 1 ELSE 0 END), 0) AS submitted_cnt,
                COALESCE(SUM(CASE WHEN status = 'approved' THEN 1 ELSE 0 END), 0) AS approved_cnt,
                COALESCE(SUM(CASE WHEN status IN ('ordered','partially_received') THEN 1 ELSE 0 END), 0) AS ordered_cnt,
                COALESCE(SUM(CASE WHEN status IN ('received','closed') THEN 1 ELSE 0 END), 0) AS received_cnt,
                COALESCE(SUM(CASE WHEN status IN ('submitted','approved') THEN estimated_total_cents ELSE 0 END), 0) AS pending_val
               FROM procurement_requests"
        )->fetch(PDO::FETCH_ASSOC) ?: [];

        return [
            'total' => (int) ($row['total'] ?? 0),
            'draft' => (int) ($row['draft_cnt'] ?? 0),
            'submitted' => (int) ($row['submitted_cnt'] ?? 0),
            'approved' => (int) ($row['approved_cnt'] ?? 0),
            'ordered' => (int) ($row['ordered_cnt'] ?? 0),
            'received' => (int) ($row['received_cnt'] ?? 0),
            'pending_value_cents' => (int) ($row['pending_val'] ?? 0),
        ];
    }

    /**
     * @param array{q?:string, status?:string, priority?:string} $filters
     * @return array{items:list<array<string, mixed>>, total:int, page:int, per_page:int, total_pages:int}
     */
    public function search(array $filters, int $page = 1, int $perPage = 25): array
    {
        [$whereSql, $params] = self::buildWhere($filters);

        $cntStmt = $this->pdo->prepare("SELECT COUNT(*) FROM procurement_requests r {$whereSql}");
        $cntStmt->execute($params);
        $total = (int) $cntStmt->fetchColumn();

        $perPage = max(5, min(100, $perPage));
        $totalPages = max(1, (int) ceil($total / $perPage));
        $page = max(1, min($totalPages, $page));
        $offset = ($page - 1) * $perPage;

        $sql = "SELECT r.*,
                       l.name AS location_name,
                       l.code AS location_code,
                       (SELECT COUNT(*) FROM procurement_request_lines rl WHERE rl.request_id = r.id) AS line_count,
                       (SELECT COUNT(*) FROM procurement_quotations qt WHERE qt.request_id = r.id) AS quotation_count,
                       (SELECT COUNT(*) FROM procurement_orders po WHERE po.request_id = r.id AND po.status <> 'cancelled') AS order_count
                  FROM procurement_requests r
             LEFT JOIN asset_locations l ON l.id = r.target_location_id
                  {$whereSql}
              ORDER BY r.created_at DESC, r.id DESC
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

    /**
     * @param array{q?:string, status?:string, priority?:string} $filters
     * @return list<array<string, mixed>>
     */
    public function exportRequests(array $filters, int $limit = 5000): array
    {
        [$whereSql, $params] = self::buildWhere($filters);
        $sql = "SELECT r.*,
                       l.name AS location_name,
                       (SELECT COUNT(*) FROM procurement_request_lines rl WHERE rl.request_id = r.id) AS line_count,
                       (SELECT COUNT(*) FROM procurement_orders po WHERE po.request_id = r.id AND po.status <> 'cancelled') AS order_count
                  FROM procurement_requests r
             LEFT JOIN asset_locations l ON l.id = r.target_location_id
                  {$whereSql}
              ORDER BY r.created_at DESC, r.id DESC
                 LIMIT :lim";
        $stmt = $this->pdo->prepare($sql);
        foreach ($params as $k => $v) {
            $stmt->bindValue($k, $v, PDO::PARAM_STR);
        }
        $stmt->bindValue(':lim', max(1, min(10000, $limit)), PDO::PARAM_INT);
        $stmt->execute();
        return array_map(self::normalize(...), $stmt->fetchAll(PDO::FETCH_ASSOC) ?: []);
    }

    /** @return ?array<string, mixed> */
    public function findById(int $id): ?array
    {
        $stmt = $this->pdo->prepare(
            "SELECT r.*,
                    l.name AS location_name,
                    l.code AS location_code,
                    s.supplier_code AS preferred_supplier_code,
                    (SELECT COUNT(*) FROM procurement_request_lines rl WHERE rl.request_id = r.id) AS line_count,
                    (SELECT COUNT(*) FROM procurement_quotations qt WHERE qt.request_id = r.id) AS quotation_count,
                    (SELECT COUNT(*) FROM procurement_orders po WHERE po.request_id = r.id AND po.status <> 'cancelled') AS order_count
               FROM procurement_requests r
          LEFT JOIN asset_locations l ON l.id = r.target_location_id
          LEFT JOIN procurement_suppliers s ON s.id = r.preferred_supplier_id
              WHERE r.id = :id
              LIMIT 1"
        );
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? self::normalize($row) : null;
    }

    /** @return ?array<string, mixed> */
    public function lockById(int $id): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM procurement_requests WHERE id = :id FOR UPDATE');
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? self::normalize($row) : null;
    }

    /** @param array<string, mixed> $data */
    public function insert(array $data): int
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO procurement_requests (
                request_number, title, requesting_department, priority, status,
                request_date_ec, request_year, request_month, request_day, needed_by_date_ec,
                preferred_supplier_id, preferred_supplier_name, target_location_id,
                reason, estimated_total_cents, budget_reference, finance_reference, notes,
                requested_by_user_id, requested_by_name
             ) VALUES (
                :num, :title, :dept, :priority, :status,
                :req_ec, :req_y, :req_m, :req_d, :needed_ec,
                :sup_id, :sup_name, :loc_id,
                :reason, 0, :budget_ref, :fin_ref, :notes,
                :req_by_id, :req_by_name
             )'
        );
        $stmt->execute([
            ':num' => $data['request_number'],
            ':title' => $data['title'],
            ':dept' => $data['requesting_department'],
            ':priority' => $data['priority'],
            ':status' => 'draft',
            ':req_ec' => $data['request_date_ec'],
            ':req_y' => $data['request_year'],
            ':req_m' => $data['request_month'],
            ':req_d' => $data['request_day'],
            ':needed_ec' => $data['needed_by_date_ec'],
            ':sup_id' => $data['preferred_supplier_id'],
            ':sup_name' => $data['preferred_supplier_name'],
            ':loc_id' => $data['target_location_id'],
            ':reason' => $data['reason'],
            ':budget_ref' => $data['budget_reference'],
            ':fin_ref' => $data['finance_reference'],
            ':notes' => $data['notes'],
            ':req_by_id' => $data['requested_by_user_id'],
            ':req_by_name' => $data['requested_by_name'],
        ]);
        return (int) $this->pdo->lastInsertId();
    }

    /** @param array<string, mixed> $data */
    public function updateHeader(int $id, array $data): void
    {
        $stmt = $this->pdo->prepare(
            'UPDATE procurement_requests
                SET title = :title,
                    requesting_department = :dept,
                    priority = :priority,
                    needed_by_date_ec = :needed_ec,
                    preferred_supplier_id = :sup_id,
                    preferred_supplier_name = :sup_name,
                    target_location_id = :loc_id,
                    reason = :reason,
                    budget_reference = :budget_ref,
                    finance_reference = :fin_ref,
                    notes = :notes
              WHERE id = :id'
        );
        $stmt->execute([
            ':title' => $data['title'],
            ':dept' => $data['requesting_department'],
            ':priority' => $data['priority'],
            ':needed_ec' => $data['needed_by_date_ec'],
            ':sup_id' => $data['preferred_supplier_id'],
            ':sup_name' => $data['preferred_supplier_name'],
            ':loc_id' => $data['target_location_id'],
            ':reason' => $data['reason'],
            ':budget_ref' => $data['budget_reference'],
            ':fin_ref' => $data['finance_reference'],
            ':notes' => $data['notes'],
            ':id' => $id,
        ]);
    }

    public function markSubmitted(int $id): void
    {
        $stmt = $this->pdo->prepare(
            "UPDATE procurement_requests
                SET status = 'submitted',
                    submitted_at = UTC_TIMESTAMP(6),
                    decided_by_user_id = NULL,
                    decided_by_name = NULL,
                    decided_at = NULL,
                    decision_note = NULL,
                    self_approved = 0
              WHERE id = :id"
        );
        $stmt->execute([':id' => $id]);
    }

    public function markDecided(int $id, string $status, int $actorUserId, string $actorName, ?string $note, bool $selfApproved): void
    {
        $stmt = $this->pdo->prepare(
            'UPDATE procurement_requests
                SET status = :status,
                    decided_by_user_id = :actor_id,
                    decided_by_name = :actor_name,
                    decided_at = UTC_TIMESTAMP(6),
                    decision_note = :note,
                    self_approved = :self_approved
              WHERE id = :id'
        );
        $stmt->execute([
            ':status' => $status,
            ':actor_id' => $actorUserId,
            ':actor_name' => mb_substr($actorName, 0, 160, 'UTF-8'),
            ':note' => $note,
            ':self_approved' => $selfApproved ? 1 : 0,
            ':id' => $id,
        ]);
    }

    public function recalculateEstimatedTotal(int $requestId): int
    {
        $stmt = $this->pdo->prepare(
            'SELECT COALESCE(SUM(estimated_total_cents), 0) FROM procurement_request_lines WHERE request_id = :id'
        );
        $stmt->execute([':id' => $requestId]);
        $total = (int) $stmt->fetchColumn();
        $upd = $this->pdo->prepare('UPDATE procurement_requests SET estimated_total_cents = :total WHERE id = :id');
        $upd->execute([':total' => $total, ':id' => $requestId]);
        return $total;
    }

    /** @return list<array<string, mixed>> */
    public function listLines(int $requestId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT rl.*,
                    ac.name AS asset_category_name,
                    ac.code AS asset_category_code,
                    ii.item_code AS inventory_item_code,
                    ii.name AS inventory_item_name,
                    ii.base_unit AS inventory_base_unit
               FROM procurement_request_lines rl
          LEFT JOIN asset_categories ac ON ac.id = rl.asset_category_id
          LEFT JOIN inventory_items ii ON ii.id = rl.inventory_item_id
              WHERE rl.request_id = :id
              ORDER BY rl.line_no ASC, rl.id ASC'
        );
        $stmt->execute([':id' => $requestId]);
        return array_map(self::normalizeLine(...), $stmt->fetchAll(PDO::FETCH_ASSOC) ?: []);
    }

    /** @return list<array<string, mixed>> */
    public function lockLines(int $requestId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT * FROM procurement_request_lines WHERE request_id = :id ORDER BY id ASC FOR UPDATE'
        );
        $stmt->execute([':id' => $requestId]);
        return array_map(self::normalizeLine(...), $stmt->fetchAll(PDO::FETCH_ASSOC) ?: []);
    }

    /** @return ?array<string, mixed> */
    public function findLineById(int $lineId, int $requestId): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT * FROM procurement_request_lines WHERE id = :id AND request_id = :req_id LIMIT 1'
        );
        $stmt->execute([':id' => $lineId, ':req_id' => $requestId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? self::normalizeLine($row) : null;
    }

    public function nextLineNo(int $requestId): int
    {
        $stmt = $this->pdo->prepare('SELECT COALESCE(MAX(line_no), 0) + 1 FROM procurement_request_lines WHERE request_id = :id');
        $stmt->execute([':id' => $requestId]);
        return (int) $stmt->fetchColumn();
    }

    /** @param array<string, mixed> $data */
    public function insertLine(array $data): int
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO procurement_request_lines (
                request_id, line_no, item_kind, description, asset_category_id, inventory_item_id,
                unit, requested_qty, ordered_qty, estimated_unit_cost_cents, estimated_total_cents, specifications
             ) VALUES (
                :req_id, :line_no, :kind, :desc, :cat_id, :inv_id,
                :unit, :qty, 0.000, :unit_cost, :total_cost, :specs
             )'
        );
        $stmt->execute([
            ':req_id' => $data['request_id'],
            ':line_no' => $data['line_no'],
            ':kind' => $data['item_kind'],
            ':desc' => $data['description'],
            ':cat_id' => $data['asset_category_id'],
            ':inv_id' => $data['inventory_item_id'],
            ':unit' => $data['unit'],
            ':qty' => $data['requested_qty'],
            ':unit_cost' => $data['estimated_unit_cost_cents'],
            ':total_cost' => $data['estimated_total_cents'],
            ':specs' => $data['specifications'],
        ]);
        return (int) $this->pdo->lastInsertId();
    }

    public function deleteLine(int $lineId, int $requestId): void
    {
        $stmt = $this->pdo->prepare('DELETE FROM procurement_request_lines WHERE id = :id AND request_id = :req_id');
        $stmt->execute([':id' => $lineId, ':req_id' => $requestId]);
    }

    public function updateLineOrderedQty(int $lineId, string $orderedQty): void
    {
        $stmt = $this->pdo->prepare('UPDATE procurement_request_lines SET ordered_qty = :qty WHERE id = :id');
        $stmt->execute([':qty' => $orderedQty, ':id' => $lineId]);
    }

    /** @return list<array<string, mixed>> */
    public function listQuotations(int $requestId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT q.*, s.supplier_code
               FROM procurement_quotations q
          LEFT JOIN procurement_suppliers s ON s.id = q.supplier_id
              WHERE q.request_id = :id
              ORDER BY q.is_selected DESC, q.total_amount_cents ASC, q.id ASC'
        );
        $stmt->execute([':id' => $requestId]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        foreach ($rows as &$row) {
            $row['id'] = (int) $row['id'];
            $row['request_id'] = (int) $row['request_id'];
            $row['supplier_id'] = $row['supplier_id'] !== null ? (int) $row['supplier_id'] : null;
            $row['total_amount_cents'] = (int) $row['total_amount_cents'];
            $row['is_selected'] = (int) $row['is_selected'] === 1;
        }
        unset($row);
        return $rows;
    }

    /** @return ?array<string, mixed> */
    public function findQuotationById(int $quotationId, int $requestId): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT * FROM procurement_quotations WHERE id = :id AND request_id = :req_id LIMIT 1'
        );
        $stmt->execute([':id' => $quotationId, ':req_id' => $requestId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!is_array($row)) {
            return null;
        }
        $row['id'] = (int) $row['id'];
        $row['request_id'] = (int) $row['request_id'];
        $row['supplier_id'] = $row['supplier_id'] !== null ? (int) $row['supplier_id'] : null;
        $row['total_amount_cents'] = (int) $row['total_amount_cents'];
        $row['is_selected'] = (int) $row['is_selected'] === 1;
        return $row;
    }

    /** @param array<string, mixed> $data */
    public function insertQuotation(array $data): int
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO procurement_quotations (
                request_id, supplier_id, supplier_name, quotation_ref, quote_date_ec, valid_until_ec,
                total_amount_cents, is_selected, notes, recorded_by_user_id, recorded_by_name
             ) VALUES (
                :req_id, :sup_id, :sup_name, :ref, :q_date, :valid_until,
                :total, 0, :notes, :actor_id, :actor_name
             )'
        );
        $stmt->execute([
            ':req_id' => $data['request_id'],
            ':sup_id' => $data['supplier_id'],
            ':sup_name' => $data['supplier_name'],
            ':ref' => $data['quotation_ref'],
            ':q_date' => $data['quote_date_ec'],
            ':valid_until' => $data['valid_until_ec'],
            ':total' => $data['total_amount_cents'],
            ':notes' => $data['notes'],
            ':actor_id' => $data['recorded_by_user_id'],
            ':actor_name' => $data['recorded_by_name'],
        ]);
        return (int) $this->pdo->lastInsertId();
    }

    public function selectQuotation(int $requestId, int $quotationId): void
    {
        $this->pdo->prepare('UPDATE procurement_quotations SET is_selected = 0 WHERE request_id = :req_id')
            ->execute([':req_id' => $requestId]);
        $this->pdo->prepare('UPDATE procurement_quotations SET is_selected = 1 WHERE id = :id AND request_id = :req_id')
            ->execute([':id' => $quotationId, ':req_id' => $requestId]);
    }

    public function deleteQuotation(int $quotationId, int $requestId): void
    {
        $this->pdo->prepare('DELETE FROM procurement_quotations WHERE id = :id AND request_id = :req_id')
            ->execute([':id' => $quotationId, ':req_id' => $requestId]);
    }

    /** @return list<array<string, mixed>> */
    public function listOrderableRequests(): array
    {
        $sql = "SELECT r.id, r.request_number, r.title, r.requesting_department, r.priority, r.status,
                       r.preferred_supplier_id, r.preferred_supplier_name, r.target_location_id, r.estimated_total_cents
                  FROM procurement_requests r
                 WHERE r.status IN ('approved', 'ordered')
                   AND EXISTS (
                       SELECT 1 FROM procurement_request_lines rl
                        WHERE rl.request_id = r.id AND rl.ordered_qty < rl.requested_qty
                   )
                 ORDER BY r.created_at DESC";
        $rows = $this->pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC);
        return is_array($rows) ? array_map(self::normalize(...), $rows) : [];
    }

    /** @return list<array<string, mixed>> */
    public function listLinkedOrders(int $requestId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT po.*, l.name AS location_name
               FROM procurement_orders po
          LEFT JOIN asset_locations l ON l.id = po.delivery_location_id
              WHERE po.request_id = :id
              ORDER BY po.created_at DESC, po.id DESC'
        );
        $stmt->execute([':id' => $requestId]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        foreach ($rows as &$r) {
            $r['id'] = (int) $r['id'];
            $r['total_cents'] = (int) $r['total_cents'];
        }
        unset($r);
        return $rows;
    }

    /**
     * Recomputes a PR's fulfillment status after a PO is issued/cancelled/closed or a GRN is recorded.
     * Caller should hold the lock on procurement_requests (or run inside a transaction).
     */
    public function syncFulfillmentStatus(int $requestId): void
    {
        $pr = $this->lockById($requestId);
        if ($pr === null) {
            return;
        }
        $current = (string) $pr['status'];
        if (!in_array($current, ['approved', 'ordered', 'partially_received', 'received', 'closed'], true)) {
            return;
        }

        $lines = $this->listLines($requestId);
        $anyOrdered = false;
        $allOrdered = $lines !== [];
        foreach ($lines as $line) {
            $ord = (string) $line['ordered_qty'];
            $req = (string) $line['requested_qty'];
            if (UnitCatalog::compare($ord, '0.000') > 0) {
                $anyOrdered = true;
            }
            if (UnitCatalog::compare($ord, $req) < 0) {
                $allOrdered = false;
            }
        }

        $poStmt = $this->pdo->prepare(
            "SELECT status FROM procurement_orders WHERE request_id = :id AND status <> 'cancelled'"
        );
        $poStmt->execute([':id' => $requestId]);
        $poStatuses = $poStmt->fetchAll(PDO::FETCH_COLUMN) ?: [];

        if (!$anyOrdered || $poStatuses === []) {
            $next = 'approved';
        } else {
            $allClosed = true;
            $allReceivedOrClosed = true;
            $anyReceived = false;
            foreach ($poStatuses as $st) {
                $s = (string) $st;
                if ($s !== 'closed') {
                    $allClosed = false;
                }
                if ($s !== 'received' && $s !== 'closed') {
                    $allReceivedOrClosed = false;
                }
                if (in_array($s, ['partially_received', 'received', 'closed'], true)) {
                    $anyReceived = true;
                }
            }
            if ($allOrdered && $allClosed) {
                $next = 'closed';
            } elseif ($allOrdered && $allReceivedOrClosed) {
                $next = 'received';
            } elseif ($anyReceived) {
                $next = 'partially_received';
            } else {
                $next = 'ordered';
            }
        }

        if ($next !== $current) {
            $this->pdo->prepare('UPDATE procurement_requests SET status = :st WHERE id = :id')
                ->execute([':st' => $next, ':id' => $requestId]);
        }
    }

    /** @return list<array<string, mixed>> */
    public function auditEventsFor(int $requestId, int $limit = 50): array
    {
        $stmt = $this->pdo->prepare(
            "SELECT * FROM business_audit_events
              WHERE entity_type = 'procurement_request' AND entity_id = :id
              ORDER BY occurred_at DESC, id DESC
              LIMIT :lim"
        );
        $stmt->bindValue(':id', $requestId, PDO::PARAM_INT);
        $stmt->bindValue(':lim', max(1, min(200, $limit)), PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    /**
     * @param array{q?:string, status?:string, priority?:string} $filters
     * @return array{0:string, 1:array<string, string>}
     */
    private static function buildWhere(array $filters): array
    {
        $where = [];
        $params = [];
        $q = trim((string) ($filters['q'] ?? ''));
        if ($q !== '') {
            $like = '%' . addcslashes($q, '%_\\') . '%';
            $where[] = '(r.request_number LIKE :q1 OR r.title LIKE :q2 OR r.requesting_department LIKE :q3 OR r.requested_by_name LIKE :q4 OR r.preferred_supplier_name LIKE :q5)';
            $params[':q1'] = $like;
            $params[':q2'] = $like;
            $params[':q3'] = $like;
            $params[':q4'] = $like;
            $params[':q5'] = $like;
        }
        $status = trim((string) ($filters['status'] ?? ''));
        if ($status !== '' && $status !== 'all') {
            if ($status === 'open') {
                $where[] = "r.status IN ('draft','submitted','returned','approved','ordered','partially_received')";
            } else {
                $where[] = 'r.status = :status';
                $params[':status'] = $status;
            }
        }
        $priority = trim((string) ($filters['priority'] ?? ''));
        if ($priority !== '') {
            $where[] = 'r.priority = :priority';
            $params[':priority'] = $priority;
        }
        return [$where === [] ? '' : 'WHERE ' . implode(' AND ', $where), $params];
    }

    /** @param array<string, mixed> $row
     *  @return array<string, mixed> */
    private static function normalize(array $row): array
    {
        $row['id'] = (int) $row['id'];
        foreach (['preferred_supplier_id', 'target_location_id', 'requested_by_user_id', 'decided_by_user_id'] as $k) {
            if (array_key_exists($k, $row)) {
                $row[$k] = $row[$k] !== null ? (int) $row[$k] : null;
            }
        }
        if (array_key_exists('estimated_total_cents', $row)) {
            $row['estimated_total_cents'] = (int) $row['estimated_total_cents'];
        }
        if (array_key_exists('self_approved', $row)) {
            $row['self_approved'] = (int) $row['self_approved'] === 1;
        }
        foreach (['line_count', 'quotation_count', 'order_count'] as $k) {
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
        $row['request_id'] = (int) $row['request_id'];
        $row['line_no'] = (int) $row['line_no'];
        $row['asset_category_id'] = $row['asset_category_id'] !== null ? (int) $row['asset_category_id'] : null;
        $row['inventory_item_id'] = $row['inventory_item_id'] !== null ? (int) $row['inventory_item_id'] : null;
        $row['requested_qty'] = (string) $row['requested_qty'];
        $row['ordered_qty'] = (string) $row['ordered_qty'];
        $row['remaining_qty'] = UnitCatalog::sub($row['requested_qty'], $row['ordered_qty']);
        $row['estimated_unit_cost_cents'] = (int) $row['estimated_unit_cost_cents'];
        $row['estimated_total_cents'] = (int) $row['estimated_total_cents'];
        return $row;
    }
}
