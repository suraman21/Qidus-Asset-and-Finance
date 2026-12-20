<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Modules\Assets\Application\UseCases\ManageAssetStockProfilesUseCase;
use App\Modules\Assets\Application\UseCases\SelectAssetStockProfileUseCase;
use App\Modules\Assets\Domain\AssetValidationException;
use App\Modules\Assets\Infrastructure\Repositories\AssetStockProfileRepository;
use App\Platform\Access\PlatformPolicyUpgrader;
use App\Platform\Audit\BusinessAuditWriter;
use PDO;
use PHPUnit\Framework\TestCase;

final class AssetStockProfilesFlowTest extends TestCase
{
    private ?PDO $pdo = null;
    private int $actorId = 0;
    private AssetStockProfileRepository $profiles;
    private ManageAssetStockProfilesUseCase $useCase;
    private SelectAssetStockProfileUseCase $selection;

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
            'business_audit_events', 'asset_label_templates', 'asset_stock_profiles', 'asset_maintenance_records', 'asset_custody_records',
            'asset_events', 'asset_requests', 'assets',
            'asset_locations', 'asset_categories', 'asset_sequences', 'security_audit_events',
            'login_throttles', 'casbin_rule', 'user_roles', 'users', 'roles', 'installation_state',
        ] as $table) {
            $this->pdo->exec('DROP TABLE IF EXISTS `' . $table . '`');
        }
        $this->pdo->exec('SET FOREIGN_KEY_CHECKS=1');

        $this->loadSchema('identity.sql');
        PlatformPolicyUpgrader::ensureAssetSchema($this->pdo);
        PlatformPolicyUpgrader::ensureAssetStockProfilesSchema($this->pdo);
        PlatformPolicyUpgrader::ensureAssetLabelTemplatesSchema($this->pdo);

        $hash = password_hash('Stock Profile Test 123!', PASSWORD_DEFAULT);
        $this->pdo->exec("INSERT INTO users (username, username_normalized, display_name, password_hash, status) VALUES ('stock_admin', 'stock_admin', 'Stock Admin', '{$hash}', 'active')");
        $this->actorId = (int) $this->pdo->lastInsertId();
        $this->profiles = new AssetStockProfileRepository($this->pdo);
        $this->useCase = new ManageAssetStockProfilesUseCase(
            $this->pdo,
            $this->profiles,
            new BusinessAuditWriter($this->pdo),
        );
        $this->selection = new SelectAssetStockProfileUseCase($this->profiles);
    }

    protected function tearDown(): void
    {
        if (!$this->pdo instanceof PDO) {
            return;
        }
        $this->pdo->exec('SET FOREIGN_KEY_CHECKS=0');
        foreach ([
            'business_audit_events', 'asset_label_templates', 'asset_stock_profiles', 'asset_maintenance_records', 'asset_custody_records',
            'asset_events', 'asset_requests', 'assets',
            'asset_locations', 'asset_categories', 'asset_sequences', 'security_audit_events',
            'login_throttles', 'casbin_rule', 'user_roles', 'users', 'roles', 'installation_state',
        ] as $table) {
            $this->pdo->exec('DROP TABLE IF EXISTS `' . $table . '`');
        }
        $this->pdo->exec('SET FOREIGN_KEY_CHECKS=1');
    }

    public function testTransactionalAuditedDraftEditActivationAndRetirementLifecycle(): void
    {
        assert($this->pdo instanceof PDO);
        $id = $this->useCase->createDraft([
            'profile_name' => 'Test sheet stock',
            'label_width_mm' => '50',
            'label_height_mm' => '25',
        ], $this->actorId, 'Stock Admin');

        $draft = $this->profiles->find($id);
        self::assertNotNull($draft);
        self::assertSame('draft', $draft['status']);
        self::assertNull($draft['media_type']);

        try {
            $this->selection->requirePrintable($id);
            self::fail('An unconfigured draft must not be printable.');
        } catch (AssetValidationException $e) {
            self::assertArrayHasKey('media_type', $e->errors());
        }
        try {
            $this->useCase->activate($id, $this->actorId, 'Stock Admin');
            self::fail('An unconfigured draft must not activate.');
        } catch (AssetValidationException $e) {
            self::assertArrayHasKey('media_type', $e->errors());
        }
        self::assertSame('draft', $this->profiles->find($id)['status']);

        $sheet = [
            'profile_name' => 'Test sheet stock',
            'media_type' => 'sheet',
            'label_width_mm' => '50',
            'label_height_mm' => '25',
            'orientation' => 'landscape',
            'sheet_width_mm' => '105',
            'sheet_height_mm' => '60',
            'sheet_rows' => '2',
            'sheet_columns' => '2',
            'sheet_margin_top_mm' => '2',
            'sheet_margin_bottom_mm' => '2',
            'sheet_margin_left_mm' => '1',
            'sheet_margin_right_mm' => '1',
            'sheet_gap_x_mm' => '2',
            'sheet_gap_y_mm' => '2',
        ];
        $this->useCase->update($id, $sheet, $this->actorId, 'Stock Admin');
        $this->useCase->activate($id, $this->actorId, 'Stock Admin');
        self::assertSame('active', $this->profiles->find($id)['status']);
        self::assertSame('active', $this->selection->requirePrintable($id)['status']);

        $invalidActiveEdit = $sheet;
        $invalidActiveEdit['sheet_width_mm'] = '100';
        try {
            $this->useCase->update($id, $invalidActiveEdit, $this->actorId, 'Stock Admin');
            self::fail('An active profile cannot be edited into invalid geometry.');
        } catch (AssetValidationException $e) {
            self::assertArrayHasKey('sheet_width_mm', $e->errors());
        }
        self::assertSame('105.00', $this->profiles->find($id)['sheet_width_mm']);

        $this->pdo->exec("UPDATE asset_stock_profiles SET sheet_width_mm = 1 WHERE id = {$id}");
        $candidate = $this->selection->listCandidates()[0];
        self::assertSame($id, $candidate['profile']['id']);
        self::assertFalse($candidate['printable']);
        self::assertArrayHasKey('sheet_width_mm', $candidate['errors']);
        try {
            $this->selection->requirePrintable($id);
            self::fail('Invalid geometry must be blocked even if the row is marked active.');
        } catch (AssetValidationException $e) {
            self::assertArrayHasKey('sheet_width_mm', $e->errors());
        }

        $this->useCase->retire($id, $this->actorId, 'Stock Admin');
        $retired = $this->profiles->find($id);
        self::assertSame('retired', $retired['status']);
        self::assertNotNull($retired['retired_at']);
        self::assertSame(4, (int) $this->pdo->query(
            "SELECT COUNT(*) FROM business_audit_events WHERE entity_type = 'asset_stock_profile' AND entity_id = {$id}"
        )->fetchColumn());

        try {
            $this->selection->requirePrintable($id);
            self::fail('A retired profile must not be printable.');
        } catch (AssetValidationException $e) {
            self::assertArrayHasKey('status', $e->errors());
        }
        try {
            $this->useCase->activate($id, $this->actorId, 'Stock Admin');
            self::fail('A retired profile must not reactivate.');
        } catch (AssetValidationException $e) {
            self::assertArrayHasKey('profile', $e->errors());
        }
    }

    public function testRejectsDuplicateProfileNamesWithoutCreatingSecondRecord(): void
    {
        assert($this->pdo instanceof PDO);
        $input = ['profile_name' => 'Unique profile', 'label_width_mm' => '100', 'label_height_mm' => '50'];
        $this->useCase->createDraft($input, $this->actorId, 'Stock Admin');
        try {
            $input['profile_name'] = 'unique PROFILE';
            $this->useCase->createDraft($input, $this->actorId, 'Stock Admin');
            self::fail('Profile names are case-insensitively unique.');
        } catch (AssetValidationException $e) {
            self::assertArrayHasKey('profile_name', $e->errors());
        }
        self::assertSame(1, (int) $this->pdo->query('SELECT COUNT(*) FROM asset_stock_profiles')->fetchColumn());
        self::assertSame(1, (int) $this->pdo->query(
            "SELECT COUNT(*) FROM business_audit_events WHERE operation = 'asset.stock_profile.created'"
        )->fetchColumn());
    }

    private function loadSchema(string $file): void
    {
        assert($this->pdo instanceof PDO);
        $sql = preg_replace('/^\s*--.*$/m', '', (string) file_get_contents(dirname(__DIR__, 2) . '/database/schema/' . $file));
        foreach (preg_split('/;\s*(?:\r?\n|$)/', (string) $sql, -1, PREG_SPLIT_NO_EMPTY) as $statement) {
            if (trim($statement) !== '') {
                $this->pdo->exec(trim($statement));
            }
        }
    }
}
