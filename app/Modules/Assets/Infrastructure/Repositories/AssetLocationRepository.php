<?php

declare(strict_types=1);

namespace App\Modules\Assets\Infrastructure\Repositories;

use App\Modules\Assets\Domain\AssetValidationException;
use App\Modules\Assets\Domain\LocationHierarchy;
use PDO;
use PDOException;
use Throwable;

final class AssetLocationRepository
{
    public const array LOCATION_TYPES = [
        'Organization / Site',
        'Building',
        'Floor / Area',
        'Room',
        'Office',
        'Laboratory',
        'Store',
        'Hall',
        'Outdoor / Yard',
        'Vehicle / Mobile',
        'Other',
    ];

    private ?bool $inventoryBalancesTableExists = null;

    public function __construct(private readonly PDO $pdo)
    {
    }

    /**
     * @return list<array{
     *     id:int,
     *     parent_id:?int,
     *     code:string,
     *     name:string,
     *     location_type:?string,
     *     lead_name:?string,
     *     description:?string,
     *     is_active:bool,
     *     asset_count:int,
     *     in_service_count:int,
     *     under_repair_count:int,
     *     missing_count:int,
     *     retired_count:int,
     *     total_cost_cents:int,
     *     total_nbv_cents:int,
     *     depth:int,
     *     parent_path:string,
     *     path:string,
     *     indented_label:string
     * }>
     */
    public function listAll(bool $activeOnly = false, string $search = '', string $statusFilter = '', string $sort = 'nbv_desc'): array
    {
        $conditions = [];
        $params = [];
        if ($activeOnly || $statusFilter === 'active') {
            $conditions[] = 'l.is_active = 1';
        } elseif ($statusFilter === 'inactive') {
            $conditions[] = 'l.is_active = 0';
        }
        $q = trim($search);
        if ($q !== '') {
            $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $q) . '%';
            $conditions[] = "(l.name LIKE :q1 OR l.code LIKE :q2 OR COALESCE(l.lead_name, u.display_name, '') LIKE :q3 OR COALESCE(l.location_type, '') LIKE :q4)";
            $params[':q1'] = $like;
            $params[':q2'] = $like;
            $params[':q3'] = $like;
            $params[':q4'] = $like;
        }
        $where = $conditions !== [] ? 'WHERE ' . implode(' AND ', $conditions) : '';

        $orderBy = match ($sort) {
            'name_asc' => 'l.name ASC',
            'name_desc' => 'l.name DESC',
            'assets_desc' => 'asset_count DESC, l.name ASC',
            'code_asc' => 'l.code ASC',
            default => 'total_nbv_cents DESC, asset_count DESC, l.name ASC',
        };

        $sql = "SELECT
                    l.id, l.parent_id, l.code, l.name, l.location_type,
                    COALESCE(l.lead_name, u.display_name) AS resolved_lead_name,
                    l.description, l.is_active,
                    COUNT(CASE WHEN a.status <> 'disposed' THEN a.id END) AS asset_count,
                    SUM(CASE WHEN a.status = 'in_service' THEN 1 ELSE 0 END) AS in_service_count,
                    SUM(CASE WHEN a.status = 'under_repair' THEN 1 ELSE 0 END) AS under_repair_count,
                    SUM(CASE WHEN a.status = 'missing' THEN 1 ELSE 0 END) AS missing_count,
                    SUM(CASE WHEN a.status = 'retired' THEN 1 ELSE 0 END) AS retired_count,
                    COALESCE(SUM(CASE WHEN a.status <> 'disposed' THEN a.acquisition_cost_cents ELSE 0 END), 0) AS total_cost_cents,
                    COALESCE(SUM(CASE WHEN a.status <> 'disposed' THEN GREATEST(0, CAST(a.acquisition_cost_cents AS SIGNED) - CAST(a.accumulated_depreciation_cents AS SIGNED)) ELSE 0 END), 0) AS total_nbv_cents
                  FROM asset_locations l
             LEFT JOIN users u ON u.id = l.lead_user_id
             LEFT JOIN assets a ON a.location_id = l.id
                 {$where}
              GROUP BY l.id
              ORDER BY l.is_active DESC, {$orderBy}";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);

