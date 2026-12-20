<?php

declare(strict_types=1);

use Phinx\Seed\AbstractSeed;

/** Explicitly gated, repeatable test data for the asset label print flow. */
final class AssetLabelPrintDemoSeed extends AbstractSeed
{
    private const string CATEGORY_CODE = 'DEMO-LABEL-PRINT';
    private const string CATEGORY_NAME = 'Demo label print assets';
    private const string CATEGORY_OWNER = 'QIDUS_DEMO_LABEL_PRINT_SEED';
    private const string LOCATION_CODE = 'DEMO-LABEL-ROOM';
    private const string LOCATION_NAME = 'Demo label test room';
    private const string LOCATION_OWNER = 'QIDUS_DEMO_LABEL_PRINT_SEED';
    private const string PROFILE_OWNER = 'QIDUS_DEMO_LABEL_PRINT_SEED';
    private const string ASSET_OWNER = 'DEMO-LABEL-PRINT-SEED';

    private int $categoryId;
    private int $locationId;

    public function run(): void
    {
        $this->assertOptedIn();
        foreach ([
            'asset_categories', 'asset_locations', 'assets',
            'asset_stock_profiles', 'asset_label_templates',
        ] as $table) {
            if (!$this->hasTable($table)) {
                throw new RuntimeException(sprintf('Missing %s; run migrations against the isolated demo database first.', $table));
            }
        }
        if (getenv('QIDUS_DEMO_SEED_ACTION') === 'cleanup') {
            $this->cleanupDemoData();
            $this->output->writeln('<info>Seed-owned demo label data was removed.</info>');
            return;
        }
        $this->assertBuiltInTemplatesExist();

        $this->getAdapter()->beginTransaction();
        try {
            $categoryId = $this->ensureCategory();
            $locationId = $this->ensureLocation();
            $this->categoryId = $categoryId;
            $this->locationId = $locationId;
            foreach ($this->demoProfiles() as $profile) {
                $this->saveOwnedProfile($profile);
            }
            foreach ($this->demoAssets() as $asset) {
                $this->saveOwnedAsset($asset);
            }
            $this->getAdapter()->commitTransaction();
        } catch (Throwable $error) {
            $this->getAdapter()->rollbackTransaction();
            throw $error;
        }

        $this->output->writeln('<info>Demo label data is ready: 3 assets, 2 active templates, and 3 active stock profiles.</info>');
        $this->output->writeln('Open each DML-* asset and use its Label action.');
    }

    private function assertOptedIn(): void
    {
        if (!in_array($this->getEnvironment(), ['development', 'demo'], true)) {
            throw new RuntimeException('Use Phinx development for the existing development DB or demo for an isolated DB.');
        }
        $localConfigPath = dirname(__DIR__, 2) . '/config/local.php';
        $localConfig = is_file($localConfigPath) ? require $localConfigPath : [];
        if (!is_array($localConfig)) {
            throw new RuntimeException('Local configuration must return an array.');
        }
        $appEnvironment = strtolower((string) (getenv('APP_ENV') ?: ($localConfig['APP_ENV'] ?? '')));
        if (!in_array($appEnvironment, ['development', 'local', 'testing'], true)) {
            throw new RuntimeException('Set APP_ENV to development, local, or testing before loading demo data.');
        }
        if (strtolower((string) ($localConfig['APP_ENV'] ?? '')) === 'production'
            && getenv('APP_ENV') !== false
            && count(array_filter(['DB_HOST', 'DB_NAME', 'DB_USER', 'DB_PASSWORD'], static fn (string $key): bool => getenv($key) !== false)) < 4) {
            throw new RuntimeException('The local config is marked production; provide all DB_* overrides to seed a different development database.');
        }
        if (getenv('QIDUS_LOAD_DEMO_DATA') !== '1') {
            throw new RuntimeException('Set QIDUS_LOAD_DEMO_DATA=1 to explicitly opt in to demo data.');
        }
        if (!in_array(getenv('QIDUS_DEMO_SEED_ACTION'), ['seed', 'cleanup'], true)) {
            throw new RuntimeException('Set QIDUS_DEMO_SEED_ACTION=seed or cleanup explicitly.');
        }
    }

