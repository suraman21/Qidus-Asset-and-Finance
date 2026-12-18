<?php

declare(strict_types=1);

namespace App\Modules\Procurement\Infrastructure\Repositories;

use PDO;

/**
 * Persistence gateway for the reusable Procurement supplier directory.
 */
final class SupplierRepository
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    /** @return array{total:int, active:int, inactive:int, total_orders:int} */
    public function summary(): array
    {
        $row = $this->pdo->query(
            'SELECT
                COUNT(*) AS total,
                COALESCE(SUM(CASE WHEN is_active = 1 THEN 1 ELSE 0 END), 0) AS active_cnt,
                COALESCE(SUM(CASE WHEN is_active = 0 THEN 1 ELSE 0 END), 0) AS inactive_cnt
               FROM procurement_suppliers'
        )->fetch(PDO::FETCH_ASSOC) ?: [];
        $orders = (int) $this->pdo->query("SELECT COUNT(*) FROM procurement_orders WHERE status <> 'cancelled'")->fetchColumn();
        return [
            'total' => (int) ($row['total'] ?? 0),
            'active' => (int) ($row['active_cnt'] ?? 0),
            'inactive' => (int) ($row['inactive_cnt'] ?? 0),
            'total_orders' => $orders,
        ];
    }

    /**
     * @return array{items:list<array<string, mixed>>, total:int, page:int, per_page:int, total_pages:int}
     */
    public function search(string $q = '', string $status = 'active', int $page = 1, int $perPage = 25): array
    {
        $where = [];
        $params = [];
        $cleanQ = trim($q);
        if ($cleanQ !== '') {
            $like = '%' . addcslashes($cleanQ, '%_\\') . '%';
            $where[] = '(s.supplier_code LIKE :q1 OR s.name LIKE :q2 OR s.contact_person LIKE :q3 OR s.phone LIKE :q4 OR s.tin_number LIKE :q5)';
            $params[':q1'] = $like;
            $params[':q2'] = $like;
            $params[':q3'] = $like;
            $params[':q4'] = $like;
            $params[':q5'] = $like;
        }
        if ($status === 'active') {
            $where[] = 's.is_active = 1';
        } elseif ($status === 'inactive') {
            $where[] = 's.is_active = 0';
        }
        $whereSql = $where === [] ? '' : 'WHERE ' . implode(' AND ', $where);

        $cntStmt = $this->pdo->prepare("SELECT COUNT(*) FROM procurement_suppliers s {$whereSql}");
        $cntStmt->execute($params);
        $total = (int) $cntStmt->fetchColumn();

        $perPage = max(5, min(100, $perPage));
        $totalPages = max(1, (int) ceil($total / $perPage));
        $page = max(1, min($totalPages, $page));
        $offset = ($page - 1) * $perPage;

        $sql = "SELECT s.*,
                       (SELECT COUNT(*) FROM procurement_orders o WHERE o.supplier_id = s.id AND o.status <> 'cancelled') AS order_count,
                       COALESCE((SELECT SUM(o.total_cents) FROM procurement_orders o WHERE o.supplier_id = s.id AND o.status <> 'cancelled'), 0) AS total_spend_cents
                  FROM procurement_suppliers s
                  {$whereSql}
              ORDER BY s.is_active DESC, s.name ASC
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

    /** @return list<array<string, mixed>> */
    public function listActive(): array
    {
        $rows = $this->pdo->query(
            'SELECT id, supplier_code, name, contact_person, phone, email, tin_number
               FROM procurement_suppliers
              WHERE is_active = 1
              ORDER BY name ASC'
        )->fetchAll(PDO::FETCH_ASSOC);
        return is_array($rows) ? array_map(self::normalize(...), $rows) : [];
    }

    /** @return ?array<string, mixed> */
    public function findById(int $id): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM procurement_suppliers WHERE id = :id LIMIT 1');
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? self::normalize($row) : null;
    }

    /** @return ?array<string, mixed> */
    public function lockById(int $id): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM procurement_suppliers WHERE id = :id FOR UPDATE');
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? self::normalize($row) : null;
    }

    public function nameExists(string $name, ?int $ignoreId = null): bool
    {
        if ($ignoreId !== null && $ignoreId > 0) {
            $stmt = $this->pdo->prepare('SELECT 1 FROM procurement_suppliers WHERE name = :name AND id <> :id LIMIT 1');
            $stmt->execute([':name' => $name, ':id' => $ignoreId]);
        } else {
            $stmt = $this->pdo->prepare('SELECT 1 FROM procurement_suppliers WHERE name = :name LIMIT 1');
            $stmt->execute([':name' => $name]);
        }
        return $stmt->fetchColumn() !== false;
    }

    public function hasOpenOrders(int $supplierId): bool
    {
        $stmt = $this->pdo->prepare(
            "SELECT 1 FROM procurement_orders WHERE supplier_id = :id AND status IN ('issued', 'partially_received') LIMIT 1"
        );
        $stmt->execute([':id' => $supplierId]);
        return $stmt->fetchColumn() !== false;
    }

    /** @param array<string, mixed> $data */
    public function insert(array $data): int
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO procurement_suppliers (
                supplier_code, name, contact_person, phone, email, tin_number, address, notes, is_active, created_by
             ) VALUES (
                :code, :name, :contact, :phone, :email, :tin, :address, :notes, 1, :created_by
             )'
        );
        $stmt->execute([
            ':code' => $data['supplier_code'],
            ':name' => $data['name'],
            ':contact' => $data['contact_person'],
            ':phone' => $data['phone'],
            ':email' => $data['email'],
            ':tin' => $data['tin_number'],
            ':address' => $data['address'],
            ':notes' => $data['notes'],
            ':created_by' => $data['created_by'],
        ]);
        return (int) $this->pdo->lastInsertId();
    }

    /** @param array<string, mixed> $data */
    public function update(int $id, array $data): void
    {
        $stmt = $this->pdo->prepare(
            'UPDATE procurement_suppliers
                SET name = :name,
                    contact_person = :contact,
                    phone = :phone,
                    email = :email,
                    tin_number = :tin,
                    address = :address,
                    notes = :notes
              WHERE id = :id'
        );
        $stmt->execute([
            ':name' => $data['name'],
            ':contact' => $data['contact_person'],
            ':phone' => $data['phone'],
            ':email' => $data['email'],
            ':tin' => $data['tin_number'],
            ':address' => $data['address'],
            ':notes' => $data['notes'],
            ':id' => $id,
        ]);
    }

    public function setActive(int $id, bool $active): void
    {
        $stmt = $this->pdo->prepare('UPDATE procurement_suppliers SET is_active = :active WHERE id = :id');
        $stmt->execute([':active' => $active ? 1 : 0, ':id' => $id]);
    }

    /** @param array<string, mixed> $row
     *  @return array<string, mixed> */
    private static function normalize(array $row): array
    {
        $row['id'] = (int) $row['id'];
        if (array_key_exists('is_active', $row)) {
            $row['is_active'] = (int) $row['is_active'] === 1;
        }
        if (array_key_exists('order_count', $row)) {
            $row['order_count'] = (int) $row['order_count'];
        }
        if (array_key_exists('total_spend_cents', $row)) {
            $row['total_spend_cents'] = (int) $row['total_spend_cents'];
        }
        return $row;
    }
}
