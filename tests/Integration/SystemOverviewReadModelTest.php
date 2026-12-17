<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Platform\Audit\SecurityAuditWriter;
use App\Platform\Monitoring\Application\SystemOverviewReadModel;
use App\Platform\Monitoring\Presentation\Web\SystemOverviewController;
use PDO;
use PHPUnit\Framework\TestCase;

final class SystemOverviewReadModelTest extends TestCase
{
    private ?PDO $pdo = null;
    private ?string $sessionDir = null;
    private string $casbinModelPath;
    private string $canaryHash = '';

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
        foreach (['security_audit_events', 'login_throttles', 'casbin_rule', 'user_roles', 'users', 'roles', 'installation_state'] as $table) {
            $this->pdo->exec('DROP TABLE IF EXISTS `' . $table . '`');
        }
        $this->pdo->exec('SET FOREIGN_KEY_CHECKS=1');
        $sql = preg_replace('/^\s*--.*$/m', '', (string)file_get_contents(dirname(__DIR__, 2) . '/database/schema/identity.sql'));
        foreach (preg_split('/;\s*(?:\r?\n|$)/', (string)$sql, -1, PREG_SPLIT_NO_EMPTY) as $statement) {
            if (trim($statement) !== '') {
                $this->pdo->exec(trim($statement));
            }
        }

        $this->sessionDir = sys_get_temp_dir() . '/qidus-overview-sess-' . bin2hex(random_bytes(8));
        if (!mkdir($this->sessionDir, 0700, true) && !is_dir($this->sessionDir)) {
            self::fail('Could not create temporary session directory.');
        }
        $this->casbinModelPath = dirname(__DIR__, 2) . '/config/casbin-model.conf';

        $this->canaryHash = password_hash('Canary Password Phrase 2026!', PASSWORD_DEFAULT);
        $this->pdo->exec("INSERT INTO roles (name,description,is_system) VALUES ('super_admin','SA',1),('staff','Staff',0)");
        $insertUser = $this->pdo->prepare(
            'INSERT INTO users (username,username_normalized,display_name,email,password_hash,status,last_login_at)
             VALUES (:u,:un,:d,:e,:h,:s,:ll)'
        );
        $insertUser->execute([
            'u' => 'canary_admin_user', 'un' => 'canary_admin_user', 'd' => 'Canary Admin Person',
            'e' => 'canary-admin@example.invalid', 'h' => $this->canaryHash, 's' => 'active',
            'll' => '2026-12-17 10:15:00.000000',
        ]);
        $adminId = (int)$this->pdo->lastInsertId();
        $insertUser->execute([
            'u' => 'canary_disabled_user', 'un' => 'canary_disabled_user', 'd' => 'Canary Disabled Person',
            'e' => 'canary-disabled@example.invalid', 'h' => $this->canaryHash, 's' => 'disabled',
            'll' => null,
        ]);
        $insertUser->execute([
            'u' => 'canary_locked_user', 'un' => 'canary_locked_user', 'd' => 'Canary Locked Person',
            'e' => 'canary-locked@example.invalid', 'h' => $this->canaryHash, 's' => 'locked',
            'll' => null,
        ]);

        $superRoleId = (int)$this->pdo->query("SELECT id FROM roles WHERE name='super_admin'")->fetchColumn();
        $this->pdo->prepare('INSERT INTO user_roles (user_id,role_id) VALUES (:u,:r)')
            ->execute(['u' => $adminId, 'r' => $superRoleId]);
        $this->pdo->prepare("INSERT INTO installation_state (id,installed_at,installed_by_user_id,schema_version) VALUES (1,'2026-12-17 08:00:00.000000',:u,'1.0.0')")
            ->execute(['u' => $adminId]);

        $this->insertRule('g', ['user:' . $adminId, 'super_admin']);
        $this->insertRule('p', ['super_admin', 'platform:system:overview', 'view']);
        $this->insertRule('p', ['super_admin', 'platform:identity:accounts', 'view']);

        // 1 active throttle block, 1 expired block (must be excluded).
        $this->pdo->exec(
            "INSERT INTO login_throttles (subject_hash, attempts, window_started_at, blocked_until) VALUES
             ('" . str_repeat('1', 64) . "', 5, UTC_TIMESTAMP(6), DATE_ADD(UTC_TIMESTAMP(6), INTERVAL 10 MINUTE)),
             ('" . str_repeat('2', 64) . "', 5, DATE_SUB(UTC_TIMESTAMP(6), INTERVAL 30 MINUTE), DATE_SUB(UTC_TIMESTAMP(6), INTERVAL 5 MINUTE))"
        );