    private function assertBuiltInTemplatesExist(): void
    {
        foreach (['standard_dual', 'compact_qr'] as $mode) {
            $stmt = $this->query(
                "SELECT id FROM asset_label_templates WHERE template_mode = :mode AND status = 'active' LIMIT 1",
                [':mode' => $mode],
            );
            if ($stmt === false || $stmt->fetchColumn() === false) {
                throw new RuntimeException(sprintf('Active %s built-in template is missing; apply the label-template migration.', $mode));
            }
        }
    }

    private function ensureCategory(): int
    {
        $stmt = $this->query(
            'SELECT id, code, name, description FROM asset_categories WHERE code = :code OR name = :name LIMIT 1',
            [':code' => self::CATEGORY_CODE, ':name' => self::CATEGORY_NAME],
        );
        $existing = $stmt === false ? false : $stmt->fetch(PDO::FETCH_ASSOC);
        if ($existing !== false) {
            if ($existing['code'] !== self::CATEGORY_CODE || $existing['name'] !== self::CATEGORY_NAME || $existing['description'] !== self::CATEGORY_OWNER) {
                throw new RuntimeException('Demo category code or name conflicts with an existing non-demo category.');
            }
            $this->execute('UPDATE asset_categories SET is_active = 1, description = :owner WHERE id = :id', [
                ':owner' => self::CATEGORY_OWNER,
                ':id' => (int) $existing['id'],
            ]);
            return (int) $existing['id'];
        }
        $this->insert('asset_categories', [
            'code' => self::CATEGORY_CODE,
            'name' => self::CATEGORY_NAME,
            'description' => self::CATEGORY_OWNER,
            'color_index' => 6,
            'default_useful_life_months' => null,
            'sort_order' => 99,
            'is_active' => 1,
        ]);
        return $this->idFor('asset_categories', 'code', self::CATEGORY_CODE);
    }

    private function ensureLocation(): int
    {
        $stmt = $this->query(
            'SELECT id, code, name, description FROM asset_locations WHERE code = :code OR name = :name LIMIT 1',
            [':code' => self::LOCATION_CODE, ':name' => self::LOCATION_NAME],
        );
        $existing = $stmt === false ? false : $stmt->fetch(PDO::FETCH_ASSOC);
        if ($existing !== false) {
            if ($existing['code'] !== self::LOCATION_CODE || $existing['name'] !== self::LOCATION_NAME || $existing['description'] !== self::LOCATION_OWNER) {
                throw new RuntimeException('Demo location code or name conflicts with an existing non-demo location.');
            }
            $this->execute('UPDATE asset_locations SET is_active = 1, description = :owner WHERE id = :id', [
                ':owner' => self::LOCATION_OWNER,
                ':id' => (int) $existing['id'],
            ]);
            return (int) $existing['id'];
        }
        $this->insert('asset_locations', [
            'parent_id' => null,
            'code' => self::LOCATION_CODE,
            'name' => self::LOCATION_NAME,
            'location_type' => 'Demo only',
            'lead_user_id' => null,
            'lead_name' => null,
            'description' => self::LOCATION_OWNER,
            'is_active' => 1,
        ]);
        return $this->idFor('asset_locations', 'code', self::LOCATION_CODE);
    }

