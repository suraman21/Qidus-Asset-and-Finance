<?php

declare(strict_types=1);

namespace App\Platform\Identity\Authentication;

use PDO;
use Throwable;

final class LoginThrottle
{
    public function __construct(private readonly PDO $pdo, private readonly string $key)
    {
        if (strlen($key) < 32) {
            throw new \InvalidArgumentException('Rate-limit key must be at least 32 bytes.');
        }
    }

    /** @return array{allowed:bool,retry_after:int} */
    public function checkAndConsume(string $scope, string $identifier, int $limit, int $windowSeconds): array
    {
        $subjectHash = hash_hmac('sha256', $scope . ':' . $identifier, $this->key);
        $this->pdo->beginTransaction();
        try {
            $insert = $this->pdo->prepare(
                'INSERT IGNORE INTO login_throttles (subject_hash, attempts, window_started_at)
                 VALUES (:hash, 0, UTC_TIMESTAMP(6))'
            );
            $insert->execute(['hash' => $subjectHash]);

            $select = $this->pdo->prepare(
                'SELECT attempts, window_started_at, blocked_until,
                        TIMESTAMPDIFF(SECOND, UTC_TIMESTAMP(6), blocked_until) AS retry_after,
                        TIMESTAMPDIFF(SECOND, window_started_at, UTC_TIMESTAMP(6)) AS window_age
                   FROM login_throttles WHERE subject_hash = :hash FOR UPDATE'
            );
            $select->execute(['hash' => $subjectHash]);
            $row = $select->fetch(PDO::FETCH_ASSOC);
            if (!is_array($row)) {
                throw new \RuntimeException('Throttle bucket could not be loaded.');
            }

            $retry = max(0, (int)($row['retry_after'] ?? 0));
            if ($retry > 0) {
                $this->pdo->commit();
                return ['allowed' => false, 'retry_after' => $retry];
            }

            $attempts = (int)$row['attempts'];
            if ((int)$row['window_age'] >= $windowSeconds || $row['window_age'] === null) {
                $attempts = 0;
                $reset = $this->pdo->prepare(
                    'UPDATE login_throttles SET attempts = 0, window_started_at = UTC_TIMESTAMP(6), blocked_until = NULL WHERE subject_hash = :hash'
                );
                $reset->execute(['hash' => $subjectHash]);
            }

            $attempts++;
            $blockedUntil = $attempts >= $limit
                ? gmdate('Y-m-d H:i:s', time() + $windowSeconds)
                : null;
            $update = $this->pdo->prepare(
                'UPDATE login_throttles SET attempts = :attempts, blocked_until = :blocked WHERE subject_hash = :hash'
            );
            $update->execute(['attempts' => $attempts, 'blocked' => $blockedUntil, 'hash' => $subjectHash]);
            $this->pdo->commit();

            return $attempts >= $limit
                ? ['allowed' => false, 'retry_after' => $windowSeconds]
                : ['allowed' => true, 'retry_after' => 0];
        } catch (Throwable $error) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $error;
        }
    }

    public function clear(string $scope, string $identifier): void
    {
        $hash = hash_hmac('sha256', $scope . ':' . $identifier, $this->key);
        $statement = $this->pdo->prepare('DELETE FROM login_throttles WHERE subject_hash = :hash');
        $statement->execute(['hash' => $hash]);
    }
}
