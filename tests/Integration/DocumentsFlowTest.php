<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Platform\Access\PermissionCatalog;
use App\Platform\Access\PlatformPolicyUpgrader;
use App\Platform\Audit\BusinessAuditWriter;
use App\Platform\Documents\Application\ManageDocumentsUseCase;
use App\Platform\Documents\Domain\DocumentCatalog;
use App\Platform\Documents\Domain\DocumentFileValidator;
use App\Platform\Documents\Domain\DocumentValidationException;
use App\Platform\Documents\Infrastructure\DocumentRepository;
use App\Platform\Numbering\SequenceNumberGenerator;
use App\Platform\Storage\LocalPrivateFileStorage;
use PDO;
use PHPUnit\Framework\TestCase;

final class DocumentsFlowTest extends TestCase
{
    private const string PNG_1X1_B64 = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAIAAACQd1PeAAAADElEQVR4nGNQSFgAAAHEASFiX4r9AAAAAElFTkSuQmCC';
    private const string MINIMAL_PDF = "%PDF-1.4\n1 0 obj<</Type/Catalog>>endobj\n%%EOF\n";

    private ?PDO $pdo = null;
    private string $tmpDir = '';
    private string $storageDir = '';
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
            'security_audit_events', 'login_throttles', 'casbin_rule', 'user_roles',
            'users', 'roles', 'installation_state',
        ] as $table) {
            $this->pdo->exec('DROP TABLE IF EXISTS `' . $table . '`');
        }
        $this->pdo->exec('SET FOREIGN_KEY_CHECKS=1');

        $schemaDir = dirname(__DIR__, 2) . '/database/schema';
        foreach (['identity.sql', 'assets.sql', 'inventory.sql', 'procurement.sql', 'documents.sql'] as $file) {
            $sql = preg_replace('/^\s*--.*$/m', '', (string) file_get_contents($schemaDir . '/' . $file));
            foreach (preg_split('/;\s*(?:\r?\n|$)/', (string) $sql, -1, PREG_SPLIT_NO_EMPTY) as $stmt) {
                if (trim($stmt) !== '') {
                    $this->pdo->exec(trim($stmt));
                }
            }
        }

        PlatformPolicyUpgrader::seedDefaultAssetSequences($this->pdo);
        $hash = password_hash('SecretPassword123!', PASSWORD_DEFAULT);
        $this->pdo->exec("INSERT INTO users (username,username_normalized,display_name,password_hash,status) VALUES ('doc_mgr','doc_mgr','Doc Manager','{$hash}','active')");
        $this->userId = (int) $this->pdo->lastInsertId();

        $this->tmpDir = sys_get_temp_dir() . '/qidus_doc_int_' . bin2hex(random_bytes(6));
        $this->storageDir = $this->tmpDir . '/private_storage';
        mkdir($this->tmpDir, 0750, true);
    }

    protected function tearDown(): void
    {
        if ($this->pdo instanceof PDO) {
            $this->pdo->exec('SET FOREIGN_KEY_CHECKS=0');
            $this->pdo->exec('DROP TABLE IF EXISTS `documents`');
            $this->pdo->exec('SET FOREIGN_KEY_CHECKS=1');
        }
        if ($this->tmpDir !== '' && is_dir($this->tmpDir)) {
            $this->removeDir($this->tmpDir);
        }
    }

    public function testUploadSearchObjectLevelFilterDownloadAuditDeleteAndRetentionLocks(): void
    {
        assert($this->pdo instanceof PDO);
        $repo = new DocumentRepository($this->pdo);
        $storage = new LocalPrivateFileStorage($this->storageDir);
        $validator = new DocumentFileValidator();
        $sequences = new SequenceNumberGenerator($this->pdo);
        $audit = new BusinessAuditWriter($this->pdo);
        $uc = new ManageDocumentsUseCase($this->pdo, $repo, $storage, $validator, $sequences, $audit);

        // Seed a category, location, and fixed asset.
        $this->pdo->exec("INSERT INTO asset_categories (code, name, is_active) VALUES ('IT', 'IT Equipment', 1)");
        $catId = (int) $this->pdo->lastInsertId();
        $this->pdo->exec("INSERT INTO asset_locations (code, name, is_active) VALUES ('HQ', 'Headquarters', 1)");
        $locId = (int) $this->pdo->lastInsertId();
        $assetCode = 'AST-000001';
        $this->pdo->prepare("INSERT INTO assets (asset_number, name, category_id, location_id, status, acquisition_date_ec, acquisition_cost_cents, created_by) VALUES (:code, 'Dell Latitude 5440', :cid, :lid, 'in_service', '15/02/2019 E.C.', 8500000, :uid)")
            ->execute(['code' => $assetCode, 'cid' => $catId, 'lid' => $locId, 'uid' => $this->userId]);
        $assetId = (int) $this->pdo->lastInsertId();

        // 1. Upload general PDF.
        $pdfPath = $this->writeTmp('policy.pdf', self::MINIMAL_PDF);
        $gen = $uc->upload($pdfPath, 'Asset Policy 2019.pdf', [
            'entity_type' => DocumentCatalog::TYPE_GENERAL,
            'category' => 'manual',
            'title' => 'Asset Policy',
        ], $this->userId, 'Doc Manager');

        self::assertSame('DOC-000001', $gen['document_number']);
        self::assertSame('pdf', $gen['extension']);
        self::assertFalse($gen['is_image']);
        self::assertSame(hash('sha256', self::MINIMAL_PDF), $gen['sha256']);
        self::assertTrue($storage->exists((string) $gen['storage_key']));

        // 2. Upload PNG linked to asset by lowercase entity_code.
        $pngPath = $this->writeTmp('laptop.png', (string) base64_decode(self::PNG_1X1_B64, true));
        $photo = $uc->upload($pngPath, 'laptop_front.png', [
            'entity_type' => DocumentCatalog::TYPE_ASSET,
            'entity_code' => strtolower($assetCode),
            'category' => 'photo',
            'notes' => 'Front angle on receipt',
        ], $this->userId, 'Doc Manager');

        self::assertSame('DOC-000002', $photo['document_number']);
        self::assertSame($assetId, $photo['entity_id']);
        self::assertSame($assetCode, $photo['entity_code']);
        self::assertTrue($photo['is_image']);
        self::assertSame('/asset/items/' . $assetId . '?tab=documents', $photo['entity_url']);
        self::assertSame(1, $repo->countForEntity(DocumentCatalog::TYPE_ASSET, $assetId));

        // 3. Record download writes audit event.
        $uc->recordDownload($gen, $this->userId, 'Doc Manager');
        $upCount = (int) $this->pdo->query("SELECT COUNT(*) FROM business_audit_events WHERE operation='document.uploaded' AND entity_code='DOC-000001'")->fetchColumn();
        $dlCount = (int) $this->pdo->query("SELECT COUNT(*) FROM business_audit_events WHERE operation='document.downloaded' AND entity_code='DOC-000001'")->fetchColumn();
        self::assertSame(1, $upCount);
        self::assertSame(1, $dlCount);

        // 4. Object-level RBAC scoping in search() & summary().
        $procAllows = self::roleAllows('procurement_officer');
        $procViewTypes = DocumentCatalog::allowedViewTypes($procAllows);
        self::assertNotContains(DocumentCatalog::TYPE_ASSET, $procViewTypes);
        self::assertContains(DocumentCatalog::TYPE_GENERAL, $procViewTypes);
        self::assertContains(DocumentCatalog::TYPE_PURCHASE_ORDER, $procViewTypes);

        $procSearch = $repo->search($procViewTypes);
        self::assertSame(1, $procSearch['total']);
        self::assertSame('DOC-000001', $procSearch['items'][0]['document_number']);
        self::assertSame(1, $repo->summary($procViewTypes)['total_count']);

        $allTypes = array_keys(DocumentCatalog::ENTITY_TYPES);
        self::assertSame(2, $repo->summary($allTypes)['total_count']);
        self::assertSame(1, $repo->summary($allTypes)['image_count']);
        self::assertSame(1, $repo->summary($allTypes)['linked_count']);
        self::assertSame(1, $repo->search($allTypes, ['q' => 'laptop'])['total']);
        self::assertSame(1, $repo->search($allTypes, ['category' => 'manual'])['total']);

        // 5. Reject non-existent entity_code without creating orphan files or advancing DOC sequence.
        $seqBefore = (int) $this->pdo->query("SELECT next_number FROM asset_sequences WHERE series_key='DOC'")->fetchColumn();
        try {
            $uc->upload($pdfPath, 'bad.pdf', [
                'entity_type' => DocumentCatalog::TYPE_ASSET,
                'entity_code' => 'AST-999999',
            ], $this->userId, 'Doc Manager');
            self::fail('Expected DocumentValidationException for unknown asset code');
        } catch (DocumentValidationException $e) {
            self::assertArrayHasKey('entity_code', $e->errors());
        }
        self::assertSame($seqBefore, (int) $this->pdo->query("SELECT next_number FROM asset_sequences WHERE series_key='DOC'")->fetchColumn());

        // 6. Delete general doc succeeds and removes physical file + writes audit event.
        $uc->delete($gen, 'Superseded version', $this->userId, 'Doc Manager');
        self::assertNull($repo->findById((int) $gen['id']));
        self::assertNotNull($repo->findById((int) $gen['id'], true));
        self::assertFalse($storage->exists((string) $gen['storage_key']));
        self::assertSame(1, (int) $this->pdo->query("SELECT COUNT(*) FROM business_audit_events WHERE operation='document.deleted' AND entity_code='DOC-000001'")->fetchColumn());

        // 7. Audit retention lock: disposed asset blocks deletion and keeps physical file.
        $this->pdo->prepare("UPDATE assets SET status='disposed' WHERE id=:id")->execute(['id' => $assetId]);
        try {
            $uc->delete($photo, 'Try delete', $this->userId, 'Doc Manager');
            self::fail('Expected retention lock on disposed asset');
        } catch (DocumentValidationException $e) {
            self::assertStringContainsString('disposed asset', $e->firstError());
        }
        self::assertNotNull($repo->findById((int) $photo['id']));
        self::assertTrue($storage->exists((string) $photo['storage_key']));

        // 8. Audit retention lock: approved disposal request blocks deletion.
        $this->pdo->prepare("INSERT INTO asset_requests (request_type, reference_code, title, status, asset_id, requested_by_user_id, requested_by_name) VALUES ('disposal','DSP-000001','Dispose laptop','approved',:aid,:uid,'Doc Manager')")
            ->execute(['aid' => $assetId, 'uid' => $this->userId]);
        $dispId = (int) $this->pdo->lastInsertId();
        $dispDoc = $uc->upload($pdfPath, 'disposal_signoff.pdf', [
            'entity_type' => DocumentCatalog::TYPE_DISPOSAL,
            'entity_id' => $dispId,
        ], $this->userId, 'Doc Manager');
        try {
            $uc->delete($dispDoc, null, $this->userId, 'Doc Manager');
            self::fail('Expected retention lock on approved disposal request');
        } catch (DocumentValidationException $e) {
            self::assertStringContainsString('approved disposal', $e->firstError());
        }

        // 9. Audit retention lock: posted goods receipt (has a posted line) blocks deletion; unposted GRN stays deletable.
        $this->pdo->exec("INSERT INTO procurement_suppliers (supplier_code, name, is_active) VALUES ('SUP-000001', 'Acme', 1)");
        $supId = (int) $this->pdo->lastInsertId();
        $this->pdo->prepare("INSERT INTO procurement_requests (request_number, title, requesting_department, status, request_date_ec, request_year, request_month, request_day, reason, requested_by_user_id, requested_by_name) VALUES ('PR-000001','Laptop PR','IT','ordered','15/02/2019 E.C.',2019,2,15,'Need laptop',:uid,'Doc Manager')")
            ->execute(['uid' => $this->userId]);
        $prId = (int) $this->pdo->lastInsertId();
        $this->pdo->prepare("INSERT INTO procurement_request_lines (request_id, line_no, item_kind, description, requested_qty) VALUES (:prid, 1, 'asset', 'Laptop', 1.000)")
            ->execute(['prid' => $prId]);
        $prlId = (int) $this->pdo->lastInsertId();
        $this->pdo->prepare("INSERT INTO procurement_orders (po_number, request_id, supplier_id, supplier_name, delivery_location_id, order_date_ec, order_year, order_month, order_day, status, total_cents, issued_by_user_id, issued_by_name) VALUES ('PO-000001',:prid,:sid,'Acme',:lid,'15/02/2019 E.C.',2019,2,15,'issued',1000,:uid,'Doc Manager')")
            ->execute(['prid' => $prId, 'sid' => $supId, 'lid' => $locId, 'uid' => $this->userId]);
        $poId = (int) $this->pdo->lastInsertId();
        $this->pdo->prepare("INSERT INTO procurement_order_lines (order_id, request_line_id, line_no, item_kind, description, ordered_qty) VALUES (:poid, :prlid, 1, 'asset', 'Laptop', 1.000)")
            ->execute(['poid' => $poId, 'prlid' => $prlId]);
        $polId = (int) $this->pdo->lastInsertId();
        $this->pdo->prepare("INSERT INTO procurement_receipts (grn_number, order_id, location_id, received_date_ec, received_year, received_month, received_day, received_by_user_id, received_by_name) VALUES ('GRN-000001',:poid,:lid,'16/02/2019 E.C.',2019,2,16,:uid,'Doc Manager')")
            ->execute(['poid' => $poId, 'lid' => $locId, 'uid' => $this->userId]);
        $grnId = (int) $this->pdo->lastInsertId();
        $this->pdo->prepare("INSERT INTO procurement_receipt_lines (receipt_id, order_line_id, item_kind, accepted_qty, posting_status) VALUES (:gid, :polid, 'asset', 1.000, 'posted')")
            ->execute(['gid' => $grnId, 'polid' => $polId]);
        $grnDoc = $uc->upload($pdfPath, 'waybill.pdf', [
            'entity_type' => DocumentCatalog::TYPE_GOODS_RECEIPT,
            'entity_id' => $grnId,
        ], $this->userId, 'Doc Manager');
        try {
            $uc->delete($grnDoc, null, $this->userId, 'Doc Manager');
            self::fail('Expected retention lock on posted GRN');
        } catch (DocumentValidationException $e) {
            self::assertStringContainsString('posted goods receipt', $e->firstError());
        }

        // 10. Verify role matrix helpers across auditor & procurement_officer.
        $audAllows = self::roleAllows('auditor');
        self::assertTrue(DocumentCatalog::canViewEntityType(DocumentCatalog::TYPE_ASSET, $audAllows));
        self::assertFalse(DocumentCatalog::canWriteEntityType(DocumentCatalog::TYPE_ASSET, $audAllows));
        self::assertTrue(DocumentCatalog::canWriteEntityType(DocumentCatalog::TYPE_PURCHASE_ORDER, $procAllows));
        self::assertFalse(DocumentCatalog::canWriteEntityType(DocumentCatalog::TYPE_ASSET, $procAllows));

        // 11. Graceful degradation when documents table is absent (assets-only test setups).
        $this->pdo->exec('DROP TABLE `documents`');
        $freshRepo = new DocumentRepository($this->pdo);
        self::assertFalse($freshRepo->hasDocumentsSchema());
        self::assertSame([], $freshRepo->listForEntity(DocumentCatalog::TYPE_ASSET, $assetId));
        self::assertSame(0, $freshRepo->countForEntity(DocumentCatalog::TYPE_ASSET, $assetId));
    }

    /** @return callable(string, string): bool */
    private static function roleAllows(string $role): callable
    {
        $policies = PermissionCatalog::defaultPoliciesForRole($role);
        $set = [];
        foreach ($policies as [$res, $act]) {
            $set[$res . '|' . $act] = true;
        }
        return static fn (string $res, string $act): bool => isset($set[$res . '|' . $act]);
    }

    private function writeTmp(string $name, string $content): string
    {
        $path = $this->tmpDir . '/' . $name;
        file_put_contents($path, $content);
        return $path;
    }

    private function removeDir(string $dir): void
    {
        $items = scandir($dir);
        if (!is_array($items)) {
            return;
        }
        foreach ($items as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }
            $p = $dir . '/' . $item;
            is_dir($p) ? $this->removeDir($p) : @unlink($p);
        }
        @rmdir($dir);
    }
}
