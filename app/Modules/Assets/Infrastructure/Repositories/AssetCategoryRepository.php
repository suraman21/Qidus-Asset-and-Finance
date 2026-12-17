<?php

declare(strict_types=1);

namespace App\Modules\Assets\Infrastructure\Repositories;

use App\Modules\Assets\Domain\AssetValidationException;
use PDO;
use PDOException;

final class AssetCategoryRepository
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    /**
     * @return list<array{
     *     id:int,
     *     code:string,
     *     name:string,
     *     description:?string,
     *     color_index:int,
     *     default_useful_life_months:?int,
     *     sort_order:int,
     *     is_active:bool,
     *     asset_count:int,
     *     total_cost_cents:int,
     *     total_nbv_cents:int
     * }>
     */
    public function listAll(bool $activeOnly = false): array
    {
        $where = $activeOnly ? 'WHERE c.is_active = 1' : '';
        $sql = "SELECT
                    c.id, c.code, c.name, c.description, c.color_index,
                    c.default_useful_life_months, c.sort_order, c.is_active,
                    COUNT(a.id) AS asset_count,
                    COALESCE(SUM(CASE WHEN a.status <> 'disposed' THEN a.acquisition_cost_cents ELSE 0 END), 0) AS total_cost_cents,
                    COALESCE(SUM(CASE WHEN a.status <> 'disposed' THEN GREATEST(0, CAST(a.acquisition_cost_cents AS SIGNED) - CAST(a.accumulated_depreciation_cents AS SIGNED)) ELSE 0 END), 0) AS total_nbv_cents
                  FROM asset_categories c
             LEFT JOIN assets a ON a.category_id = c.id
                 {$where}
              GROUP BY c.id
              ORDER BY c.is_active DESC, c.sort_order ASC, c.name ASC";

        $out = [];
        foreach ($this->pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $out[] = [
                'id' => (int) $row['id'],
                'code' => (string) $row['code'],
                'name' => (string) $row['name'],
                'description' => $row['description'] !== null ? (string) $row['description'] : null,
                'color_index' => (int) $row['color_index'],
                'default_useful_life_months' => $row['default_useful_life_months'] !== null ? (int) $row['default_useful_life_months'] : null,
                'sort_order' => (int) $row['sort_order'],
                'is_active' => (int) $row['is_active'] === 1,
                'asset_count' => (int) $row['asset_count'],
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
            'SELECT id, code, name, description, color_index, default_useful_life_months, sort_order, is_active
               FROM asset_categories WHERE id = :id LIMIT 1'
        );
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!is_array($row)) {
            return null;
        }
        $row['id'] = (int) $row['id'];
        $row['color_index'] = (int) $row['color_index'];
        $row['default_useful_life_months'] = $row['default_useful_life_months'] !== null ? (int) $row['default_useful_life_months'] : null;
        $row['sort_order'] = (int) $row['sort_order'];
        $row['is_active'] = (int) $row['is_active'] === 1;
        return $row;
    }

    public function create(string $code, string $name, ?string $description, int $colorIndex, ?int $defaultUsefulLifeMonths): int
    {
        try {
            $stmt = $this->pdo->prepare(
                'INSERT INTO asset_categories (code, name, description, color_index, default_useful_life_months, sort_order, is_active)
                 VALUES (:code, :name, :description, :color_index, :life_months, 0, 1)'
            );
            $stmt->execute([
                ':code' => $code,
                ':name' => $name,
                ':description' => $description,
                ':color_index' => $colorIndex,
                ':life_months' => $defaultUsefulLifeMonths,
            ]);
            return (int) $this->pdo->lastInsertId();
        } catch (PDOException $e) {
            if ($e->getCode() === '23000') {
                throw new AssetValidationException(['code' => 'A category with that code or name already exists.']);
            }
            throw $e;
        }
    }

    public function update(int $id, string $code, string $name, ?string $description, int $colorIndex, ?int $defaultUsefulLifeMonths): void
    {
        try {
            $stmt = $this->pdo->prepare(
                'UPDATE asset_categories
                    SET code = :code,
                        name = :name,
                        description = :description,
                        color_index = :color_index,
                        default_useful_life_months = :life_months
                  WHERE id = :id'
            );
            $stmt->execute([
                ':code' => $code,
                ':name' => $name,
                ':description' => $description,
                ':color_index' => $colorIndex,
                ':life_months' => $defaultUsefulLifeMonths,
                ':id' => $id,
            ]);
        } catch (PDOException $e) {
            if ($e->getCode() === '23000') {
                throw new AssetValidationException(['code' => 'Another category already uses that code or name.']);
            }
            throw $e;
        }
    }

    public function setActive(int $id, bool $active): void
    {
        $stmt = $this->pdo->prepare('UPDATE asset_categories SET is_active = :active WHERE id = :id');
        $stmt->execute([':active' => $active ? 1 : 0, ':id' => $id]);
    }
}
