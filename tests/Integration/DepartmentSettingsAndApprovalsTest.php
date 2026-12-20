<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Modules\Assets\Application\UseCases\DecideApprovalUseCase;
use App\Modules\Assets\Application\UseCases\ManageCustodyUseCase;
use App\Modules\Assets\Application\UseCases\ManageMaintenanceUseCase;
use App\Modules\Assets\Domain\AssetValidationException;
use App\Modules\Assets\Infrastructure\Persistence\AssetDashboardReadModel;
use App\Modules\Assets\Infrastructure\Repositories\AssetApprovalRepository;
use App\Modules\Assets\Infrastructure\Repositories\AssetLocationRepository;
use App\Modules\Assets\Infrastructure\Repositories\AssetMaintenanceRepository;
use App\Modules\Assets\Presentation\Web\AssetWorkspaceContext;
use App\Platform\Access\PlatformPolicyUpgrader;
use App\Platform\Audit\BusinessAuditWriter;
use App\Platform\Numbering\SequenceNumberGenerator;
use App\Platform\Settings\Application\SaveDepartmentSettingsUseCase;
use App\Platform\Settings\Application\SaveOrganizationIdentityUseCase;
use App\Platform\Settings\Domain\DepartmentSettingsCatalog;
use App\Platform\Settings\Infrastructure\PlatformSettingsRepository;
use PDO;
use PHPUnit\Framework\TestCase;

final class DepartmentSettingsAndApprovalsTest extends TestCase
{
    private ?PDO $pdo = null;
    private int $actorId = 0;
    private int $approverId = 0;
    private int $locAId = 0;
    private int $locBId = 0;
    private int $assetId = 0;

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

        $this->dropAll();
        $this->loadSchema('identity.sql');
        PlatformPolicyUpgrader::ensureAssetSchema($this->pdo);
        PlatformPolicyUpgrader::ensureInventorySchema($this->pdo);
        PlatformPolicyUpgrader::ensureProcurementSchema($this->pdo);
        PlatformPolicyUpgrader::seedDefaultAssetSequences($this->pdo);

        $hash = password_hash('SecretPassword123!', PASSWORD_DEFAULT);
        $this->pdo->exec("INSERT INTO users (username,username_normalized,display_name,password_hash,status) VALUES ('am_set','am_set','Asset Manager','{$hash}','active')");
        $this->actorId = (int) $this->pdo->lastInsertId();
        $this->pdo->exec("INSERT INTO users (username,username_normalized,display_name,password_hash,status) VALUES ('dh_set','dh_set','Dept Head','{$hash}','active')");
        $this->approverId = (int) $this->pdo->lastInsertId();

        $this->pdo->exec("INSERT INTO asset_categories (code,name,is_active) VALUES ('IT','IT Equipment',1)");
        $catId = (int) $this->pdo->lastInsertId();
        $this->pdo->exec("INSERT INTO asset_locations (code,name,is_active) VALUES ('LOC-A','HQ Store',1)");
        $this->locAId = (int) $this->pdo->lastInsertId();
        $this->pdo->exec("INSERT INTO asset_locations (code,name,is_active) VALUES ('LOC-B','Branch Office',1)");
        $this->locBId = (int) $this->pdo->lastInsertId();

