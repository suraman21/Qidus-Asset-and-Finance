<?php

declare(strict_types=1);

namespace App\Platform\Jobs\Infrastructure;

use PDO;
use RuntimeException;
use Throwable;

final class JobQueueRepository
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    /** @param array<string, mixed> $payload */
    public function enqueue(
        string $type,
        array $payload,
        string $queue = 'default',
        ?string $idempotencyKey = null,
        int $maxAttempts = 5,
        ?string $availableAtUtc = null,
    ): int {
        if (preg_match('/\A[a-z][a-z0-9_.-]{0,119}\z/D', $type) !== 1
            || preg_match('/\A[a-z][a-z0-9_.-]{0,79}\z/D', $queue) !== 1) {
            throw new RuntimeException('Invalid job type or queue name.');
        }
        if ($idempotencyKey !== null && (strlen($idempotencyKey) > 160 || $idempotencyKey === '')) {
            throw new RuntimeException('Invalid job idempotency key.');
        }
        $maxAttempts = max(1, min(8, $maxAttempts));
        try {
            $json = json_encode($payload, JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE, 16);
        } catch (Throwable $error) {
            throw new RuntimeException('Job payload must be a JSON-compatible object.', 0, $error);
        }
        if (strlen($json) > 65536) {
            throw new RuntimeException('Job payload exceeds the 64 KiB limit.');
        }
        $correlationId = bin2hex(random_bytes(16));
        $statement = $this->pdo->prepare(
            "INSERT INTO platform_jobs (queue_name, job_type, payload_json, idempotency_key, correlation_id, max_attempts, available_at)
             VALUES (:queue, :type, :payload, :idempotency, :correlation, :max_attempts,
                COALESCE(:available_at, UTC_TIMESTAMP(6)))
             ON DUPLICATE KEY UPDATE id = LAST_INSERT_ID(id)"
        );
        $statement->execute([
            'queue' => $queue,
            'type' => $type,
            'payload' => $json,
            'idempotency' => $idempotencyKey,
            'correlation' => $correlationId,
            'max_attempts' => $maxAttempts,
            'available_at' => $availableAtUtc,
        ]);
        return (int)$this->pdo->lastInsertId();
    }

    /** @return array{id:int,type:string,payload:array<string,mixed>,attempt:int,max_attempts:int,correlation_id:string}|null */
    public function claimNext(string $queue = 'default'): ?array
    {
        $this->pdo->beginTransaction();
        try {
            $reclaim = $this->pdo->prepare(
                "UPDATE platform_jobs SET status = IF(attempts >= max_attempts, 'failed', 'queued'),
                    finished_at = IF(attempts >= max_attempts, UTC_TIMESTAMP(6), NULL), reserved_at = NULL
                 WHERE queue_name = :queue AND status = 'running'
                    AND reserved_at < DATE_SUB(UTC_TIMESTAMP(6), INTERVAL 5 MINUTE)"
            );
            $reclaim->execute(['queue' => $queue]);
            $select = $this->pdo->prepare(
                "SELECT id, job_type, payload_json, attempts, max_attempts, correlation_id
                 FROM platform_jobs
                 WHERE queue_name = :queue AND status = 'queued' AND available_at <= UTC_TIMESTAMP(6)
                 ORDER BY available_at, id LIMIT 1 FOR UPDATE SKIP LOCKED"
            );
            $select->execute(['queue' => $queue]);
            $row = $select->fetch(PDO::FETCH_ASSOC);
            if (!is_array($row)) {
                $this->pdo->commit();
                return null;
            }
            $update = $this->pdo->prepare(
                "UPDATE platform_jobs SET status = 'running', attempts = attempts + 1, reserved_at = UTC_TIMESTAMP(6)
                 WHERE id = :id AND status = 'queued'"
            );
            $update->execute(['id' => (int)$row['id']]);
            if ($update->rowCount() !== 1) {
                $this->pdo->commit();
                return null;
            }
            $payload = json_decode((string)$row['payload_json'], true, 16, JSON_THROW_ON_ERROR);
            if (!is_array($payload) || array_is_list($payload)) {
                $payload = [];
            }
            $this->pdo->commit();
            return [
                'id' => (int)$row['id'],
                'type' => (string)$row['job_type'],
                'payload' => $payload,
                'attempt' => (int)$row['attempts'] + 1,
                'max_attempts' => (int)$row['max_attempts'],
                'correlation_id' => (string)$row['correlation_id'],
            ];
        } catch (Throwable $error) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $error;
        }
    }

    public function pruneFinishedOlderThan(int $retentionDays): int
    {
        $retentionDays = max(7, min(3650, $retentionDays));
        $statement = $this->pdo->prepare(
            "DELETE FROM platform_jobs WHERE status IN ('succeeded','failed')
             AND finished_at < DATE_SUB(UTC_TIMESTAMP(6), INTERVAL :days DAY)"
        );
        $statement->bindValue(':days', $retentionDays, PDO::PARAM_INT);
        $statement->execute();
        return $statement->rowCount();
    }

    public function markSucceeded(int $id): void
    {
        $statement = $this->pdo->prepare(
            "UPDATE platform_jobs SET status = 'succeeded', finished_at = UTC_TIMESTAMP(6), reserved_at = NULL
             WHERE id = :id AND status = 'running'"
        );
        $statement->execute(['id' => $id]);
    }

    public function markFailed(int $id, int $attempt, int $maxAttempts, string $exceptionClass, int $delaySeconds): void
    {
        $status = $attempt < $maxAttempts ? 'queued' : 'failed';
        $statement = $this->pdo->prepare(
            "UPDATE platform_jobs SET status = :status, reserved_at = NULL,
                available_at = DATE_ADD(UTC_TIMESTAMP(6), INTERVAL :delay SECOND),
                finished_at = IF(:is_terminal = 1, UTC_TIMESTAMP(6), NULL),
                last_error_class = :error_class
             WHERE id = :id AND status = 'running'"
        );
        $statement->execute([
            'status' => $status,
            'delay' => max(1, min(3600, $delaySeconds)),
            'is_terminal' => $status === 'failed' ? 1 : 0,
            'error_class' => substr($exceptionClass, 0, 160),
            'id' => $id,
        ]);
    }
}
