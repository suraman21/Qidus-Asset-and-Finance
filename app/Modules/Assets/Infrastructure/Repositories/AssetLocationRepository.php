<?php

declare(strict_types=1);

namespace App\Modules\Assets\Infrastructure\Repositories;

use App\Modules\Assets\Domain\AssetValidationException;
use PDO;
use PDOException;

final class AssetLocationRepository
{
    public const array LOCATION_TYPES = [
        'Room',
        'Office',
        'Building',
        'Laboratory',
        'Store',
        'Hall',
        'Outdoor / Yard',
        'Vehicle / Mobile',
        'Other',
    ];

    public function __construct(private readonly PDO $pdo)
    {
    }

    /**
     * @return list<array{
     *     id:int,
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
     *     total_nbv_cents:int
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
                    l.id, l.code, l.name, l.location_type,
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
        return $out;
    }

    /** @return ?array<string, mixed> */
    public function find(int $id): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT id, code, name, location_type, lead_user_id, lead_name, description, is_active
               FROM asset_locations WHERE id = :id LIMIT 1'
        );
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!is_array($row)) {
            return null;
        }
        $row['id'] = (int) $row['id'];
        $row['is_active'] = (int) $row['is_active'] === 1;
        return $row;
    }

    public function countActiveAssets(int $locationId): int
    {
        $stmt = $this->pdo->prepare(
            "SELECT COUNT(*) FROM assets WHERE location_id = :id AND status NOT IN ('disposed')"
        );
        $stmt->execute([':id' => $locationId]);
        return (int) $stmt->fetchColumn();
    }

    public function create(string $code, string $name, ?string $type, ?string $leadName, ?string $description): int
    {
        try {
            $stmt = $this->pdo->prepare(
                'INSERT INTO asset_locations (code, name, location_type, lead_name, description, is_active)
                 VALUES (:code, :name, :location_type, :lead_name, :description, 1)'
            );
            $stmt->execute([
                ':code' => $code,
                ':name' => $name,
                ':location_type' => $type,
                ':lead_name' => $leadName,
                ':description' => $description,
            ]);
            return (int) $this->pdo->lastInsertId();
        } catch (PDOException $e) {
            if ($e->getCode() === '23000') {
                throw new AssetValidationException(['code' => 'A location with that code or name already exists.']);
            }
            throw $e;
        }
    }

    public function update(int $id, string $code, string $name, ?string $type, ?string $leadName, ?string $description): void
    {
        try {
            $stmt = $this->pdo->prepare(
                'UPDATE asset_locations
                    SET code = :code,
                        name = :name,
                        location_type = :location_type,
                        lead_name = :lead_name,
                        description = :description
                  WHERE id = :id'
            );
            $stmt->execute([
                ':code' => $code,
                ':name' => $name,
                ':location_type' => $type,
                ':lead_name' => $leadName,
                ':description' => $description,
                ':id' => $id,
            ]);
        } catch (PDOException $e) {
            if ($e->getCode() === '23000') {
                throw new AssetValidationException(['code' => 'Another location already uses that code or name.']);
            }
            throw $e;
        }
    }

    public function setActive(int $id, bool $active): void
    {
        $stmt = $this->pdo->prepare('UPDATE asset_locations SET is_active = :active WHERE id = :id');
        $stmt->execute([':active' => $active ? 1 : 0, ':id' => $id]);
    }
}
