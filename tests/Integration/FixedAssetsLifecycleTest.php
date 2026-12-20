<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Modules\Assets\Application\UseCases\DecideApprovalUseCase;
use App\Modules\Assets\Application\UseCases\ManageAssetUseCase;
use App\Modules\Assets\Application\UseCases\ManageCustodyUseCase;
use App\Modules\Assets\Application\UseCases\ManageLocationsAndCategoriesUseCase;
use App\Modules\Assets\Application\UseCases\ManageMaintenanceUseCase;
use App\Modules\Assets\Application\UseCases\RegisterAssetsUseCase;
use App\Modules\Assets\Domain\AssetValidationException;
use App\Modules\Assets\Infrastructure\Repositories\AssetApprovalRepository;
use App\Modules\Assets\Infrastructure\Repositories\AssetCategoryRepository;
use App\Modules\Assets\Infrastructure\Repositories\AssetCustodyRepository;
use App\Modules\Assets\Infrastructure\Repositories\AssetLocationRepository;
use App\Modules\Assets\Infrastructure\Repositories\AssetMaintenanceRepository;
use App\Modules\Assets\Infrastructure\Repositories\AssetRepository;
use App\Platform\Access\PlatformPolicyUpgrader;
use App\Platform\Audit\BusinessAuditWriter;
use App\Platform\Numbering\SequenceNumberGenerator;
use PDO;
use PHPUnit\Framework\TestCase;

