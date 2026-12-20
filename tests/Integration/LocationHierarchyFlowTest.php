<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Modules\Assets\Application\UseCases\ManageCustodyUseCase;
use App\Modules\Assets\Application\UseCases\ManageLocationsAndCategoriesUseCase;
use App\Modules\Assets\Application\UseCases\RegisterAssetsUseCase;
use App\Modules\Assets\Domain\AssetValidationException;
use App\Modules\Assets\Domain\LocationHierarchy;
use App\Modules\Assets\Infrastructure\Persistence\LocationDetailReadModel;
use App\Modules\Assets\Infrastructure\Repositories\AssetCategoryRepository;
use App\Modules\Assets\Infrastructure\Repositories\AssetLocationRepository;
use App\Modules\Inventory\Application\UseCases\ManageInventoryCatalogUseCase;
use App\Modules\Inventory\Application\UseCases\RecordStockMovementUseCase;
use App\Modules\Inventory\Infrastructure\Repositories\InventoryCatalogRepository;
use App\Modules\Inventory\Infrastructure\Repositories\InventoryMovementRepository;
use App\Platform\Access\PlatformPolicyUpgrader;
use App\Platform\Audit\BusinessAuditWriter;
use App\Platform\Numbering\SequenceNumberGenerator;
use PDO;
use PHPUnit\Framework\TestCase;