    /** @return list<array<string,mixed>> */
    private function demoProfiles(): array
    {
        $hint = self::PROFILE_OWNER . ' — isolated demo database only';
        return [
            [
                'profile_name' => 'DEMO - Standard 100 x 50 sheet', 'status' => 'active', 'media_type' => 'sheet',
                'label_width_mm' => '100.00', 'label_height_mm' => '50.00', 'orientation' => 'portrait',
                'sheet_width_mm' => '210.00', 'sheet_height_mm' => '297.00', 'sheet_rows' => 5, 'sheet_columns' => 2,
                'sheet_margin_top_mm' => '5.00', 'sheet_margin_bottom_mm' => '5.00',
                'sheet_margin_left_mm' => '2.00', 'sheet_margin_right_mm' => '2.00',
                'sheet_gap_x_mm' => '2.00', 'sheet_gap_y_mm' => '2.00',
                'roll_width_mm' => null, 'roll_feed_direction' => null, 'roll_gap_mm' => null,
                'roll_continuous_media' => null, 'roll_margin_left_mm' => null, 'roll_margin_right_mm' => null,
                'preferred_printer_hint' => $hint,
            ],
            [
                'profile_name' => 'DEMO - Compact 50 x 30 sheet', 'status' => 'active', 'media_type' => 'sheet',
                'label_width_mm' => '50.00', 'label_height_mm' => '30.00', 'orientation' => 'portrait',
                'sheet_width_mm' => '210.00', 'sheet_height_mm' => '297.00', 'sheet_rows' => 8, 'sheet_columns' => 4,
                'sheet_margin_top_mm' => '5.00', 'sheet_margin_bottom_mm' => '5.00',
                'sheet_margin_left_mm' => '2.00', 'sheet_margin_right_mm' => '2.00',
                'sheet_gap_x_mm' => '2.00', 'sheet_gap_y_mm' => '2.00',
                'roll_width_mm' => null, 'roll_feed_direction' => null, 'roll_gap_mm' => null,
                'roll_continuous_media' => null, 'roll_margin_left_mm' => null, 'roll_margin_right_mm' => null,
                'preferred_printer_hint' => $hint,
            ],
            [
                'profile_name' => 'DEMO - Compact 50 x 30 roll', 'status' => 'active', 'media_type' => 'roll',
                'label_width_mm' => '50.00', 'label_height_mm' => '30.00', 'orientation' => 'landscape',
                'sheet_width_mm' => null, 'sheet_height_mm' => null, 'sheet_rows' => null, 'sheet_columns' => null,
                'sheet_margin_top_mm' => null, 'sheet_margin_bottom_mm' => null,
                'sheet_margin_left_mm' => null, 'sheet_margin_right_mm' => null,
                'sheet_gap_x_mm' => null, 'sheet_gap_y_mm' => null,
                'roll_width_mm' => '50.00', 'roll_feed_direction' => 'width_first', 'roll_gap_mm' => '3.00',
                'roll_continuous_media' => 0, 'roll_margin_left_mm' => '0.00', 'roll_margin_right_mm' => '0.00',
                'preferred_printer_hint' => $hint,
            ],
        ];
    }

    /** @param array<string,mixed> $profile */
    private function saveOwnedProfile(array $profile): void
    {
        $stmt = $this->query(
            'SELECT id, preferred_printer_hint FROM asset_stock_profiles WHERE profile_name = :name LIMIT 1',
            [':name' => $profile['profile_name']],
        );
        $existing = $stmt === false ? false : $stmt->fetch(PDO::FETCH_ASSOC);
        if ($existing !== false) {
            if (!str_starts_with((string) $existing['preferred_printer_hint'], self::PROFILE_OWNER)) {
                throw new RuntimeException(sprintf('Profile name collision: %s is not owned by this demo seed.', $profile['profile_name']));
            }
            $assignments = [];
            $params = [':id' => (int) $existing['id']];
            foreach ($profile as $field => $value) {
                if ($field === 'profile_name') {
                    continue;
                }
                $assignments[] = $field . ' = :' . $field;
                $params[':' . $field] = $value;
            }
            $this->execute('UPDATE asset_stock_profiles SET ' . implode(', ', $assignments) . ', retired_at = NULL, updated_by = NULL WHERE id = :id', $params);
            return;
        }
        $this->insert('asset_stock_profiles', $profile + ['created_by' => null, 'updated_by' => null]);
    }

