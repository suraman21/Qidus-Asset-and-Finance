<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Platform\Access\PermissionCatalog;
use App\Platform\Access\PlatformPolicyUpgrader;
use App\Platform\Search\Application\GlobalSearchUseCase;
use App\Platform\Search\Application\SearchIndexer;
use App\Platform\Search\Domain\AmharicNormalizer;
use App\Platform\Search\Domain\SearchCatalog;
use App\Platform\Search\Infrastructure\MariaDbSearchEngine;
use App\Platform\Search\Infrastructure\SearchIndexRepository;
use App\Platform\Search\Infrastructure\SearchSourceExtractor;
use PDO;
use PHPUnit\Framework\TestCase;

final class GlobalSearchTest extends TestCase
{
    private ?PDO $pdo = null;
    private int $docPoId = 0;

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
            'search_documents', 'search_index_state',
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
        foreach (preg_split('/;\s*(?:\r?\n|$)/', (string) $sql, -1, PREG_SPLIT_NO_EMPTY) as $stmt) {
            if (trim($stmt) !== '') {
                $this->pdo->exec(trim($stmt));
            }
        }
        PlatformPolicyUpgrader::ensureAssetSchema($this->pdo);
        PlatformPolicyUpgrader::ensureInventorySchema($this->pdo);
        PlatformPolicyUpgrader::ensureProcurementSchema($this->pdo);
        PlatformPolicyUpgrader::ensureDocumentsSchema($this->pdo);
        PlatformPolicyUpgrader::ensureSearchSchema($this->pdo);

        // Seed representative Amharic & English records across all 12 entity types.
        $this->pdo->exec("INSERT INTO asset_categories (code, name, is_active) VALUES ('OFF', 'የጽሕፈት መሣሪያ', 1)");
        $catId = (int) $this->pdo->lastInsertId();

        $this->pdo->exec("INSERT INTO asset_locations (code, name, location_type, is_active) VALUES ('BLD-A', 'አዲስ ሕንፃ', 'Building', 1)");
        $locId = (int) $this->pdo->lastInsertId();

