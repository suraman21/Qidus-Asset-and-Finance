<?php

declare(strict_types=1);

namespace App\Platform\Audit;

use PDO;

final class SecurityAuditWriter
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    /** @param array<string,scalar|null> $metadata */
    public function record(
        ?int $actorUserId,
        string $eventType,
        ?string $subjectType,
        ?string $subjectId,
        string $outcome,
        string $requestId,
        ?string $ip,
        array $metadata = [],
    ): void {
        if (!in_array($outcome, ['success', 'denied', 'failure'], true)) {
            throw new \InvalidArgumentException('Unsupported audit outcome.');
        }
        $binaryIp = $ip !== null && filter_var($ip, FILTER_VALIDATE_IP)
            ? inet_pton($ip)
            : null;
        $statement = $this->pdo->prepare(
            'INSERT INTO security_audit_events
             (actor_user_id,event_type,subject_type,subject_id,outcome,request_id,source_ip,metadata)
             VALUES (:actor,:event,:subject_type,:subject_id,:outcome,:request,:ip,:metadata)'
        );
        $statement->bindValue('actor', $actorUserId, $actorUserId === null ? PDO::PARAM_NULL : PDO::PARAM_INT);
        $statement->bindValue('event', $eventType);
        $statement->bindValue('subject_type', $subjectType, $subjectType === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
        $statement->bindValue('subject_id', $subjectId, $subjectId === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
        $statement->bindValue('outcome', $outcome);
        $statement->bindValue('request', $requestId);
        $statement->bindValue('ip', $binaryIp, $binaryIp === null ? PDO::PARAM_NULL : PDO::PARAM_LOB);
        $statement->bindValue('metadata', json_encode($metadata, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
        $statement->execute();
    }
}
