<?php

declare(strict_types=1);

namespace App\Modules\Assets\Infrastructure\Repositories;

use JsonException;
use PDO;
use RuntimeException;

/** Persistence adapter for versioned structured label definitions. */
final class AssetLabelTemplateRepository
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    /** @return list<array<string,mixed>> */
    public function listAll(bool $includeRetired = true): array
    {
        $sql = 'SELECT * FROM asset_label_templates';
        if (!$includeRetired) {
            $sql .= " WHERE status = 'active'";
        }
        $sql .= " ORDER BY FIELD(status, 'active', 'retired'), template_name ASC, id ASC";
        $rows = $this->pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC);
        return array_map(self::normalize(...), $rows);
    }

    public function nameExists(string $name, ?int $exceptId = null): bool
    {
        $sql = 'SELECT 1 FROM asset_label_templates WHERE LOWER(template_name) = LOWER(:name)'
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

    public function keyExists(string $key): bool
    {
        $stmt = $this->pdo->prepare('SELECT 1 FROM asset_label_templates WHERE template_key = :template_key LIMIT 1');
        $stmt->execute([':template_key' => trim($key)]);
        return $stmt->fetchColumn() !== false;
    }

    public function activeCountForMode(string $mode): int
    {
        $stmt = $this->pdo->prepare("SELECT COUNT(*) FROM asset_label_templates WHERE template_mode = :mode AND status = 'active'");
        $stmt->execute([':mode' => $mode]);
        return (int) $stmt->fetchColumn();
    }

    /** @return ?array<string,mixed> */
    public function find(int $id, bool $forUpdate = false): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT * FROM asset_label_templates WHERE id = :id LIMIT 1' . ($forUpdate ? ' FOR UPDATE' : '')
        );
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? self::normalize($row) : null;
    }

    /** @return ?array<string,mixed> */
    public function findByKey(string $key, bool $forUpdate = false): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT * FROM asset_label_templates WHERE template_key = :template_key LIMIT 1'
                . ($forUpdate ? ' FOR UPDATE' : '')
        );
        $stmt->execute([':template_key' => trim($key)]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? self::normalize($row) : null;
    }

    /** @param array<string,mixed> $definition */
    public function create(string $key, string $name, array $definition, int $actorId): int
    {
        $stmt = $this->pdo->prepare(
            "INSERT INTO asset_label_templates (
                template_key, template_mode, template_name, definition_version, definition_json,
                row_version, status, created_by, updated_by
             ) VALUES (
                :template_key, :template_mode, :template_name, :definition_version, :definition_json,
                1, 'active', :created_by, :updated_by
             )"
        );
        $stmt->execute([
            ':template_key' => $key,
            ':template_mode' => $definition['mode'],
            ':template_name' => $name,
            ':definition_version' => $definition['version'],
            ':definition_json' => json_encode($definition, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
            ':created_by' => $actorId > 0 ? $actorId : null,
            ':updated_by' => $actorId > 0 ? $actorId : null,
        ]);
        return (int) $this->pdo->lastInsertId();
    }

    /** @param array<string,mixed> $definition */
    public function update(int $id, int $expectedVersion, string $name, array $definition, int $actorId): bool
    {
        $stmt = $this->pdo->prepare(
            "UPDATE asset_label_templates SET
                template_mode = :template_mode,
                template_name = :template_name,
                definition_version = :definition_version,
                definition_json = :definition_json,
                row_version = row_version + 1,
                updated_by = :updated_by
             WHERE id = :id AND row_version = :row_version AND status = 'active'"
        );
        $stmt->execute([
            ':template_mode' => $definition['mode'],
            ':template_name' => $name,
            ':definition_version' => $definition['version'],
            ':definition_json' => json_encode($definition, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
            ':updated_by' => $actorId > 0 ? $actorId : null,
            ':id' => $id,
            ':row_version' => $expectedVersion,
        ]);
        return $stmt->rowCount() === 1;
    }

    public function retire(int $id, int $actorId): void
    {
        $stmt = $this->pdo->prepare(
            "UPDATE asset_label_templates
                SET status = 'retired', retired_at = UTC_TIMESTAMP(6), updated_by = :updated_by,
                    row_version = row_version + 1
              WHERE id = :id AND status = 'active'"
        );
        $stmt->execute([':updated_by' => $actorId > 0 ? $actorId : null, ':id' => $id]);
    }

    /** @param array<string,mixed> $row @return array<string,mixed> */
    private static function normalize(array $row): array
    {
        try {
            $definition = json_decode((string) $row['definition_json'], true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $e) {
            throw new RuntimeException('Stored asset label template JSON is invalid.', 0, $e);
        }
        if (!is_array($definition)) {
            throw new RuntimeException('Stored asset label template is not a JSON object.');
        }
        $row['id'] = (int) $row['id'];
        $row['definition_version'] = (int) $row['definition_version'];
        $row['row_version'] = (int) $row['row_version'];
        $row['definition'] = $definition;
        unset($row['definition_json']);
        return $row;
    }
}
