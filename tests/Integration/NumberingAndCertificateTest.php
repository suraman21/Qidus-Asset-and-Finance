<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Modules\Assets\Infrastructure\Repositories\AssetCustodyRepository;
use App\Platform\Access\PlatformPolicyUpgrader;
use App\Platform\Audit\BusinessAuditWriter;
use App\Platform\Numbering\ManageNumberingSeriesUseCase;
use App\Platform\Numbering\NumberingValidationException;
use App\Platform\Numbering\SequenceNumberGenerator;
use PDO;
use PHPUnit\Framework\TestCase;

final class NumberingAndCertificateTest extends TestCase
{
    private ?PDO $pdo = null;
    private int $actorId = 0;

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
        PlatformPolicyUpgrader::seedDefaultAssetSequences($this->pdo);

        $hash = password_hash('SecretPassword123!', PASSWORD_DEFAULT);
        $this->pdo->exec("INSERT INTO users (username,username_normalized,display_name,password_hash,status) VALUES ('am_num','am_num','Asset Manager','{$hash}','active')");
        $this->actorId = (int) $this->pdo->lastInsertId();
    }

    protected function tearDown(): void
    {
        if ($this->pdo !== null) {
            $this->dropAll();
            $this->pdo = null;
        }
    }

    private function dropAll(): void
    {
        assert($this->pdo !== null);
        $this->pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
        $tables = $this->pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
        foreach ($tables as $t) {
            $this->pdo->exec('DROP TABLE IF EXISTS `' . str_replace('`', '``', (string) $t) . '`');
        }
        $this->pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
    }

    private function loadSchema(string $file): void
    {
        assert($this->pdo !== null);
        $sql = file_get_contents(dirname(__DIR__, 2) . '/database/schema/' . $file);
        self::assertIsString($sql);
        foreach (array_filter(array_map('trim', explode(';', $sql))) as $stmt) {
            $clean = trim((string) preg_replace('/^--.*$/m', '', $stmt));
            if ($clean !== '') {
                $this->pdo->exec($clean);
            }
        }
    }

    public function testBatchUpdateEnforcesForwardOnlyImmutablePrefixUniquenessAndAudit(): void
    {
        assert($this->pdo !== null);
        $seq = new SequenceNumberGenerator($this->pdo);
        $audit = new BusinessAuditWriter($this->pdo);
        $uc = new ManageNumberingSeriesUseCase($this->pdo, $audit);

        // No-op update writes zero audit rows.
        $noop = $uc->saveBatch([
            'series' => [
                'AST' => ['prefix' => 'AST', 'digits' => '6', 'next_number' => '1'],
            ],
        ], $this->actorId, 'Asset Manager');
        self::assertSame(0, $noop['updated']);
        self::assertSame(0, (int) $this->pdo->query("SELECT COUNT(*) FROM business_audit_events WHERE entity_type='numbering_series'")->fetchColumn());

        // Customize unissued series AST (prefix, digits, next_number) and verify reserve() uses it.
        $res = $uc->saveBatch([
            'series' => [
                'AST' => ['prefix' => 'qast', 'digits' => '7', 'next_number' => '100'],
            ],
        ], $this->actorId, 'Asset Manager');
        self::assertSame(1, $res['updated']);
        self::assertSame(['AST'], $res['series_keys']);
        self::assertSame(['QAST-0000100'], $seq->reserve('AST', 1));
        self::assertSame('QAST-0000101', $seq->peekNext('AST'));

        $auditRow = $this->pdo->query("SELECT operation, entity_type, entity_code, before_json, after_json FROM business_audit_events WHERE entity_type='numbering_series' ORDER BY id DESC LIMIT 1")->fetch(PDO::FETCH_ASSOC);
        self::assertIsArray($auditRow);
        self::assertSame('update', $auditRow['operation']);
        self::assertSame('AST', $auditRow['entity_code']);
        $before = json_decode((string) $auditRow['before_json'], true, 512, JSON_THROW_ON_ERROR);
        $after = json_decode((string) $auditRow['after_json'], true, 512, JSON_THROW_ON_ERROR);
        self::assertSame('AST', $before['prefix']);
        self::assertSame('QAST', $after['prefix']);
        self::assertSame(7, $after['digits']);
        self::assertSame(100, $after['next_number']);

        // Atomicity + guards: renaming issued AST, decreasing AST next_number, and colliding unissued MNT with QAST.
        // Also attempt a valid change to CST in the same batch — must be rolled back completely!
        try {
            $uc->saveBatch([
                'series' => [
                    'CST' => ['prefix' => 'CST', 'digits' => '6', 'next_number' => '50'],
                    'AST' => ['prefix' => 'NEWP', 'digits' => '7', 'next_number' => '99'],
                    'MNT' => ['prefix' => 'QAST', 'digits' => '15', 'next_number' => '1'],
                ],
            ], $this->actorId, 'Asset Manager');
            self::fail('Expected NumberingValidationException');
        } catch (NumberingValidationException $e) {
            $errs = $e->errors();
            self::assertArrayHasKey('AST.prefix', $errs);
            self::assertArrayHasKey('AST.next_number', $errs);
            self::assertArrayHasKey('MNT.prefix', $errs);
            self::assertArrayHasKey('MNT.digits', $errs);
        }
        // CST remained 1 because the whole batch rolled back.
        self::assertSame(1, (int) $this->pdo->query("SELECT next_number FROM asset_sequences WHERE series_key='CST'")->fetchColumn());

        // Digits & forward-only next_number may still change on an issued series when prefix is omitted (disabled input).
        $res2 = $uc->saveBatch([
            'series' => [
                'AST' => ['digits' => '8', 'next_number' => '200'],
            ],
        ], $this->actorId, 'Asset Manager');
        self::assertSame(1, $res2['updated']);
        self::assertSame('QAST-00000200', $seq->peekNext('AST'));
        self::assertSame(2, (int) $this->pdo->query("SELECT COUNT(*) FROM business_audit_events WHERE entity_type='numbering_series'")->fetchColumn());
    }

    public function testFindForCertificateEnrichesAssetBookValueAndApprovedRequest(): void
    {
        assert($this->pdo !== null);
        $this->pdo->exec("INSERT INTO asset_categories (code,name,is_active) VALUES ('IT','Computers & IT',1)");
        $catId = (int) $this->pdo->lastInsertId();
        $this->pdo->exec("INSERT INTO asset_locations (code,name,is_active) VALUES ('STR','Store Room',1)");
        $locFrom = (int) $this->pdo->lastInsertId();
        $this->pdo->exec("INSERT INTO asset_locations (code,name,is_active) VALUES ('ADM','Admin Office',1)");
        $locTo = (int) $this->pdo->lastInsertId();

        $this->pdo->exec(
            "INSERT INTO assets (
                asset_number, name, category_id, location_id, custodian_name, serial_number, status,
                acquisition_date_ec, acquisition_year, acquisition_month, acquisition_day,
                acquisition_cost_cents, accumulated_depreciation_cents, useful_life_months, condition_label, created_by
             ) VALUES (
                'AST-000072', 'HP LaserJet Printer', {$catId}, {$locTo}, 'Selam Girma', 'JPL-2017-0072', 'in_service',
                '14/02/2017', 2017, 2, 14, 2500000, 700000, 60, 'Good', {$this->actorId}
             )"
        );
        $assetId = (int) $this->pdo->lastInsertId();

        $this->pdo->exec(
            "INSERT INTO asset_custody_records (
                reference_code, asset_id, action_type,
                from_custodian_name, to_custodian_name, to_department,
                from_location_id, to_location_id,
                handover_date_ec, handover_year, handover_month, handover_day,
                condition_label, acknowledged_by, acknowledged_at,
                issuing_user_id, issuing_user_name, reason, notes, is_current, created_at
             ) VALUES (
                'CST-000009', {$assetId}, 'transfer',
                'Hanna T.', 'Selam Girma', 'Administration',
                {$locFrom}, {$locTo},
                '14/02/2019', 2019, 2, 14,
                'Good', 'Selam Girma', UTC_TIMESTAMP(6),
                {$this->actorId}, 'Yonas Bekele', 'Needed at Admin desk', 'Power cable included', 1, UTC_TIMESTAMP(6)
             )"
        );
        $custId = (int) $this->pdo->lastInsertId();

        $this->pdo->exec(
            "INSERT INTO asset_requests (
                request_type, reference_code, asset_id, title, status, stage_label,
                requested_by_user_id, requested_by_name, submitted_at,
                decided_by_user_id, decided_by_name, decided_at, decision_note
             ) VALUES (
                'custody', 'CST-000009', {$assetId}, 'Transfer AST-000072', 'approved', 'Approved',
                {$this->actorId}, 'Selam Girma', UTC_TIMESTAMP(6),
                {$this->actorId}, 'Yonas Bekele', UTC_TIMESTAMP(6), 'Approved'
             )"
        );

        $repo = new AssetCustodyRepository($this->pdo);
        $cert = $repo->findForCertificate($custId);
        self::assertIsArray($cert);
        self::assertSame('CST-000009', $cert['reference_code']);
        self::assertSame('Computers & IT', $cert['category_name']);
        self::assertSame('JPL-2017-0072', $cert['asset_serial_number']);
        self::assertSame(1800000, $cert['net_book_value_cents']);
        self::assertSame('Store Room', $cert['from_location_name']);
        self::assertSame('Admin Office', $cert['to_location_name']);
        self::assertIsArray($cert['approval']);
        self::assertSame('Yonas Bekele', $cert['approval']['decided_by_name']);
        self::assertNull($repo->findForCertificate(999999));
    }
}
