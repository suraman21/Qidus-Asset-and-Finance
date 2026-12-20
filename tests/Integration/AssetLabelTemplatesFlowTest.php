<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Modules\Assets\Application\UseCases\ManageAssetLabelTemplatesUseCase;
use App\Modules\Assets\Domain\AssetLabelTemplateDefinition;
use App\Modules\Assets\Domain\AssetValidationException;
use App\Modules\Assets\Infrastructure\Repositories\AssetLabelTemplateRepository;
use App\Platform\Access\PlatformPolicyUpgrader;
use App\Platform\Audit\BusinessAuditWriter;
use PDO;
use PHPUnit\Framework\TestCase;

final class AssetLabelTemplatesFlowTest extends TestCase
{
    private ?PDO $pdo = null;
    private int $actorId = 0;
    private AssetLabelTemplateRepository $templates;
    private ManageAssetLabelTemplatesUseCase $useCase;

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
            'business_audit_events', 'asset_label_templates', 'asset_stock_profiles',
            'asset_maintenance_records', 'asset_custody_records', 'asset_events', 'asset_requests', 'assets',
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
        $hash = password_hash('Label Template Test 123!', PASSWORD_DEFAULT);
        $this->pdo->exec("INSERT INTO users (username, username_normalized, display_name, password_hash, status) VALUES ('template_admin', 'template_admin', 'Template Admin', '{$hash}', 'active')");
        $this->actorId = (int) $this->pdo->lastInsertId();

        $this->templates = new AssetLabelTemplateRepository($this->pdo);
        $this->useCase = new ManageAssetLabelTemplatesUseCase(
            $this->pdo,
            $this->templates,
            new BusinessAuditWriter($this->pdo),
        );
        // The migration seeds these protected built-ins; seed equivalent rows for this fixture.
        $this->templates->create('standard_dual', 'Standard dual-code', AssetLabelTemplateDefinition::normalize(AssetLabelTemplateDefinition::standardDualCode())['definition'], $this->actorId);
        $this->templates->create('compact_qr', 'Compact QR', AssetLabelTemplateDefinition::normalize(AssetLabelTemplateDefinition::compactQr())['definition'], $this->actorId);
    }

    protected function tearDown(): void
    {
        if (!$this->pdo instanceof PDO) {
            return;
        }
        $this->pdo->exec('SET FOREIGN_KEY_CHECKS=0');
        foreach ([
            'business_audit_events', 'asset_label_templates', 'asset_stock_profiles',
            'asset_maintenance_records', 'asset_custody_records', 'asset_events', 'asset_requests', 'assets',
            'asset_locations', 'asset_categories', 'asset_sequences', 'security_audit_events',
            'login_throttles', 'casbin_rule', 'user_roles', 'users', 'roles', 'installation_state',
        ] as $table) {
            $this->pdo->exec('DROP TABLE IF EXISTS `' . $table . '`');
        }
        $this->pdo->exec('SET FOREIGN_KEY_CHECKS=1');
    }

    public function testTemplateCreateUpdateAuditVersionConflictAndRetirement(): void
    {
        assert($this->pdo instanceof PDO);
        $definition = AssetLabelTemplateDefinition::standardDualCode();
        $definition['name'] = 'Custom school dual label';
        $id = $this->useCase->create('school_dual_v1', $definition, $this->actorId, 'Template Admin');
        $created = $this->templates->find($id);
        self::assertSame(1, $created['row_version']);
        self::assertSame('standard_dual', $created['template_mode']);

        $updatedDefinition = $created['definition'];
        $updatedDefinition['name'] = 'Custom school dual label v2';
        $updatedDefinition['components'][0]['visible'] = false;
        $newVersion = $this->useCase->update($id, 1, $updatedDefinition, $this->actorId, 'Template Admin');
        self::assertSame(2, $newVersion);
        self::assertSame('Custom school dual label v2', $this->templates->find($id)['template_name']);

        try {
            $this->useCase->update($id, 1, $updatedDefinition, $this->actorId, 'Template Admin');
            self::fail('Stale edits must be rejected.');
        } catch (AssetValidationException $e) {
            self::assertArrayHasKey('version', $e->errors());
        }

        $this->useCase->retire($id, $this->actorId, 'Template Admin');
        self::assertSame('retired', $this->templates->find($id)['status']);
        self::assertSame(3, (int) $this->pdo->query(
            "SELECT COUNT(*) FROM business_audit_events WHERE entity_type = 'asset_label_template' AND entity_id = {$id}"
        )->fetchColumn());

        try {
            $this->useCase->retire((int) $this->templates->findByKey('standard_dual')['id'], $this->actorId, 'Template Admin');
            self::fail('Built-in templates must remain active.');
        } catch (AssetValidationException $e) {
            self::assertArrayHasKey('template', $e->errors());
        }
    }

    public function testInvalidExcludedDataAndDuplicateNamesAreRejectedBeforePersistence(): void
    {
        assert($this->pdo instanceof PDO);
        $definition = AssetLabelTemplateDefinition::compactQr();
        $definition['name'] = 'School compact label';
        $definition['components'][2]['data_token'] = 'acquisition_cost';
        try {
            $this->useCase->create('school_compact_bad', $definition, $this->actorId, 'Template Admin');
            self::fail('Unapproved Finance data must be rejected.');
        } catch (AssetValidationException $e) {
            self::assertArrayHasKey('components.2.data_token', $e->errors());
        }
        self::assertNull($this->templates->findByKey('school_compact_bad'));

        $definition = AssetLabelTemplateDefinition::compactQr();
        $definition['name'] = 'Standard dual-code';
        try {
            $this->useCase->create('school_compact_v1', $definition, $this->actorId, 'Template Admin');
            self::fail('Template names must be unique.');
        } catch (AssetValidationException $e) {
            self::assertArrayHasKey('name', $e->errors());
        }
        self::assertNull($this->templates->findByKey('school_compact_v1'));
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