final class FixedAssetsLifecycleTest extends TestCase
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

    public function testCustodyMaintenanceAndDisposalApprovalEndToEnd(): void
    {
        $catRepo = new AssetCategoryRepository($this->pdo);
        $locRepo = new AssetLocationRepository($this->pdo);
        $assetRepo = new AssetRepository($this->pdo);
        $custRepo = new AssetCustodyRepository($this->pdo);
        $mntRepo = new AssetMaintenanceRepository($this->pdo);
        $aprRepo = new AssetApprovalRepository($this->pdo);
        $seq = new SequenceNumberGenerator($this->pdo);
        $audit = new BusinessAuditWriter($this->pdo);

        $dirUc = new ManageLocationsAndCategoriesUseCase($locRepo, $catRepo, $audit);
        $regUc = new RegisterAssetsUseCase($this->pdo, $catRepo, $locRepo, $seq, $audit);
        $mgrUc = new ManageAssetUseCase($this->pdo, $assetRepo, $catRepo, $locRepo, $seq, $audit);
        $custUc = new ManageCustodyUseCase($this->pdo, $locRepo, $seq, $audit);
        $mntUc = new ManageMaintenanceUseCase($this->pdo, $mntRepo, $seq, $audit);
        $aprUc = new DecideApprovalUseCase($this->pdo, $audit);

        $catId = $dirUc->saveCategory(null, ['code' => 'IT', 'name' => 'IT Equipment', 'default_useful_life_months' => '60'], $this->userId, 'Dawit Kebede');
        $storeId = $dirUc->saveLocation(null, ['code' => 'STR-1', 'name' => 'Main Store', 'location_type' => 'Store'], $this->userId, 'Dawit Kebede');
        $officeId = $dirUc->saveLocation(null, ['code' => 'OFF-1', 'name' => 'Media Office', 'location_type' => 'Office'], $this->userId, 'Dawit Kebede');

        $created = $regUc->execute([
            'acquisition_date_ec' => '08/04/2019',
            'category_id' => $catId,
            'default_location_id' => $storeId,
            'depreciation_method' => 'straight_line',
            'useful_life_months' => '60',
            'lines' => [['name' => 'Sound Mixer', 'qty' => '2', 'unit_cost' => '25000']],
        ], $this->userId, 'Dawit Kebede');
        $asset1Id = (int) $created[0]['id'];
        $asset2Id = (int) $created[1]['id'];

        // 1. Custody assign -> transfer -> acknowledge -> return (immutable CST- records).
        $c1 = $custUc->recordMovement([
            'action_type' => 'assign',
            'asset_id' => $asset1Id,
            'to_custodian_name' => 'Hana Bekele',
            'to_department' => 'Choir',
            'to_location_id' => $officeId,
            'condition_label' => 'Good',
            'handover_date_ec' => '08/04/2019',
            'expected_return_date_ec' => '20/04/2019',
            'reason' => 'Sunday service audio',
        ], $this->userId, 'Dawit Kebede');
        self::assertSame('CST-000001', $c1['reference_code']);

        // Reject invalid date ordering without advancing CST sequence.
        try {
            $custUc->recordMovement([
                'action_type' => 'transfer',
                'asset_id' => $asset1Id,
                'to_custodian_name' => 'Abel T.',
                'condition_label' => 'Good',
                'handover_date_ec' => '10/04/2019',
                'expected_return_date_ec' => '09/04/2019',
                'reason' => 'Too early',
            ], $this->userId, 'Dawit Kebede');
            self::fail('Expected invalid expected return date to fail.');
        } catch (AssetValidationException $e) {
            self::assertArrayHasKey('expected_return_date_ec', $e->errors());
        }
        self::assertSame('CST-000002', $seq->peekNext('CST'));

        $c2 = $custUc->recordMovement([
            'action_type' => 'transfer',
            'asset_id' => $asset1Id,
            'to_custodian_name' => 'Abel Tadesse',
            'to_department' => 'Media',
            'condition_label' => 'Good',
            'handover_date_ec' => '09/04/2019',
            'reason' => 'Live stream coverage',
        ], $this->userId, 'Dawit Kebede');
        self::assertSame('CST-000002', $c2['reference_code']);

        $custUc->acknowledge($c2['id'], 'Abel Tadesse', $this->userId, 'Dawit Kebede');
        try {
            $custUc->acknowledge($c2['id'], 'Someone Else', $this->userId, 'Dawit Kebede');
            self::fail('Duplicate acknowledgment must fail.');
        } catch (AssetValidationException) {
            // Expected
        }

        $c3 = $custUc->recordMovement([
            'action_type' => 'return',
            'asset_id' => $asset1Id,
            'to_location_id' => $storeId,
            'condition_label' => 'Fair',
            'handover_date_ec' => '10/04/2019',
            'reason' => 'Returned after event',
        ], $this->userId, 'Dawit Kebede');
        self::assertSame('CST-000003', $c3['reference_code']);

        $history = $custRepo->findByAsset($asset1Id);
        self::assertCount(3, $history);
        self::assertSame(0, (int) $this->pdo->query("SELECT COUNT(*) FROM asset_custody_records WHERE asset_id={$asset1Id} AND is_current=1")->fetchColumn());
        $a1 = $assetRepo->findById($asset1Id);
        self::assertNotNull($a1);
        self::assertNull($a1['custodian_name']);
        self::assertSame('Fair', $a1['condition_label']);

        // 2. Maintenance workflow + linked approval + asset status auto-sync.
        $m1 = $mntUc->create([
            'asset_id' => $asset1Id,
            'title' => 'Replace channel fader',
            'problem_description' => 'Channel 3 fader crackles intermittently during playback.',
            'priority' => 'high',
            'provider_name' => 'Addis Audio Lab',
            'estimated_cost' => '3,200.00',
            'reported_date_ec' => '11/04/2019',
            'request_approval' => '1',
        ], $this->userId, 'Dawit Kebede');
        self::assertSame('MNT-000001', $m1['reference_code']);

        $pending = $aprRepo->search(['status' => 'pending', 'request_type' => 'maintenance']);
        self::assertSame(1, $pending['total']);
        $mntReqId = (int) $pending['items'][0]['id'];

        // Approve maintenance via inbox -> maintenance transitions to approved (and logs self_approved).
        $decM = $aprUc->decide($mntReqId, 'approve', 'Approved repair estimate.', null, $this->userId, 'Dawit Kebede');
        self::assertSame('approved', $decM['status']);
        $auditAfter = (string) $this->pdo->query("SELECT after_json FROM business_audit_events WHERE operation='asset.request_approved' ORDER BY id DESC LIMIT 1")->fetchColumn();
        self::assertStringContainsString('"self_approved":true', $auditAfter);
        self::assertSame('approved', $mntRepo->findById($m1['id'])['status'] ?? null);

        // Start work -> asset moves to under_repair.
        $mntUc->transition($m1['id'], 'start_work', [], $this->userId, 'Dawit Kebede');
        self::assertSame('under_repair', $assetRepo->findById($asset1Id)['status'] ?? null);

        // wait_for_parts requires note.
        try {
            $mntUc->transition($m1['id'], 'wait_for_parts', ['resolution_notes' => ''], $this->userId, 'Dawit Kebede');
            self::fail('wait_for_parts must require a note.');
        } catch (AssetValidationException $e) {
            self::assertArrayHasKey('resolution_notes', $e->errors());
        }

        $mntUc->transition($m1['id'], 'wait_for_parts', ['resolution_notes' => 'Awaiting 10k linear slide pot'], $this->userId, 'Dawit Kebede');
        $mntUc->transition($m1['id'], 'resume_work', [], $this->userId, 'Dawit Kebede');
        $mntUc->transition($m1['id'], 'complete', [
            'actual_cost' => '3,450.50',
            'completed_date_ec' => '12/04/2019',
            'resolution_notes' => 'Fader replaced and tested cleanly.',
        ], $this->userId, 'Dawit Kebede');

        $mDone = $mntRepo->findById($m1['id']);
        self::assertNotNull($mDone);
        self::assertSame('completed', $mDone['status']);
        self::assertSame(345050, $mDone['actual_cost_cents']);
        self::assertSame('in_service', $assetRepo->findById($asset1Id)['status'] ?? null);

        // 3. Reject & approve disposal via approvals inbox (closes active custody, keeps asset record).
        $custUc->recordMovement([
            'action_type' => 'assign',
            'asset_id' => $asset2Id,
            'to_custodian_name' => 'Sara M.',
            'condition_label' => 'Damaged',
            'handover_date_ec' => '12/04/2019',
        ], $this->userId, 'Dawit Kebede');

        $mgrUc->requestDisposal($asset2Id, 'Write-off / Scrap', 'Damaged power supply beyond repair.', $this->userId, 'Dawit Kebede');
        $dispReq = $aprRepo->search(['status' => 'pending', 'request_type' => 'disposal'])['items'][0];

        // Reject without note fails.
        try {
            $aprUc->decide((int) $dispReq['id'], 'reject', 'no', null, $this->userId, 'Dawit Kebede');
            self::fail('Reject must require note >= 5 chars.');
        } catch (AssetValidationException $e) {
            self::assertArrayHasKey('decision_note', $e->errors());
        }

        // Approve disposal completes cleanly and closes active custody without deleting the asset.
        $decD = $aprUc->decide((int) $dispReq['id'], 'approve', 'Board approved write-off.', '12/04/2019', $this->userId, 'Dawit Kebede');
        self::assertSame('approved', $decD['status']);
        $a2 = $assetRepo->findById($asset2Id);
        self::assertNotNull($a2);
        self::assertSame('disposed', $a2['status']);
        self::assertNull($a2['custodian_name']);
        self::assertSame(0, (int) $this->pdo->query("SELECT COUNT(*) FROM asset_custody_records WHERE asset_id={$asset2Id} AND is_current=1")->fetchColumn());

        // Disposed asset blocks new custody and maintenance.
        try {
            $mntUc->create([
                'asset_id' => $asset2Id,
                'title' => 'Should fail',
                'problem_description' => 'Cannot repair disposed asset.',
                'priority' => 'low',
                'reported_date_ec' => '12/04/2019',
            ], $this->userId, 'Dawit Kebede');
            self::fail('Maintenance on disposed asset must fail.');
        } catch (AssetValidationException) {
            // Expected
        }
    }
}
