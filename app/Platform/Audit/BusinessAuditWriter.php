<?php

declare(strict_types=1);

namespace App\Platform\Audit;

use InvalidArgumentException;
use PDO;

/**
 * Append-only business audit trail writer (separate from technical error logs and security_audit_events).
 */
final class BusinessAuditWriter
{
    public const array OUTCOMES = ['success', 'rejected', 'failure'];

    public function __construct(private readonly PDO $pdo)
    {
    }

    /**
     * @param array<string, mixed>|null $before
     * @param array<string, mixed>|null $after
     */
    public function record(
        string $module,
        ?int $actorUserId,
        string $actorName,
        string $operation,
        string $entityType,
        ?int $entityId,
        ?string $entityCode,
        string $summary,
        ?array $before = null,
        ?array $after = null,
        string $outcome = 'success',
        string $source = 'web',
    ): void {
        if (!in_array($outcome, self::OUTCOMES, true)) {
            throw new InvalidArgumentException('Invalid business audit outcome.');
        }

        $stmt = $this->pdo->prepare(
            'INSERT INTO business_audit_events (
                module, actor_user_id, actor_name, operation, entity_type, entity_id,
                entity_code, summary, before_json, after_json, outcome, source, occurred_at
             ) VALUES (
                :module, :actor_user_id, :actor_name, :operation, :entity_type, :entity_id,
                :entity_code, :summary, :before_json, :after_json, :outcome, :source, UTC_TIMESTAMP(6)
             )'
        );
        $stmt->execute([
            ':module' => substr($module, 0, 32),
            ':actor_user_id' => $actorUserId,
            ':actor_name' => substr(trim($actorName) !== '' ? trim($actorName) : 'System', 0, 160),
            ':operation' => substr($operation, 0, 64),
            ':entity_type' => substr($entityType, 0, 48),
            ':entity_id' => $entityId,
            ':entity_code' => $entityCode !== null ? substr($entityCode, 0, 40) : null,
            ':summary' => substr($summary, 0, 255),
            ':before_json' => $before !== null ? json_encode($before, JSON_INVALID_UTF8_SUBSTITUTE | JSON_UNESCAPED_SLASHES) : null,
            ':after_json' => $after !== null ? json_encode($after, JSON_INVALID_UTF8_SUBSTITUTE | JSON_UNESCAPED_SLASHES) : null,
            ':outcome' => $outcome,
            ':source' => substr($source, 0, 24),
        ]);
    }
}
