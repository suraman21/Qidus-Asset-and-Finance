<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Modules\Inventory\Application\UseCases\ManageInventoryCatalogUseCase;
use App\Modules\Inventory\Application\UseCases\ManageStockAdjustmentUseCase;
use App\Modules\Inventory\Application\UseCases\ManageStocktakeUseCase;
use App\Modules\Inventory\Application\UseCases\RecordStockMovementUseCase;
use App\Modules\Inventory\Domain\InventoryValidationException;
use App\Modules\Inventory\Infrastructure\Repositories\InventoryAdjustmentRepository;
use App\Modules\Inventory\Infrastructure\Repositories\InventoryCatalogRepository;
use App\Modules\Inventory\Infrastructure\Repositories\InventoryMovementRepository;
use App\Modules\Inventory\Infrastructure\Repositories\InventoryStocktakeRepository;
use App\Platform\Access\PlatformPolicyUpgrader;
use App\Platform\Audit\BusinessAuditWriter;
use App\Platform\Numbering\SequenceNumberGenerator;
use PDO;
use PHPUnit\Framework\TestCase;

final class InventoryFlowTest extends TestCase
{
    private PDO $pdo;
    private int $userId;
    private int $otherUserId;
    private int $locId;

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
        PlatformPolicyUpgrader::seedDefaultAssetSequences($this->pdo);

        $hash = password_hash('Test Passphrase 2026!', PASSWORD_DEFAULT);
        $this->pdo->exec("INSERT INTO users (username,username_normalized,display_name,password_hash,status) VALUES
            ('inv_mgr','inv_mgr','Inventory Manager','{$hash}','active'),
            ('store_clerk','store_clerk','Store Clerk','{$hash}','active')");
        $this->userId = (int) $this->pdo->query("SELECT id FROM users WHERE username='inv_mgr'")->fetchColumn();
        $this->otherUserId = (int) $this->pdo->query("SELECT id FROM users WHERE username='store_clerk'")->fetchColumn();
        $this->pdo->exec("INSERT INTO asset_locations (code,name,location_type,is_active) VALUES ('MAIN','Main Store','Store',1)");
        $this->locId = (int) $this->pdo->lastInsertId();
    }

    public function testCatalogueConversionsReceiveIssueAndConsumableReturnBlock(): void
    {
        $catalog = new InventoryCatalogRepository($this->pdo);
        $movements = new InventoryMovementRepository($this->pdo);
        $seq = new SequenceNumberGenerator($this->pdo);
        $audit = new BusinessAuditWriter($this->pdo);
        $catUc = new ManageInventoryCatalogUseCase($this->pdo, $catalog, $seq, $audit);
        $movUc = new RecordStockMovementUseCase($this->pdo, $catalog, $movements, $seq, $audit);

        $cat = $catUc->createCategory(['name' => 'Stationery', 'code' => 'STAT'], $this->userId, 'Inventory Manager');
        $item = $catUc->createItem([
            'name' => 'A4 Paper 80gsm',
            'sku' => 'PPR-A4',
            'category_id' => $cat['id'],
            'item_type' => 'consumable',
            'base_unit' => 'pcs',
            'min_stock_qty' => '10',
            'default_location_id' => $this->locId,
        ], $this->userId, 'Inventory Manager');
        self::assertSame('ITM-000001', $item['item_code']);

        // Reject duplicate SKU.
        try {
            $catUc->createItem(['name' => 'Dup', 'sku' => 'PPR-A4'], $this->userId, 'Inventory Manager');
            self::fail('Expected duplicate SKU validation error.');
        } catch (InventoryValidationException $e) {
            self::assertArrayHasKey('sku', $e->errors());
        }

        // Reject cross-dimension conversion (kg -> pcs).
        try {
            $catUc->addConversion($item['id'], 'kg', '100', $this->userId, 'Inventory Manager');
            self::fail('Expected cross-dimension conversion rejection.');
        } catch (InventoryValidationException $e) {
            self::assertStringContainsString('unrelated dimensions', $e->firstError());
        }

        // Add 1 box = 12 pcs and receive 2 boxes at 500 ETB/box.
        $catUc->addConversion($item['id'], 'box', '12', $this->userId, 'Inventory Manager');
        $rcv = $movUc->receive([
            'item_id' => $item['id'],
            'location_id' => $this->locId,
            'quantity' => '2',
            'unit' => 'box',
            'date_ec' => '08/04/2019',
            'supplier_name' => 'Ethio Paper PLC',
            'purchase_reference' => 'PO-001',
            'unit_cost' => '500.00',
        ], $this->userId, 'Inventory Manager');
        self::assertSame('RCV-000001', $rcv['reference_code']);
        self::assertSame('24.000', $rcv['balance_after']);
        $rcvRow = $movements->findById($rcv['id']);
        self::assertSame(100000, (int) ($rcvRow['total_cost_cents'] ?? 0));

        // Base unit & item_type are now locked after first movement.
        try {
            $catUc->updateItem($item['id'], ['name' => 'A4 Paper 80gsm', 'base_unit' => 'kg', 'item_type' => 'consumable'], $this->userId, 'Inventory Manager');
            self::fail('Expected base_unit lock error.');
        } catch (InventoryValidationException $e) {
            self::assertArrayHasKey('base_unit', $e->errors());
        }

        // Issue 5 pcs -> 19 pcs remaining.
        $iss = $movUc->issue([
            'item_id' => $item['id'],
            'location_id' => $this->locId,
            'quantity' => '5',
            'recipient_name' => 'Abebe Kebede',
            'purpose' => 'Office printing',
            'date_ec' => '08/04/2019',
        ], $this->userId, 'Inventory Manager');
        self::assertSame('ISS-000001', $iss['reference_code']);
        self::assertSame('19.000', $iss['balance_after']);

        // Over-issue rejected.
        try {
            $movUc->issue([
                'item_id' => $item['id'],
                'location_id' => $this->locId,
                'quantity' => '2',
                'unit' => 'box', // 24 pcs > 19 available
                'recipient_name' => 'Abebe Kebede',
                'purpose' => 'Too many',
            ], $this->userId, 'Inventory Manager');
            self::fail('Expected insufficient stock error.');
        } catch (InventoryValidationException $e) {
            self::assertStringContainsString('Insufficient stock', $e->firstError());
        }

        // Consumable return rejected.
        try {
            $movUc->returnReusable([
                'issue_movement_id' => $iss['id'],
                'quantity' => '1',
                'return_outcome' => 'returned_ok',
            ], $this->userId, 'Inventory Manager');
            self::fail('Expected consumable return rejection.');
        } catch (InventoryValidationException $e) {
            self::assertStringContainsString('Only reusable items', $e->firstError());
        }

        $movUc->acknowledge($iss['id'], 'Abebe Kebede', $this->userId, 'Inventory Manager');
        self::assertNotNull($movements->findById($iss['id'])['acknowledged_at']);
    }