        $this->pdo->exec("INSERT INTO assets (asset_number, name, category_id, location_id, custodian_name, serial_number, status, notes)
            VALUES
            ('AST-000001', 'የጽሕፈት ጠረጴዛ', {$catId}, {$locId}, 'አበበ ሠራተኛ', 'SN-9901', 'in_service', 'Shared token QIDUSMARK'),
            ('AST-000002', 'Dell Optiplex', {$catId}, {$locId}, 'Kebede', 'SN-9902', 'in_service', 'Replaces AST-000001 temporarily')");
        $assetId = (int) $this->pdo->lastInsertId();
        $firstAssetId = (int) $this->pdo->query("SELECT id FROM assets WHERE asset_number='AST-000001'")->fetchColumn();

        $this->pdo->exec("INSERT INTO asset_custody_records (reference_code, asset_id, action_type, to_custodian_name, handover_date_ec, handover_year, handover_month, handover_day, condition_label, issuing_user_name, is_current, notes)
            VALUES ('CST-000001', {$firstAssetId}, 'assign', 'አበበ ሠራተኛ', '08/04/2019', 2019, 4, 8, 'Good', 'Manager', 1, 'QIDUSMARK custody')");

        $this->pdo->exec("INSERT INTO asset_maintenance_records (reference_code, asset_id, status, priority, title, problem_description, reported_date_ec, reported_year, reported_month, reported_day, reported_by_name)
            VALUES ('MNT-000001', {$assetId}, 'reported', 'medium', 'Fan repair', 'Noisy fan QIDUSMARK', '08/04/2019', 2019, 4, 8, 'Manager')");

        $this->pdo->exec("INSERT INTO inventory_categories (code, name, is_active) VALUES ('STA', 'Stationery', 1)");
        $icId = (int) $this->pdo->lastInsertId();

        $this->pdo->exec("INSERT INTO inventory_items (item_code, sku, name, description, category_id, item_type, base_unit, is_active)
            VALUES ('ITM-000001', 'SKU-A4-01', 'A4 ዕቃ ወረቀት', 'QIDUSMARK ream', {$icId}, 'consumable', 'ream', 1)");
        $itemId = (int) $this->pdo->lastInsertId();

        $this->pdo->exec("INSERT INTO inventory_movements (reference_code, movement_type, item_id, location_id, entered_qty, entered_unit, base_qty_delta, balance_after, movement_date_ec, movement_year, movement_month, movement_day, notes)
            VALUES ('MOV-000001', 'receive', {$itemId}, {$locId}, 10.000, 'ream', 10.000, 10.000, '08/04/2019', 2019, 4, 8, 'QIDUSMARK receipt')");

        $this->pdo->exec("INSERT INTO procurement_suppliers (supplier_code, name, tin_number, is_active)
            VALUES ('SUP-000001', 'Ethio ፀሐይ Trading', '0011223344', 1)");
        $supId = (int) $this->pdo->lastInsertId();

        $this->pdo->exec("INSERT INTO procurement_requests (request_number, title, requesting_department, priority, status, request_date_ec, request_year, request_month, request_day, reason, estimated_total_cents, requested_by_name)
            VALUES ('PR-000001', 'ዓመታዊ ግዥ', 'Administration', 'medium', 'approved', '08/04/2019', 2019, 4, 8, 'QIDUSMARK annual', 100000, 'Officer')");
        $prId = (int) $this->pdo->lastInsertId();

        $this->pdo->exec("INSERT INTO procurement_orders (po_number, request_id, supplier_id, supplier_name, delivery_location_id, order_date_ec, order_year, order_month, order_day, status, subtotal_cents, tax_cents, total_cents, payment_status, issued_by_name, notes)
            VALUES ('PO-000001', {$prId}, {$supId}, 'Ethio ፀሐይ Trading', {$locId}, '08/04/2019', 2019, 4, 8, 'issued', 100000, 15000, 115000, 'unlinked', 'Officer', 'QIDUSMARK order')");
        $poId = (int) $this->pdo->lastInsertId();

        $this->pdo->exec("INSERT INTO procurement_receipts (grn_number, order_id, location_id, received_date_ec, received_year, received_month, received_day, received_by_name, notes)
            VALUES ('GRN-000001', {$poId}, {$locId}, '08/04/2019', 2019, 4, 8, 'Storekeeper', 'QIDUSMARK grn')");

        $sha = str_repeat('a', 64);
        $this->pdo->exec("INSERT INTO documents (document_number, module, entity_type, entity_id, entity_code, category, title, original_filename, storage_disk, storage_key, mime_type, extension, size_bytes, sha256, uploaded_by_name)
            VALUES
            ('DOC-000001', 'assets', 'asset', {$firstAssetId}, 'AST-000001', 'invoice', 'Asset Invoice QIDUSMARK', 'inv.pdf', 'local_private', 'k1', 'application/pdf', 'pdf', 120, '{$sha}', 'Manager'),
            ('DOC-000002', 'procurement', 'purchase_order', {$poId}, 'PO-000001', 'purchase_order', 'PO Contract QIDUSMARK', 'po.pdf', 'local_private', 'k2', 'application/pdf', 'pdf', 120, '{$sha}', 'Officer'),
            ('DOC-000003', 'general', 'general', NULL, NULL, 'other', 'General Policy QIDUSMARK', 'gen.pdf', 'local_private', 'k3', 'application/pdf', 'pdf', 120, '{$sha}', 'Manager'),
            ('DOC-000004', 'general', 'general', NULL, NULL, 'other', 'Deleted File QIDUSMARK', 'del.pdf', 'local_private', 'k4', 'application/pdf', 'pdf', 120, '{$sha}', 'Manager')");
        $this->pdo->exec("UPDATE documents SET deleted_at = UTC_TIMESTAMP(6) WHERE document_number = 'DOC-000004'");
        $this->docPoId = (int) $this->pdo->query("SELECT id FROM documents WHERE document_number='DOC-000002'")->fetchColumn();
    }

    public function testAmharicHomophoneSearchRankingQrAndSyncLifecycle(): void
    {
        assert($this->pdo !== null);
        $uc = $this->makeUseCase($indexer);
        $allowAll = $this->roleAllows('asset_manager');

        // Lazy sync populates index automatically on first query.
        $res = $uc->execute('ፅህፈት ሰራተኛ', null, null, 1, $allowAll);
        self::assertGreaterThanOrEqual(1, $res->total);
        $codes = array_map(static fn ($h): string => $h->code, $res->hits);
        self::assertContains('AST-000001', $codes);
        self::assertTrue($res->query->hasEthiopic);

        // Second query with zero DB changes performs zero type rebuilds.
        self::assertSame([], $indexer->syncIfStale(SearchCatalog::allTypes()));

        // Short 2-char Ethiopic homophone `እቃ` finds `ዕቃ` (both item and its stock movement, beating InnoDB FULLTEXT 3-char limit).
        $resItem = $uc->execute('እቃ', null, null, 1, $allowAll);
        $itemCodes = array_map(static fn ($h): string => $h->code, $resItem->hits);
        sort($itemCodes);
        self::assertSame(['ITM-000001', 'MOV-000001'], $itemCodes);
        $resItemOnly = $uc->execute('እቃ', null, SearchCatalog::TYPE_INVENTORY_ITEM, 1, $allowAll);
        self::assertSame(['ITM-000001'], array_map(static fn ($h): string => $h->code, $resItemOnly->hits));

        // ዓዲስ ህንጻ -> አዲስ ሕንፃ; ጸሀይ -> ፀሐይ; አመታዊ -> ዓመታዊ.
        self::assertContains('BLD-A', array_map(static fn ($h): string => $h->code, $uc->execute('ዓዲስ ህንጻ', null, null, 1, $allowAll)->hits));
        self::assertContains('SUP-000001', array_map(static fn ($h): string => $h->code, $uc->execute('ጸሀይ', null, null, 1, $allowAll)->hits));
        self::assertContains('PR-000001', array_map(static fn ($h): string => $h->code, $uc->execute('አመታዊ', null, null, 1, $allowAll)->hits));

        // Exact code outranks a body mention of the same code, and QR envelope strips + boosts.
        $resCode = $uc->execute('QIDUS:ASSET:AST-000001', null, null, 1, $allowAll);
        self::assertSame(SearchCatalog::TYPE_ASSET, $resCode->query->strippedQrType);
        self::assertSame('AST-000001', $resCode->hits[0]->code);
        self::assertGreaterThan($resCode->hits[1]->score, $resCode->hits[0]->score);

        // Compact code without hyphen matches.
        self::assertContains('AST-000001', array_map(static fn ($h): string => $h->code, $uc->execute('AST000001', null, null, 1, $allowAll)->hits));

        // Soft-deleted document is never indexed or returned.
        $allMark = $uc->execute('QIDUSMARK', null, null, 1, $allowAll, 50);
        $markCodes = array_map(static fn ($h): string => $h->code, $allMark->hits);
        self::assertNotContains('DOC-000004', $markCodes);
        self::assertContains('DOC-000002', $markCodes);

        // Soft-deleting DOC-000002 immediately removes it on next query via watermark sync.
        $this->pdo->exec("UPDATE documents SET deleted_at = UTC_TIMESTAMP(6) WHERE id = {$this->docPoId}");
        $afterDel = $uc->execute('QIDUSMARK', null, SearchCatalog::TYPE_DOCUMENT, 1, $allowAll, 50);
        $afterCodes = array_map(static fn ($h): string => $h->code, $afterDel->hits);
        self::assertNotContains('DOC-000002', $afterCodes);
        self::assertContains('DOC-000001', $afterCodes);
        self::assertContains('DOC-000003', $afterCodes);
    }

    public function testStrictRbacIsolationAndDocumentParentPermissionEnforcement(): void
    {
        $uc = $this->makeUseCase($indexer);
        $counts = $indexer->rebuildAll();
        self::assertCount(12, $counts);

        // Super Admin / zero-grant caller gets strictly zero hits and zero facet counts.
        $denyAll = static fn (string $r, string $a): bool => false;
        $saRes = $uc->execute('QIDUSMARK', null, null, 1, $denyAll);
        self::assertSame(0, $saRes->total);
        self::assertSame([], $saRes->hits);
        self::assertSame([], $saRes->countsByType);
        self::assertSame([], $saRes->countsByModule);

        // Caller with documents:files:view + assets:register:view (NO procurement:orders:view)
        // can see asset-linked DOC-000001 and general DOC-000003, NEVER PO-linked DOC-000002 or PO-000001.
        $assetDocsOnly = static fn (string $r, string $a): bool => in_array([$r, $a], [
            ['assets:register', 'view'],
            ['documents:files', 'view'],
        ], true);
        $scoped = $uc->execute('QIDUSMARK', null, null, 1, $assetDocsOnly, 50);
        $scopedCodes = array_map(static fn ($h): string => $h->code, $scoped->hits);
        sort($scopedCodes);
        self::assertSame(['AST-000001', 'DOC-000001', 'DOC-000003'], $scopedCodes);
        self::assertSame(2, $scoped->countsByType[SearchCatalog::TYPE_DOCUMENT]);
        self::assertArrayNotHasKey(SearchCatalog::TYPE_PURCHASE_ORDER, $scoped->countsByType);
        self::assertArrayNotHasKey(SearchCatalog::MODULE_PROCUREMENT, $scoped->countsByModule);

        // Attempting to force an unauthorized `type=purchase_order` filter never returns procurement rows.
        $forged = $uc->execute('PO-000001', null, SearchCatalog::TYPE_PURCHASE_ORDER, 1, $assetDocsOnly);
        self::assertNull($forged->query->entityType);
        self::assertSame(0, $forged->total);
        self::assertSame([], $forged->hits);
    }

    public function testCliReindexScriptPassesSyntaxCheckAndRuns(): void
    {
        $script = dirname(__DIR__, 2) . '/bin/search-reindex.php';
        self::assertFileExists($script);
        $lintOut = [];
        $lintCode = 0;
        exec('php -l ' . escapeshellarg($script) . ' 2>&1', $lintOut, $lintCode);
        self::assertSame(0, $lintCode, implode("\n", $lintOut));

        $envPrefix = sprintf(
            'DB_HOST=%s DB_PORT=%s DB_NAME=%s DB_USER=%s DB_PASSWORD=%s ',
            escapeshellarg((string) (getenv('TEST_DB_HOST') ?: '127.0.0.1')),
            escapeshellarg((string) (getenv('TEST_DB_PORT') ?: '3306')),
            escapeshellarg((string) (getenv('TEST_DB_NAME') ?: 'qidus_test')),
            escapeshellarg((string) (getenv('TEST_DB_USER') ?: 'root')),
            escapeshellarg((string) (getenv('TEST_DB_PASSWORD') ?: '')),
        );
        $out = [];
        $code = 0;
        exec($envPrefix . 'php ' . escapeshellarg($script) . ' --json 2>&1', $out, $code);
        self::assertSame(0, $code, implode("\n", $out));
        $decoded = json_decode(implode("\n", $out), true, 512, JSON_THROW_ON_ERROR);
        self::assertTrue($decoded['ok']);
        self::assertSame('rebuild', $decoded['mode']);
        self::assertSame(15, $decoded['total_indexed']); // 2 assets + 1 each of 10 types + 3 non-deleted docs
    }

    private function makeUseCase(?SearchIndexer &$indexer = null): GlobalSearchUseCase
    {
        assert($this->pdo !== null);
        $normalizer = new AmharicNormalizer();
        $indexer = new SearchIndexer(
            new SearchSourceExtractor($this->pdo),
            new SearchIndexRepository($this->pdo, $normalizer),
        );
        return new GlobalSearchUseCase($normalizer, new MariaDbSearchEngine($this->pdo), $indexer);
    }

    /** @return callable(string, string): bool */
    private function roleAllows(string $role): callable
    {
        $granted = [];
        foreach (PermissionCatalog::defaultPoliciesForRole($role) as [$r, $a]) {
            $granted[$r . '|' . $a] = true;
        }
        return static fn (string $r, string $a): bool => isset($granted[$r . '|' . $a]);
    }
}