final class LocationHierarchyFlowTest extends TestCase
{
    private PDO $pdo;
    private int $userId;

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
            'security_audit_events', 'login_throttles', 'casbin_rule',
            'user_roles', 'users', 'roles', 'installation_state',
        ] as $table) {
            $this->pdo->exec('DROP TABLE IF EXISTS `' . $table . '`');
        }
        $this->pdo->exec('SET FOREIGN_KEY_CHECKS=1');

        foreach (['identity.sql', 'assets.sql', 'inventory.sql'] as $file) {
            $sql = preg_replace('/^\s*--.*$/m', '', (string) file_get_contents(dirname(__DIR__, 2) . '/database/schema/' . $file));
            foreach (preg_split('/;\s*(?:\r?\n|$)/', (string) $sql, -1, PREG_SPLIT_NO_EMPTY) as $stmt) {
                if (trim($stmt) !== '') {
                    $this->pdo->exec(trim($stmt));
                }
            }
        }
        PlatformPolicyUpgrader::seedDefaultAssetSequences($this->pdo);
        $hash = password_hash('Test Password 123456!', PASSWORD_DEFAULT);
        $this->pdo->exec("INSERT INTO users (username, username_normalized, display_name, password_hash, status) VALUES ('mgr', 'mgr', 'Hanna Manager', '{$hash}', 'active')");
        $this->userId = (int) $this->pdo->lastInsertId();
    }

    public function testHierarchyUniquenessGuardsAndDetailReadModel(): void
    {
        $locRepo = new AssetLocationRepository($this->pdo);
        $catRepo = new AssetCategoryRepository($this->pdo);
        $seq = new SequenceNumberGenerator($this->pdo);
        $audit = new BusinessAuditWriter($this->pdo);
        $dirUc = new ManageLocationsAndCategoriesUseCase($locRepo, $catRepo, $audit);
        $regUc = new RegisterAssetsUseCase($this->pdo, $catRepo, $locRepo, $seq, $audit);
        $custUc = new ManageCustodyUseCase($this->pdo, $locRepo, $seq, $audit);
        $invCatalog = new InventoryCatalogRepository($this->pdo);
        $invMovRepo = new InventoryMovementRepository($this->pdo);
        $invCatUc = new ManageInventoryCatalogUseCase($this->pdo, $invCatalog, $seq, $audit);
        $invMovUc = new RecordStockMovementUseCase($this->pdo, $invCatalog, $invMovRepo, $seq, $audit);
        $readModel = new LocationDetailReadModel($this->pdo);

        // 1. Create campus -> Block A / Block B -> Room 101 under both blocks (same name allowed across parents).
        $campusId = $dirUc->saveLocation(null, ['code' => 'CMP-1', 'name' => 'Main Campus', 'location_type' => 'Organization / Site'], $this->userId, 'Hanna Manager');
        $bldAId = $dirUc->saveLocation(null, ['code' => 'BLD-A', 'name' => 'Block A', 'location_type' => 'Building', 'parent_id' => $campusId], $this->userId, 'Hanna Manager');
        $bldBId = $dirUc->saveLocation(null, ['code' => 'BLD-B', 'name' => 'Block B', 'location_type' => 'Building', 'parent_id' => $campusId], $this->userId, 'Hanna Manager');
        $fl1Id = $dirUc->saveLocation(null, ['code' => 'FL-A1', 'name' => 'Ground Floor', 'location_type' => 'Floor / Area', 'parent_id' => $bldAId], $this->userId, 'Hanna Manager');
        $rmAId = $dirUc->saveLocation(null, ['code' => 'RM-A101', 'name' => 'Room 101', 'location_type' => 'Room', 'parent_id' => $fl1Id], $this->userId, 'Hanna Manager');
        $rmBId = $dirUc->saveLocation(null, ['code' => 'RM-B101', 'name' => 'Room 101', 'location_type' => 'Room', 'parent_id' => $bldBId], $this->userId, 'Hanna Manager');
        $storeId = $dirUc->saveLocation(null, ['code' => 'STR-A', 'name' => 'Block A Store', 'location_type' => 'Store', 'parent_id' => $bldAId], $this->userId, 'Hanna Manager');

        // Duplicate sibling name rejected (case-insensitive via utf8mb4_unicode_ci).
        try {
            $dirUc->saveLocation(null, ['code' => 'RM-B102', 'name' => 'room 101', 'parent_id' => $bldBId], $this->userId, 'Hanna Manager');
            self::fail('Expected duplicate sibling name rejection.');
        } catch (AssetValidationException $e) {
            self::assertArrayHasKey('name', $e->errors());
        }

        // Duplicate root name rejected (parent_scope_id = 0).
        try {
            $dirUc->saveLocation(null, ['code' => 'CMP-2', 'name' => 'Main Campus'], $this->userId, 'Hanna Manager');
            self::fail('Expected duplicate root name rejection.');
        } catch (AssetValidationException $e) {
            self::assertArrayHasKey('name', $e->errors());
        }

        // Duplicate code rejected globally.
        try {
            $dirUc->saveLocation(null, ['code' => 'RM-A101', 'name' => 'Other Room', 'parent_id' => $bldBId], $this->userId, 'Hanna Manager');
            self::fail('Expected duplicate code rejection.');
        } catch (AssetValidationException $e) {
            self::assertArrayHasKey('code', $e->errors());
        }

        // Self-parent and cycle rejected.
        try {
            $dirUc->saveLocation($bldAId, ['code' => 'BLD-A', 'name' => 'Block A', 'parent_id' => $bldAId], $this->userId, 'Hanna Manager');
            self::fail('Expected self-parent rejection.');
        } catch (AssetValidationException $e) {
            self::assertArrayHasKey('parent_id', $e->errors());
        }
        try {
            $dirUc->saveLocation($campusId, ['code' => 'CMP-1', 'name' => 'Main Campus', 'parent_id' => $rmAId], $this->userId, 'Hanna Manager');
            self::fail('Expected cycle rejection.');
        } catch (AssetValidationException $e) {
            self::assertStringContainsString('cycle', $e->firstError());
        }

        // Inventory listActiveLocations exposes full hierarchy paths.
        $invLocs = array_column($invCatalog->listActiveLocations(), null, 'code');
        self::assertSame('Main Campus / Block A / Ground Floor / Room 101', $invLocs['RM-A101']['path']);

        // 2. Register 2 assets in Room 101 (Block A), transfer 1 to Store A (internal to Block A), 1 to Room 101 (Block B, outbound from Block A).
        $catId = $dirUc->saveCategory(null, ['code' => 'IT', 'name' => 'IT', 'default_useful_life_months' => '60'], $this->userId, 'Hanna Manager');
        $created = $regUc->execute([
            'acquisition_date_ec' => '08/04/2019',
            'category_id' => $catId,
            'default_location_id' => $rmAId,
            'depreciation_method' => 'straight_line',
            'useful_life_months' => '60',
            'lines' => [['name' => 'Projector', 'qty' => '2', 'unit_cost' => '30000']],
        ], $this->userId, 'Hanna Manager');
        $a1 = (int) $created[0]['id'];
        $a2 = (int) $created[1]['id'];

        $custUc->recordMovement([
            'action_type' => 'transfer',
            'asset_id' => $a1,
            'to_location_id' => $storeId,
            'to_custodian_name' => 'Store Clerk',
            'condition_label' => 'Good',
            'handover_date_ec' => '09/04/2019',
            'reason' => 'Moved to Block A store',
        ], $this->userId, 'Hanna Manager');

        $custUc->recordMovement([
            'action_type' => 'transfer',
            'asset_id' => $a2,
            'to_location_id' => $rmBId,
            'to_custodian_name' => 'Block B Lead',
            'condition_label' => 'Good',
            'handover_date_ec' => '10/04/2019',
            'reason' => 'Relocated to Block B',
        ], $this->userId, 'Hanna Manager');

        // 3. Receive & issue inventory in Block A Store and Block B Room 101.
        $invCat = $invCatUc->createCategory(['name' => 'Supplies', 'code' => 'SUP'], $this->userId, 'Hanna Manager');
        $paper = $invCatUc->createItem([
            'name' => 'Chalk Box',
            'sku' => 'CHK-01',
            'category_id' => $invCat['id'],
            'item_type' => 'consumable',
            'base_unit' => 'pcs',
            'min_stock_qty' => '5',
            'default_location_id' => $storeId,
        ], $this->userId, 'Hanna Manager');
        $marker = $invCatUc->createItem([
            'name' => 'Marker',
            'sku' => 'MRK-01',
            'category_id' => $invCat['id'],
            'item_type' => 'consumable',
            'base_unit' => 'pcs',
            'min_stock_qty' => '2',
            'default_location_id' => $rmAId,
        ], $this->userId, 'Hanna Manager');

        $invMovUc->receive([
            'item_id' => $paper['id'], 'location_id' => $storeId, 'quantity' => '4', 'unit' => 'pcs',
            'date_ec' => '11/04/2019', 'supplier_name' => 'Addis Supply', 'unit_cost' => '100',
        ], $this->userId, 'Hanna Manager');
        $invMovUc->receive([
            'item_id' => $paper['id'], 'location_id' => $rmBId, 'quantity' => '10', 'unit' => 'pcs',
            'date_ec' => '11/04/2019', 'supplier_name' => 'Addis Supply', 'unit_cost' => '100',
        ], $this->userId, 'Hanna Manager');
        $invMovUc->receive([
            'item_id' => $marker['id'], 'location_id' => $rmAId, 'quantity' => '3', 'unit' => 'pcs',
            'date_ec' => '09/04/2019', 'supplier_name' => 'Addis Supply', 'unit_cost' => '50',
        ], $this->userId, 'Hanna Manager');
        $invMovUc->issue([
            'item_id' => $marker['id'], 'location_id' => $rmAId, 'quantity' => '3', 'unit' => 'pcs',
            'date_ec' => '12/04/2019', 'recipient_name' => 'Teacher A', 'purpose' => 'Class',
        ], $this->userId, 'Hanna Manager');

        // 4. Verify LocationDetailReadModel across Block A subtree vs direct.
        $allById = LocationHierarchy::indexById($locRepo->listAll());
        $bldASubtree = LocationHierarchy::descendantIds($allById, $bldAId, true);
        self::assertCount(4, $bldASubtree);

        $directSum = $readModel->summaryForLocations([$bldAId], true, true, true, true);
        self::assertSame(0, $directSum['asset_count']);
        self::assertSame(0, $directSum['inventory_sku_count']);
        self::assertSame(0, $directSum['total_movement_count']);

        $subSum = $readModel->summaryForLocations($bldASubtree, true, true, true, true);
        self::assertSame(1, $subSum['asset_count']); // a1 is in Store A; a2 moved to Block B
        self::assertSame(3000000, $subSum['total_nbv_cents']);
        self::assertSame(1, $subSum['inventory_sku_count']); // paper in Store A (marker is now 0)
        self::assertSame(1, $subSum['inventory_low_stock_count']); // 4 <= min 5
        self::assertSame(2, $subSum['custody_movement_count']); // a1 internal, a2 out
        self::assertSame(3, $subSum['inventory_movement_count']); // paper rcv, marker rcv, marker iss
        self::assertSame(5, $subSum['total_movement_count']);

        // Distinct SKU count across whole campus (paper in both blocks = 1 SKU).
        $campusIds = LocationHierarchy::descendantIds($allById, $campusId, true);
        $campusSum = $readModel->summaryForLocations($campusIds, true, true, false, false);
        self::assertSame(2, $campusSum['asset_count']);
        self::assertSame(1, $campusSum['inventory_sku_count']);
        self::assertSame(0, $campusSum['total_movement_count']); // restricted flags respected

        // Inventory balances toggle includeZero.
        self::assertSame(1, $readModel->listInventoryBalances($bldASubtree, false)['total']);
        self::assertSame(2, $readModel->listInventoryBalances($bldASubtree, true)['total']);

        // Unified movements ordering & direction classification on Block A subtree.
        $movs = $readModel->listMovements($bldASubtree, true, true, 'all', 1, 10);
        self::assertSame(5, $movs['total']);
        self::assertSame('12/04/2019', $movs['items'][0]['date_ec']); // marker issue first
        self::assertSame('out', $movs['items'][0]['direction']);
        self::assertSame('in', $movs['items'][1]['direction']); // paper rcv 11/04
        $custOnly = $readModel->listMovements($bldASubtree, true, true, 'custody', 1, 10);
        self::assertSame(2, $custOnly['total']);
        self::assertSame('out', $custOnly['items'][0]['direction']); // 10/04 rmA -> rmB
        self::assertSame('internal', $custOnly['items'][1]['direction']); // 09/04 rmA -> storeA

        // Top inventory locations.
        $topInv = $readModel->topInventoryLocations(5);
        self::assertCount(2, $topInv);

        // 5. Deactivation & reactivation guards.
        // Active child blocks deactivating Block A.
        try {
            $dirUc->toggleLocation($bldAId, false, $this->userId, 'Hanna Manager');
            self::fail('Expected active child deactivation block.');
        } catch (AssetValidationException $e) {
            self::assertStringContainsString('active sub-location', $e->firstError());
        }

        // Active asset blocks deactivating Store A (checked before stock).
        try {
            $dirUc->toggleLocation($storeId, false, $this->userId, 'Hanna Manager');
            self::fail('Expected active asset deactivation block.');
        } catch (AssetValidationException $e) {
            self::assertStringContainsString('non-disposed asset', $e->firstError());
        }

        // Move a1 out to rmA, then stocked inventory still blocks deactivating Store A.
        $custUc->recordMovement([
            'action_type' => 'transfer',
            'asset_id' => $a1,
            'to_location_id' => $rmAId,
            'to_custodian_name' => 'Teacher A',
            'condition_label' => 'Good',
            'handover_date_ec' => '13/04/2019',
            'reason' => 'Returned to room',
        ], $this->userId, 'Hanna Manager');
        try {
            $dirUc->toggleLocation($storeId, false, $this->userId, 'Hanna Manager');
            self::fail('Expected stocked inventory deactivation block.');
        } catch (AssetValidationException $e) {
            self::assertStringContainsString('inventory item', $e->firstError());
        }

        // Issue remaining 4 chalk -> Store A can now be deactivated.
        $invMovUc->issue([
            'item_id' => $paper['id'], 'location_id' => $storeId, 'quantity' => '4', 'unit' => 'pcs',
            'date_ec' => '13/04/2019', 'recipient_name' => 'Teacher A', 'purpose' => 'Cleared',
        ], $this->userId, 'Hanna Manager');
        $dirUc->toggleLocation($storeId, false, $this->userId, 'Hanna Manager');
        self::assertFalse($locRepo->find($storeId)['is_active']);

        // Create empty branch under Campus: Temp -> TempChild, deactivate child then parent, verify child cannot reactivate while parent is inactive.
        $tmpId = $dirUc->saveLocation(null, ['code' => 'TMP-1', 'name' => 'Temp Wing', 'parent_id' => $campusId], $this->userId, 'Hanna Manager');
        $tmpChildId = $dirUc->saveLocation(null, ['code' => 'TMP-1A', 'name' => 'Temp Room', 'parent_id' => $tmpId], $this->userId, 'Hanna Manager');
        $dirUc->toggleLocation($tmpChildId, false, $this->userId, 'Hanna Manager');
        $dirUc->toggleLocation($tmpId, false, $this->userId, 'Hanna Manager');
        try {
            $dirUc->toggleLocation($tmpChildId, true, $this->userId, 'Hanna Manager');
            self::fail('Expected inactive parent reactivation block.');
        } catch (AssetValidationException $e) {
            self::assertStringContainsString('parent location is inactive', $e->firstError());
        }
        $dirUc->toggleLocation($tmpId, true, $this->userId, 'Hanna Manager');
        $dirUc->toggleLocation($tmpChildId, true, $this->userId, 'Hanna Manager');
        self::assertTrue($locRepo->find($tmpChildId)['is_active']);

        // Audit record carries before_json and after_json on reparenting.
        $dirUc->saveLocation($tmpChildId, ['code' => 'TMP-1A', 'name' => 'Temp Room', 'parent_id' => $campusId], $this->userId, 'Hanna Manager');
        $auditRow = $this->pdo->prepare("SELECT before_json, after_json FROM business_audit_events WHERE operation = 'location.updated' AND entity_id = :id ORDER BY id DESC LIMIT 1");
        $auditRow->execute([':id' => $tmpChildId]);
        $row = $auditRow->fetch(PDO::FETCH_ASSOC);
        self::assertIsArray($row);
        $before = json_decode((string) $row['before_json'], true, 512, JSON_THROW_ON_ERROR);
        $after = json_decode((string) $row['after_json'], true, 512, JSON_THROW_ON_ERROR);
        self::assertSame($tmpId, $before['parent_id']);
        self::assertSame($campusId, $after['parent_id']);
    }
}