    public function testReusableReturnLifecycleOutcomesAndOverReturnBlock(): void
    {
        $catalog = new InventoryCatalogRepository($this->pdo);
        $movements = new InventoryMovementRepository($this->pdo);
        $seq = new SequenceNumberGenerator($this->pdo);
        $audit = new BusinessAuditWriter($this->pdo);
        $catUc = new ManageInventoryCatalogUseCase($this->pdo, $catalog, $seq, $audit);
        $movUc = new RecordStockMovementUseCase($this->pdo, $catalog, $movements, $seq, $audit);

        $item = $catUc->createItem([
            'name' => 'HDMI Cable 3m',
            'item_type' => 'reusable',
            'base_unit' => 'pcs',
            'default_location_id' => $this->locId,
        ], $this->userId, 'Inventory Manager');

        $movUc->receive(['item_id' => $item['id'], 'location_id' => $this->locId, 'quantity' => '5'], $this->userId, 'Inventory Manager');
        $iss = $movUc->issue([
            'item_id' => $item['id'],
            'location_id' => $this->locId,
            'quantity' => '3',
            'recipient_name' => 'Hall A Team',
            'purpose' => 'Conference',
        ], $this->userId, 'Inventory Manager');

        // 2 on hand, 3 issued.
        $loaded = $catalog->findItemById($item['id']);
        self::assertSame('2.000', $loaded['total_on_hand']);
        self::assertSame('3.000', $loaded['total_issued']);

        // Return 1 good -> 3 on hand, 2 issued.
        $movUc->returnReusable(['issue_movement_id' => $iss['id'], 'quantity' => '1', 'return_outcome' => 'returned_ok'], $this->userId, 'Inventory Manager');
        // Return 1 damaged -> 4 on hand, 1 issued.
        $movUc->returnReusable(['issue_movement_id' => $iss['id'], 'quantity' => '1', 'return_outcome' => 'returned_damaged'], $this->userId, 'Inventory Manager');
        // Report 1 lost -> STILL 4 on hand, 0 issued.
        $rtnLost = $movUc->returnReusable(['issue_movement_id' => $iss['id'], 'quantity' => '1', 'return_outcome' => 'lost'], $this->userId, 'Inventory Manager');
        self::assertSame('4.000', $rtnLost['balance_after']);

        $loaded2 = $catalog->findItemById($item['id']);
        self::assertSame('4.000', $loaded2['total_on_hand']);
        self::assertSame('0.000', $loaded2['total_issued']);
        self::assertSame([], $movements->listOpenReusableIssues($item['id']));

        // Over-return rejected.
        try {
            $movUc->returnReusable(['issue_movement_id' => $iss['id'], 'quantity' => '1', 'return_outcome' => 'returned_ok'], $this->userId, 'Inventory Manager');
            self::fail('Expected over-return rejection.');
        } catch (InventoryValidationException $e) {
            self::assertStringContainsString('exceeds outstanding', $e->firstError());
        }
    }