        $this->pdo->exec(
            "INSERT INTO assets (
                asset_number, name, category_id, location_id, custodian_name, status,
                acquisition_date_ec, acquisition_year, acquisition_month, acquisition_day,
                acquisition_cost_cents, useful_life_months, condition_label, created_by
             ) VALUES (
                'AST-000001', 'ThinkPad X1', {$catId}, {$this->locAId}, 'Abebe Kebede', 'in_service',
                '01/01/2019', 2019, 1, 1,
                1500000, 60, 'Good', {$this->actorId}
             )"
        );
        $this->assetId = (int) $this->pdo->lastInsertId();
    }

    protected function tearDown(): void
    {
        if ($this->pdo instanceof PDO) {
            $this->dropAll();
        }
    }

    public function testRepositoryDegradesToDefaultsWhenTableMissingThenPersistsDiffOnlyWithAudit(): void
    {
        assert($this->pdo instanceof PDO);
        $repo = new PlatformSettingsRepository($this->pdo);
        $defaults = $repo->load();
        self::assertFalse($defaults->requireTransferApproval());
        self::assertSame(60, $defaults->defaultUsefulLifeMonths());

        PlatformPolicyUpgrader::ensureSettingsSchema($this->pdo);
        $useCase = new SaveDepartmentSettingsUseCase($this->pdo, $repo, new BusinessAuditWriter($this->pdo));

        $ignoredIdentity = $useCase->save(['org_name' => 'Unauthorized Name', 'org_email' => 'invalid', 'default_condition' => 'Good', 'default_useful_life_months' => '60', 'default_depreciation_method' => 'straight_line'], $this->actorId, 'Asset Manager');
        self::assertTrue($ignoredIdentity['ok']);
        self::assertSame([], $ignoredIdentity['changed']);
        self::assertSame(0, (int) $this->pdo->query('SELECT COUNT(*) FROM platform_settings')->fetchColumn());

        $payload = [
            'org_name' => 'Qidus Enterprise',
            'org_department_name' => 'Asset Operations',
            'org_address' => '',
            'org_phone' => '',
            'org_email' => '',
            'require_transfer_approval' => '1',
            'default_maintenance_approval' => '0',
            'enforce_maintenance_approval' => '1',
            'default_condition' => 'Fair',
            'default_useful_life_months' => '72',
            'default_depreciation_method' => 'straight_line',
            'low_stock_alert_enabled' => '1',
        ];
        $res = $useCase->save($payload, $this->actorId, 'Asset Manager');
        self::assertTrue($res['ok']);
        self::assertNotContains(DepartmentSettingsCatalog::KEY_ORG_NAME, $res['changed']);
        self::assertContains(DepartmentSettingsCatalog::KEY_REQUIRE_TRANSFER_APPROVAL, $res['changed']);
        self::assertContains(DepartmentSettingsCatalog::KEY_ENFORCE_MAINTENANCE_APPROVAL, $res['changed']);
        self::assertNotContains(DepartmentSettingsCatalog::KEY_LOW_STOCK_ALERT_ENABLED, $res['changed']);

        // Identical save writes zero additional audit events.
        $res2 = $useCase->save($payload, $this->actorId, 'Asset Manager');
        self::assertTrue($res2['ok']);
        self::assertSame([], $res2['changed']);
        self::assertSame(1, (int) $this->pdo->query("SELECT COUNT(*) FROM business_audit_events WHERE operation = 'settings.updated' AND entity_type = 'setting'")->fetchColumn());

        $this->pdo->exec("INSERT INTO roles (name, description, is_system) VALUES ('super_admin', 'Super Administrator', 1)");
        $superAdminRoleId = (int) $this->pdo->lastInsertId();
        $this->pdo->exec("INSERT INTO user_roles (user_id, role_id) VALUES ({$this->approverId}, {$superAdminRoleId})");
        $identityUseCase = new SaveOrganizationIdentityUseCase($this->pdo, $repo, new BusinessAuditWriter($this->pdo));
        $identity = [
            'org_name' => 'Example University',
            'org_department_name' => 'Asset & Property Office',
            'org_address' => 'Addis Ababa',
            'org_phone' => '+251 11 555 0100',
            'org_email' => 'assets@example.edu',
        ];
        $identityResult = $identityUseCase->save($identity, $this->approverId, 'Super Administrator');
        self::assertTrue($identityResult['ok']);
        self::assertContains(DepartmentSettingsCatalog::KEY_ORG_NAME, $identityResult['changed']);
        self::assertSame([], $identityUseCase->save($identity, $this->approverId, 'Super Administrator')['changed']);

        // An operational-settings save cannot overwrite Super Administrator identity values.
        $useCase->save(array_replace($payload, ['org_name' => 'Unauthorized overwrite']), $this->actorId, 'Asset Manager');
        self::assertSame(1, (int) $this->pdo->query("SELECT COUNT(*) FROM business_audit_events WHERE operation = 'settings.updated' AND entity_type = 'setting'")->fetchColumn());
        self::assertSame(1, (int) $this->pdo->query("SELECT COUNT(*) FROM business_audit_events WHERE operation = 'organization_identity.updated' AND entity_type = 'organization_identity'")->fetchColumn());

        $loaded = $repo->load();
        self::assertSame('Example University', $loaded->orgName());
        self::assertSame('Asset & Property Office', $loaded->departmentName());
        self::assertTrue($loaded->requireTransferApproval());
        self::assertTrue($loaded->defaultMaintenanceApproval());
        self::assertTrue($loaded->enforceMaintenanceApproval());
        self::assertSame('Fair', $loaded->defaultCondition());
        self::assertSame(72, $loaded->defaultUsefulLifeMonths());
    }

    public function testTransferApprovalPolicyAndMaintenanceEnforcement(): void
    {
        assert($this->pdo instanceof PDO);
        PlatformPolicyUpgrader::ensureSettingsSchema($this->pdo);
        $repo = new PlatformSettingsRepository($this->pdo);
        $audit = new BusinessAuditWriter($this->pdo);
        $seq = new SequenceNumberGenerator($this->pdo);
        $locs = new AssetLocationRepository($this->pdo);
        $custodyUc = new ManageCustodyUseCase($this->pdo, $locs, $seq, $audit, $repo);
        $decideUc = new DecideApprovalUseCase($this->pdo, $audit);

        // Default OFF: transfer applies immediately.
        $imm = $custodyUc->recordMovement([
            'action_type' => 'transfer',
            'asset_id' => $this->assetId,
            'to_custodian_name' => 'Hana Tesfaye',
            'to_location_id' => $this->locAId,
            'handover_date_ec' => '05/01/2019',
            'condition_label' => 'Good',
            'reason' => 'Desk swap',
        ], $this->actorId, 'Asset Manager');
        self::assertArrayNotHasKey('pending_approval', $imm);
        self::assertSame('Hana Tesfaye', $this->pdo->query("SELECT custodian_name FROM assets WHERE id = {$this->assetId}")->fetchColumn());

        // Turn ON transfer approval + enforced maintenance approval.
        $saveUc = new SaveDepartmentSettingsUseCase($this->pdo, $repo, $audit);
        $saveUc->save([
            'require_transfer_approval' => '1',
            'default_maintenance_approval' => '0',
            'enforce_maintenance_approval' => '1',
            'default_condition' => 'Good',
            'default_useful_life_months' => '60',
            'default_depreciation_method' => 'straight_line',
            'low_stock_alert_enabled' => '1',
        ], $this->actorId, 'Asset Manager');

        $queued = $custodyUc->recordMovement([
            'action_type' => 'transfer',
            'asset_id' => $this->assetId,
            'to_custodian_name' => 'Dawit Bekele',
            'to_location_id' => $this->locBId,
            'handover_date_ec' => '06/01/2019',
            'condition_label' => 'Fair',
            'reason' => 'Branch relocation',
        ], $this->actorId, 'Asset Manager');
        self::assertTrue($queued['pending_approval'] ?? false);
        // Asset must NOT move while pending.
        self::assertSame('Hana Tesfaye', $this->pdo->query("SELECT custodian_name FROM assets WHERE id = {$this->assetId}")->fetchColumn());
        self::assertSame($this->locAId, (int) $this->pdo->query("SELECT location_id FROM assets WHERE id = {$this->assetId}")->fetchColumn());

        // Duplicate pending transfer for the same asset is blocked.
        try {
            $custodyUc->recordMovement([
                'action_type' => 'transfer',
                'asset_id' => $this->assetId,
                'to_custodian_name' => 'Other User',
                'to_location_id' => $this->locBId,
                'handover_date_ec' => '07/01/2019',
                'condition_label' => 'Good',
                'reason' => 'Duplicate',
            ], $this->actorId, 'Asset Manager');
            self::fail('Expected duplicate pending transfer to throw AssetValidationException.');
        } catch (AssetValidationException $e) {
            self::assertStringContainsString($queued['reference_code'], $e->firstError());
        }

        // Approving executes transfer atomically and closes prior custody record.
        $decideUc->decide($queued['id'], 'approve', 'Approved for branch', null, $this->approverId, 'Dept Head');
        self::assertSame('Dawit Bekele', $this->pdo->query("SELECT custodian_name FROM assets WHERE id = {$this->assetId}")->fetchColumn());
        self::assertSame($this->locBId, (int) $this->pdo->query("SELECT location_id FROM assets WHERE id = {$this->assetId}")->fetchColumn());
        self::assertSame(1, (int) $this->pdo->query("SELECT COUNT(*) FROM asset_custody_records WHERE asset_id = {$this->assetId} AND is_current = 1")->fetchColumn());
        self::assertSame(2, (int) $this->pdo->query("SELECT COUNT(*) FROM asset_custody_records WHERE asset_id = {$this->assetId}")->fetchColumn());

        // Enforced maintenance approval overrides omitted request_approval flag.
        $mntUc = new ManageMaintenanceUseCase($this->pdo, new AssetMaintenanceRepository($this->pdo), $seq, $audit, $repo);
        $mnt = $mntUc->create([
            'asset_id' => $this->assetId,
            'title' => 'Cooling fan noise',
            'problem_description' => 'Loud fan rattle during normal startup and operation.',
            'priority' => 'high',
            'reported_date_ec' => '08/01/2019',
            // intentionally omit request_approval
        ], $this->actorId, 'Asset Manager');
        self::assertSame(1, (int) $this->pdo->query("SELECT COUNT(*) FROM asset_requests WHERE request_type = 'maintenance' AND reference_code = " . $this->pdo->quote($mnt['reference_code']) . " AND status = 'pending'")->fetchColumn());
    }

    public function testUnifiedApprovalsCountsAvoidDoubleCountingAndRespectPermissions(): void
    {
        assert($this->pdo instanceof PDO);
        // 1 pending asset disposal
        $this->pdo->exec("INSERT INTO asset_requests (request_type,reference_code,asset_id,title,status,requested_by_user_id,requested_by_name,submitted_at) VALUES ('disposal','DSP-000001',{$this->assetId},'Dispose old','pending',{$this->actorId},'Asset Manager',UTC_TIMESTAMP(6))");
        // 1 mirrored submitted PR (exists in BOTH procurement_requests AND asset_requests)
        $this->pdo->exec("INSERT INTO procurement_requests (request_number,title,requesting_department,priority,status,request_date_ec,request_year,request_month,request_day,reason,estimated_total_cents,requested_by_user_id,requested_by_name,submitted_at) VALUES ('PR-000001','Mirrored PR','IT','medium','submitted','01/01/2019',2019,1,1,'Need',10000,{$this->actorId},'Asset Manager',UTC_TIMESTAMP(6))");
        $this->pdo->exec("INSERT INTO asset_requests (request_type,reference_code,title,status,requested_by_user_id,requested_by_name,submitted_at) VALUES ('purchase','PR-000001','Mirrored PR','pending',{$this->actorId},'Asset Manager',UTC_TIMESTAMP(6))");
        // 1 unmirrored submitted PR (legacy/direct)
        $this->pdo->exec("INSERT INTO procurement_requests (request_number,title,requesting_department,priority,status,request_date_ec,request_year,request_month,request_day,reason,estimated_total_cents,requested_by_user_id,requested_by_name,submitted_at) VALUES ('PR-000002','Unmirrored PR','Ops','high','submitted','02/01/2019',2019,1,2,'Need',20000,{$this->actorId},'Asset Manager',UTC_TIMESTAMP(6))");
        // 1 pending inventory adjustment + 1 submitted stocktake + 1 out-of-stock item + 1 low-stock item
        $this->pdo->exec("INSERT INTO inventory_categories (code,name,is_active) VALUES ('ST','Stationery',1)");
        $icId = (int) $this->pdo->lastInsertId();
        $this->pdo->exec("INSERT INTO inventory_items (item_code,sku,name,category_id,item_type,base_unit,min_stock_qty,is_active) VALUES ('ITM-000001','SKU-1','Paper',{$icId},'consumable','pcs',10,1)");
        $item1 = (int) $this->pdo->lastInsertId();
        $this->pdo->exec("INSERT INTO inventory_items (item_code,sku,name,category_id,item_type,base_unit,min_stock_qty,is_active) VALUES ('ITM-000002','SKU-2','Toner',{$icId},'consumable','pcs',5,1)");
        $item2 = (int) $this->pdo->lastInsertId();
        $this->pdo->exec("INSERT INTO inventory_stock_balances (item_id,location_id,on_hand_qty,issued_qty) VALUES ({$item1},{$this->locAId},4.000,0.000)");
        // item2 has 0 balance -> out of stock
        $this->pdo->exec("INSERT INTO inventory_adjustments (reference_code,item_id,location_id,direction,entered_qty,entered_unit,base_qty,reason_code,explanation,status,adjustment_date_ec,adjustment_year,adjustment_month,adjustment_day,requested_by_user_id,requested_by_name,submitted_at) VALUES ('ADJ-000001',{$item1},{$this->locAId},'decrease',1,'pcs',1,'damage','Damaged','pending','02/01/2019',2019,1,2,{$this->actorId},'Asset Manager',UTC_TIMESTAMP(6))");
        $this->pdo->exec("INSERT INTO inventory_stocktakes (reference_code,location_id,title,count_date_ec,count_year,count_month,count_day,status,created_by_user_id,created_by_name,submitted_at) VALUES ('STK-000001',{$this->locAId},'Q1 Count','03/01/2019',2019,1,3,'submitted',{$this->actorId},'Asset Manager',UTC_TIMESTAMP(6))");

        $storekeeper = static fn (string $r, string $a): bool => $a === 'view' && str_starts_with($r, 'inventory:');
        self::assertFalse(AssetWorkspaceContext::canAccessApprovals($storekeeper));
        self::assertSame(0, AssetWorkspaceContext::unifiedPendingApprovalsCount($this->pdo, $storekeeper));

        $invMgr = static fn (string $r, string $a): bool => in_array($r, ['inventory:adjustments', 'inventory:stocktakes'], true) && in_array($a, ['view', 'approve'], true);
        self::assertTrue(AssetWorkspaceContext::canAccessApprovals($invMgr));
        self::assertSame(2, AssetWorkspaceContext::unifiedPendingApprovalsCount($this->pdo, $invMgr));

        $assetMgr = static fn (string $r, string $a): bool => true;
        // 2 asset_requests (DSP-1 + mirrored PR-1) + 1 adj + 1 stk + 1 unmirrored PR-2 = 5 (NOT 6!)
        self::assertSame(5, AssetWorkspaceContext::unifiedPendingApprovalsCount($this->pdo, $assetMgr));

        $repo = new AssetApprovalRepository($this->pdo);
        $cross = $repo->listPendingCrossModule(true, true, true, true);
        self::assertSame(1, $cross['adjustments_count']);
        self::assertSame(1, $cross['stocktakes_count']);
        self::assertSame(1, $cross['procurement_count']);
        self::assertSame('PR-000002', $cross['procurement'][0]['request_number']);

        // Dashboard read model respects inventory option toggles.
        $rm = new AssetDashboardReadModel($this->pdo);
        $snapOn = $rm->collect(null, null, [
            'include_inventory_adjustments' => true,
            'include_inventory_stocktakes' => true,
            'include_low_stock' => true,
        ]);
        self::assertSame(2, $snapOn->pendingInventoryCount);
        self::assertSame(1, $snapOn->outOfStockCount);
        self::assertSame(1, $snapOn->lowStockCount);
        self::assertNotEmpty(array_filter($snapOn->attentionItems, static fn (array $it): bool => str_contains($it['title'], 'out of stock')));

        $snapOff = $rm->collect(null, null, ['include_low_stock' => false]);
        self::assertSame(0, $snapOff->pendingInventoryCount);
        self::assertSame(0, $snapOff->outOfStockCount);
        self::assertSame(0, $snapOff->lowStockCount);
    }

    private function loadSchema(string $file): void
    {
        assert($this->pdo instanceof PDO);
        $sql = preg_replace('/^\s*--.*$/m', '', (string) file_get_contents(dirname(__DIR__, 2) . '/database/schema/' . $file));
        foreach (preg_split('/;\s*(?:\r?\n|$)/', (string) $sql, -1, PREG_SPLIT_NO_EMPTY) as $stmt) {
            if (trim($stmt) !== '') {
                $this->pdo->exec(trim($stmt));
            }
        }
    }

    private function dropAll(): void
    {
        assert($this->pdo instanceof PDO);
        $this->pdo->exec('SET FOREIGN_KEY_CHECKS=0');
        foreach ([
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
    }
}
