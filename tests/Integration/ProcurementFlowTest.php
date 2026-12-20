<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Modules\Assets\Application\UseCases\DecideApprovalUseCase;
use App\Modules\Assets\Application\UseCases\RegisterAssetsUseCase;
use App\Modules\Assets\Infrastructure\Repositories\AssetCategoryRepository;
use App\Modules\Assets\Infrastructure\Repositories\AssetLocationRepository;
use App\Modules\Inventory\Application\UseCases\ManageInventoryCatalogUseCase;
use App\Modules\Inventory\Application\UseCases\RecordStockMovementUseCase;
use App\Modules\Inventory\Infrastructure\Repositories\InventoryCatalogRepository;
use App\Modules\Inventory\Infrastructure\Repositories\InventoryMovementRepository;
use App\Modules\Procurement\Application\UseCases\ManagePurchaseOrderUseCase;
use App\Modules\Procurement\Application\UseCases\ManagePurchaseRequestUseCase;
use App\Modules\Procurement\Application\UseCases\ManageSuppliersUseCase;
use App\Modules\Procurement\Application\UseCases\RecordGoodsReceiptUseCase;
use App\Modules\Procurement\Domain\ProcurementValidationException;
use App\Modules\Procurement\Infrastructure\Repositories\GoodsReceiptRepository;
use App\Modules\Procurement\Infrastructure\Repositories\PurchaseOrderRepository;
use App\Modules\Procurement\Infrastructure\Repositories\PurchaseRequestRepository;
use App\Modules\Procurement\Infrastructure\Repositories\SupplierRepository;
use App\Platform\Access\PlatformPolicyUpgrader;
use App\Platform\Audit\BusinessAuditWriter;
use App\Platform\Numbering\SequenceNumberGenerator;
use PDO;
use PHPUnit\Framework\TestCase;

