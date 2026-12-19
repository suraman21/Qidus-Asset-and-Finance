<?php

declare(strict_types=1);

namespace App\Platform\Notifications\Infrastructure;

use PDO;
use RuntimeException;

final class NotificationRepository
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    public function create(int $userId, string $type, string $title, string $body = '', ?string $actionPath = null): int
    {
        if ($userId < 1 || preg_match('/\A[a-z][a-z0-9_.-]{0,79}\z/D', $type) !== 1) {
            throw new RuntimeException('Invalid notification recipient or type.');
        }
        $title = trim($title);
        $body = trim($body);
        if ($title === '' || mb_strlen($title, 'UTF-8') > 180 || mb_strlen($body, 'UTF-8') > 1000) {
            throw new RuntimeException('Notification text is empty or exceeds its limit.');
        }
        if ($actionPath !== null && (preg_match('/\A\/asset(?:\/|\?|$)/D', $actionPath) !== 1
            || str_starts_with($actionPath, '//') || preg_match('/[\r\n]/', $actionPath) === 1)) {
            throw new RuntimeException('Notification action must be a local Asset workspace path.');
        }
        $statement = $this->pdo->prepare(
            'INSERT INTO user_notifications (user_id, notification_type, title, body, action_path)
             VALUES (:user_id, :type, :title, :body, :action_path)'
        );
        $statement->execute([
            'user_id' => $userId,
            'type' => $type,
            'title' => $title,
            'body' => $body,
            'action_path' => $actionPath,
        ]);
        return (int)$this->pdo->lastInsertId();
    }

    /** @return list<array{id:int,type:string,title:string,body:string,action_path:?string,is_read:bool,created_at:string}> */
    public function listForUser(int $userId, int $limit = 30): array
    {
        $limit = max(1, min(100, $limit));
        $statement = $this->pdo->prepare(
            'SELECT id, notification_type AS type, title, body, action_path, is_read, created_at
             FROM user_notifications WHERE user_id = :user_id
             ORDER BY created_at DESC, id DESC LIMIT :limit'
        );
        $statement->bindValue(':user_id', $userId, PDO::PARAM_INT);
        $statement->bindValue(':limit', $limit, PDO::PARAM_INT);
        $statement->execute();
        $rows = $statement->fetchAll(PDO::FETCH_ASSOC);
        foreach ($rows as &$row) {
            $row['id'] = (int)$row['id'];
            $row['is_read'] = (bool)$row['is_read'];
        }
        unset($row);
        return $rows;
    }

    public function unreadCount(int $userId): int
    {
        $statement = $this->pdo->prepare('SELECT COUNT(*) FROM user_notifications WHERE user_id = :user_id AND is_read = 0');
        $statement->execute(['user_id' => $userId]);
        return (int)$statement->fetchColumn();
    }

    public function markRead(int $userId, int $notificationId): bool
    {
        $statement = $this->pdo->prepare(
            'UPDATE user_notifications SET is_read = 1, read_at = UTC_TIMESTAMP(6)
             WHERE id = :id AND user_id = :user_id AND is_read = 0'
        );
        $statement->execute(['id' => $notificationId, 'user_id' => $userId]);
        return $statement->rowCount() === 1;
    }

    public function pruneOlderThan(int $retentionDays): int
    {
        $retentionDays = max(30, min(3650, $retentionDays));
        $statement = $this->pdo->prepare(
            'DELETE FROM user_notifications WHERE created_at < DATE_SUB(UTC_TIMESTAMP(6), INTERVAL :days DAY)'
        );
        $statement->bindValue(':days', $retentionDays, PDO::PARAM_INT);
        $statement->execute();
        return $statement->rowCount();
    }
}
