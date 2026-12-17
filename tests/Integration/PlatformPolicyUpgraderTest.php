<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Platform\Access\CasbinAuthorizer;
use App\Platform\Access\PlatformPolicyUpgrader;
use PDO;
use PHPUnit\Framework\TestCase;

final class PlatformPolicyUpgraderTest extends TestCase
{
    private PDO $pdo;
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
        foreach ([
            'asset_events', 'asset_requests', 'assets', 'asset_locations', 'asset_categories', 'asset_sequences',
            'security_audit_events', 'login_throttles', 'casbin_rule', 'user_roles', 'users', 'roles', 'installation_state',
        ] as $table) {
            $this->pdo->exec('DROP TABLE IF EXISTS `' . $table . '`');
        }
        $this->pdo->exec('SET FOREIGN_KEY_CHECKS=1');
        $sql = preg_replace('/^\s*--.*$/m', '', (string)file_get_contents(dirname(__DIR__, 2) . '/database/schema/identity.sql'));
        foreach (preg_split('/;\s*(?:\r?\n|$)/', (string)$sql, -1, PREG_SPLIT_NO_EMPTY) as $statement) {
            if (trim($statement) !== '') {
                $this->pdo->exec(trim($statement));
            }
        }
        $this->pdo->exec("INSERT INTO roles (name,description,is_system) VALUES ('super_admin','System role',1),('staff','Custom role',0)");
        $hash = password_hash('Initial Secure Password 123!', PASSWORD_DEFAULT);
        $this->pdo->exec("INSERT INTO users (username,username_normalized,display_name,password_hash,status) VALUES
            ('root_admin','root_admin','Root Admin','{$hash}','active'),
            ('staff_user','staff_user','Staff User','{$hash}','active')");
        $this->adminId = (int)$this->pdo->query("SELECT id FROM users WHERE username='root_admin'")->fetchColumn();
        $this->staffId = (int)$this->pdo->query("SELECT id FROM users WHERE username='staff_user'")->fetchColumn();
        $this->insertRule('g', ['user:' . $this->adminId, 'super_admin']);
        $this->insertRule('g', ['user:' . $this->staffId, 'staff']);
        $this->pdo->exec("INSERT INTO installation_state (id,installed_at,installed_by_user_id,schema_version) VALUES (1,UTC_TIMESTAMP(6),{$this->adminId},'1.0.0')");
    }

    public function testUpgradesVersion100To120WithIsolatedRolesAndAssetBase(): void
    {
        $modelPath = dirname(__DIR__, 2) . '/config/casbin-model.conf';
        self::assertFalse((new CasbinAuthorizer($this->pdo, $modelPath))->allows($this->adminId, 'platform:system:overview', 'view'));

        $version = PlatformPolicyUpgrader::upgradeIfNeeded($this->pdo, '1.0.0');

        self::assertSame('1.2.0', $version);
        self::assertSame('1.2.0', $this->pdo->query('SELECT schema_version FROM installation_state WHERE id=1')->fetchColumn());

        // Super Admin gets platform overview, NOT Asset dashboard.
        $authorizer = new CasbinAuthorizer($this->pdo, $modelPath);
        self::assertTrue($authorizer->allows($this->adminId, 'platform:system:overview', 'view'));
        self::assertFalse($authorizer->allows($this->adminId, 'assets:dashboard', 'view'));
        self::assertFalse($authorizer->allows($this->staffId, 'platform:system:overview', 'view'));
        self::assertFalse($authorizer->allows($this->staffId, 'assets:dashboard', 'view'));

        // asset_manager system role exists and only grants assets:dashboard:view.
        self::assertSame(1, (int)$this->pdo->query("SELECT is_system FROM roles WHERE name='asset_manager'")->fetchColumn());
        $this->insertRule('g', ['user:' . $this->staffId, 'asset_manager']);
        $reloaded = new CasbinAuthorizer($this->pdo, $modelPath);
        self::assertTrue($reloaded->allows($this->staffId, 'assets:dashboard', 'view'));
        self::assertFalse($reloaded->allows($this->staffId, 'platform:system:overview', 'view'));
        self::assertFalse($reloaded->allows($this->staffId, 'platform:identity:accounts', 'view'));

        // Base Asset schema & default sequences were created cleanly.
        self::assertSame(1, (int)$this->pdo->query("SELECT next_number FROM asset_sequences WHERE series_key='AST'")->fetchColumn());

        $audit = $this->pdo->query("SELECT metadata FROM security_audit_events WHERE event_type='identity.schema.upgraded'")->fetchColumn();
        self::assertIsString($audit);
        $meta = json_decode($audit, true, 512, JSON_THROW_ON_ERROR);
        self::assertSame(['from' => '1.0.0', 'to' => '1.2.0', 'roles_added' => 1, 'policies_added' => 2], $meta);
    }

