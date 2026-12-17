<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Platform\Access\CasbinAuthorizer;
use App\Platform\Audit\SecurityAuditWriter;
use App\Platform\Identity\AccountManagementService;
use PDO;
use PHPUnit\Framework\TestCase;

final class AccountManagementServiceTest extends TestCase
{
    private PDO $pdo;
    private AccountManagementService $service;
    private int $adminId;
    private int $staffId;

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
        foreach (['security_audit_events','login_throttles','casbin_rule','user_roles','users','roles','installation_state'] as $table) {
            $this->pdo->exec('DROP TABLE IF EXISTS `' . $table . '`');
        }
        $this->pdo->exec('SET FOREIGN_KEY_CHECKS=1');
        $sql = preg_replace('/^\s*--.*$/m', '', (string)file_get_contents(dirname(__DIR__, 2) . '/database/schema/identity.sql'));
        foreach (preg_split('/;\s*(?:\r?\n|$)/', (string)$sql, -1, PREG_SPLIT_NO_EMPTY) as $statement) {
            if (trim($statement) !== '') { $this->pdo->exec(trim($statement)); }
        }
        $this->pdo->exec("INSERT INTO roles (name,description,is_system) VALUES ('super_admin','test',1),('staff','test',0)");
        $this->pdo->exec("INSERT INTO users (username,username_normalized,display_name,password_hash,status) VALUES
            ('root_admin','root_admin','Root Admin','" . password_hash('Initial Secure Password 123!', PASSWORD_DEFAULT) . "','active'),
            ('staff_user','staff_user','Staff User','" . password_hash('Initial Secure Password 123!', PASSWORD_DEFAULT) . "','active')");
        $this->adminId = (int)$this->pdo->query("SELECT id FROM users WHERE username='root_admin'")->fetchColumn();
        $this->staffId = (int)$this->pdo->query("SELECT id FROM users WHERE username='staff_user'")->fetchColumn();
        $superRoleId = (int)$this->pdo->query("SELECT id FROM roles WHERE name='super_admin'")->fetchColumn();
        $staffRoleId = (int)$this->pdo->query("SELECT id FROM roles WHERE name='staff'")->fetchColumn();
        $assign = $this->pdo->prepare('INSERT INTO user_roles (user_id,role_id) VALUES (:user,:role)');
        $assign->execute(['user' => $this->adminId, 'role' => $superRoleId]);
        $assign->execute(['user' => $this->staffId, 'role' => $staffRoleId]);
        $this->insertRule('g', ['user:' . $this->adminId, 'super_admin']);
        $this->insertRule('p', ['super_admin', 'platform:identity:accounts', 'view']);
        $this->service = new AccountManagementService($this->pdo, new SecurityAuditWriter($this->pdo));
    }

    public function testPasswordResetChangesCredentialAndInvalidatesEveryExistingSessionVersion(): void
    {
        $before = (int)$this->pdo->query('SELECT session_version FROM users WHERE id=' . $this->staffId)->fetchColumn();
        $newPassword = 'A longer secure passphrase for reset';
        $this->service->resetPassword($this->adminId, $this->staffId, $newPassword, $newPassword, bin2hex(random_bytes(16)), '127.0.0.1');
        $row = $this->pdo->query('SELECT password_hash,session_version FROM users WHERE id=' . $this->staffId)->fetch();
        self::assertTrue(password_verify($newPassword, $row['password_hash']));
        self::assertSame($before + 1, (int)$row['session_version']);
        self::assertSame(1, (int)$this->pdo->query("SELECT COUNT(*) FROM security_audit_events WHERE event_type='identity.account.password_reset'")->fetchColumn());
    }

    public function testCannotDisableTheOnlyActiveSuperAdministrator(): void
    {
        $this->expectException(\DomainException::class);
        $this->service->setActive($this->staffId, $this->adminId, false, bin2hex(random_bytes(16)), '127.0.0.1');
    }

    public function testNewRoleHasNoAuthorizationPolicy(): void
    {
        $this->service->createRole($this->adminId, 'grant_reviewer', 'No permissions until approved matrix', bin2hex(random_bytes(16)), '127.0.0.1');
        $policyCount = $this->pdo->query("SELECT COUNT(*) FROM casbin_rule WHERE v0='grant_reviewer'")->fetchColumn();
        self::assertSame(0, (int)$policyCount);
        $roles = $this->service->configuredRoles();
        self::assertContains('grant_reviewer', $roles);
    }

    public function testDuplicateUsernameAndRoleThrowFriendlyDomainException(): void
    {
        try {
            $this->service->create($this->adminId, 'STAFF_USER', 'Duplicate', null, 'Valid passphrase 2026!', 'Valid passphrase 2026!', ['staff'], bin2hex(random_bytes(16)), '127.0.0.1');
            self::fail('Expected DomainException for duplicate username.');
        } catch (\DomainException $error) {
            self::assertStringContainsString('already in use', $error->getMessage());
        }

        try {
            $this->service->createRole($this->adminId, 'staff', 'Duplicate role', bin2hex(random_bytes(16)), '127.0.0.1');
            self::fail('Expected DomainException for duplicate role.');
        } catch (\DomainException $error) {
            self::assertStringContainsString('already exists', $error->getMessage());
        }
    }