        $audit = new SecurityAuditWriter($this->pdo);
        $audit->record(
            $adminId,
            'identity.account.created',
            'user',
            '2',
            'success',
            '11111111-2222-4333-8444-555555555555',
            '198.51.100.77',
            ['canary_secret' => 'FINANCE_CANARY_999', 'amount' => 50000],
        );
        $audit->record(
            null,
            'identity.login.failed',
            'login_identifier',
            str_repeat('f', 64),
            'denied',
            'aaaaaaaa-bbbb-4ccc-8ddd-eeeeeeeeeeee',
            '198.51.100.88',
        );
        // Non-allowlisted business event injected directly; must be excluded from SA overview.
        $audit->record(
            $adminId,
            'finance.invoice.created',
            'invoice',
            'INV-SECRET-42',
            'success',
            '99999999-8888-4777-8666-555555555555',
            '198.51.100.99',
            ['vendor' => 'CANARY_VENDOR_CO'],
        );
    }

    protected function tearDown(): void
    {
        if ($this->sessionDir !== null && is_dir($this->sessionDir)) {
            rmdir($this->sessionDir);
        }
    }

    public function testCollectsAccurateTechnicalCountsAlertsAndBlocksCanaryLeakage(): void
    {
        assert($this->pdo !== null && $this->sessionDir !== null);
        $readModel = new SystemOverviewReadModel(
            $this->pdo,
            'production',
            true,
            true,
            $this->sessionDir,
            $this->casbinModelPath,
        );
        $snapshot = $readModel->collect(true);

        self::assertSame('connected', $snapshot->databaseStatus);
        self::assertNotNull($snapshot->databaseLatencyMs);
        self::assertNotNull($snapshot->databaseEngine);
        self::assertMatchesRegularExpression('/^(MariaDB|MySQL)\b/', $snapshot->databaseEngine);
        self::assertSame('1.0.0', $snapshot->schemaVersion);
        self::assertSame('2026-12-17 08:00 UTC', $snapshot->installedAtUtc);
        self::assertSame('attention', $snapshot->overallStatus);
        self::assertSame(4, $snapshot->verifiedChecksTotal);
        self::assertSame(4, $snapshot->verifiedChecksPassing);
        self::assertSame(4, $snapshot->unmonitoredServicesCount);

        self::assertSame(3, $snapshot->identity['total']);
        self::assertSame(1, $snapshot->identity['active']);
        self::assertSame(1, $snapshot->identity['disabled']);
        self::assertSame(1, $snapshot->identity['locked']);
        self::assertSame(1, $snapshot->identity['super_admins_active']);
        self::assertSame(2, $snapshot->identity['roles']);
        self::assertSame(2, $snapshot->identity['policies']);
        self::assertSame(1, $snapshot->identity['assignments']);
        self::assertSame(1, $snapshot->identity['active_throttles']);
        self::assertSame(1, $snapshot->identity['failed_logins_24h']);
        self::assertSame('2026-12-17 10:15 UTC', $snapshot->identity['last_login_at_utc']);
        self::assertSame('not_configured', $snapshot->identity['mfa_status']);

        self::assertTrue($snapshot->auditAvailable);
        self::assertCount(2, $snapshot->recentActivity);
        self::assertSame('identity.login.failed', $snapshot->recentActivity[0]['event_type']);
        self::assertSame('Redacted identifier', $snapshot->recentActivity[0]['target_label']);
        self::assertSame('identity.account.created', $snapshot->recentActivity[1]['event_type']);
        self::assertSame('Account #1', $snapshot->recentActivity[1]['actor_label']);
        self::assertSame('Account #2', $snapshot->recentActivity[1]['target_label']);

        $alertCodes = array_column($snapshot->alerts, 'code');
        self::assertContains('INSTALL_KEY_ACTIVE', $alertCodes);
        self::assertContains('ACCOUNTS_LOCKED', $alertCodes);
        self::assertContains('ACTIVE_LOGIN_THROTTLES', $alertCodes);
        self::assertContains('FAILED_LOGINS_24H', $alertCodes);
        self::assertContains('SINGLE_SUPER_ADMIN', $alertCodes);

        // Verify warning alerts come before info alerts.
        $severities = array_column($snapshot->alerts, 'severity');
        $firstInfo = array_search('info', $severities, true);
        $lastWarning = array_search('warning', array_reverse($severities, true), true);
        self::assertNotFalse($firstInfo);
        self::assertNotFalse($lastWarning);
        self::assertLessThan($firstInfo, $lastWarning);

        // Negative leakage checks across serialized DTO and rendered HTML.
        $serialized = json_encode($snapshot->toSafeArray(), JSON_THROW_ON_ERROR);
        $html = SystemOverviewController::renderHtml(
            $snapshot,
            'Operator Display',
            str_repeat('c', 64),
            true,
            dirname(__DIR__, 2) . '/public',
        );
        $canaries = [
            'FINANCE_CANARY_999',
            'CANARY_VENDOR_CO',
            'INV-SECRET-42',
            'finance.invoice.created',
            'canary-admin@example.invalid',
            'canary-disabled@example.invalid',
            'canary-locked@example.invalid',
            'canary_admin_user',
            'canary_disabled_user',
            'canary_locked_user',
            'Canary Admin Person',
            'Canary Disabled Person',
            'Canary Locked Person',
            $this->canaryHash,
            str_repeat('f', 16),
            '198.51.100.77',
            '198.51.100.88',
            '198.51.100.99',
        ];
        foreach ($canaries as $canary) {
            self::assertStringNotContainsString($canary, $serialized, "Canary leaked into DTO: {$canary}");
            self::assertStringNotContainsString($canary, $html, "Canary leaked into HTML: {$canary}");
        }
    }

    public function testHealthyPartialWhenNoAlertsOrWarningsApply(): void
    {
        assert($this->pdo !== null && $this->sessionDir !== null);
        $this->pdo->exec("UPDATE users SET status='active' WHERE status IN ('disabled','locked')");
        $superRoleId = (int)$this->pdo->query("SELECT id FROM roles WHERE name='super_admin'")->fetchColumn();
        $secondId = (int)$this->pdo->query("SELECT id FROM users WHERE username='canary_disabled_user'")->fetchColumn();
        $this->pdo->prepare('INSERT INTO user_roles (user_id,role_id) VALUES (:u,:r)')
            ->execute(['u' => $secondId, 'r' => $superRoleId]);
        $this->pdo->exec('DELETE FROM login_throttles');
        $this->pdo->exec('DELETE FROM security_audit_events');

        $readModel = new SystemOverviewReadModel(
            $this->pdo,
            'production',
            true,
            false,
            $this->sessionDir,
            $this->casbinModelPath,
        );
        $snapshot = $readModel->collect(true);

        self::assertSame('healthy_partial', $snapshot->overallStatus);
        self::assertSame([], $snapshot->alerts);
        self::assertSame(0, $snapshot->criticalAlertCount);
        self::assertSame(0, $snapshot->warningAlertCount);
        self::assertSame(2, $snapshot->identity['super_admins_active']);
        self::assertTrue($snapshot->auditAvailable);
        self::assertSame([], $snapshot->recentActivity);
    }

    public function testPartialFailureWhenAuditTableIsUnavailable(): void
    {
        assert($this->pdo !== null && $this->sessionDir !== null);
        $this->pdo->exec('DROP TABLE security_audit_events');

        $readModel = new SystemOverviewReadModel(
            $this->pdo,
            'production',
            true,
            false,
            $this->sessionDir,
            $this->casbinModelPath,
        );
        $snapshot = $readModel->collect(true);

        self::assertSame('connected', $snapshot->databaseStatus);
        self::assertFalse($snapshot->auditAvailable);
        self::assertSame([], $snapshot->recentActivity);
        self::assertNull($snapshot->identity['failed_logins_24h']);
        self::assertSame(3, $snapshot->identity['total']);
        self::assertContains('AUDIT_UNAVAILABLE', array_column($snapshot->alerts, 'code'));
    }

    /** @param list<string> $fields */
    private function insertRule(string $type, array $fields): void
    {
        assert($this->pdo !== null);
        $values = array_pad($fields, 6, '');
        $hash = hash('sha256', json_encode([$type, $values], JSON_THROW_ON_ERROR), true);
        $statement = $this->pdo->prepare('INSERT INTO casbin_rule (ptype,v0,v1,v2,v3,v4,v5,rule_hash) VALUES (:p,:v0,:v1,:v2,:v3,:v4,:v5,:hash)');
        $statement->execute(['p' => $type, 'v0' => $values[0], 'v1' => $values[1], 'v2' => $values[2], 'v3' => $values[3], 'v4' => $values[4], 'v5' => $values[5], 'hash' => $hash]);
    }
}
