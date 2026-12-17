<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Platform\Access\CasbinAuthorizer;
use App\Platform\Access\RolePermissionService;
use App\Platform\Audit\SecurityAuditWriter;
use App\Platform\Identity\AccountManagementService;
use DomainException;
use InvalidArgumentException;
use PDO;
use PHPUnit\Framework\TestCase;

final class RolePermissionServiceTest extends TestCase
{
    private PDO $pdo;
    private RolePermissionService $roles;
    private AccountManagementService $accounts;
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
        foreach (['security_audit_events', 'login_throttles', 'casbin_rule', 'user_roles', 'users', 'roles', 'installation_state'] as $table) {
            $this->pdo->exec('DROP TABLE IF EXISTS `' . $table . '`');
        }
        $this->pdo->exec('SET FOREIGN_KEY_CHECKS=1');
        $sql = preg_replace('/^\s*--.*$/m', '', (string) file_get_contents(dirname(__DIR__, 2) . '/database/schema/identity.sql'));
        foreach (preg_split('/;\s*(?:\r?\n|$)/', (string) $sql, -1, PREG_SPLIT_NO_EMPTY) as $statement) {
            if (trim($statement) !== '') {
                $this->pdo->exec(trim($statement));
            }
        }

        $this->pdo->exec("INSERT INTO roles (name,description,is_system) VALUES ('super_admin','SA',1),('auditor','Auditor',1)");
        $hash = password_hash('Valid passphrase 2026!', PASSWORD_DEFAULT);
        $this->pdo->exec("INSERT INTO users (username,username_normalized,display_name,password_hash,status) VALUES
            ('sa','sa','Root SA','{$hash}','active'),
            ('u_aud','u_aud','Audit User','{$hash}','active')");
        $this->adminId = (int) $this->pdo->query("SELECT id FROM users WHERE username='sa'")->fetchColumn();
        $this->staffId = (int) $this->pdo->query("SELECT id FROM users WHERE username='u_aud'")->fetchColumn();
        $saRid = (int) $this->pdo->query("SELECT id FROM roles WHERE name='super_admin'")->fetchColumn();
        $audRid = (int) $this->pdo->query("SELECT id FROM roles WHERE name='auditor'")->fetchColumn();
        $this->pdo->exec("INSERT INTO user_roles (user_id,role_id) VALUES ({$this->adminId},{$saRid}),({$this->staffId},{$audRid})");
        $this->insertGrouping($this->adminId, 'super_admin');
        $this->insertGrouping($this->staffId, 'auditor');

        $audit = new SecurityAuditWriter($this->pdo);
        $this->accounts = new AccountManagementService($this->pdo, $audit);
        $this->roles = new RolePermissionService($this->pdo, $this->accounts, $audit);
    }

    public function testSuperAdminPoliciesAreLockedAndBusinessRolesRejectPlatformPerms(): void
    {
        try {
            $this->roles->updateRolePolicies($this->adminId, 'super_admin', ['assets:register|view'], bin2hex(random_bytes(16)), '127.0.0.1');
            self::fail('Expected DomainException when editing super_admin.');
        } catch (DomainException $e) {
            self::assertStringContainsString('locked', $e->getMessage());
        }

        try {
            $this->roles->updateRolePolicies($this->adminId, 'auditor', ['platform:identity:accounts|view'], bin2hex(random_bytes(16)), '127.0.0.1');
            self::fail('Expected DomainException when granting platform permission to built-in business role.');
        } catch (DomainException $e) {
            self::assertStringContainsString('technical platform', $e->getMessage());
        }

        try {
            $this->roles->updateRolePolicies($this->adminId, 'auditor', ['unknown:res|view'], bin2hex(random_bytes(16)), '127.0.0.1');
            self::fail('Expected InvalidArgumentException for unknown permission.');
        } catch (InvalidArgumentException $e) {
            self::assertStringContainsString('not in the catalog', $e->getMessage());
        }
    }

