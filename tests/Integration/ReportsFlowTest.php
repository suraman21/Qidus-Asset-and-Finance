<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Platform\Export\CsvExporter;
use App\Platform\Reports\Application\RunAssetReportUseCase;
use App\Platform\Reports\Domain\ReportCatalog;
use App\Platform\Reports\Infrastructure\AssetReportRepository;
use PDO;
use PHPUnit\Framework\TestCase;

final class ReportsFlowTest extends TestCase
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

        $this->dropAll();
        $schemaDir = dirname(__DIR__, 2) . '/database/schema';
        foreach (['identity.sql', 'assets.sql', 'inventory.sql', 'procurement.sql'] as $file) {
            $sql = preg_replace('/^\s*--.*$/m', '', (string) file_get_contents($schemaDir . '/' . $file));
            foreach (preg_split('/;\s*(?:\r?\n|$)/', (string) $sql, -1, PREG_SPLIT_NO_EMPTY) as $stmt) {
                if (trim($stmt) !== '') {
                    $this->pdo->exec(trim($stmt));
                }
            }
        }

        $hash = password_hash('SecretPassword123!', PASSWORD_DEFAULT);
        $this->pdo->exec("INSERT INTO users (username,username_normalized,display_name,password_hash,status) VALUES ('rpt_user','rpt_user','Report Tester','{$hash}','active')");
        $this->userId = (int) $this->pdo->lastInsertId();
    }

    protected function tearDown(): void
    {
        if ($this->pdo instanceof PDO) {
            $this->dropAll();
        }
    }

    private function dropAll(): void
    {
        assert($this->pdo instanceof PDO);
        $this->pdo->exec('SET FOREIGN_KEY_CHECKS=0');
        foreach ([
            'documents',
            'procurement_receipt_lines', 'procurement_receipts',
            'procurement_order_lines', 'procurement_orders',
            'procurement_quotations', 'procurement_request_lines',
            'procurement_requests', 'procurement_suppliers',
            'inventory_adjustments', 'inventory_stocktake_lines', 'inventory_stocktakes',
            'inventory_movements', 'inventory_stock_balances', 'inventory_unit_conversions',
            'inventory_items', 'inventory_categories',
            'asset_maintenance_records', 'asset_custody_records',
            'business_audit_events', 'asset_label_templates', 'asset_stock_profiles', 'asset_events', 'asset_requests', 'assets',
            'asset_locations', 'asset_categories', 'asset_sequences',
            'security_audit_events', 'login_throttles', 'casbin_rule',
            'user_roles', 'users', 'roles', 'installation_state',
        ] as $table) {
            $this->pdo->exec('DROP TABLE IF EXISTS `' . $table . '`');
        }
        $this->pdo->exec('SET FOREIGN_KEY_CHECKS=1');
    }

    public function testAllElevenReportsTotalsFiltersCsvParityRedactionAndFallback(): void
    {
        assert($this->pdo instanceof PDO);
        $u = $this->userId;

        // Categories & locations (parent + child active, plus inactive).
        $this->pdo->exec("INSERT INTO asset_categories (id,code,name,sort_order) VALUES (1,'IT','IT Equipment',1),(2,'VEH','Vehicles',2),(3,'EMP','Empty Category',3)");
        $this->pdo->exec("INSERT INTO asset_locations (id,parent_id,code,name,location_type,lead_name,is_active) VALUES (1,NULL,'HQ','Main Campus','site','Abebe',1),(2,1,'ST1','Main Store','store','Dawit',1),(3,NULL,'OLD','Archived Annex','room',NULL,0)");

        // 3 fixed assets (incl. one formula-like name to verify CSV neutralization).
        $this->pdo->exec("
            INSERT INTO assets (id,asset_number,name,category_id,location_id,custodian_name,status,condition_label,acquisition_date_ec,acquisition_year,acquisition_month,acquisition_day,acquisition_cost_cents,accumulated_depreciation_cents,residual_value_cents,created_by) VALUES
            (1,'AST-000001','=SUM(A1) Laptop',1,1,'Hana','in_service','Good','01/01/2019',2019,1,1,10000000,2000000,500000,{$u}),
            (2,'AST-000002','Field Van',2,1,'Kebede','under_repair','Fair','08/04/2019',2019,4,8,50000000,10000000,2000000,{$u}),
            (3,'AST-000003','Old Printer',1,2,NULL,'disposed','Poor','15/02/2018',2018,2,15,3000000,3000000,0,{$u})
        ");

        // Custody records.
        $this->pdo->exec("
            INSERT INTO asset_custody_records (reference_code,asset_id,action_type,to_custodian_name,to_location_id,handover_date_ec,handover_year,handover_month,handover_day,condition_label,acknowledged_at,issuing_user_name,is_current) VALUES
            ('CST-000001',1,'assign','Hana',1,'02/01/2019',2019,1,2,'Good','2026-09-12 08:00:00.000000','Report Tester',1),
            ('CST-000002',2,'transfer','Kebede',1,'08/04/2019',2019,4,8,'Fair',NULL,'Report Tester',0)
        ");

        // Maintenance records.
        $this->pdo->exec("
            INSERT INTO asset_maintenance_records (reference_code,asset_id,status,priority,title,problem_description,provider_name,estimated_cost_cents,actual_cost_cents,reported_date_ec,reported_year,reported_month,reported_day,completed_date_ec,reported_by_name) VALUES
            ('MNT-000001',2,'in_progress','high','Brake overhaul','Worn pads','Addis Garage',1500000,NULL,'08/04/2019',2019,4,8,NULL,'Report Tester'),
            ('MNT-000002',1,'completed','low','Battery swap','Weak cell','Tech Care',400000,380000,'05/02/2019',2019,2,5,'06/02/2019','Report Tester')
        ");

        // Asset requests (UTC timestamps).
        $this->pdo->exec("
            INSERT INTO asset_requests (request_type,reference_code,asset_id,title,status,amount_cents,is_urgent,requested_by_name,submitted_at,decided_by_name,decided_at) VALUES
            ('disposal','REQ-000001',3,'Dispose old printer','approved',0,0,'Hana','2026-12-17 09:00:00.000000','Report Tester','2026-12-17 10:00:00.000000'),
            ('maintenance','REQ-000002',2,'Approve brake quote','pending',1500000,1,'Kebede','2026-10-01 09:00:00.000000',NULL,NULL)
        ");

        // Inventory items, balances, movements.
        $this->pdo->exec("INSERT INTO inventory_categories (id,code,name) VALUES (1,'OFF','Office Supplies')");
        $this->pdo->exec("
            INSERT INTO inventory_items (id,item_code,sku,name,category_id,item_type,base_unit,min_stock_qty,default_location_id,is_active,created_by) VALUES
            (1,'ITM-000001','PAP-A4','A4 Paper Ream',1,'consumable','pcs',10.000,2,1,{$u}),
            (2,'ITM-000002','PEN-BL','Blue Pen',1,'consumable','pcs',5.000,2,1,{$u}),
            (3,'ITM-000003','TON-01','Toner Cartridge',1,'consumable','pcs',2.000,2,1,{$u})
        ");
        $this->pdo->exec("INSERT INTO inventory_stock_balances (item_id,location_id,on_hand_qty,issued_qty) VALUES (1,2,25.000,0.000),(2,2,3.000,0.000)");
        $this->pdo->exec("
            INSERT INTO inventory_movements (reference_code,movement_type,item_id,location_id,entered_qty,entered_unit,base_qty_delta,balance_after,unit_cost_cents,total_cost_cents,movement_date_ec,movement_year,movement_month,movement_day,supplier_name,actor_name) VALUES
            ('RCV-000001','receive',1,2,30.000,'pcs',30.000,30.000,50000,1500000,'01/04/2019',2019,4,1,'Ethio Paper','Dawit'),
            ('ISS-000001','issue',1,2,5.000,'pcs',-5.000,25.000,NULL,NULL,'08/04/2019',2019,4,8,NULL,'Dawit')
        ");

        // Procurement: supplier, PR, 2 POs (1 issued, 1 cancelled), 2 GRNs.
        $this->pdo->exec("INSERT INTO procurement_suppliers (id,supplier_code,name,is_active,created_by) VALUES (1,'SUP-000001','Ethio Paper',1,{$u})");
        $this->pdo->exec("
            INSERT INTO procurement_requests (id,request_number,title,requesting_department,priority,status,request_date_ec,request_year,request_month,request_day,preferred_supplier_id,preferred_supplier_name,target_location_id,reason,estimated_total_cents,requested_by_name,self_approved) VALUES
            (1,'PR-000001','Stationery restock','Admin','urgent','ordered','01/03/2019',2019,3,1,1,'Ethio Paper',2,'Term restock',2300000,'Hana',1)
        ");
        $this->pdo->exec("INSERT INTO procurement_request_lines (id,request_id,line_no,item_kind,description,inventory_item_id,unit,requested_qty,ordered_qty,estimated_unit_cost_cents,estimated_total_cents) VALUES (1,1,1,'inventory','A4 Paper',1,'pcs',40.000,40.000,50000,2000000)");
        $this->pdo->exec("
            INSERT INTO procurement_orders (id,po_number,request_id,supplier_id,supplier_name,delivery_location_id,order_date_ec,order_year,order_month,order_day,status,subtotal_cents,tax_cents,total_cents,payment_status,issued_by_name) VALUES
            (1,'PO-000001',1,1,'Ethio Paper',2,'02/03/2019',2019,3,2,'partially_received',2000000,300000,2300000,'pending_payment','Report Tester'),
            (2,'PO-000002',1,1,'Ethio Paper',2,'03/03/2019',2019,3,3,'cancelled',9990000,0,9990000,'unlinked','Report Tester')
        ");
        $this->pdo->exec("INSERT INTO procurement_order_lines (id,order_id,request_line_id,line_no,item_kind,description,inventory_item_id,unit,ordered_qty,unit_cost_cents,line_total_cents) VALUES (1,1,1,1,'inventory','A4 Paper',1,'pcs',40.000,50000,2000000)");
        $this->pdo->exec("
            INSERT INTO procurement_receipts (id,grn_number,order_id,location_id,received_date_ec,received_year,received_month,received_day,delivery_note_ref,received_by_name) VALUES
            (1,'GRN-000001',1,2,'01/04/2019',2019,4,1,'DN-101','Dawit'),
            (2,'GRN-000002',1,2,'08/04/2019',2019,4,8,'DN-102','Dawit')
        ");
        $this->pdo->exec("
            INSERT INTO procurement_receipt_lines (receipt_id,order_line_id,item_kind,accepted_qty,damaged_qty,missing_qty,unit,unit_cost_cents,posting_status) VALUES
            (1,1,'inventory',30.000,0.000,0.000,'pcs',50000,'posted'),
            (2,1,'inventory',8.000,1.000,1.000,'pcs',50000,'pending')
        ");

        $repo = new AssetReportRepository($this->pdo);
        $useCase = new RunAssetReportUseCase($repo);
        $fullCaps = ['can_view_assets' => true, 'can_view_inventory' => true];

        $expectedTotals = [
            'asset-register' => 3,
            'asset-depreciation' => 2, // Empty Category excluded
            'asset-custody' => 2,
            'asset-maintenance' => 2,
            'asset-approvals' => 2,
            'locations-summary' => 3,
            'inventory-stock' => 3, // ok + low + out (no balance row)
            'inventory-movements' => 2,
            'procurement-requests' => 1,
            'procurement-orders' => 2,
            'procurement-receipts' => 2,
        ];

        foreach ($expectedTotals as $slug => $expCount) {
            $def = ReportCatalog::get($slug);
            self::assertNotNull($def);
            $opts = $repo->listFilterOptions($def['filters']);
            $parsed = $useCase->parseFilters($def, []);
            self::assertSame([], $parsed['errors'], $slug);
            $res = $useCase->run($def, $parsed['filters'], [], $opts, 1, 50, null, true, $fullCaps);
            self::assertSame($expCount, $res->total, "Row count mismatch for {$slug}");
            self::assertCount($expCount, $res->rows, $slug);
            self::assertCount($expCount, $res->csvRows, $slug);
            self::assertCount(4, $res->kpis, $slug);
            foreach ($res->csvRows as $csvRow) {
                self::assertCount(count($res->columns), $csvRow, "CSV column parity failed for {$slug}");
            }
        }

        // Verify Ethiopian date-only filtering on asset-register & CSV formula neutralization.
        $arDef = ReportCatalog::get('asset-register');
        assert($arDef !== null);
        $arOpts = $repo->listFilterOptions($arDef['filters']);
        $ar2019 = $useCase->parseFilters($arDef, ['from_ec' => '01/01/2019', 'to_ec' => '01/01/2019']);
        $arRes = $useCase->run($arDef, $ar2019['filters'], [], $arOpts, 1, 50, 10, true, $fullCaps);
        self::assertSame(1, $arRes->total);
        self::assertSame('80,000.00 ETB', $arRes->kpis[3]['value']);
        $csvText = CsvExporter::encode(['A'], $arRes->csvRows, true);
        self::assertStringContainsString("'=SUM(A1) Laptop", $csvText);

        // Verify truncation cap detection.
        $arAll = $useCase->parseFilters($arDef, []);
        $arTrunc = $useCase->run($arDef, $arAll['filters'], [], $arOpts, 1, 50, 2, false, $fullCaps);
        self::assertCount(2, $arTrunc->rows);
        self::assertTrue($arTrunc->truncated);

        // Verify UTC date range on asset-approvals (08/04/2019 E.C. == 2026-12-17 EAT).
        $apDef = ReportCatalog::get('asset-approvals');
        assert($apDef !== null);
        $apParsed = $useCase->parseFilters($apDef, ['from_ec' => '08/04/2019', 'to_ec' => '08/04/2019']);
        $apRes = $useCase->run($apDef, $apParsed['filters'], [], $repo->listFilterOptions($apDef['filters']), 1, 50, null, false, $fullCaps);
        self::assertSame(1, $apRes->total);
        self::assertSame('REQ-000001', $apRes->rows[0]['ref']['text']);

        // Verify cancelled PO is excluded from total PO value KPI (23,000.00 ETB, not 122,900.00 ETB).
        $poDef = ReportCatalog::get('procurement-orders');
        assert($poDef !== null);
        $poRes = $useCase->run($poDef, $useCase->parseFilters($poDef, [])['filters'], [], $repo->listFilterOptions($poDef['filters']), 1, 50, null, false, $fullCaps);
        self::assertSame('23,000.00 ETB', $poRes->kpis[3]['value']);

        // Verify inventory-stock low_stock / out_of_stock filters.
        $isDef = ReportCatalog::get('inventory-stock');
        assert($isDef !== null);
        $isOpts = $repo->listFilterOptions($isDef['filters']);
        $low = $useCase->run($isDef, $useCase->parseFilters($isDef, ['stock_status' => 'low_stock'])['filters'], [], $isOpts, 1, 50, null, false, $fullCaps);
        self::assertSame(1, $low->total);
        self::assertSame('ITM-000002', $low->rows[0]['code']['text']);
        $oos = $useCase->run($isDef, $useCase->parseFilters($isDef, ['stock_status' => 'out_of_stock'])['filters'], [], $isOpts, 1, 50, null, false, $fullCaps);
        self::assertSame(1, $oos->total);
        self::assertSame('ITM-000003', $oos->rows[0]['code']['text']);

        // Verify GRN derived posting status filter & discrepancy KPI.
        $grDef = ReportCatalog::get('procurement-receipts');
        assert($grDef !== null);
        $grOpts = $repo->listFilterOptions($grDef['filters']);
        $grAll = $useCase->run($grDef, $useCase->parseFilters($grDef, [])['filters'], [], $grOpts, 1, 50, null, false, $fullCaps);
        self::assertSame('1', $grAll->kpis[1]['value']); // pending
        self::assertSame('1', $grAll->kpis[2]['value']); // with discrepancy
        $grPend = $useCase->run($grDef, $useCase->parseFilters($grDef, ['posting_status' => 'pending'])['filters'], [], $grOpts, 1, 50, null, false, $fullCaps);
        self::assertSame(1, $grPend->total);
        self::assertSame('GRN-000002', $grPend->rows[0]['code']['text']);

        // Verify cross-module redaction on locations-summary when caller lacks assets:register:view.
        $locDef = ReportCatalog::get('locations-summary');
        assert($locDef !== null);
        $locOpts = $repo->listFilterOptions($locDef['filters']);
        $locRedacted = $useCase->run($locDef, $useCase->parseFilters($locDef, ['active_only' => '1'])['filters'], [], $locOpts, 1, 50, null, true, ['can_view_assets' => false, 'can_view_inventory' => true]);
        self::assertSame(2, $locRedacted->total);
        self::assertSame('—', $locRedacted->kpis[2]['value']);
        self::assertSame('—', $locRedacted->kpis[3]['value']);
        self::assertSame('', $locRedacted->csvRows[0][6]); // asset_count blanked

        // Verify partial-schema graceful fallback when inventory tables are absent.
        $this->pdo->exec('SET FOREIGN_KEY_CHECKS=0');
        $this->pdo->exec('DROP TABLE inventory_stock_balances');
        $this->pdo->exec('SET FOREIGN_KEY_CHECKS=1');
        $freshRepo = new AssetReportRepository($this->pdo);
        $freshUc = new RunAssetReportUseCase($freshRepo);
        $locPartial = $freshUc->run($locDef, $freshUc->parseFilters($locDef, [])['filters'], [], $locOpts, 1, 50, null, false, $fullCaps);
        self::assertSame(3, $locPartial->total);
        $invPartial = $freshUc->run($isDef, $freshUc->parseFilters($isDef, [])['filters'], [], [], 1, 50, null, false, $fullCaps);
        self::assertSame(0, $invPartial->total);
    }
}
