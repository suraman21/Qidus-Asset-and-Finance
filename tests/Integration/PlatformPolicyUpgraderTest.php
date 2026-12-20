<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Platform\Access\CasbinAuthorizer;
use App\Platform\Access\PermissionCatalog;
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
            'user_notifications', 'platform_jobs', 'search_documents', 'search_index_state',
            'platform_settings', 'documents',
            'procurement_receipt_lines', 'procurement_receipts',
            'procurement_order_lines', 'procurement_orders',
            'procurement_quotations', 'procurement_request_lines',
            'procurement_requests', 'procurement_suppliers',
            'inventory_adjustments', 'inventory_stocktake_lines', 'inventory_stocktakes',
            'inventory_movements', 'inventory_stock_balances', 'inventory_unit_conversions',
            'inventory_items', 'inventory_categories',
            'asset_maintenance_records', 'asset_custody_records',
            'business_audit_events', 'asset_label_templates', 'asset_stock_profiles', 'asset_events', 'asset_requests', 'assets', 'asset_locations', 'asset_categories', 'asset_sequences',
            'security_audit_events', 'login_throttles', 'casbin_rule', 'user_roles', 'users', 'roles', 'installation_state',
        ] as $table) {
            $this->pdo->exec('DROP TABLE IF EXISTS `' . $table . '`');
        }
        $this->pdo->exec('SET FOREIGN_KEY_CHECKS=1');
        $sql = preg_replace('/^\s*--.*$/m', '', (string) file_get_contents(dirname(__DIR__, 2) . '/database/schema/identity.sql'));
        foreach (preg_split('/;\s*(?:\r?\n|$)/', (string) $sql, -1, PREG_SPLIT_NO_EMPTY) as $statement) {
            if (trim($statement) !== '') {
                $this->pdo->exec(trim($statement));
            }
        }
        $this->pdo->exec("INSERT INTO roles (name,description,is_system) VALUES ('super_admin','System role',1),('staff','Custom role',0)");
        $hash = password_hash('Initial Secure Password 123!', PASSWORD_DEFAULT);
        $this->pdo->exec("INSERT INTO users (username,username_normalized,display_name,password_hash,status) VALUES
            ('root_admin','root_admin','Root Admin','{$hash}','active'),
            ('staff_user','staff_user','Staff User','{$hash}','active')");
        $this->adminId = (int) $this->pdo->query("SELECT id FROM users WHERE username='root_admin'")->fetchColumn();
        $this->staffId = (int) $this->pdo->query("SELECT id FROM users WHERE username='staff_user'")->fetchColumn();
        $this->insertRule('g', ['user:' . $this->adminId, 'super_admin']);
        $this->insertRule('g', ['user:' . $this->staffId, 'staff']);
        $this->pdo->exec("INSERT INTO installation_state (id,installed_at,installed_by_user_id,schema_version) VALUES (1,UTC_TIMESTAMP(6),{$this->adminId},'1.0.0')");
    }

    public function testUpgradesVersion100To150WithIsolatedRolesAndAssetSchema(): void
    {
        $modelPath = dirname(__DIR__, 2) . '/config/casbin-model.conf';
        self::assertFalse((new CasbinAuthorizer($this->pdo, $modelPath))->allows($this->adminId, 'platform:system:overview', 'view'));

        $version = PlatformPolicyUpgrader::upgradeIfNeeded($this->pdo, '1.0.0');

        self::assertSame('1.13.0', $version);
        self::assertSame('1.13.0', $this->pdo->query('SELECT schema_version FROM installation_state WHERE id=1')->fetchColumn());

        // All 14 built-in PRD §4.1 roles exist (+1 custom 'staff' fixture = 15).
        self::assertSame(14, (int) $this->pdo->query('SELECT COUNT(*) FROM roles WHERE is_system=1')->fetchColumn());
        // Obsolete coarse approvals:decide row must be gone.
        self::assertSame(0, (int) $this->pdo->query("SELECT COUNT(*) FROM casbin_rule WHERE ptype='p' AND v1='assets:approvals' AND v2='decide'")->fetchColumn());

        $authorizer = new CasbinAuthorizer($this->pdo, $modelPath);
        self::assertTrue($authorizer->allows($this->adminId, 'platform:system:overview', 'view'));
        foreach (PlatformPolicyUpgrader::ASSET_MANAGER_POLICIES as [$resource, $action]) {
            self::assertFalse($authorizer->allows($this->adminId, $resource, $action), "super_admin must not have {$resource}:{$action}");
            self::assertFalse($authorizer->allows($this->staffId, $resource, $action), "staff must not have {$resource}:{$action}");
        }

        self::assertSame(1, (int) $this->pdo->query("SELECT is_system FROM roles WHERE name='asset_manager'")->fetchColumn());
        $this->insertRule('g', ['user:' . $this->staffId, 'asset_manager']);
        $reloaded = new CasbinAuthorizer($this->pdo, $modelPath);
        foreach (PlatformPolicyUpgrader::ASSET_MANAGER_POLICIES as [$resource, $action]) {
            self::assertTrue($reloaded->allows($this->staffId, $resource, $action), "asset_manager missing {$resource}:{$action}");
        }
        self::assertFalse($reloaded->allows($this->staffId, 'platform:system:overview', 'view'));
        self::assertFalse($reloaded->allows($this->staffId, 'platform:identity:accounts', 'view'));

        self::assertSame(1, (int) $this->pdo->query("SELECT next_number FROM asset_sequences WHERE series_key='AST'")->fetchColumn());
        self::assertSame(1, (int) $this->pdo->query("SELECT next_number FROM asset_sequences WHERE series_key='ITM'")->fetchColumn());
        self::assertSame(1, (int) $this->pdo->query("SELECT next_number FROM asset_sequences WHERE series_key='SUP'")->fetchColumn());
        self::assertSame(1, (int) $this->pdo->query("SELECT next_number FROM asset_sequences WHERE series_key='PR'")->fetchColumn());
        self::assertSame(1, (int) $this->pdo->query("SELECT next_number FROM asset_sequences WHERE series_key='PO'")->fetchColumn());
        self::assertSame(1, (int) $this->pdo->query("SELECT next_number FROM asset_sequences WHERE series_key='GRN'")->fetchColumn());
        self::assertSame(1, (int) $this->pdo->query("SELECT next_number FROM asset_sequences WHERE series_key='DOC'")->fetchColumn());
        self::assertSame(0, (int) $this->pdo->query('SELECT COUNT(*) FROM documents')->fetchColumn());
        self::assertSame(0, (int) $this->pdo->query('SELECT COUNT(*) FROM procurement_requests')->fetchColumn());
        self::assertSame(0, (int) $this->pdo->query('SELECT COUNT(*) FROM inventory_items')->fetchColumn());
        self::assertSame(0, (int) $this->pdo->query('SELECT COUNT(*) FROM business_audit_events')->fetchColumn());
        self::assertSame(0, (int) $this->pdo->query('SELECT COUNT(*) FROM asset_custody_records')->fetchColumn());
        self::assertSame(0, (int) $this->pdo->query('SELECT COUNT(*) FROM asset_maintenance_records')->fetchColumn());

        $expectedOtherPolicies = $this->v150AddedRolePolicyCount();
        $expectedAssetInvPolicies = count(PermissionCatalog::v160InventoryPoliciesByRole()['asset_manager'] ?? []);
        $expectedAssetProcPolicies = count(PermissionCatalog::v170ProcurementPoliciesByRole()['asset_manager'] ?? []);
        $expectedAssetDocPolicies = count(PermissionCatalog::v190DocumentPoliciesByRole()['asset_manager'] ?? []);
        $expectedAssetSettingsPolicies = count(PermissionCatalog::v1100SettingsPoliciesByRole()['asset_manager'] ?? []);
        $expectedAssetNumberingPolicies = count(PermissionCatalog::v1110NumberingPoliciesByRole()['asset_manager'] ?? []);
        // v1.0->1.4 inserts dashboard (1) + v1.30 + v1.40 (incl. decide); v1.50 inserts 6 splits; v1.60 adds inventory:*; v1.70 adds procurement:*; v1.90 adds documents:*; v1.10.0 adds assets:settings; v1.11.0 adds assets:numbering:edit.
        $expectedAssetInserts = 1 + count(PlatformPolicyUpgrader::ASSET_MANAGER_V130_POLICIES) + count(PlatformPolicyUpgrader::ASSET_MANAGER_V140_POLICIES) + 6 + $expectedAssetInvPolicies + $expectedAssetProcPolicies + $expectedAssetDocPolicies + $expectedAssetSettingsPolicies + $expectedAssetNumberingPolicies;
        $audit = $this->pdo->query("SELECT metadata FROM security_audit_events WHERE event_type='identity.schema.upgraded'")->fetchColumn();
        self::assertIsString($audit);
        $meta = json_decode($audit, true, 512, JSON_THROW_ON_ERROR);
        self::assertSame([
            'from' => '1.0.0',
            'to' => '1.13.0',
            'roles_added' => 13,
            'policies_added' => $expectedAssetInserts + $expectedOtherPolicies + 1,
        ], $meta);
    }

    public function testUpgradesVersion110To150WithoutTouchingSuperAdminPolicies(): void
    {
        $this->pdo->exec("UPDATE installation_state SET schema_version='1.1.0' WHERE id=1");

        $version = PlatformPolicyUpgrader::upgradeIfNeeded($this->pdo, '1.1.0');

        self::assertSame('1.13.0', $version);
        self::assertSame(0, (int) $this->pdo->query("SELECT COUNT(*) FROM casbin_rule WHERE ptype='p' AND v0='super_admin' AND v1='platform:system:overview'")->fetchColumn());
        self::assertSame(count(PlatformPolicyUpgrader::ASSET_MANAGER_POLICIES), (int) $this->pdo->query("SELECT COUNT(*) FROM casbin_rule WHERE ptype='p' AND v0='asset_manager'")->fetchColumn());
    }

    public function testUpgradesVersion120To150AndAddsMissingColumns(): void
    {
        $this->pdo->exec("INSERT INTO roles (name,description,is_system) VALUES ('asset_manager','Asset mgr',1)");
        $this->insertRule('p', ['asset_manager', 'assets:dashboard', 'view']);
        // Simulate a pre-1.3.0 assets table missing v1.3.0 & v1.4.0 schema elements.
        PlatformPolicyUpgrader::ensureAssetSchema($this->pdo);
        $this->pdo->exec('DROP TABLE business_audit_events');
        $this->pdo->exec('DROP TABLE asset_maintenance_records');
        $this->pdo->exec('DROP TABLE asset_custody_records');
        $this->pdo->exec('ALTER TABLE assets DROP COLUMN brand, DROP COLUMN supplier_name, DROP COLUMN depreciation_method');
        $this->pdo->exec('ALTER TABLE asset_requests DROP FOREIGN KEY fk_asset_requests_decided_by, DROP INDEX ix_asset_requests_decided_by, DROP COLUMN decided_by_user_id, DROP COLUMN decided_by_name, DROP COLUMN decision_note, DROP COLUMN final_date_ec, DROP COLUMN payload_json');
        $this->pdo->exec("UPDATE installation_state SET schema_version='1.2.0' WHERE id=1");

        $version = PlatformPolicyUpgrader::upgradeIfNeeded($this->pdo, '1.2.0');

        self::assertSame('1.13.0', $version);
        $cols = $this->pdo->query("SELECT COLUMN_NAME FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'assets'")->fetchAll(PDO::FETCH_COLUMN);
        self::assertContains('brand', $cols);
        self::assertContains('supplier_name', $cols);
        self::assertContains('depreciation_method', $cols);
        $reqCols = $this->pdo->query("SELECT COLUMN_NAME FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'asset_requests'")->fetchAll(PDO::FETCH_COLUMN);
        self::assertContains('decided_by_user_id', $reqCols);
        self::assertContains('decision_note', $reqCols);
        self::assertContains('final_date_ec', $reqCols);
        self::assertSame(count(PlatformPolicyUpgrader::ASSET_MANAGER_POLICIES), (int) $this->pdo->query("SELECT COUNT(*) FROM casbin_rule WHERE ptype='p' AND v0='asset_manager'")->fetchColumn());
    }

    public function testUpgradesVersion130To150WithoutRegrantingRevokedV130Policy(): void
    {
        $this->pdo->exec("INSERT INTO roles (name,description,is_system) VALUES ('asset_manager','Asset mgr',1)");
        $this->insertRule('p', ['asset_manager', 'assets:dashboard', 'view']);
        // Deliberately omit assets:register:view & export to verify v1.3.0->v1.5.0 does not re-grant revoked policies.
        PlatformPolicyUpgrader::ensureAssetSchema($this->pdo);
        $this->pdo->exec("UPDATE installation_state SET schema_version='1.3.0' WHERE id=1");

        $version = PlatformPolicyUpgrader::upgradeIfNeeded($this->pdo, '1.3.0');

        self::assertSame('1.13.0', $version);
        self::assertSame(0, (int) $this->pdo->query("SELECT COUNT(*) FROM casbin_rule WHERE ptype='p' AND v0='asset_manager' AND v1='assets:register' AND v2='export'")->fetchColumn());
        self::assertSame(0, (int) $this->pdo->query("SELECT COUNT(*) FROM casbin_rule WHERE ptype='p' AND v0='asset_manager' AND v1='assets:audit' AND v2='view'")->fetchColumn());
        // custody (3) + maintenance (5) + approvals (4) = 12 (decide replaced by approve/reject/cancel).
        self::assertSame(12, (int) $this->pdo->query("SELECT COUNT(*) FROM casbin_rule WHERE ptype='p' AND v0='asset_manager' AND v1 IN ('assets:custody','assets:maintenance','assets:approvals')")->fetchColumn());
    }

    public function testUpgradesVersion140To150RespectsRevokedDecideAndSeedsNewRoles(): void
    {
        $this->pdo->exec("INSERT INTO roles (name,description,is_system) VALUES ('asset_manager','Asset mgr',1)");
        // Grant maintenance:update and register:view, but omit approvals:decide (revoked by admin).
        $this->insertRule('p', ['asset_manager', 'assets:register', 'view']);
        $this->insertRule('p', ['asset_manager', 'assets:maintenance', 'update']);
        // Grant approvals:decide to custom 'staff' to verify non-SA role migration.
        $this->insertRule('p', ['staff', 'assets:approvals', 'decide']);
        PlatformPolicyUpgrader::ensureAssetSchema($this->pdo);
        $this->pdo->exec("UPDATE installation_state SET schema_version='1.4.0' WHERE id=1");

        $version = PlatformPolicyUpgrader::upgradeIfNeeded($this->pdo, '1.4.0');

        self::assertSame('1.13.0', $version);
        // asset_manager had decide revoked -> must NOT receive approve/reject/cancel, DOES receive audit:view + maintenance:{approve,cancel}.
        self::assertSame(0, (int) $this->pdo->query("SELECT COUNT(*) FROM casbin_rule WHERE ptype='p' AND v0='asset_manager' AND v1='assets:approvals'")->fetchColumn());
        self::assertSame(1, (int) $this->pdo->query("SELECT COUNT(*) FROM casbin_rule WHERE ptype='p' AND v0='asset_manager' AND v1='assets:audit' AND v2='view'")->fetchColumn());
        self::assertSame(2, (int) $this->pdo->query("SELECT COUNT(*) FROM casbin_rule WHERE ptype='p' AND v0='asset_manager' AND v1='assets:maintenance' AND v2 IN ('approve','cancel')")->fetchColumn());
        // staff had decide -> receives approve, reject, cancel; decide row removed.
        self::assertSame(3, (int) $this->pdo->query("SELECT COUNT(*) FROM casbin_rule WHERE ptype='p' AND v0='staff' AND v1='assets:approvals' AND v2 IN ('approve','reject','cancel')")->fetchColumn());
        self::assertSame(0, (int) $this->pdo->query("SELECT COUNT(*) FROM casbin_rule WHERE ptype='p' AND v1='assets:approvals' AND v2='decide'")->fetchColumn());
        // Newly added roles received defaults; finance_officer stays default-deny (0).
        self::assertSame(count(PermissionCatalog::defaultPoliciesForRole('auditor')), (int) $this->pdo->query("SELECT COUNT(*) FROM casbin_rule WHERE ptype='p' AND v0='auditor'")->fetchColumn());
        self::assertSame(0, (int) $this->pdo->query("SELECT COUNT(*) FROM casbin_rule WHERE ptype='p' AND v0='finance_officer'")->fetchColumn());
    }

    public function testUpgradesVersion150To160WithoutRegrantingRevokedAssetPolicy(): void
    {
        $this->pdo->exec("INSERT INTO roles (name,description,is_system) VALUES ('asset_manager','Asset mgr',1)");
        PlatformPolicyUpgrader::ensureAssetSchema($this->pdo);
        PlatformPolicyUpgrader::seedDefaultAssetSequences($this->pdo);
        PlatformPolicyUpgrader::applyV150RbacExpansion($this->pdo);
        // Simulate admin having revoked storekeeper's assets:custody:create on v1.5.0.
        $this->pdo->exec("DELETE FROM casbin_rule WHERE ptype='p' AND v0='storekeeper' AND v1='assets:custody' AND v2='create'");
        $this->pdo->exec("UPDATE installation_state SET schema_version='1.5.0' WHERE id=1");

        $version = PlatformPolicyUpgrader::upgradeIfNeeded($this->pdo, '1.5.0');

        self::assertSame('1.13.0', $version);
        self::assertSame(0, (int) $this->pdo->query("SELECT COUNT(*) FROM casbin_rule WHERE ptype='p' AND v0='storekeeper' AND v1='assets:custody' AND v2='create'")->fetchColumn());
        self::assertSame(count(PermissionCatalog::defaultPoliciesForRole('inventory_manager')), (int) $this->pdo->query("SELECT COUNT(*) FROM casbin_rule WHERE ptype='p' AND v0='inventory_manager'")->fetchColumn());
        self::assertSame(count(PermissionCatalog::defaultPoliciesForRole('procurement_officer')), (int) $this->pdo->query("SELECT COUNT(*) FROM casbin_rule WHERE ptype='p' AND v0='procurement_officer'")->fetchColumn());
        self::assertSame(0, (int) $this->pdo->query("SELECT COUNT(*) FROM casbin_rule WHERE ptype='p' AND v0='super_admin' AND v1 LIKE 'inventory:%'")->fetchColumn());
        self::assertSame(0, (int) $this->pdo->query("SELECT COUNT(*) FROM casbin_rule WHERE ptype='p' AND v0='finance_manager' AND v1 LIKE 'inventory:%'")->fetchColumn());
        self::assertSame(0, (int) $this->pdo->query("SELECT COUNT(*) FROM casbin_rule WHERE ptype='p' AND v0='super_admin' AND v1 LIKE 'procurement:%'")->fetchColumn());
        self::assertSame(0, (int) $this->pdo->query("SELECT COUNT(*) FROM casbin_rule WHERE ptype='p' AND v0='finance_manager' AND v1 LIKE 'procurement:%'")->fetchColumn());
    }

    public function testUpgradesVersion160To170WithoutRegrantingRevokedInventoryPolicy(): void
    {
        $this->pdo->exec("INSERT INTO roles (name,description,is_system) VALUES ('asset_manager','Asset mgr',1)");
        PlatformPolicyUpgrader::ensureAssetSchema($this->pdo);
        PlatformPolicyUpgrader::ensureInventorySchema($this->pdo);
        PlatformPolicyUpgrader::seedDefaultAssetSequences($this->pdo);
        PlatformPolicyUpgrader::applyV150RbacExpansion($this->pdo);
        PlatformPolicyUpgrader::applyV160InventoryExpansion($this->pdo);
        // Simulate admin having revoked storekeeper's inventory:items:edit on v1.6.0.
        $this->pdo->exec("DELETE FROM casbin_rule WHERE ptype='p' AND v0='storekeeper' AND v1='inventory:items' AND v2='edit'");
        $this->pdo->exec("UPDATE installation_state SET schema_version='1.6.0' WHERE id=1");

        $version = PlatformPolicyUpgrader::upgradeIfNeeded($this->pdo, '1.6.0');

        self::assertSame('1.13.0', $version);
        self::assertSame(0, (int) $this->pdo->query("SELECT COUNT(*) FROM casbin_rule WHERE ptype='p' AND v0='storekeeper' AND v1='inventory:items' AND v2='edit'")->fetchColumn());
        self::assertSame(25, (int) $this->pdo->query("SELECT COUNT(*) FROM casbin_rule WHERE ptype='p' AND v0='procurement_officer'")->fetchColumn());
        self::assertSame(21, (int) $this->pdo->query("SELECT COUNT(*) FROM casbin_rule WHERE ptype='p' AND v0='asset_manager' AND v1 LIKE 'procurement:%'")->fetchColumn());
        self::assertSame(0, (int) $this->pdo->query("SELECT COUNT(*) FROM casbin_rule WHERE ptype='p' AND v0='super_admin' AND v1 LIKE 'procurement:%'")->fetchColumn());
        self::assertSame(0, (int) $this->pdo->query("SELECT COUNT(*) FROM casbin_rule WHERE ptype='p' AND v0='finance_officer' AND v1 LIKE 'procurement:%'")->fetchColumn());
        $meta = json_decode(
            (string) $this->pdo->query("SELECT metadata FROM security_audit_events WHERE event_type='identity.schema.upgraded'")->fetchColumn(),
            true,
            512,
            JSON_THROW_ON_ERROR,
        );
        self::assertSame(['from' => '1.6.0', 'to' => '1.13.0', 'roles_added' => 0, 'policies_added' => 107], $meta);
    }

    public function testUpgradesVersion170To180AddsLocationHierarchyWithoutPolicyChanges(): void
    {
        $this->pdo->exec("INSERT INTO roles (name,description,is_system) VALUES ('asset_manager','Asset mgr',1)");
        PlatformPolicyUpgrader::ensureAssetSchema($this->pdo);
        PlatformPolicyUpgrader::ensureInventorySchema($this->pdo);
        PlatformPolicyUpgrader::ensureProcurementSchema($this->pdo);
        PlatformPolicyUpgrader::seedDefaultAssetSequences($this->pdo);
        PlatformPolicyUpgrader::applyV150RbacExpansion($this->pdo);
        PlatformPolicyUpgrader::applyV160InventoryExpansion($this->pdo);
        PlatformPolicyUpgrader::applyV170ProcurementExpansion($this->pdo);
        // Simulate a pre-1.8.0 asset_locations table without parent_id/parent_scope_id.
        $this->pdo->exec('ALTER TABLE asset_locations DROP FOREIGN KEY fk_asset_locations_parent, DROP INDEX uq_asset_locations_parent_name, DROP INDEX ix_asset_locations_parent, DROP COLUMN parent_scope_id, DROP COLUMN parent_id, ADD UNIQUE KEY uq_asset_locations_name (name)');
        $this->pdo->exec("INSERT INTO asset_locations (code, name, is_active) VALUES ('MAIN', 'Main Store', 1)");
        $this->pdo->exec("DELETE FROM casbin_rule WHERE ptype='p' AND v0='asset_manager' AND v1='assets:locations' AND v2='deactivate'");
        $this->pdo->exec("UPDATE installation_state SET schema_version='1.7.0' WHERE id=1");

        $version = PlatformPolicyUpgrader::upgradeIfNeeded($this->pdo, '1.7.0');

        self::assertSame('1.13.0', $version);
        $cols = $this->pdo->query("SELECT COLUMN_NAME FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'asset_locations'")->fetchAll(PDO::FETCH_COLUMN);
        self::assertContains('parent_id', $cols);
        self::assertContains('parent_scope_id', $cols);
        $indexes = $this->pdo->query("SELECT INDEX_NAME FROM INFORMATION_SCHEMA.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'asset_locations'")->fetchAll(PDO::FETCH_COLUMN);
        self::assertContains('uq_asset_locations_parent_name', $indexes);
        self::assertContains('ix_asset_locations_parent', $indexes);
        self::assertNotContains('uq_asset_locations_name', $indexes);
        // Existing row preserved as top-level root.
        $row = $this->pdo->query("SELECT parent_id, parent_scope_id FROM asset_locations WHERE code='MAIN'")->fetch(PDO::FETCH_ASSOC);
        self::assertNull($row['parent_id']);
        self::assertSame(0, (int) $row['parent_scope_id']);
        // Revoked policy not re-granted; audit records 0/0.
        self::assertSame(0, (int) $this->pdo->query("SELECT COUNT(*) FROM casbin_rule WHERE ptype='p' AND v0='asset_manager' AND v1='assets:locations' AND v2='deactivate'")->fetchColumn());
        $meta = json_decode(
            (string) $this->pdo->query("SELECT metadata FROM security_audit_events WHERE event_type='identity.schema.upgraded'")->fetchColumn(),
            true,
            512,
            JSON_THROW_ON_ERROR,
        );
        self::assertSame(['from' => '1.7.0', 'to' => '1.13.0', 'roles_added' => 0, 'policies_added' => 24], $meta);
    }

    public function testUpgradesVersion180To190AddsDocumentsModuleWithoutRegrantingRevokedPolicies(): void
    {
        $this->pdo->exec("INSERT INTO roles (name,description,is_system) VALUES ('asset_manager','Asset mgr',1)");
        PlatformPolicyUpgrader::ensureAssetSchema($this->pdo);
        PlatformPolicyUpgrader::ensureAssetV180Columns($this->pdo);
        PlatformPolicyUpgrader::ensureInventorySchema($this->pdo);
        PlatformPolicyUpgrader::ensureProcurementSchema($this->pdo);
        PlatformPolicyUpgrader::seedDefaultAssetSequences($this->pdo);
        PlatformPolicyUpgrader::applyV150RbacExpansion($this->pdo);
        PlatformPolicyUpgrader::applyV160InventoryExpansion($this->pdo);
        PlatformPolicyUpgrader::applyV170ProcurementExpansion($this->pdo);
        $this->pdo->exec("DELETE FROM asset_sequences WHERE series_key='DOC'");
        $this->pdo->exec("DELETE FROM casbin_rule WHERE ptype='p' AND v0='asset_manager' AND v1='assets:locations' AND v2='deactivate'");
        $this->pdo->exec("UPDATE installation_state SET schema_version='1.8.0' WHERE id=1");

        $version = PlatformPolicyUpgrader::upgradeIfNeeded($this->pdo, '1.8.0');

        self::assertSame('1.13.0', $version);
        self::assertSame(0, (int) $this->pdo->query('SELECT COUNT(*) FROM documents')->fetchColumn());
        self::assertSame(1, (int) $this->pdo->query("SELECT next_number FROM asset_sequences WHERE series_key='DOC'")->fetchColumn());
        self::assertSame(0, (int) $this->pdo->query("SELECT COUNT(*) FROM casbin_rule WHERE ptype='p' AND v0='asset_manager' AND v1='assets:locations' AND v2='deactivate'")->fetchColumn());
        self::assertSame(3, (int) $this->pdo->query("SELECT COUNT(*) FROM casbin_rule WHERE ptype='p' AND v0='asset_manager' AND v1='documents:files'")->fetchColumn());
        self::assertSame(1, (int) $this->pdo->query("SELECT COUNT(*) FROM casbin_rule WHERE ptype='p' AND v0='auditor' AND v1='documents:files'")->fetchColumn());
        self::assertSame(0, (int) $this->pdo->query("SELECT COUNT(*) FROM casbin_rule WHERE ptype='p' AND v0='super_admin' AND v1='documents:files'")->fetchColumn());
        self::assertSame(0, (int) $this->pdo->query("SELECT COUNT(*) FROM casbin_rule WHERE ptype='p' AND v0='finance_manager' AND v1='documents:files'")->fetchColumn());
        $meta = json_decode(
            (string) $this->pdo->query("SELECT metadata FROM security_audit_events WHERE event_type='identity.schema.upgraded'")->fetchColumn(),
            true,
            512,
            JSON_THROW_ON_ERROR,
        );
        self::assertSame(['from' => '1.8.0', 'to' => '1.13.0', 'roles_added' => 0, 'policies_added' => 24], $meta);
    }

    public function testUpgradesVersion190To1100AddsSettingsTableAndPolicies(): void
    {
        PlatformPolicyUpgrader::upgradeIfNeeded($this->pdo, '1.0.0');
        $this->pdo->exec('DROP TABLE platform_settings');
        $this->pdo->exec("DELETE FROM casbin_rule WHERE ptype='p' AND v1='assets:settings'");
        $this->pdo->exec("DELETE FROM casbin_rule WHERE ptype='p' AND v1='assets:numbering' AND v2='edit'");
        $this->pdo->exec("DELETE FROM casbin_rule WHERE ptype='p' AND v0='asset_manager' AND v1='assets:dashboard'");
        $this->pdo->exec("UPDATE installation_state SET schema_version='1.9.0' WHERE id=1");

        $version = PlatformPolicyUpgrader::upgradeIfNeeded($this->pdo, '1.9.0');

        self::assertSame('1.13.0', $version);
        self::assertSame(0, (int) $this->pdo->query('SELECT COUNT(*) FROM platform_settings')->fetchColumn());
        self::assertSame(2, (int) $this->pdo->query("SELECT COUNT(*) FROM casbin_rule WHERE ptype='p' AND v0='asset_manager' AND v1='assets:settings'")->fetchColumn());
        self::assertSame(1, (int) $this->pdo->query("SELECT COUNT(*) FROM casbin_rule WHERE ptype='p' AND v0='auditor' AND v1='assets:settings'")->fetchColumn());
        self::assertSame(1, (int) $this->pdo->query("SELECT COUNT(*) FROM casbin_rule WHERE ptype='p' AND v0='inventory_manager' AND v1='assets:settings'")->fetchColumn());
        self::assertSame(0, (int) $this->pdo->query("SELECT COUNT(*) FROM casbin_rule WHERE ptype='p' AND v0='storekeeper' AND v1='assets:settings'")->fetchColumn());
        self::assertSame(0, (int) $this->pdo->query("SELECT COUNT(*) FROM casbin_rule WHERE ptype='p' AND v0='procurement_officer' AND v1='assets:settings'")->fetchColumn());
        self::assertSame(0, (int) $this->pdo->query("SELECT COUNT(*) FROM casbin_rule WHERE ptype='p' AND v0='super_admin' AND v1='assets:settings'")->fetchColumn());
        self::assertSame(0, (int) $this->pdo->query("SELECT COUNT(*) FROM casbin_rule WHERE ptype='p' AND v0='finance_manager' AND v1='assets:settings'")->fetchColumn());
        self::assertSame(0, (int) $this->pdo->query("SELECT COUNT(*) FROM casbin_rule WHERE ptype='p' AND v0='asset_manager' AND v1='assets:dashboard'")->fetchColumn());
        $meta = json_decode(
            (string) $this->pdo->query("SELECT metadata FROM security_audit_events WHERE event_type='identity.schema.upgraded' ORDER BY id DESC LIMIT 1")->fetchColumn(),
            true,
            512,
            JSON_THROW_ON_ERROR,
        );
        self::assertSame(['from' => '1.9.0', 'to' => '1.13.0', 'roles_added' => 0, 'policies_added' => 7], $meta);
    }


    public function testUpgradesVersion1100To1110AddsNumberingEditOnlyToAssetManager(): void
    {
        PlatformPolicyUpgrader::upgradeIfNeeded($this->pdo, '1.0.0');
        $this->pdo->exec("DELETE FROM casbin_rule WHERE ptype='p' AND v1='assets:numbering' AND v2='edit'");
        $this->pdo->exec("DELETE FROM casbin_rule WHERE ptype='p' AND v0='asset_manager' AND v1='assets:dashboard'");
        $this->pdo->exec("UPDATE installation_state SET schema_version='1.10.0' WHERE id=1");

        $version = PlatformPolicyUpgrader::upgradeIfNeeded($this->pdo, '1.10.0');

        self::assertSame('1.13.0', $version);
        self::assertSame(1, (int) $this->pdo->query("SELECT COUNT(*) FROM casbin_rule WHERE ptype='p' AND v0='asset_manager' AND v1='assets:numbering' AND v2='edit'")->fetchColumn());
        self::assertSame(0, (int) $this->pdo->query("SELECT COUNT(*) FROM casbin_rule WHERE ptype='p' AND v0='auditor' AND v1='assets:numbering' AND v2='edit'")->fetchColumn());
        self::assertSame(0, (int) $this->pdo->query("SELECT COUNT(*) FROM casbin_rule WHERE ptype='p' AND v0='procurement_officer' AND v1='assets:numbering' AND v2='edit'")->fetchColumn());
        self::assertSame(0, (int) $this->pdo->query("SELECT COUNT(*) FROM casbin_rule WHERE ptype='p' AND v0='super_admin' AND v1='assets:numbering'")->fetchColumn());
        self::assertSame(0, (int) $this->pdo->query("SELECT COUNT(*) FROM casbin_rule WHERE ptype='p' AND v0='finance_manager' AND v1='assets:numbering'")->fetchColumn());
        self::assertSame(0, (int) $this->pdo->query("SELECT COUNT(*) FROM casbin_rule WHERE ptype='p' AND v0='asset_manager' AND v1='assets:dashboard'")->fetchColumn());
        $meta = json_decode(
            (string) $this->pdo->query("SELECT metadata FROM security_audit_events WHERE event_type='identity.schema.upgraded' ORDER BY id DESC LIMIT 1")->fetchColumn(),
            true,
            512,
            JSON_THROW_ON_ERROR,
        );
        self::assertSame(['from' => '1.10.0', 'to' => '1.13.0', 'roles_added' => 0, 'policies_added' => 1], $meta);
    }

    public function testUpgradesVersion1110To1120CreatesSearchIndexTablesWithZeroNewPolicies(): void
    {
        PlatformPolicyUpgrader::upgradeIfNeeded($this->pdo, '1.0.0');
        $this->pdo->exec('DROP TABLE search_documents');
        $this->pdo->exec('DROP TABLE search_index_state');
        $this->pdo->exec("DELETE FROM casbin_rule WHERE ptype='p' AND v0='asset_manager' AND v1='assets:dashboard'");
        $this->pdo->exec("UPDATE installation_state SET schema_version='1.11.0' WHERE id=1");

        $version = PlatformPolicyUpgrader::upgradeIfNeeded($this->pdo, '1.11.0');
        self::assertSame('1.13.0', $version);
        self::assertSame(0, (int) $this->pdo->query('SELECT COUNT(*) FROM search_documents')->fetchColumn());
        self::assertSame(0, (int) $this->pdo->query('SELECT COUNT(*) FROM search_index_state')->fetchColumn());
        self::assertSame(0, (int) $this->pdo->query("SELECT COUNT(*) FROM casbin_rule WHERE ptype='p' AND v0='asset_manager' AND v1='assets:dashboard'")->fetchColumn());
        $meta = json_decode(
            (string) $this->pdo->query("SELECT metadata FROM security_audit_events WHERE event_type='identity.schema.upgraded' ORDER BY id DESC LIMIT 1")->fetchColumn(),
            true,
            512,
            JSON_THROW_ON_ERROR,
        );
        self::assertSame(['from' => '1.11.0', 'to' => '1.13.0', 'roles_added' => 0, 'policies_added' => 0], $meta);
    }

    public function testUpgradesVersion1120To1130CreatesJobAndNotificationTables(): void
    {
        $this->pdo->exec("UPDATE installation_state SET schema_version='1.12.0' WHERE id=1");
        $this->pdo->exec('DROP TABLE IF EXISTS user_notifications');
        $this->pdo->exec('DROP TABLE IF EXISTS platform_jobs');

        $version = PlatformPolicyUpgrader::upgradeIfNeeded($this->pdo, '1.12.0');

        self::assertSame('1.13.0', $version);
        self::assertSame('1.13.0', $this->pdo->query('SELECT schema_version FROM installation_state WHERE id=1')->fetchColumn());
        self::assertSame(1, (int)$this->pdo->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name='platform_jobs'")->fetchColumn());
        self::assertSame(1, (int)$this->pdo->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name='user_notifications'")->fetchColumn());
    }

    public function testDoesNotRegrantPolicyOnceSchemaIsAlready190(): void
    {
        PlatformPolicyUpgrader::upgradeIfNeeded($this->pdo, '1.0.0');
        $this->pdo->exec("DELETE FROM casbin_rule WHERE ptype='p' AND v0='asset_manager' AND v1='assets:dashboard'");

        $version = PlatformPolicyUpgrader::upgradeIfNeeded($this->pdo, '1.13.0');

        self::assertSame('1.13.0', $version);
        self::assertSame(0, (int) $this->pdo->query("SELECT COUNT(*) FROM casbin_rule WHERE ptype='p' AND v0='asset_manager' AND v1='assets:dashboard'")->fetchColumn());
        self::assertSame(1, (int) $this->pdo->query("SELECT COUNT(*) FROM security_audit_events WHERE event_type='identity.schema.upgraded'")->fetchColumn());
    }

    public function testIdempotentWhenOverviewPolicyAlreadyExistsOn100(): void
    {
        $this->insertRule('p', ['super_admin', 'platform:system:overview', 'view']);

        $version = PlatformPolicyUpgrader::upgradeIfNeeded($this->pdo, '1.0.0');

        self::assertSame('1.13.0', $version);
        self::assertSame(1, (int) $this->pdo->query("SELECT COUNT(*) FROM casbin_rule WHERE ptype='p' AND v0='super_admin' AND v1='platform:system:overview'")->fetchColumn());
        $meta = json_decode(
            (string) $this->pdo->query("SELECT metadata FROM security_audit_events WHERE event_type='identity.schema.upgraded'")->fetchColumn(),
            true,
            512,
            JSON_THROW_ON_ERROR,
        );
        $expectedAssetInvPolicies = count(PermissionCatalog::v160InventoryPoliciesByRole()['asset_manager'] ?? []);
        $expectedAssetProcPolicies = count(PermissionCatalog::v170ProcurementPoliciesByRole()['asset_manager'] ?? []);
        $expectedAssetDocPolicies = count(PermissionCatalog::v190DocumentPoliciesByRole()['asset_manager'] ?? []);
        $expectedAssetSettingsPolicies = count(PermissionCatalog::v1100SettingsPoliciesByRole()['asset_manager'] ?? []);
        $expectedAssetNumberingPolicies = count(PermissionCatalog::v1110NumberingPoliciesByRole()['asset_manager'] ?? []);
        $expectedAssetInserts = 1 + count(PlatformPolicyUpgrader::ASSET_MANAGER_V130_POLICIES) + count(PlatformPolicyUpgrader::ASSET_MANAGER_V140_POLICIES) + 6 + $expectedAssetInvPolicies + $expectedAssetProcPolicies + $expectedAssetDocPolicies + $expectedAssetSettingsPolicies + $expectedAssetNumberingPolicies;
        self::assertSame($expectedAssetInserts + $this->v150AddedRolePolicyCount(), $meta['policies_added']);
    }

    public function testSkipsSuperAdminPolicyInsertWhenSuperAdminRoleIsAbsent(): void
    {
        $this->pdo->exec("DELETE FROM roles WHERE name='super_admin'");

        $version = PlatformPolicyUpgrader::upgradeIfNeeded($this->pdo, '1.0.0');

        // Assert upgrade when super_admin role is absent (1.0.0 -> 1.9.0).
        self::assertSame('1.13.0', $version);
        self::assertSame(0, (int) $this->pdo->query("SELECT COUNT(*) FROM casbin_rule WHERE ptype='p' AND v1='platform:system:overview'")->fetchColumn());
        self::assertSame(count(PlatformPolicyUpgrader::ASSET_MANAGER_POLICIES), (int) $this->pdo->query("SELECT COUNT(*) FROM casbin_rule WHERE ptype='p' AND v0='asset_manager'")->fetchColumn());
    }

    private function v150AddedRolePolicyCount(): int
    {
        $total = 0;
        foreach (PermissionCatalog::v150AddedRoleNames() as $role) {
            $total += count(PermissionCatalog::defaultPoliciesForRole($role));
        }
        return $total;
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