    public function testCustomRoleLifecycleBumpsVersionsAndPreventsSuperAdminTaint(): void
    {
        $this->roles->createCustomRole($this->adminId, 'fleet_lead', 'Fleet vehicles only', bin2hex(random_bytes(16)), '127.0.0.1');
        $found = $this->roles->findRole('fleet_lead');
        self::assertNotNull($found);
        self::assertSame([], $found['policies']);

        $rid = (int) $this->pdo->query("SELECT id FROM roles WHERE name='fleet_lead'")->fetchColumn();
        $this->pdo->exec("INSERT INTO user_roles (user_id,role_id) VALUES ({$this->staffId},{$rid})");
        $this->insertGrouping($this->staffId, 'fleet_lead');

        $diff = $this->roles->updateRolePolicies($this->adminId, 'fleet_lead', ['assets:register|view', 'assets:maintenance|view'], bin2hex(random_bytes(16)), '127.0.0.1');
        self::assertCount(2, $diff['added']);
        self::assertSame([], $diff['removed']);
        $v1 = $this->pdo->query("SELECT authz_version, session_version FROM users WHERE id={$this->staffId}")->fetch();
        self::assertSame(2, (int) $v1['authz_version']);

        // Revoking a permission bumps both authz_version and session_version.
        $diff2 = $this->roles->updateRolePolicies($this->adminId, 'fleet_lead', ['assets:register|view'], bin2hex(random_bytes(16)), '127.0.0.1');
        self::assertSame(['assets:maintenance|view'], $diff2['removed']);
        $v2 = $this->pdo->query("SELECT authz_version, session_version FROM users WHERE id={$this->staffId}")->fetch();
        self::assertSame(3, (int) $v2['authz_version']);
        self::assertGreaterThan((int) $v1['session_version'], (int) $v2['session_version']);

        // Casbin sees the updated policy.
        $authz = new CasbinAuthorizer($this->pdo, dirname(__DIR__, 2) . '/config/casbin-model.conf');
        self::assertTrue($authz->isSuperAdmin($this->adminId));
        self::assertFalse($authz->isSuperAdmin($this->staffId));
        self::assertTrue($authz->allows($this->staffId, 'assets:register', 'view'));
        self::assertFalse($authz->allows($this->staffId, 'assets:maintenance', 'view'));

        // Cannot delete while users are assigned; succeeds after unassigning.
        try {
            $this->roles->deleteCustomRole($this->adminId, 'fleet_lead', bin2hex(random_bytes(16)), '127.0.0.1');
            self::fail('Expected DomainException deleting role with assigned users.');
        } catch (DomainException $e) {
            self::assertStringContainsString('Reassign', $e->getMessage());
        }

        $this->pdo->exec("DELETE FROM user_roles WHERE role_id={$rid}");
        $this->roles->deleteCustomRole($this->adminId, 'fleet_lead', bin2hex(random_bytes(16)), '127.0.0.1');
        self::assertNull($this->roles->findRole('fleet_lead'));

        // Shared custom role with super_admin cannot gain business permissions.
        $this->roles->createCustomRole($this->adminId, 'tech_observer', 'Technical observer', bin2hex(random_bytes(16)), '127.0.0.1');
        $trid = (int) $this->pdo->query("SELECT id FROM roles WHERE name='tech_observer'")->fetchColumn();
        $this->pdo->exec("INSERT INTO user_roles (user_id,role_id) VALUES ({$this->adminId},{$trid})");
        try {
            $this->roles->updateRolePolicies($this->adminId, 'tech_observer', ['assets:register|view'], bin2hex(random_bytes(16)), '127.0.0.1');
            self::fail('Expected DomainException when tainting role shared with super_admin.');
        } catch (DomainException $e) {
            self::assertStringContainsString('Super Administrator', $e->getMessage());
        }
    }

    private function insertGrouping(int $userId, string $role): void
    {
        $values = ['user:' . $userId, $role, '', '', '', ''];
        $hash = hash('sha256', json_encode(['g', $values], JSON_THROW_ON_ERROR), true);
        $this->pdo->prepare("INSERT IGNORE INTO casbin_rule (ptype,v0,v1,v2,v3,v4,v5,rule_hash) VALUES ('g',:v0,:v1,'','','','',:h)")
            ->execute(['v0' => $values[0], 'v1' => $values[1], 'h' => $hash]);
    }
}
