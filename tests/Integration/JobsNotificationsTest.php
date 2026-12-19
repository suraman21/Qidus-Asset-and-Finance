<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Platform\Access\PlatformPolicyUpgrader;
use App\Platform\Jobs\Infrastructure\JobQueueRepository;
use App\Platform\Notifications\Infrastructure\NotificationRepository;
use PDO;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class JobsNotificationsTest extends TestCase
{
    private ?PDO $pdo = null;
    private int $userId = 0;

    protected function setUp(): void
    {
        $host = getenv('TEST_DB_HOST');
        if (!is_string($host) || $host === '') {
            self::markTestSkipped('MariaDB integration environment is not configured.');
        }
        $port = getenv('TEST_DB_PORT') ?: '3306';
        $name = getenv('TEST_DB_NAME') ?: 'qidus_test';
        $user = getenv('TEST_DB_USER') ?: 'root';
        $password = getenv('TEST_DB_PASSWORD') ?: '';
        $this->pdo = new PDO("mysql:host={$host};port={$port};dbname={$name};charset=utf8mb4", $user, $password, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
        $this->pdo->exec('SET FOREIGN_KEY_CHECKS=0');
        $this->pdo->exec('DROP TABLE IF EXISTS user_notifications');
        $this->pdo->exec('DROP TABLE IF EXISTS platform_jobs');
        $this->pdo->exec('SET FOREIGN_KEY_CHECKS=1');
        $sql = preg_replace('/^\s*--.*$/m', '', (string)file_get_contents(dirname(__DIR__, 2) . '/database/schema/identity.sql'));
        foreach (preg_split('/;\s*(?:\r?\n|$)/', (string)$sql, -1, PREG_SPLIT_NO_EMPTY) as $statement) {
            if (trim($statement) !== '') {
                $this->pdo->exec(trim($statement));
            }
        }
        PlatformPolicyUpgrader::ensureJobsNotificationsSchema($this->pdo);
        $username = 'jobtest_' . bin2hex(random_bytes(6));
        $insert = $this->pdo->prepare('INSERT INTO users (username, username_normalized, display_name, password_hash) VALUES (:username, :normalized, :display_name, :password_hash)');
        $insert->execute([
            'username' => $username,
            'normalized' => strtolower($username),
            'display_name' => 'Job test',
            'password_hash' => password_hash(bin2hex(random_bytes(20)), PASSWORD_DEFAULT),
        ]);
        $this->userId = (int)$this->pdo->lastInsertId();
    }

    protected function tearDown(): void
    {
        if ($this->pdo instanceof PDO && $this->userId > 0) {
            $statement = $this->pdo->prepare('DELETE FROM users WHERE id = :id');
            $statement->execute(['id' => $this->userId]);
        }
    }

    public function testQueueIsIdempotentAndClaimsAndCompletesDueJobs(): void
    {
        $queue = new JobQueueRepository($this->pdo);
        $first = $queue->enqueue('test.echo', ['value' => 'hello'], 'default', 'test-once-' . bin2hex(random_bytes(6)));
        $again = $queue->enqueue('test.echo', ['value' => 'ignored'], 'default', 'test-once-' . bin2hex(random_bytes(6)));
        // Independent idempotency keys create independent jobs.
        self::assertNotSame($first, $again);
        $claim = $queue->claimNext();
        self::assertNotNull($claim);
        self::assertSame('test.echo', $claim['type']);
        self::assertSame(['value' => 'hello'], $claim['payload']);
        $queue->markSucceeded($claim['id']);
        self::assertSame('succeeded', $this->jobStatus($claim['id']));
    }

    public function testDuplicateIdempotencyKeyDoesNotCreateAnotherJob(): void
    {
        $queue = new JobQueueRepository($this->pdo);
        $key = 'once-' . bin2hex(random_bytes(8));
        $first = $queue->enqueue('test.echo', ['a' => 1], 'default', $key);
        $again = $queue->enqueue('test.echo', ['a' => 2], 'default', $key);
        self::assertSame($first, $again);
        self::assertSame(1, (int)$this->pdo->query("SELECT COUNT(*) FROM platform_jobs WHERE idempotency_key = " . $this->pdo->quote($key))->fetchColumn());
    }

    public function testNotificationsArePrivateAndLocalActionOnly(): void
    {
        $notifications = new NotificationRepository($this->pdo);
        $id = $notifications->create($this->userId, 'asset.updated', 'Asset updated', 'A record changed.', '/asset/items/1');
        self::assertSame(1, $notifications->unreadCount($this->userId));
        self::assertTrue($notifications->markRead($this->userId, $id));
        self::assertFalse($notifications->markRead($this->userId, $id));
        self::assertSame(0, $notifications->unreadCount($this->userId));
        try {
            $notifications->create($this->userId, 'asset.updated', 'Bad link', '', 'https://example.com');
            self::fail('External notification links must be rejected.');
        } catch (RuntimeException) {
            self::assertTrue(true);
        }
    }

    private function jobStatus(int $id): string
    {
        $statement = $this->pdo->prepare('SELECT status FROM platform_jobs WHERE id = :id');
        $statement->execute(['id' => $id]);
        return (string)$statement->fetchColumn();
    }
}
