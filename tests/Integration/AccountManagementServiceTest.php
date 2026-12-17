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
        $this->service->createRole($this->adminId, 'finance_officer', 'No permissions until approved matrix', bin2hex(random_bytes(16)), '127.0.0.1');
        $policyCount = $this->pdo->query("SELECT COUNT(*) FROM casbin_rule WHERE v0='finance_officer'")->fetchColumn();
        self::assertSame(0, (int)$policyCount);
        $roles = $this->service->configuredRoles();
        self::assertContains('finance_officer', $roles);
    }

    private function insertRule(string $type, array $fields): void
    {
        $values = array_pad($fields, 6, '');
        $hash = hash('sha256', json_encode([$type, $values], JSON_THROW_ON_ERROR), true);
        $statement = $this->pdo->prepare('INSERT INTO casbin_rule (ptype,v0,v1,v2,v3,v4,v5,rule_hash) VALUES (:p,:v0,:v1,:v2,:v3,:v4,:v5,:hash)');
        $statement->execute(['p' => $type,'v0'=>$values[0],'v1'=>$values[1],'v2'=>$values[2],'v3'=>$values[3],'v4'=>$values[4],'v5'=>$values[5],'hash'=>$hash]);
    }
}