final class ProcurementFlowTest extends TestCase
{
    private PDO $pdo;
    private int $buyerId;
    private int $approverId;
    private int $locId;
    private int $assetCatId;
    private int $invItemId;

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
            'security_audit_events', 'login_throttles', 'casbin_rule', 'user_roles', 'users', 'roles', 'installation_state',
        ] as $table) {
            $this->pdo->exec('DROP TABLE IF EXISTS `' . $table . '`');
        }
        $this->pdo->exec('SET FOREIGN_KEY_CHECKS=1');

        $sql = preg_replace('/^\s*--.*$/m', '', (string) file_get_contents(dirname(__DIR__, 2) . '/database/schema/identity.sql'));
        foreach (preg_split('/;\s*(?:\r?\n|$)/', (string) $sql, -1, PREG_SPLIT_NO_EMPTY) as $stmt) {
            if (trim($stmt) !== '') {
                $this->pdo->exec(trim($stmt));
            }
        }
        PlatformPolicyUpgrader::ensureAssetSchema($this->pdo);
        PlatformPolicyUpgrader::ensureInventorySchema($this->pdo);
        PlatformPolicyUpgrader::ensureProcurementSchema($this->pdo);
        PlatformPolicyUpgrader::seedDefaultAssetSequences($this->pdo);

        $hash = password_hash('Test Passphrase 2026!', PASSWORD_DEFAULT);
        $this->pdo->exec("INSERT INTO users (username,username_normalized,display_name,password_hash,status) VALUES
            ('buyer_one','buyer_one','Procurement Officer','{$hash}','active'),
            ('approver_one','approver_one','Department Head','{$hash}','active')");
        $this->buyerId = (int) $this->pdo->query("SELECT id FROM users WHERE username='buyer_one'")->fetchColumn();
        $this->approverId = (int) $this->pdo->query("SELECT id FROM users WHERE username='approver_one'")->fetchColumn();

        $this->pdo->exec("INSERT INTO asset_locations (code,name,location_type,is_active) VALUES ('MAIN','Main Store','Store',1)");
        $this->locId = (int) $this->pdo->lastInsertId();
        $this->pdo->exec("INSERT INTO asset_categories (code,name,default_useful_life_months,is_active) VALUES ('IT','IT Equipment',36,1)");
        $this->assetCatId = (int) $this->pdo->lastInsertId();

        $invCatalog = new InventoryCatalogRepository($this->pdo);
        $seq = new SequenceNumberGenerator($this->pdo);
        $audit = new BusinessAuditWriter($this->pdo);
        $catUc = new ManageInventoryCatalogUseCase($this->pdo, $invCatalog, $seq, $audit);
        $cat = $catUc->createCategory(['name' => 'Consumables', 'code' => 'CONS'], $this->buyerId, 'Procurement Officer');
        $item = $catUc->createItem([
            'name' => 'A4 Paper 80gsm',
            'sku' => 'PPR-A4',
            'category_id' => $cat['id'],
            'item_type' => 'consumable',
            'base_unit' => 'ream',
            'min_stock_qty' => '5',
            'default_location_id' => $this->locId,
        ], $this->buyerId, 'Procurement Officer');
        $this->invItemId = (int) $item['id'];
    }

    /** @return array{suppliers:SupplierRepository, requests:PurchaseRequestRepository, orders:PurchaseOrderRepository, receipts:GoodsReceiptRepository, inv:InventoryCatalogRepository, supUc:ManageSuppliersUseCase, prUc:ManagePurchaseRequestUseCase, poUc:ManagePurchaseOrderUseCase, grnUc:RecordGoodsReceiptUseCase, decUc:DecideApprovalUseCase} */
    private function wiring(): array
    {
        $seq = new SequenceNumberGenerator($this->pdo);
        $audit = new BusinessAuditWriter($this->pdo);
        $assetCats = new AssetCategoryRepository($this->pdo);
        $assetLocs = new AssetLocationRepository($this->pdo);
        $inv = new InventoryCatalogRepository($this->pdo);
        $invMov = new InventoryMovementRepository($this->pdo);
        $suppliers = new SupplierRepository($this->pdo);
        $requests = new PurchaseRequestRepository($this->pdo);
        $orders = new PurchaseOrderRepository($this->pdo);
        $receipts = new GoodsReceiptRepository($this->pdo);
        $stockUc = new RecordStockMovementUseCase($this->pdo, $inv, $invMov, $seq, $audit);
        $regAssetUc = new RegisterAssetsUseCase($this->pdo, $assetCats, $assetLocs, $seq, $audit);

        return [
            'suppliers' => $suppliers,
            'requests' => $requests,
            'orders' => $orders,
            'receipts' => $receipts,
            'inv' => $inv,
            'supUc' => new ManageSuppliersUseCase($this->pdo, $suppliers, $seq, $audit),
            'prUc' => new ManagePurchaseRequestUseCase($this->pdo, $requests, $suppliers, $inv, $assetCats, $seq, $audit),
            'poUc' => new ManagePurchaseOrderUseCase($this->pdo, $orders, $requests, $suppliers, $inv, $seq, $audit),
            'grnUc' => new RecordGoodsReceiptUseCase($this->pdo, $receipts, $orders, $requests, $inv, $assetCats, $stockUc, $regAssetUc, $seq, $audit),
            'decUc' => new DecideApprovalUseCase($this->pdo, $audit),
        ];
    }

    public function testEndToEndPrPoPartialGrnAndIdempotentPosting(): void
    {
        $w = $this->wiring();

        // 1. Supplier lifecycle (create, update, deactivate blocks PR preference, reactivate allows).
        $sup = $w['supUc']->create([
            'name' => 'Addis Office Solutions',
            'tin_number' => '0012345678',
            'contact_person' => 'Hanna Bekele',
            'phone' => '+251911000111',
            'email' => 'sales@addisoffice.et',
        ], $this->buyerId, 'Procurement Officer');
        self::assertSame('SUP-000001', $sup['supplier_code']);
        $w['supUc']->setActive($sup['id'], false, $this->buyerId, 'Procurement Officer');
        try {
            $w['prUc']->create([
                'title' => 'Blocked Inactive Supplier',
                'requesting_department' => 'IT',
                'priority' => 'medium',
                'reason' => 'Testing inactive supplier guard.',
                'preferred_supplier_id' => $sup['id'],
            ], $this->buyerId, 'Procurement Officer');
            self::fail('Expected inactive supplier rejection');
        } catch (ProcurementValidationException $e) {
            self::assertArrayHasKey('preferred_supplier_id', $e->errors());
        }
        $w['supUc']->setActive($sup['id'], true, $this->buyerId, 'Procurement Officer');

        // 2. Create draft PR, verify empty submit blocked, add asset + inventory + service lines.
        $pr = $w['prUc']->create([
            'title' => 'Q2 Laptops and Paper',
            'requesting_department' => 'Operations',
            'priority' => 'high',
            'request_date_ec' => '08/04/2019',
            'needed_by_date_ec' => '20/04/2019',
            'preferred_supplier_id' => $sup['id'],
            'target_location_id' => $this->locId,
            'budget_reference' => 'BUD-2019-OPS',
            'reason' => 'Equipping new staff workstations and replenishing store paper.',
        ], $this->buyerId, 'Procurement Officer');
        self::assertSame('PR-000001', $pr['request_number']);

        try {
            $w['prUc']->submit($pr['id'], $this->buyerId, 'Procurement Officer');
            self::fail('Expected empty PR submit rejection');
        } catch (ProcurementValidationException) {
            self::addToAssertionCount(1);
        }

        $assetLineId = $w['prUc']->addLine($pr['id'], [
            'item_kind' => 'asset',
            'asset_category_id' => $this->assetCatId,
            'description' => 'ThinkPad L14 Laptop',
            'requested_qty' => '2',
            'estimated_unit_cost' => '45000.50',
        ], $this->buyerId, 'Procurement Officer');
        $invLineId = $w['prUc']->addLine($pr['id'], [
            'item_kind' => 'inventory',
            'inventory_item_id' => $this->invItemId,
            'requested_qty' => '10',
            'unit' => 'ream',
            'estimated_unit_cost' => '650.00',
        ], $this->buyerId, 'Procurement Officer');
        $svcLineId = $w['prUc']->addLine($pr['id'], [
            'item_kind' => 'service',
            'description' => 'On-site delivery & setup',
            'requested_qty' => '1',
            'estimated_unit_cost' => '1500.00',
        ], $this->buyerId, 'Procurement Officer');

        $prRow = $w['requests']->findById($pr['id']);
        // 2*45000.50 + 10*650 + 1*1500 = 90001 + 6500 + 1500 = 98001.00 ETB = 9800100 santim
        self::assertSame(9800100, $prRow['estimated_total_cents']);

        // 3. Record 2 quotations and select the second.
        $q1 = $w['prUc']->addQuotation($pr['id'], [
            'supplier_name' => 'Rival Vendor PLC',
            'quotation_ref' => 'QT-RIVAL-1',
            'quote_date_ec' => '08/04/2019',
            'total_amount' => '102000.00',
        ], $this->buyerId, 'Procurement Officer');
        $q2 = $w['prUc']->addQuotation($pr['id'], [
            'supplier_id' => $sup['id'],
            'quotation_ref' => 'QT-AOS-9',
            'quote_date_ec' => '08/04/2019',
            'total_amount' => '97500.00',
        ], $this->buyerId, 'Procurement Officer');
        $w['prUc']->selectQuotation($pr['id'], $q2, $this->buyerId, 'Procurement Officer');
        $quotes = $w['requests']->listQuotations($pr['id']);
        self::assertCount(2, $quotes);
        // Selected quotation is ordered first (is_selected DESC).
        self::assertSame($q2, $quotes[0]['id']);
        self::assertTrue((bool) $quotes[0]['is_selected']);
        self::assertSame($q1, $quotes[1]['id']);
        self::assertFalse((bool) $quotes[1]['is_selected']);

        // 4. Submit -> Return -> Edit header -> Resubmit (verifies asset_requests mirror upsert).
        $w['prUc']->submit($pr['id'], $this->buyerId, 'Procurement Officer');
        self::assertSame(1, (int) $this->pdo->query("SELECT COUNT(*) FROM asset_requests WHERE reference_code='PR-000001' AND status='pending'")->fetchColumn());
        $w['prUc']->decide($pr['id'], 'return', 'Please clarify urgency level.', $this->approverId, 'Department Head');
        self::assertSame('returned', $w['requests']->findById($pr['id'])['status']);
        $w['prUc']->updateHeader($pr['id'], [
            'title' => 'Q2 Laptops and Paper (Urgent)',
            'requesting_department' => 'Operations',
            'priority' => 'urgent',
            'reason' => 'New hires start Monday and store is below minimum.',
            'preferred_supplier_id' => $sup['id'],
            'target_location_id' => $this->locId,
        ], $this->buyerId, 'Procurement Officer');
        $w['prUc']->submit($pr['id'], $this->buyerId, 'Procurement Officer');
        self::assertSame(1, (int) $this->pdo->query("SELECT COUNT(*) FROM asset_requests WHERE reference_code='PR-000001' AND status='pending' AND is_urgent=1")->fetchColumn());

        // 5. Approve via PR use case -> mirror synced, not self-approved.
        $dec = $w['prUc']->decide($pr['id'], 'approve', 'Approved within Q2 budget.', $this->approverId, 'Department Head');
        self::assertSame('approved', $dec['status']);
        self::assertFalse($dec['self_approved']);
        self::assertSame('approved', $this->pdo->query("SELECT status FROM asset_requests WHERE reference_code='PR-000001'")->fetchColumn());

        // 6. Issue PO with tax; verify over-order guard.
        try {
            $w['poUc']->createFromRequest($pr['id'], [
                'supplier_id' => $sup['id'],
                'delivery_location_id' => $this->locId,
                'order_date_ec' => '09/04/2019',
                'lines' => [$invLineId => ['qty' => '15', 'unit_cost' => '640.00']],
            ], $this->buyerId, 'Procurement Officer');
            self::fail('Expected over-order rejection');
        } catch (ProcurementValidationException) {
            self::addToAssertionCount(1);
        }

        $po = $w['poUc']->createFromRequest($pr['id'], [
            'supplier_id' => $sup['id'],
            'quotation_id' => $q2,
            'delivery_location_id' => $this->locId,
            'order_date_ec' => '09/04/2019',
            'tax_amount' => '1500.00',
            'payment_terms' => 'Net 15',
            'lines' => [
                $assetLineId => ['qty' => '2', 'unit_cost' => '44500.00'],
                $invLineId => ['qty' => '10', 'unit_cost' => '650.00'],
                $svcLineId => ['qty' => '1', 'unit_cost' => '1500.00'],
            ],
        ], $this->buyerId, 'Procurement Officer');
        self::assertSame('PO-000001', $po['po_number']);
        // 89000 + 6500 + 1500 = 97000 + 1500 tax = 98500.00 ETB = 9850000
        self::assertSame(9850000, $po['total_cents']);
        self::assertSame('ordered', $w['requests']->findById($pr['id'])['status']);

        // Cannot cancel PR while active PO exists.
        try {
            $w['prUc']->decide($pr['id'], 'cancel', 'Trying to cancel ordered PR', $this->approverId, 'Department Head');
            self::fail('Expected cancel block while PO active');
        } catch (ProcurementValidationException) {
            self::addToAssertionCount(1);
        }

        $poLines = $w['orders']->listLines($po['id']);
        $olByKind = [];
        foreach ($poLines as $ol) {
            $olByKind[$ol['item_kind']] = (int) $ol['id'];
        }

        // 7. Partial GRN #1: 1 laptop + 6 reams (1 missing -> requires discrepancy note).
        try {
            $w['grnUc']->recordReceipt($po['id'], [
                'location_id' => $this->locId,
                'received_date_ec' => '10/04/2019',
                'lines' => [$olByKind['inventory'] => ['accepted_qty' => '6', 'missing_qty' => '1']],
            ], $this->buyerId, 'Procurement Officer');
            self::fail('Expected discrepancy note requirement');
        } catch (ProcurementValidationException) {
            self::addToAssertionCount(1);
        }

        $grn1 = $w['grnUc']->recordReceipt($po['id'], [
            'location_id' => $this->locId,
            'received_date_ec' => '10/04/2019',
            'delivery_note_ref' => 'DN-100',
            'lines' => [
                $olByKind['asset'] => ['accepted_qty' => '1', 'condition_label' => 'New'],
                $olByKind['inventory'] => ['accepted_qty' => '6', 'missing_qty' => '1', 'discrepancy_note' => '1 carton short'],
                $olByKind['service'] => ['accepted_qty' => '1'],
            ],
        ], $this->buyerId, 'Procurement Officer');
        self::assertSame('GRN-000001', $grn1['grn_number']);
        self::assertSame('partially_received', $w['orders']->findById($po['id'])['status']);
        self::assertSame('partially_received', $w['requests']->findById($pr['id'])['status']);

        // Cannot cancel PO after a GRN exists.
        try {
            $w['poUc']->cancel($po['id'], 'Too late to cancel', $this->buyerId, 'Procurement Officer');
            self::fail('Expected PO cancel block with existing GRN');
        } catch (ProcurementValidationException) {
            self::addToAssertionCount(1);
        }

        // 8. One-click post GRN #1 lines -> Inventory + Fixed Asset + service N/A; re-post rejected.
        $g1Lines = $w['receipts']->listLines($grn1['id']);
        $g1ByKind = [];
        foreach ($g1Lines as $gl) {
            $g1ByKind[$gl['item_kind']] = $gl;
        }
        self::assertSame('not_applicable', $g1ByKind['service']['posting_status']);
        $postInv = $w['grnUc']->postLine($grn1['id'], (int) $g1ByKind['inventory']['id'], [], $this->buyerId, 'Procurement Officer');
        self::assertSame('inventory', $postInv['item_kind']);
        self::assertSame('RCV-000001', $postInv['movement_ref']);
        self::assertSame('6.000', (string) $this->pdo->query("SELECT on_hand_qty FROM inventory_stock_balances WHERE item_id={$this->invItemId} AND location_id={$this->locId}")->fetchColumn());

        $postAst = $w['grnUc']->postLine($grn1['id'], (int) $g1ByKind['asset']['id'], [], $this->buyerId, 'Procurement Officer');
        self::assertSame('asset', $postAst['item_kind']);
        self::assertSame(['AST-000001'], $postAst['asset_numbers']);

        // Idempotency: re-posting throws.
        try {
            $w['grnUc']->postLine($grn1['id'], (int) $g1ByKind['asset']['id'], [], $this->buyerId, 'Procurement Officer');
            self::fail('Expected duplicate posting rejection');
        } catch (ProcurementValidationException) {
            self::addToAssertionCount(1);
        }

        // 9. GRN #2 receives remaining 1 laptop (Damaged -> mapped to Poor) + 4 reams with auto_post.
        $grn2 = $w['grnUc']->recordReceipt($po['id'], [
            'location_id' => $this->locId,
            'received_date_ec' => '11/04/2019',
            'auto_post' => '1',
            'lines' => [
                $olByKind['asset'] => ['accepted_qty' => '1', 'condition_label' => 'Damaged'],
                $olByKind['inventory'] => ['accepted_qty' => '4'],
            ],
        ], $this->buyerId, 'Procurement Officer', true);
        self::assertSame('GRN-000002', $grn2['grn_number']);
        self::assertSame(2, $grn2['posted_count']);
        self::assertSame('received', $w['orders']->findById($po['id'])['status']);
        self::assertSame('received', $w['requests']->findById($pr['id'])['status']);
        self::assertSame('10.000', (string) $this->pdo->query("SELECT on_hand_qty FROM inventory_stock_balances WHERE item_id={$this->invItemId} AND location_id={$this->locId}")->fetchColumn());
        self::assertSame('Poor', (string) $this->pdo->query("SELECT condition_label FROM assets WHERE asset_number='AST-000002'")->fetchColumn());

        // 10. Link Finance reference and close PO -> PR also closes.
        $w['poUc']->updateFinanceLink($po['id'], 'PV-2019-0077', 'paid', $this->buyerId, 'Procurement Officer');
        $poAfter = $w['orders']->findById($po['id']);
        self::assertSame('PV-2019-0077', $poAfter['finance_reference']);
        self::assertSame('paid', $poAfter['payment_status']);
        $w['poUc']->close($po['id'], '', $this->buyerId, 'Procurement Officer');
        self::assertSame('closed', $w['orders']->findById($po['id'])['status']);
        self::assertSame('closed', $w['requests']->findById($pr['id'])['status']);
    }

    public function testUnifiedApprovalMirrorPoCancelAndLongSupplierClamp(): void
    {
        $w = $this->wiring();
        $longName = str_repeat('S', 175);
        $sup = $w['supUc']->create(['name' => $longName], $this->buyerId, 'Procurement Officer');

        $pr = $w['prUc']->create([
            'title' => 'Unified Inbox Approval Test',
            'requesting_department' => 'Admin',
            'priority' => 'medium',
            'reason' => 'Testing unified approval inbox synchronization and long supplier clamp.',
        ], $this->buyerId, 'Procurement Officer');
        $lineId = $w['prUc']->addLine($pr['id'], [
            'item_kind' => 'inventory',
            'inventory_item_id' => $this->invItemId,
            'requested_qty' => '5',
            'estimated_unit_cost' => '500',
        ], $this->buyerId, 'Procurement Officer');
        $w['prUc']->submit($pr['id'], $this->buyerId, 'Procurement Officer');

        // Self-approve from unified /asset/approvals mirror using DecideApprovalUseCase.
        $mirrorId = (int) $this->pdo->query("SELECT id FROM asset_requests WHERE reference_code='{$pr['request_number']}'")->fetchColumn();
        $w['decUc']->decide($mirrorId, 'approve', 'Urgent self-approved', null, $this->buyerId, 'Procurement Officer');
        $prAfter = $w['requests']->findById($pr['id']);
        self::assertSame('approved', $prAfter['status']);
        self::assertSame(1, (int) $prAfter['self_approved']);

        // Issue PO, then cancel it -> releases remaining PR qty and reverts PR to approved.
        $po = $w['poUc']->createFromRequest($pr['id'], [
            'supplier_id' => $sup['id'],
            'delivery_location_id' => $this->locId,
            'order_date_ec' => '12/04/2019',
            'lines' => [$lineId => ['qty' => '5', 'unit_cost' => '500']],
        ], $this->buyerId, 'Procurement Officer');
        $w['poUc']->cancel($po['id'], 'Supplier out of stock', $this->buyerId, 'Procurement Officer');
        self::assertSame('cancelled', $w['orders']->findById($po['id'])['status']);
        self::assertSame('approved', $w['requests']->findById($pr['id'])['status']);

        // Re-issue PO with 175-char supplier name and receive + auto_post -> clamped to 160 chars safely.
        $po2 = $w['poUc']->createFromRequest($pr['id'], [
            'supplier_id' => $sup['id'],
            'delivery_location_id' => $this->locId,
            'order_date_ec' => '12/04/2019',
            'lines' => [$lineId => ['qty' => '5', 'unit_cost' => '500']],
        ], $this->buyerId, 'Procurement Officer');
        $ol = $w['orders']->listLines($po2['id'])[0];
        $grn = $w['grnUc']->recordReceipt($po2['id'], [
            'location_id' => $this->locId,
            'received_date_ec' => '12/04/2019',
            'auto_post' => '1',
            'lines' => [(int) $ol['id'] => ['accepted_qty' => '5']],
        ], $this->buyerId, 'Procurement Officer', true);
        self::assertSame(1, $grn['posted_count']);
        $storedSup = (string) $this->pdo->query("SELECT supplier_name FROM inventory_movements ORDER BY id DESC LIMIT 1")->fetchColumn();
        self::assertSame(160, mb_strlen($storedSup, 'UTF-8'));
    }
}
