<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Platform\Audit\BusinessAuditWriter;
use App\Platform\Audit\Infrastructure\AuditReadRepository;
use App\Platform\Audit\SecurityAuditWriter;
use PDO;
use PHPUnit\Framework\TestCase;

final class AuditViewerFlowTest extends TestCase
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

        $this->pdo->exec('SET FOREIGN_KEY_CHECKS=0');
        foreach ([
            'business_audit_events', 'asset_label_templates', 'asset_stock_profiles', 'asset_events', 'asset_requests',
            'asset_custody_records', 'asset_maintenance_records', 'assets',
            'asset_locations', 'asset_categories', 'asset_sequences',
            'security_audit_events', 'login_throttles', 'casbin_rule',
            'user_roles', 'users', 'roles', 'installation_state',
        ] as $table) {
            $this->pdo->exec('DROP TABLE IF EXISTS `' . $table . '`');
        }
        $this->pdo->exec('SET FOREIGN_KEY_CHECKS=1');

        $schemaDir = dirname(__DIR__, 2) . '/database/schema';
        foreach (['identity.sql', 'assets.sql'] as $file) {
            $sql = preg_replace('/^\s*--.*$/m', '', (string) file_get_contents($schemaDir . '/' . $file));
            foreach (preg_split('/;\s*(?:\r?\n|$)/', (string) $sql, -1, PREG_SPLIT_NO_EMPTY) as $stmt) {
                if (trim($stmt) !== '') {
                    $this->pdo->exec(trim($stmt));
                }
            }
        }

        $hash = password_hash('SecretPassword123!', PASSWORD_DEFAULT);
        $this->pdo->exec("INSERT INTO users (username,username_normalized,display_name,password_hash,status) VALUES ('aud_tester','aud_tester','Selam Auditor','{$hash}','active')");
        $this->userId = (int) $this->pdo->lastInsertId();
    }

    protected function tearDown(): void
    {
        if ($this->pdo instanceof PDO) {
            $this->pdo->exec('SET FOREIGN_KEY_CHECKS=0');
            $this->pdo->exec('DROP TABLE IF EXISTS `business_audit_events`');
            $this->pdo->exec('DROP TABLE IF EXISTS `asset_events`');
            $this->pdo->exec('SET FOREIGN_KEY_CHECKS=1');
        }
    }

    public function testScopingFiltersPaginationInspectExportAndSecurityIsolation(): void
    {
        assert($this->pdo instanceof PDO);
        $writer = new BusinessAuditWriter($this->pdo);
        $secWriter = new SecurityAuditWriter($this->pdo);
        $repo = new AuditReadRepository($this->pdo);

        // Write a security audit event that must NEVER surface in business audit queries (PRD §12.3).
        $secWriter->record($this->userId, 'identity.login.succeeded', 'user', (string) $this->userId, 'success', bin2hex(random_bytes(16)), '127.0.0.1');

        $writer->record(
            'assets',
            $this->userId,
            'Selam Auditor',
            'asset.updated',
            'asset',
            101,
            'AST-000101',
            'Updated laptop status and token',
            ['status' => 'in_service', 'api_token' => 'top-secret-1'],
            ['status' => 'under_repair', 'api_token' => 'top-secret-2'],
            'success',
            'web',
        );
        $writer->record(
            'inventory',
            $this->userId,
            'Dawit Store',
            'inventory.adjustment.rejected',
            'inventory_item',
            202,
            'ITM-000202',
            'Rejected negative stock adjustment',
            null,
            null,
            'rejected',
            'web',
        );
        $writer->record(
            'procurement',
            $this->userId,
            'Hana Buyer',
            'procurement.order.approved',
            'procurement_order',
            303,
            'PO-000303',
            'Approved purchase order',
            ['status' => 'submitted'],
            ['status' => 'approved'],
            'success',
            'web',
        );
        $writer->record(
            'documents',
            $this->userId,
            'Selam Auditor',
            'document.uploaded',
            'document',
            404,
            'DOC-000404',
            'Uploaded invoice PDF',
            null,
            ['sha256' => str_repeat('ab', 32)],
            'failure',
            'web',
        );

        // Shift the procurement event to a known UTC timestamp (2026-12-17 09:00 UTC == 08/04/2019 12:00 EAT).
        $this->pdo->exec("UPDATE business_audit_events SET occurred_at = '2026-12-17 09:00:00.000000' WHERE entity_code = 'PO-000303'");

        // Insert asset timeline events.
        $this->pdo->prepare(
            "INSERT INTO asset_events (asset_id, asset_number, event_type, title, reference_code, actor_user_id, actor_name, amount_cents, occurred_at)
             VALUES (NULL, 'AST-000101', 'register', 'Registered ThinkPad', NULL, :u1, 'Selam Auditor', 8500000, '2026-12-17 09:30:00.000000'),
                    (NULL, 'AST-000101', 'repair', 'Sent for screen repair', 'MNT-000001', :u2, 'Dawit Store', 250000, '2026-12-17 10:00:00.000000')"
        )->execute([':u1' => $this->userId, ':u2' => $this->userId]);

        $allMods = ['assets', 'inventory', 'procurement', 'documents'];

        // Summary reflects scoped module counts and activity timeline count.
        $sumAll = $repo->summary($allMods, true);
        self::assertSame(4, $sumAll['total_audit']);
        self::assertSame(2, $sumAll['non_success']);
        self::assertSame(3, $sumAll['distinct_actors']);
        self::assertSame(2, $sumAll['total_activity']);

        $sumScoped = $repo->summary(['assets', 'inventory'], false);
        self::assertSame(2, $sumScoped['total_audit']);
        self::assertSame(1, $sumScoped['non_success']);
        self::assertSame(0, $sumScoped['total_activity']);

        // Empty allowed modules returns empty without error.
        $empty = $repo->searchAudit([]);
        self::assertSame(0, $empty['total']);
        self::assertSame([], $empty['items']);

        // Module scoping + filter options never leak unauthorized modules or security audit events.
        $optsScoped = $repo->listAuditFilterOptions(['assets']);
        self::assertSame(['asset.updated'], $optsScoped['operations']);
        self::assertSame(['Selam Auditor'], $optsScoped['actors']);

        $secSearch = $repo->searchAudit($allMods, ['q' => 'identity.login']);
        self::assertSame(0, $secSearch['total']);

        // Cross-module findAuditById returns null when module is not allowed.
        $procPage = $repo->searchAudit($allMods, ['module' => 'procurement']);
        self::assertSame(1, $procPage['total']);
        $procId = (int) $procPage['items'][0]['id'];
        self::assertNotNull($repo->findAuditById($procId, ['procurement']));
        self::assertNull($repo->findAuditById($procId, ['assets', 'inventory']));

        // Requesting an unauthorized module filter yields empty set.
        $blockedMod = $repo->searchAudit(['assets'], ['module' => 'procurement']);
        self::assertSame(0, $blockedMod['total']);

        // Filters: has_diff, outcome, actor, search with LIKE wildcard escaping, UTC range.
        $withDiff = $repo->searchAudit($allMods, ['has_diff' => true]);
        self::assertSame(3, $withDiff['total']);

        $rejected = $repo->searchAudit($allMods, ['outcome' => 'rejected']);
        self::assertSame(1, $rejected['total']);
        self::assertSame('ITM-000202', $rejected['items'][0]['entity_code']);

        $byRange = $repo->searchAudit($allMods, [
            'from_utc' => '2026-12-16 21:00:00.000000',
            'to_utc' => '2026-12-17 21:00:00.000000',
        ]);
        self::assertSame(1, $byRange['total']);
        self::assertSame('PO-000303', $byRange['items'][0]['entity_code']);

        $wildcard = $repo->searchAudit($allMods, ['q' => '100%']);
        self::assertSame(0, $wildcard['total']);

        // Pagination bounds.
        $p1 = $repo->searchAudit($allMods, [], 1, 2);
        $p2 = $repo->searchAudit($allMods, [], 2, 2);
        self::assertSame(4, $p1['total']);
        self::assertSame(2, $p1['total_pages']);
        self::assertCount(2, $p1['items']);
        self::assertCount(2, $p2['items']);
        self::assertNotSame($p1['items'][0]['id'], $p2['items'][0]['id']);

        // Export truncation cap detection.
        $trunc = $repo->exportAuditRows($allMods, [], 2);
        self::assertCount(2, $trunc['rows']);
        self::assertTrue($trunc['truncated']);

        $full = $repo->exportAuditRows($allMods, [], 10);
        self::assertCount(4, $full['rows']);
        self::assertFalse($full['truncated']);

        // Activity timeline search, filter, actors, and export.
        self::assertSame(['Dawit Store', 'Selam Auditor'], $repo->listActivityActors());
        $actAll = $repo->searchActivity([]);
        self::assertSame(2, $actAll['total']);
        self::assertSame('repair', $actAll['items'][0]['event_type']);

        $actFiltered = $repo->searchActivity(['event_type' => 'register', 'q' => 'ThinkPad']);
        self::assertSame(1, $actFiltered['total']);
        self::assertSame('AST-000101', $actFiltered['items'][0]['asset_number']);

        $actExport = $repo->exportActivityRows([], 1);
        self::assertCount(1, $actExport['rows']);
        self::assertTrue($actExport['truncated']);
    }
}