    /** @return list<array<string,mixed>> */
    private function demoAssets(): array
    {
        return [
            [
                'asset_number' => 'DML-001', 'name' => 'Laptop',
                'description' => 'Portable computer used to preview asset name, model, category and location on labels.',
                'serial_number' => 'DEMO-SN-LAPTOP-001', 'brand' => 'Qidus Demo', 'model' => 'Fieldbook 14',
                'condition_label' => 'Good', 'acquisition_date_ec' => '08/04/2019',
                'acquisition_year' => 2019, 'acquisition_month' => 8, 'acquisition_day' => 4,
            ],
            [
                'asset_number' => 'DML-002', 'name' => 'Projector',
                'description' => 'Presentation equipment fixture with a longer name for text-fit checks.',
                'serial_number' => 'DEMO-SN-PROJ-002', 'brand' => 'Qidus Demo', 'model' => 'Bright 3000',
                'condition_label' => 'Good', 'acquisition_date_ec' => '10/02/2020',
                'acquisition_year' => 2020, 'acquisition_month' => 2, 'acquisition_day' => 10,
            ],
            [
                'asset_number' => 'DML-003', 'name' => 'Microscope',
                'description' => 'Fixture with no serial number to check empty optional data in custom layouts.',
                'serial_number' => null, 'brand' => 'Qidus Demo', 'model' => 'Optic Lab 5',
                'condition_label' => 'Excellent', 'acquisition_date_ec' => '01/01/2018',
                'acquisition_year' => 2018, 'acquisition_month' => 1, 'acquisition_day' => 1,
            ],
        ];
    }

    /** @param array<string,mixed> $asset */
    private function saveOwnedAsset(array $asset): void
    {
        $stmt = $this->query(
            'SELECT id, source_reference FROM assets WHERE asset_number = :asset_number LIMIT 1',
            [':asset_number' => $asset['asset_number']],
        );
        $existing = $stmt === false ? false : $stmt->fetch(PDO::FETCH_ASSOC);
        if ($existing !== false) {
            if ($existing['source_reference'] !== self::ASSET_OWNER) {
                throw new RuntimeException(sprintf('Asset number collision: %s is not owned by this demo seed.', $asset['asset_number']));
            }
            $asset['id'] = (int) $existing['id'];
            $this->updateAsset($asset);
            return;
        }
        $this->insertAsset($asset);
    }

