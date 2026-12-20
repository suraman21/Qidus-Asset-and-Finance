<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Modules\Assets\Application\UseCases\ManageAssetUseCase;
use App\Modules\Assets\Application\UseCases\ManageLocationsAndCategoriesUseCase;
use App\Modules\Assets\Application\UseCases\RegisterAssetsUseCase;
use App\Modules\Assets\Domain\AssetValidationException;
use App\Modules\Assets\Infrastructure\Repositories\AssetCategoryRepository;
use App\Modules\Assets\Infrastructure\Repositories\AssetLocationRepository;
use App\Modules\Assets\Infrastructure\Repositories\AssetRepository;
use App\Platform\Access\PlatformPolicyUpgrader;
use App\Platform\Audit\BusinessAuditWriter;
use App\Platform\Numbering\SequenceNumberGenerator;
use PDO;
use PHPUnit\Framework\TestCase;

final class FixedAssetsFlowTest extends TestCase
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
            'asset_maintenance_records', 'asset_custody_records',
            'business_audit_events', 'asset_label_templates', 'asset_stock_profiles', 'asset_events', 'asset_requests', 'assets',
            'asset_locations', 'asset_categories', 'asset_sequences',
            'security_audit_events', 'login_throttles', 'casbin_rule',
            'user_roles', 'users', 'roles', 'installation_state',
        ] as $table) {
            $this->pdo->exec('DROP TABLE IF EXISTS `' . $table . '`');
        }
        $this->pdo->exec('SET FOREIGN_KEY_CHECKS=1');

        foreach (['identity.sql', 'assets.sql'] as $file) {
            $sql = preg_replace('/^\s*--.*$/m', '', (string) file_get_contents(dirname(__DIR__, 2) . '/database/schema/' . $file));
            foreach (preg_split('/;\s*(?:\r?\n|$)/', (string) $sql, -1, PREG_SPLIT_NO_EMPTY) as $stmt) {
                if (trim($stmt) !== '') {
                    $this->pdo->exec(trim($stmt));
                }
            }
        }
        PlatformPolicyUpgrader::seedDefaultAssetSequences($this->pdo);
        $hash = password_hash('Test Password 123456!', PASSWORD_DEFAULT);
        $this->pdo->exec("INSERT INTO users (username, username_normalized, display_name, password_hash, status) VALUES ('asset_mgr', 'asset_mgr', 'Dawit Kebede', '{$hash}', 'active')");
        $this->userId = (int) $this->pdo->lastInsertId();
    }

    public function testEndToEndCategoriesLocationsRegistrationSearchTransitionAndDisposal(): void
    {
        $catRepo = new AssetCategoryRepository($this->pdo);
        $locRepo = new AssetLocationRepository($this->pdo);
        $assetRepo = new AssetRepository($this->pdo);
        $seq = new SequenceNumberGenerator($this->pdo);
        $audit = new BusinessAuditWriter($this->pdo);

        $dirUc = new ManageLocationsAndCategoriesUseCase($locRepo, $catRepo, $audit);
        $regUc = new RegisterAssetsUseCase($this->pdo, $catRepo, $locRepo, $seq, $audit);
        $mgrUc = new ManageAssetUseCase($this->pdo, $assetRepo, $catRepo, $locRepo, $seq, $audit);

        // 1. Create category & location; reject duplicate code.
        $catId = $dirUc->saveCategory(null, ['code' => 'it-eq', 'name' => 'IT & Computers', 'default_useful_life_months' => '60', 'color_index' => '1'], $this->userId, 'Dawit Kebede');
        $locId = $dirUc->saveLocation(null, ['code' => 'lab-01', 'name' => 'Computer Lab 1', 'location_type' => 'Laboratory', 'lead_name' => 'Tigist A.'], $this->userId, 'Dawit Kebede');

        try {
            $dirUc->saveCategory(null, ['code' => 'IT-EQ', 'name' => 'Duplicate'], $this->userId, 'Dawit Kebede');
            self::fail('Expected duplicate category code to fail.');
        } catch (AssetValidationException $e) {
            self::assertArrayHasKey('code', $e->errors());
        }

        // 2. Failed registration leaves AST counter untouched (no gaps).
        try {
            $regUc->execute([
                'category_id' => $catId,
                'acquisition_date_ec' => '06/13/2018', // Invalid Pagume 6 in non-leap year
                'lines' => [['name' => 'Bad Date Laptop', 'qty' => '2', 'unit_cost' => '50000']],
            ], $this->userId, 'Dawit Kebede');
            self::fail('Expected invalid Ethiopian date to fail.');
        } catch (AssetValidationException $e) {
            self::assertArrayHasKey('acquisition_date_ec', $e->errors());
        }
        self::assertSame('AST-000001', $seq->peekNext('AST'));

        // 3. Register multi-line batch: 2 laptops + 1 printer with legacy opening depreciation.
        $lineDescription = str_repeat('D', 501);
        $created = $regUc->execute([
            'source_type' => 'manual',
            'source_reference' => 'OPEN-2019',
            'supplier_name' => 'Addis Tech',
            'acquisition_date_ec' => '08/04/2019',
            'category_id' => $catId,
            'default_location_id' => $locId,
            'depreciation_method' => 'straight_line',
            'useful_life_months' => '60',
            'residual_value' => '2000.00',
            'opening_accumulated_depreciation' => '1000.00',
            'is_legacy' => true,
            'lines' => [
                ['name' => 'HP ProBook 450', 'description' => $lineDescription, 'qty' => '2', 'unit_cost' => '45,000.50', 'custodian_name' => 'Hana B.'],
                ['name' => 'LaserJet Pro', 'qty' => '1', 'unit_cost' => '18000', 'serial_number' => 'SN-LJ-99'],
            ],
        ], $this->userId, 'Dawit Kebede');

        self::assertCount(3, $created);
        self::assertSame('AST-000001', $created[0]['asset_number']);
        self::assertSame('HP ProBook 450 (#1)', $created[0]['name']);
        self::assertSame('AST-000002', $created[1]['asset_number']);
        self::assertSame('AST-000003', $created[2]['asset_number']);
        self::assertSame('LaserJet Pro', $created[2]['name']);
        $firstRegistered = $assetRepo->findById($created[0]['id']);
        $secondRegistered = $assetRepo->findById($created[1]['id']);
        $thirdRegistered = $assetRepo->findById($created[2]['id']);
        self::assertNotNull($firstRegistered);
        self::assertNotNull($secondRegistered);
        self::assertNotNull($thirdRegistered);
        self::assertSame(str_repeat('D', 500), $firstRegistered['description']);
        self::assertSame($firstRegistered['description'], $secondRegistered['description']);
        self::assertNull($thirdRegistered['description']);
        self::assertSame('AST-000004', $seq->peekNext('AST'));

        // 4. Cannot deactivate location holding active assets.
        try {
            $dirUc->toggleLocation($locId, false, $this->userId, 'Dawit Kebede');
            self::fail('Expected deactivation of occupied location to fail.');
        } catch (AssetValidationException $e) {
            self::assertArrayHasKey('location', $e->errors());
        }

        // 5. Summary, search, filter, sort, pagination & subtotals.
        $summary = $assetRepo->summary();
        self::assertSame(3, $summary['total_active']);
        self::assertSame(3, $summary['in_service']);
        // Cost: 2 * 4500050 + 1800000 = 10800100; Acc: 3 * 100000 = 300000; NBV: 10500100.
        self::assertSame(10800100, $summary['total_cost_cents']);
        self::assertSame(10500100, $summary['total_nbv_cents']);

        $search = $assetRepo->search(['q' => 'SN-LJ-99']);
        self::assertSame(1, $search['total']);
        self::assertSame('AST-000003', $search['items'][0]['asset_number']);

        // 6. Edit details & verify audit log.
        $firstId = $created[0]['id'];
        $mgrUc->updateDetails($firstId, [
            'name' => 'HP ProBook 450 G10',
            'description' => 'Updated with 32 GB RAM.',
            'category_id' => $catId,
            'location_id' => $locId,
            'custodian_name' => 'Mekdes T.',
            'serial_number' => 'SN-HP-001',
            'condition_label' => 'Good',
            'useful_life_months' => '60',
        ], $this->userId, 'Dawit Kebede');
        $reloaded = $assetRepo->findById($firstId);
        self::assertNotNull($reloaded);
        self::assertSame('HP ProBook 450 G10', $reloaded['name']);
        self::assertSame('Updated with 32 GB RAM.', $reloaded['description']);
        self::assertSame('Mekdes T.', $reloaded['custodian_name']);

        // 7. Transition requires note for under_repair; invalid direct dispose rejected.
        try {
            $mgrUc->transitionStatus($firstId, 'mark_under_repair', '', $this->userId, 'Dawit Kebede');
            self::fail('Expected missing note rejection.');
        } catch (AssetValidationException $e) {
            self::assertArrayHasKey('note', $e->errors());
        }
        $nextStatus = $mgrUc->transitionStatus($firstId, 'mark_under_repair', 'Battery replacement', $this->userId, 'Dawit Kebede');
        self::assertSame('under_repair', $nextStatus);

        try {
            $mgrUc->transitionStatus($firstId, 'dispose', 'Skip retire', $this->userId, 'Dawit Kebede');
            self::fail('Expected invalid transition rejection.');
        } catch (AssetValidationException $e) {
            self::assertArrayHasKey('transition', $e->errors());
        }

        // 8. Request disposal issues DSP-000001; duplicate pending rejected.
        $dsp = $mgrUc->requestDisposal($firstId, 'Write-off / Scrap', 'Motherboard damaged beyond economical repair.', $this->userId, 'Dawit Kebede');
        self::assertSame('DSP-000001', $dsp);

        try {
            $mgrUc->requestDisposal($firstId, 'Donation', 'Duplicate request should be blocked.', $this->userId, 'Dawit Kebede');
            self::fail('Expected duplicate pending disposal rejection.');
        } catch (AssetValidationException $e) {
            self::assertArrayHasKey('asset', $e->errors());
        }

        self::assertCount(4, $assetRepo->findEvents($firstId)); // register, update, repair, disposal
        self::assertCount(4, $assetRepo->findAuditTrail($firstId));
        self::assertCount(1, $assetRepo->findRequests($firstId));
    }
}