        $out = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $out[] = [
                'id' => (int) $row['id'],
                'parent_id' => $row['parent_id'] !== null ? (int) $row['parent_id'] : null,
                'code' => (string) $row['code'],
                'name' => (string) $row['name'],
                'location_type' => $row['location_type'] !== null ? (string) $row['location_type'] : null,
                'lead_name' => $row['resolved_lead_name'] !== null ? (string) $row['resolved_lead_name'] : null,
                'description' => $row['description'] !== null ? (string) $row['description'] : null,
                'is_active' => (int) $row['is_active'] === 1,
                'asset_count' => (int) $row['asset_count'],
                'in_service_count' => (int) $row['in_service_count'],
                'under_repair_count' => (int) $row['under_repair_count'],
                'missing_count' => (int) $row['missing_count'],
                'retired_count' => (int) $row['retired_count'],
                'total_cost_cents' => (int) $row['total_cost_cents'],
                'total_nbv_cents' => (int) $row['total_nbv_cents'],
            ];
        }

        // Resolve full ancestor paths against all nodes so filtered results still show parent breadcrumbs.
        if ($out !== [] && ($conditions !== [])) {
            $allNodes = LocationHierarchy::indexById($this->listHierarchyNodes(false));
            foreach ($out as &$item) {
                $anc = LocationHierarchy::ancestors($allNodes, $item['id']);
                $parentPath = implode(' / ', array_map(static fn (array $a): string => $a['name'], $anc));
                $depth = count($anc);
                $item['depth'] = $depth;
                $item['parent_path'] = $parentPath;
                $item['path'] = $parentPath !== '' ? $parentPath . ' / ' . $item['name'] : $item['name'];
                $item['indented_label'] = ($depth > 0 ? str_repeat('— ', $depth) : '') . $item['name'];
            }
            unset($item);
            return $out;
        }

        return LocationHierarchy::enrichWithPaths($out);
    }

    /**
     * Lightweight listing of hierarchy nodes, optionally locked with FOR UPDATE
     * inside an active transaction to serialize concurrent reparenting/deactivation.
     *
     * @return list<array{id:int, parent_id:?int, code:string, name:string, is_active:bool}>
     */
    public function listHierarchyNodes(bool $forUpdate = false): array
    {
        $sql = 'SELECT id, parent_id, code, name, is_active FROM asset_locations ORDER BY id ASC'
            . ($forUpdate ? ' FOR UPDATE' : '');
        $rows = $this->pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC);
        $out = [];
        foreach ($rows as $row) {
            $out[] = [
                'id' => (int) $row['id'],
                'parent_id' => $row['parent_id'] !== null ? (int) $row['parent_id'] : null,
                'code' => (string) $row['code'],
                'name' => (string) $row['name'],
                'is_active' => (int) $row['is_active'] === 1,
            ];
        }
        return $out;
    }

    /**
     * Executes `$fn` inside a transaction (re-entrant if the caller already opened one)
     * while holding row locks across `asset_locations` to prevent race-condition cycles.
     *
     * @template T
     * @param callable(array<int, array{id:int, parent_id:?int, code:string, name:string, is_active:bool}>): T $fn
     * @return T
     */
    public function withHierarchyLock(callable $fn): mixed
    {
        $ownsTx = !$this->pdo->inTransaction();
        if ($ownsTx) {
            $this->pdo->beginTransaction();
        }
        try {
            $nodes = LocationHierarchy::indexById($this->listHierarchyNodes(true));
            $result = $fn($nodes);
            if ($ownsTx) {
                $this->pdo->commit();
            }
            return $result;
        } catch (Throwable $e) {
            if ($ownsTx && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    /** @return ?array<string, mixed> */
    public function find(int $id): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT l.id, l.parent_id, l.code, l.name, l.location_type, l.lead_user_id,
                    COALESCE(l.lead_name, u.display_name) AS lead_name,
                    l.lead_name AS raw_lead_name,
                    l.description, l.is_active, l.created_at, l.updated_at
               FROM asset_locations l
          LEFT JOIN users u ON u.id = l.lead_user_id
              WHERE l.id = :id LIMIT 1'
        );
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!is_array($row)) {
            return null;
        }
        $row['id'] = (int) $row['id'];
        $row['parent_id'] = $row['parent_id'] !== null ? (int) $row['parent_id'] : null;
        $row['is_active'] = (int) $row['is_active'] === 1;
        return $row;
    }

    public function codeExists(string $code, ?int $ignoreId = null): bool
    {
        if ($ignoreId !== null) {
            $stmt = $this->pdo->prepare('SELECT 1 FROM asset_locations WHERE code = :code AND id <> :id LIMIT 1');
            $stmt->execute([':code' => $code, ':id' => $ignoreId]);
        } else {
            $stmt = $this->pdo->prepare('SELECT 1 FROM asset_locations WHERE code = :code LIMIT 1');
            $stmt->execute([':code' => $code]);
        }
        return $stmt->fetchColumn() !== false;
    }

    public function siblingNameExists(?int $parentId, string $name, ?int $ignoreId = null): bool
    {
        $scope = $parentId ?? 0;
        if ($ignoreId !== null) {
            $stmt = $this->pdo->prepare(
                'SELECT 1 FROM asset_locations WHERE parent_scope_id = :scope AND name = :name AND id <> :id LIMIT 1'
            );
            $stmt->execute([':scope' => $scope, ':name' => $name, ':id' => $ignoreId]);
        } else {
            $stmt = $this->pdo->prepare(
                'SELECT 1 FROM asset_locations WHERE parent_scope_id = :scope AND name = :name LIMIT 1'
            );
            $stmt->execute([':scope' => $scope, ':name' => $name]);
        }
        return $stmt->fetchColumn() !== false;
    }

    public function countActiveAssets(int $locationId): int
    {
        $stmt = $this->pdo->prepare(
            "SELECT COUNT(*) FROM assets WHERE location_id = :id AND status NOT IN ('disposed')"
        );
        $stmt->execute([':id' => $locationId]);
        return (int) $stmt->fetchColumn();
    }

    public function countActiveChildren(int $locationId): int
    {
        $stmt = $this->pdo->prepare(
            'SELECT COUNT(*) FROM asset_locations WHERE parent_id = :id AND is_active = 1'
        );
        $stmt->execute([':id' => $locationId]);
        return (int) $stmt->fetchColumn();
    }

    public function countStockedInventoryItems(int $locationId): int
    {
        if (!$this->hasInventoryBalancesTable()) {
            return 0;
        }
        $stmt = $this->pdo->prepare(
            'SELECT COUNT(DISTINCT item_id) FROM inventory_stock_balances
              WHERE location_id = :id AND (on_hand_qty > 0 OR issued_qty > 0)'
        );
        $stmt->execute([':id' => $locationId]);
        return (int) $stmt->fetchColumn();
    }

    public function create(
        string $code,
        string $name,
        ?string $type,
        ?string $leadName,
        ?string $description,
        ?int $parentId = null,
    ): int {
        try {
            $stmt = $this->pdo->prepare(
                'INSERT INTO asset_locations (parent_id, code, name, location_type, lead_name, description, is_active)
                 VALUES (:parent_id, :code, :name, :location_type, :lead_name, :description, 1)'
            );
            $stmt->bindValue(':parent_id', $parentId, $parentId === null ? PDO::PARAM_NULL : PDO::PARAM_INT);
            $stmt->bindValue(':code', $code, PDO::PARAM_STR);
            $stmt->bindValue(':name', $name, PDO::PARAM_STR);
            $stmt->bindValue(':location_type', $type, $type === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
            $stmt->bindValue(':lead_name', $leadName, $leadName === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
            $stmt->bindValue(':description', $description, $description === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
            $stmt->execute();
            return (int) $this->pdo->lastInsertId();
        } catch (PDOException $e) {
            if ($e->getCode() === '23000') {
                throw self::mapConstraintViolation($e);
            }
            throw $e;
        }
    }

    public function update(
        int $id,
        string $code,
        string $name,
        ?string $type,
        ?string $leadName,
        ?string $description,
        ?int $parentId = null,
    ): void {
        try {
            $stmt = $this->pdo->prepare(
                'UPDATE asset_locations
                    SET parent_id = :parent_id,
                        code = :code,
                        name = :name,
                        location_type = :location_type,
                        lead_name = :lead_name,
                        description = :description
                  WHERE id = :id'
            );
            $stmt->bindValue(':parent_id', $parentId, $parentId === null ? PDO::PARAM_NULL : PDO::PARAM_INT);
            $stmt->bindValue(':code', $code, PDO::PARAM_STR);
            $stmt->bindValue(':name', $name, PDO::PARAM_STR);
            $stmt->bindValue(':location_type', $type, $type === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
            $stmt->bindValue(':lead_name', $leadName, $leadName === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
            $stmt->bindValue(':description', $description, $description === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
            $stmt->bindValue(':id', $id, PDO::PARAM_INT);
            $stmt->execute();
        } catch (PDOException $e) {
            if ($e->getCode() === '23000') {
                throw self::mapConstraintViolation($e);
            }
            throw $e;
        }
    }

    public function setActive(int $id, bool $active): void
    {
        $stmt = $this->pdo->prepare('UPDATE asset_locations SET is_active = :active WHERE id = :id');
        $stmt->execute([':active' => $active ? 1 : 0, ':id' => $id]);
    }

    private function hasInventoryBalancesTable(): bool
    {
        if ($this->inventoryBalancesTableExists !== null) {
            return $this->inventoryBalancesTableExists;
        }
        $stmt = $this->pdo->prepare(
            "SELECT COUNT(*) FROM INFORMATION_SCHEMA.TABLES
              WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'inventory_stock_balances'"
        );
        $stmt->execute();
        $this->inventoryBalancesTableExists = (int) $stmt->fetchColumn() > 0;
        return $this->inventoryBalancesTableExists;
    }

    private static function mapConstraintViolation(PDOException $e): AssetValidationException
    {
        $msg = $e->getMessage();
        if (str_contains($msg, 'uq_asset_locations_parent_name')) {
            return new AssetValidationException(['name' => 'Another location under the same parent already uses that name.']);
        }
        return new AssetValidationException(['code' => 'A location with that code already exists.']);
    }
}