    public function testUpgradesVersion110To120WithoutTouchingSuperAdminPolicies(): void
    {
        $this->pdo->exec("UPDATE installation_state SET schema_version='1.1.0' WHERE id=1");

        $version = PlatformPolicyUpgrader::upgradeIfNeeded($this->pdo, '1.1.0');

        self::assertSame('1.2.0', $version);
        self::assertSame(
            0,
            (int)$this->pdo->query("SELECT COUNT(*) FROM casbin_rule WHERE ptype='p' AND v0='super_admin' AND v1='platform:system:overview'")->fetchColumn()
        );
        self::assertSame(
            1,
            (int)$this->pdo->query("SELECT COUNT(*) FROM casbin_rule WHERE ptype='p' AND v0='asset_manager' AND v1='assets:dashboard'")->fetchColumn()
        );
    }

    public function testDoesNotRegrantPolicyOnceSchemaIsAlready120(): void
    {
        PlatformPolicyUpgrader::upgradeIfNeeded($this->pdo, '1.0.0');
        $this->pdo->exec("DELETE FROM casbin_rule WHERE ptype='p' AND v0='asset_manager' AND v1='assets:dashboard'");

        $version = PlatformPolicyUpgrader::upgradeIfNeeded($this->pdo, '1.2.0');

        self::assertSame('1.2.0', $version);
        self::assertSame(
            0,
            (int)$this->pdo->query("SELECT COUNT(*) FROM casbin_rule WHERE ptype='p' AND v0='asset_manager' AND v1='assets:dashboard'")->fetchColumn()
        );
        self::assertSame(1, (int)$this->pdo->query("SELECT COUNT(*) FROM security_audit_events WHERE event_type='identity.schema.upgraded'")->fetchColumn());
    }

    public function testIdempotentWhenOverviewPolicyAlreadyExistsOn100(): void
    {
        $this->insertRule('p', ['super_admin', 'platform:system:overview', 'view']);

        $version = PlatformPolicyUpgrader::upgradeIfNeeded($this->pdo, '1.0.0');

        self::assertSame('1.2.0', $version);
        self::assertSame(
            1,
            (int)$this->pdo->query("SELECT COUNT(*) FROM casbin_rule WHERE ptype='p' AND v0='super_admin' AND v1='platform:system:overview'")->fetchColumn()
        );
        $meta = json_decode(
            (string)$this->pdo->query("SELECT metadata FROM security_audit_events WHERE event_type='identity.schema.upgraded'")->fetchColumn(),
            true,
            512,
            JSON_THROW_ON_ERROR,
        );
        self::assertSame(1, $meta['policies_added']);
    }

    public function testSkipsSuperAdminPolicyInsertWhenSuperAdminRoleIsAbsent(): void
    {
        $this->pdo->exec("DELETE FROM roles WHERE name='super_admin'");

        $version = PlatformPolicyUpgrader::upgradeIfNeeded($this->pdo, '1.0.0');

        self::assertSame('1.2.0', $version);
        self::assertSame(0, (int)$this->pdo->query("SELECT COUNT(*) FROM casbin_rule WHERE ptype='p' AND v1='platform:system:overview'")->fetchColumn());
        self::assertSame(1, (int)$this->pdo->query("SELECT COUNT(*) FROM casbin_rule WHERE ptype='p' AND v1='assets:dashboard'")->fetchColumn());
    }

    /** @param list<string> $fields */
    private function insertRule(string $type, array $fields): void
    {
        $values = array_pad($fields, 6, '');
        $hash = hash('sha256', json_encode([$type, $values], JSON_THROW_ON_ERROR), true);
        $statement = $this->pdo->prepare('INSERT INTO casbin_rule (ptype,v0,v1,v2,v3,v4,v5,rule_hash) VALUES (:p,:v0,:v1,:v2,:v3,:v4,:v5,:hash)');
        $statement->execute(['p' => $type, 'v0' => $values[0], 'v1' => $values[1], 'v2' => $values[2], 'v3' => $values[3], 'v4' => $values[4], 'v5' => $values[5], 'hash' => $hash]);
    }
}
