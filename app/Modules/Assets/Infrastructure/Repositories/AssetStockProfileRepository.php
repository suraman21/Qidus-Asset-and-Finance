<?php

declare(strict_types=1);

namespace App\Modules\Assets\Infrastructure\Repositories;

use PDO;

/** Persistence adapter for named sheet/roll label-stock profiles. */
final class AssetStockProfileRepository
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    /** @return list<array<string, mixed>> */
    public function listAll(): array
    {
        $rows = $this->pdo->query(
            "SELECT * FROM asset_stock_profiles
              ORDER BY FIELD(status, 'draft', 'active', 'retired'), profile_name ASC, id ASC"
        )->fetchAll(PDO::FETCH_ASSOC);
        return array_map(self::normalize(...), $rows);
    }

    public function nameExists(string $name, ?int $exceptId = null): bool
    {
        $sql = 'SELECT 1 FROM asset_stock_profiles WHERE LOWER(profile_name) = LOWER(:name)'
            . ($exceptId !== null ? ' AND id <> :except_id' : '')
            . ' LIMIT 1';
        $stmt = $this->pdo->prepare($sql);
        $params = [':name' => trim($name)];
        if ($exceptId !== null) {
            $params[':except_id'] = $exceptId;
        }
        $stmt->execute($params);
        return $stmt->fetchColumn() !== false;
    }

    /** @return ?array<string, mixed> */
    public function find(int $id, bool $forUpdate = false): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT * FROM asset_stock_profiles WHERE id = :id LIMIT 1' . ($forUpdate ? ' FOR UPDATE' : '')
        );
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? self::normalize($row) : null;
    }

    /** @param array<string, mixed> $profile */
    public function create(array $profile, int $actorId): int
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO asset_stock_profiles (
                profile_name, status, media_type, label_width_mm, label_height_mm, orientation,
                sheet_width_mm, sheet_height_mm, sheet_rows, sheet_columns,
                sheet_margin_top_mm, sheet_margin_bottom_mm, sheet_margin_left_mm, sheet_margin_right_mm,
                sheet_gap_x_mm, sheet_gap_y_mm, roll_width_mm, roll_feed_direction, roll_gap_mm,
                roll_continuous_media, roll_margin_left_mm, roll_margin_right_mm,
                preferred_printer_hint, created_by, updated_by
             ) VALUES (
                :profile_name, :status, :media_type, :label_width_mm, :label_height_mm, :orientation,
                :sheet_width_mm, :sheet_height_mm, :sheet_rows, :sheet_columns,
                :sheet_margin_top_mm, :sheet_margin_bottom_mm, :sheet_margin_left_mm, :sheet_margin_right_mm,
                :sheet_gap_x_mm, :sheet_gap_y_mm, :roll_width_mm, :roll_feed_direction, :roll_gap_mm,
                :roll_continuous_media, :roll_margin_left_mm, :roll_margin_right_mm,
                :preferred_printer_hint, :created_by, :updated_by
             )'
        );
        $params = self::profileParams($profile);
        $params[':created_by'] = $actorId > 0 ? $actorId : null;
        $params[':updated_by'] = $actorId > 0 ? $actorId : null;
        $stmt->execute($params);
        return (int) $this->pdo->lastInsertId();
    }

    /** @param array<string, mixed> $profile */
    public function update(int $id, array $profile, int $actorId): void
    {
        $stmt = $this->pdo->prepare(
            'UPDATE asset_stock_profiles SET
                profile_name = :profile_name, media_type = :media_type,
                label_width_mm = :label_width_mm, label_height_mm = :label_height_mm,
                orientation = :orientation, sheet_width_mm = :sheet_width_mm,
                sheet_height_mm = :sheet_height_mm, sheet_rows = :sheet_rows,
                sheet_columns = :sheet_columns, sheet_margin_top_mm = :sheet_margin_top_mm,
                sheet_margin_bottom_mm = :sheet_margin_bottom_mm, sheet_margin_left_mm = :sheet_margin_left_mm,
                sheet_margin_right_mm = :sheet_margin_right_mm, sheet_gap_x_mm = :sheet_gap_x_mm,
                sheet_gap_y_mm = :sheet_gap_y_mm, roll_width_mm = :roll_width_mm,
                roll_feed_direction = :roll_feed_direction, roll_gap_mm = :roll_gap_mm,
                roll_continuous_media = :roll_continuous_media, roll_margin_left_mm = :roll_margin_left_mm,
                roll_margin_right_mm = :roll_margin_right_mm, preferred_printer_hint = :preferred_printer_hint,
                updated_by = :updated_by
              WHERE id = :id'
        );
        $params = self::profileParams($profile);
        unset($params[':status']);
        $params[':updated_by'] = $actorId > 0 ? $actorId : null;
        $params[':id'] = $id;
        $stmt->execute($params);
    }

    public function setStatus(int $id, string $status, int $actorId): void
    {
        $stmt = $this->pdo->prepare(
            'UPDATE asset_stock_profiles
                SET status = :status,
                    retired_at = CASE WHEN :is_retired = 1 THEN UTC_TIMESTAMP(6) ELSE NULL END,
                    updated_by = :updated_by
              WHERE id = :id'
        );
        $stmt->execute([
            ':status' => $status,
            ':is_retired' => $status === 'retired' ? 1 : 0,
            ':updated_by' => $actorId > 0 ? $actorId : null,
            ':id' => $id,
        ]);
    }

    /** @param array<string, mixed> $profile @return array<string, mixed> */
    private static function profileParams(array $profile): array
    {
        $fields = [
            'profile_name', 'status', 'media_type', 'label_width_mm', 'label_height_mm', 'orientation',
            'sheet_width_mm', 'sheet_height_mm', 'sheet_rows', 'sheet_columns',
            'sheet_margin_top_mm', 'sheet_margin_bottom_mm', 'sheet_margin_left_mm', 'sheet_margin_right_mm',
            'sheet_gap_x_mm', 'sheet_gap_y_mm', 'roll_width_mm', 'roll_feed_direction', 'roll_gap_mm',
            'roll_continuous_media', 'roll_margin_left_mm', 'roll_margin_right_mm', 'preferred_printer_hint',
        ];
        $out = [];
        foreach ($fields as $field) {
            $out[':' . $field] = $profile[$field] ?? null;
        }
        return $out;
    }

    /** @param array<string, mixed> $row @return array<string, mixed> */
    private static function normalize(array $row): array
    {
        $row['id'] = (int) $row['id'];
        foreach (['sheet_rows', 'sheet_columns'] as $key) {
            $row[$key] = $row[$key] !== null ? (int) $row[$key] : null;
        }
        if ($row['roll_continuous_media'] !== null) {
            $row['roll_continuous_media'] = (bool) $row['roll_continuous_media'];
        }
        return $row;
    }
}