    public function testAdjustmentsAndStocktakeLifecycleRetainHistory(): void
    {
        $catalog = new InventoryCatalogRepository($this->pdo);
        $movements = new InventoryMovementRepository($this->pdo);
        $adjustments = new InventoryAdjustmentRepository($this->pdo);
        $stocktakes = new InventoryStocktakeRepository($this->pdo);
        $seq = new SequenceNumberGenerator($this->pdo);
        $audit = new BusinessAuditWriter($this->pdo);
        $catUc = new ManageInventoryCatalogUseCase($this->pdo, $catalog, $seq, $audit);
        $movUc = new RecordStockMovementUseCase($this->pdo, $catalog, $movements, $seq, $audit);
        $adjUc = new ManageStockAdjustmentUseCase($this->pdo, $catalog, $movements, $adjustments, $seq, $audit);
        $stkUc = new ManageStocktakeUseCase($this->pdo, $catalog, $movements, $adjustments, $stocktakes, $seq, $audit);

        $item = $catUc->createItem([
            'name' => 'Whiteboard Marker',
            'item_type' => 'consumable',
            'base_unit' => 'pcs',
            'default_location_id' => $this->locId,
        ], $this->userId, 'Inventory Manager');
        $movUc->receive(['item_id' => $item['id'], 'location_id' => $this->locId, 'quantity' => '20'], $this->userId, 'Inventory Manager');

        // Submit pending adjustment (decrease 3) — balance stays 20 until approved.
        $adj = $adjUc->submit([
            'item_id' => $item['id'],
            'location_id' => $this->locId,
            'direction' => 'decrease',
            'quantity' => '3',
            'reason_code' => 'damage',
            'explanation' => 'Three markers dried out during storage.',
        ], $this->userId, 'Inventory Manager');
        self::assertSame('ADJ-000001', $adj['reference_code']);
        self::assertSame('20.000', $catalog->findItemById($item['id'])['total_on_hand']);

        // Self-approve -> balance drops to 17, self_approved=true logged.
        $dec = $adjUc->decide($adj['id'], 'approve', 'Verified in store', $this->userId, 'Inventory Manager');
        self::assertTrue($dec['self_approved']);
        self::assertSame('17.000', $catalog->findItemById($item['id'])['total_on_hand']);
        self::assertSame(1, (int) $adjustments->findById($adj['id'])['self_approved']);

        // Stocktake snapshot captures system_qty = 17.
        $stk = $stkUc->create([
            'location_id' => $this->locId,
            'title' => 'Monthly Store Count',
            'scope' => 'location',
            'count_date_ec' => '08/04/2019',
        ], $this->otherUserId, 'Store Clerk');
        self::assertSame('STK-000001', $stk['reference_code']);
        self::assertSame(1, $stk['line_count']);

        // Submitting before counting fails.
        try {
            $stkUc->submit($stk['id'], $this->otherUserId, 'Store Clerk');
            self::fail('Expected uncounted line rejection.');
        } catch (InventoryValidationException $e) {
            self::assertStringContainsString('remaining 1', $e->firstError());
        }

        // Count 15 (variance -2), submit, approve by manager (non-self-approved).
        $lines = $stocktakes->listLines($stk['id']);
        $lineId = (int) $lines[0]['id'];
        $stkUc->saveCounts($stk['id'], [$lineId => '15'], [$lineId => 'Two missing from shelf'], $this->otherUserId, 'Store Clerk');
        $stkUc->submit($stk['id'], $this->otherUserId, 'Store Clerk');
        $posted = $stkUc->approveAndPost($stk['id'], 'Reconciled', $this->userId, 'Inventory Manager');

        self::assertSame(1, $posted['posted_adjustments']);
        self::assertFalse($posted['self_approved']);
        self::assertSame('15.000', $catalog->findItemById($item['id'])['total_on_hand']);

        // Original system_qty (17), counted_qty (15), variance (-2), and ADJ record retained.
        $savedLine = $stocktakes->listLines($stk['id'])[0];
        self::assertSame('17.000', $savedLine['system_qty']);
        self::assertSame('15.000', $savedLine['counted_qty']);
        self::assertSame('-2.000', $savedLine['variance_qty']);
        self::assertCount(1, $stocktakes->listGeneratedAdjustments($stk['id']));
    }
}