    /** @param array<string,mixed> $asset */
    private function insertAsset(array $asset): void
    {
        $this->execute(
            "INSERT INTO assets (
                asset_number, name, description, category_id, location_id, serial_number, brand, model,
                status, condition_label, acquisition_date_ec, acquisition_year, acquisition_month, acquisition_day,
                depreciation_method, acquisition_cost_cents, accumulated_depreciation_cents, residual_value_cents,
                source_type, source_reference, is_legacy, created_by
            ) VALUES (
                :asset_number, :name, :description, :category_id, :location_id, :serial_number, :brand, :model,
                'in_service', :condition_label, :acquisition_date_ec, :acquisition_year, :acquisition_month, :acquisition_day,
                'none', 0, 0, 0, 'manual', :source_reference, 0, NULL
            )",
            $this->assetParams($asset),
        );
    }

    /** @param array<string,mixed> $asset */
    private function updateAsset(array $asset): void
    {
        $params = $this->assetParams($asset);
        unset($params[':asset_number']);
        $params[':id'] = $asset['id'];
        $this->execute(
            "UPDATE assets SET
                name = :name, description = :description, category_id = :category_id, location_id = :location_id,
                serial_number = :serial_number, brand = :brand, model = :model, condition_label = :condition_label,
                acquisition_date_ec = :acquisition_date_ec, acquisition_year = :acquisition_year,
                acquisition_month = :acquisition_month, acquisition_day = :acquisition_day,
                status = 'in_service', depreciation_method = 'none', acquisition_cost_cents = 0,
                accumulated_depreciation_cents = 0, residual_value_cents = 0, source_type = 'manual',
                is_legacy = 0, created_by = NULL
              WHERE id = :id AND source_reference = :source_reference",
            $params,
        );
    }

    /** @param array<string,mixed> $asset @return array<string,mixed> */
    private function assetParams(array $asset): array
    {
        return [
            ':asset_number' => $asset['asset_number'],
            ':name' => $asset['name'],
            ':description' => $asset['description'],
            ':category_id' => $this->categoryId,
            ':location_id' => $this->locationId,
            ':serial_number' => $asset['serial_number'],
            ':brand' => $asset['brand'],
            ':model' => $asset['model'],
            ':condition_label' => $asset['condition_label'],
            ':acquisition_date_ec' => $asset['acquisition_date_ec'],
            ':acquisition_year' => $asset['acquisition_year'],
            ':acquisition_month' => $asset['acquisition_month'],
            ':acquisition_day' => $asset['acquisition_day'],
            ':source_reference' => self::ASSET_OWNER,
        ];
    }

    private function cleanupDemoData(): void
    {
        $this->getAdapter()->beginTransaction();
        try {
            $this->execute('DELETE FROM assets WHERE source_reference = :owner', [':owner' => self::ASSET_OWNER]);
            $this->execute(
                'DELETE FROM asset_stock_profiles WHERE LEFT(preferred_printer_hint, CHAR_LENGTH(:owner_length)) = :owner',
                [':owner_length' => self::PROFILE_OWNER, ':owner' => self::PROFILE_OWNER],
            );
            $locationId = $this->idIfPresent('asset_locations', self::LOCATION_CODE);
            if ($locationId !== null) {
                $hasAssets = $this->fetchRow('SELECT id FROM assets WHERE location_id = ' . $locationId . ' LIMIT 1') !== false;
                $hasChildren = $this->fetchRow('SELECT id FROM asset_locations WHERE parent_id = ' . $locationId . ' LIMIT 1') !== false;
                if (!$hasAssets && !$hasChildren) {
                    $this->execute(
                        'DELETE FROM asset_locations WHERE id = :id AND code = :code AND name = :name AND description = :owner',
                        [':id' => $locationId, ':code' => self::LOCATION_CODE, ':name' => self::LOCATION_NAME, ':owner' => self::LOCATION_OWNER],
                    );
                }
            }
            $this->execute(
                'DELETE FROM asset_categories WHERE code = :code AND name = :name AND description = :owner
                    AND NOT EXISTS (SELECT 1 FROM assets WHERE category_id = asset_categories.id)',
                [':code' => self::CATEGORY_CODE, ':name' => self::CATEGORY_NAME, ':owner' => self::CATEGORY_OWNER],
            );
            $this->getAdapter()->commitTransaction();
        } catch (Throwable $error) {
            $this->getAdapter()->rollbackTransaction();
            throw $error;
        }
    }

    private function idFor(string $table, string $key, string $value): int
    {
        $id = $this->idIfPresent($table, $value, $key);
        if ($id === null) {
            throw new RuntimeException(sprintf('Could not resolve demo %s.', $table));
        }
        return $id;
    }

    private function idIfPresent(string $table, string $value, string $key = 'code'): ?int
    {
        $allowed = ['asset_categories' => ['code'], 'asset_locations' => ['code']];
        if (!isset($allowed[$table]) || !in_array($key, $allowed[$table], true)) {
            throw new RuntimeException('Unsupported lookup requested by demo seed.');
        }
        $stmt = $this->query("SELECT id FROM {$table} WHERE {$key} = :value LIMIT 1", [':value' => $value]);
        $id = $stmt === false ? false : $stmt->fetchColumn();
        return $id === false ? null : (int) $id;
    }
}
