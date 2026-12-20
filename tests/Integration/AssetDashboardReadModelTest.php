<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Modules\Assets\Application\DTOs\AssetDashboardSnapshot;
use App\Modules\Assets\Infrastructure\Persistence\AssetDashboardReadModel;
use App\Platform\Access\PlatformPolicyUpgrader;
use DateTimeImmutable;
use DateTimeZone;
use PDO;
use PHPUnit\Framework\TestCase;

final class AssetDashboardReadModelTest extends TestCase
{
    private PDO $pdo;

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
            'asset_maintenance_records', 'asset_custody_records',
            'asset_label_templates', 'asset_stock_profiles', 'asset_events', 'asset_requests', 'assets', 'asset_locations', 'asset_categories', 'asset_sequences',
            'security_audit_events', 'login_throttles', 'casbin_rule', 'user_roles', 'users', 'roles', 'installation_state',
        ] as $table) {
            $this->pdo->exec('DROP TABLE IF EXISTS `' . $table . '`');
        }
        $this->pdo->exec('SET FOREIGN_KEY_CHECKS=1');
        $sql = preg_replace('/^\s*--.*$/m', '', (string)file_get_contents(dirname(__DIR__, 2) . '/database/schema/identity.sql'));
        foreach (preg_split('/;\s*(?:\r?\n|$)/', (string)$sql, -1, PREG_SPLIT_NO_EMPTY) as $statement) {
            if (trim($statement) !== '') {
                $this->pdo->exec(trim($statement));
            }
        }
    }

    public function testDegradesCleanlyWhenAssetSchemaIsMissing(): void
    {
        $now = new DateTimeImmutable('2026-12-17 10:00:00', new DateTimeZone('UTC'));
        $snapshot = (new AssetDashboardReadModel($this->pdo))->collect('month', $now);

        self::assertFalse($snapshot->schemaReady);
        self::assertSame('2019 E.C.', $snapshot->fiscalYearLabel);
        self::assertSame('AST-000001', $snapshot->nextAssetNumber);
        self::assertSame(0, $snapshot->totalAssets);
        self::assertCount(1, $snapshot->attentionItems);
    }

    public function testCollectsEmptyAndPopulatedRegisterMetricsWithExactMinorUnits(): void
    {
        PlatformPolicyUpgrader::ensureAssetSchema($this->pdo);
        PlatformPolicyUpgrader::seedDefaultAssetSequences($this->pdo);
        $now = new DateTimeImmutable('2026-12-17 10:00:00', new DateTimeZone('UTC'));
        $model = new AssetDashboardReadModel($this->pdo);

        $empty = $model->collect('month', $now);
        self::assertTrue($empty->schemaReady);
        self::assertSame(0, $empty->totalAssets);
        self::assertSame(0, $empty->totalNbvCents);
        self::assertSame('AST-000001', $empty->nextAssetNumber);
        self::assertNull($empty->registerOpenedLabel);
        self::assertSame([], $empty->categories);

        $this->pdo->exec("INSERT INTO asset_categories (code, name, color_index, sort_order) VALUES ('VEH', 'Vehicles', 0, 1), ('IT', 'Computers & IT', 1, 2)");
        $vehId = (int)$this->pdo->query("SELECT id FROM asset_categories WHERE code='VEH'")->fetchColumn();
        $itId = (int)$this->pdo->query("SELECT id FROM asset_categories WHERE code='IT'")->fetchColumn();

        // Active (NBV 38,000.00), under repair (NBV 10,000.00), retired fully dep (NBV 0.00), and disposed (must be excluded).
        $this->pdo->exec("INSERT INTO assets (asset_number, name, category_id, status, acquisition_date_ec, acquisition_cost_cents, accumulated_depreciation_cents) VALUES
            ('AST-000001', 'Minibus', {$vehId}, 'in_service', '01/01/2019 E.C.', 5600000, 1800000),
            ('AST-000002', 'Workstation', {$itId}, 'under_repair', '02/02/2019 E.C.', 1500000, 500000),
            ('AST-000003', 'Old Desktop', {$itId}, 'retired', '15/09/2015 E.C.', 2000000, 2000000),
            ('AST-000004', 'Disposed Printer', {$itId}, 'disposed', '10/01/2014 E.C.', 900000, 900000)");
        $this->pdo->exec("UPDATE asset_sequences SET next_number = 5, last_issued_code = 'AST-000004', last_issued_at = '2026-12-17 09:00:00' WHERE series_key = 'AST'");

        // One event inside current E.C. month (01/04/2019 = 2026-12-10), one earlier in 2019 E.C., one from 2018 E.C.
        $this->pdo->exec("INSERT INTO asset_events (event_type, title, asset_number, amount_cents, occurred_at) VALUES
            ('service', 'Bus oil change', 'AST-000001', 100000, '2026-12-15 08:00:00'),
            ('repair', 'Workstation diagnostics', 'AST-000002', NULL, '2026-10-05 08:00:00'),
            ('register', 'Legacy load', 'AST-000003', NULL, '2026-08-01 08:00:00')");

        $this->pdo->exec("INSERT INTO asset_requests (request_type, reference_code, title, status, stage_label, amount_cents, is_urgent, submitted_at) VALUES
            ('disposal', 'DSP-000001', 'Dispose Old Desktop', 'pending', 'Asset Manager', NULL, 0, '2026-12-15 10:00:00'),
            ('purchase', 'PR-000001', 'Lab gear', 'pending', 'Approver', 6230000, 1, '2026-12-14 08:00:00'),
            ('purchase', 'PR-000002', 'Office desks', 'approved', NULL, 3500000, 0, '2026-12-16 08:00:00')");

        $month = $model->collect(AssetDashboardSnapshot::PERIOD_MONTH, $now);
        self::assertSame(3, $month->totalAssets);
        self::assertSame(1, $month->inServiceCount);
        self::assertSame(1, $month->underRepairCount);
        self::assertSame(1, $month->retiredCount);
        self::assertSame(1, $month->fullyDepreciatedCount);
        self::assertSame(9100000, $month->totalCostCents);
        self::assertSame(4300000, $month->totalDepreciationCents);
        self::assertSame(4800000, $month->totalNbvCents);
        self::assertSame('AST-000005', $month->nextAssetNumber);
        self::assertSame('AST-000001 · 2019 E.C.', $month->registerOpenedLabel);
        self::assertSame('AST-000004 · 08/04 · 09:00', $month->lastIssuedLabel);
        self::assertSame(2, $month->awaitingCount);
        self::assertSame(1, $month->urgentAwaitingCount);
        self::assertSame(1, $month->pendingDisposalCount);
        self::assertCount(2, $month->pipelineAdditions);
        self::assertSame('PR-000002', $month->pipelineAdditions[0]['reference_code']);
        self::assertCount(1, $month->recentEvents);
        self::assertCount(3, $month->attentionItems);

        // Year and all-time filters reveal older events.
        self::assertCount(2, $model->collect(AssetDashboardSnapshot::PERIOD_YEAR, $now)->recentEvents);
        self::assertCount(3, $model->collect(AssetDashboardSnapshot::PERIOD_ALL, $now)->recentEvents);
    }
}