    public function testFiltersEscapeWildcardsAndReturnCountsSummaryAndRoleDetails(): void
    {
        $this->pdo->exec("UPDATE users SET status='disabled', last_login_at='2026-12-17 09:30:00.000000' WHERE id=" . $this->staffId);
        $this->service->create($this->adminId, 'pct_user', '100% Auditor', null, 'Valid passphrase 2026!', 'Valid passphrase 2026!', ['staff'], bin2hex(random_bytes(16)), '127.0.0.1');

        self::assertSame(3, $this->service->countAccounts());
        self::assertSame(1, $this->service->countAccounts(null, 'disabled', null));
        self::assertSame(2, $this->service->countAccounts(null, null, 'staff'));
        self::assertSame(1, $this->service->countAccounts('100%', null, null));

        $disabled = $this->service->listAccounts(25, 0, null, 'disabled', 'staff');
        self::assertCount(1, $disabled);
        self::assertSame('staff_user', $disabled[0]['username']);
        self::assertSame('2026-12-17 09:30 UTC', $disabled[0]['last_login_at']);
        self::assertNotNull($disabled[0]['created_at']);

        $summary = $this->service->summaryCounts();
        self::assertSame(['total' => 3, 'active' => 2, 'disabled' => 1, 'locked' => 0, 'super_admins_active' => 1, 'roles' => 2], $summary);

        $details = $this->service->configuredRoleDetails();
        self::assertSame('super_admin', $details[0]['name']);
        self::assertTrue($details[0]['is_system']);
        self::assertSame(1, $details[0]['user_count']);
        self::assertSame('staff', $details[1]['name']);
        self::assertFalse($details[1]['is_system']);
        self::assertSame(2, $details[1]['user_count']);
    }

    public function testCannotCombineSuperAdminWithDepartmentRole(): void
    {
        $this->pdo->exec("INSERT INTO roles (name,description,is_system) VALUES ('asset_manager','Asset manager',1)");

        try {
            $this->service->create($this->adminId, 'mixed_user', 'Mixed User', null, 'Valid passphrase 2026!', 'Valid passphrase 2026!', ['super_admin', 'asset_manager'], bin2hex(random_bytes(16)), '127.0.0.1');
            self::fail('Expected DomainException when mixing super_admin and asset_manager.');
        } catch (\DomainException $error) {
            self::assertStringContainsString('technical-only', $error->getMessage());
        }

        try {
            $this->service->update($this->adminId, $this->staffId, 'staff_user', 'Staff User', null, ['super_admin', 'asset_manager'], bin2hex(random_bytes(16)), '127.0.0.1');
            self::fail('Expected DomainException when updating account to mix super_admin and asset_manager.');
        } catch (\DomainException $error) {
            self::assertStringContainsString('technical-only', $error->getMessage());
        }

        try {
            $this->service->createRole($this->adminId, 'asset_manager', 'Reserved role', bin2hex(random_bytes(16)), '127.0.0.1');
            self::fail('Expected InvalidArgumentException when creating reserved asset_manager role.');
        } catch (\InvalidArgumentException $error) {
            self::assertStringContainsString('reserved', $error->getMessage());
        }

        // Custom role holding a business policy also cannot be combined with super_admin.
        $this->insertRule('p', ['staff', 'assets:register', 'view']);
        try {
            $this->service->create($this->adminId, 'mixed_custom', 'Mixed Custom', null, 'Valid passphrase 2026!', 'Valid passphrase 2026!', ['super_admin', 'staff'], bin2hex(random_bytes(16)), '127.0.0.1');
            self::fail('Expected DomainException when mixing super_admin and business-policy custom role.');
        } catch (\DomainException $error) {
            self::assertStringContainsString('technical-only', $error->getMessage());
        }
    }

    public function testNonSuperAdminCanEditSelfButCannotEscalateOrTouchSuperAdmin(): void
    {
        // Regression test: non-SA actor editing their own profile must succeed.
        $this->service->update($this->staffId, $this->staffId, 'staff_user', 'Staff Updated', null, ['staff'], bin2hex(random_bytes(16)), '127.0.0.1');
        self::assertSame('Staff Updated', $this->pdo->query("SELECT display_name FROM users WHERE id={$this->staffId}")->fetchColumn());

        // Non-SA cannot assign super_admin on create or modify/reset/deactivate an existing super_admin.
        foreach ([
            fn () => $this->service->create($this->staffId, 'rogue_sa', 'Rogue', null, 'Valid passphrase 2026!', 'Valid passphrase 2026!', ['super_admin'], bin2hex(random_bytes(16)), '127.0.0.1'),
            fn () => $this->service->update($this->staffId, $this->staffId, 'staff_user', 'Staff', null, ['super_admin'], bin2hex(random_bytes(16)), '127.0.0.1'),
            fn () => $this->service->update($this->staffId, $this->adminId, 'root_admin', 'Hijacked', null, ['staff'], bin2hex(random_bytes(16)), '127.0.0.1'),
            fn () => $this->service->setActive($this->staffId, $this->adminId, false, bin2hex(random_bytes(16)), '127.0.0.1'),
            fn () => $this->service->resetPassword($this->staffId, $this->adminId, 'Another passphrase 2026!', 'Another passphrase 2026!', bin2hex(random_bytes(16)), '127.0.0.1'),
        ] as $idx => $attempt) {
            try {
                $attempt();
                self::fail("Expected DomainException for privilege escalation attempt #{$idx}.");
            } catch (\DomainException $error) {
                self::assertStringContainsString('Super Administrator', $error->getMessage());
            }
        }
    }

    private function insertRule(string $type, array $fields): void
    {
        $values = array_pad($fields, 6, '');
        $hash = hash('sha256', json_encode([$type, $values], JSON_THROW_ON_ERROR), true);
        $statement = $this->pdo->prepare('INSERT INTO casbin_rule (ptype,v0,v1,v2,v3,v4,v5,rule_hash) VALUES (:p,:v0,:v1,:v2,:v3,:v4,:v5,:hash)');
        $statement->execute(['p' => $type,'v0'=>$values[0],'v1'=>$values[1],'v2'=>$values[2],'v3'=>$values[3],'v4'=>$values[4],'v5'=>$values[5],'hash'=>$hash]);
    }
}
