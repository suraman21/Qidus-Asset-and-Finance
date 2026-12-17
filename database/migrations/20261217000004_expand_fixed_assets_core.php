<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

/**
 * Expands the Asset schema to v1.3.0 (Fixed Assets Core: A-02..A-04, A-21, categories,
 * canonical Ethiopian acquisition date columns, missing status, disposal request linking,
 * and shared append-only business_audit_events) and grants explicit asset_manager policies.
 */
final class ExpandFixedAssetsCore extends AbstractMigration
{
    private const ROLE_NAME = 'asset_manager';

    /** @var list<array{0:string,1:string}> */
    private const NEW_POLICIES = [
        ['assets:register', 'view'],
        ['assets:register', 'create'],
        ['assets:register', 'edit'],
        ['assets:register', 'export'],
        ['assets:register', 'transition'],
        ['assets:register', 'dispose_request'],
        ['assets:locations', 'view'],
        ['assets:locations', 'create'],
        ['assets:locations', 'edit'],
        ['assets:locations', 'deactivate'],
        ['assets:categories', 'view'],
        ['assets:categories', 'create'],
        ['assets:categories', 'edit'],
        ['assets:categories', 'deactivate'],
        ['assets:numbering', 'view'],
    ];

    public function up(): void
    {
        $pdo = $this->getAdapter()->getConnection();

        self::addColumnIfMissing($pdo, 'asset_categories', 'description', 'VARCHAR(255) NULL AFTER name');

        self::addColumnIfMissing($pdo, 'asset_locations', 'location_type', 'VARCHAR(60) NULL AFTER name');
        self::addColumnIfMissing($pdo, 'asset_locations', 'lead_name', 'VARCHAR(160) NULL AFTER lead_user_id');
        self::addColumnIfMissing($pdo, 'asset_locations', 'description', 'VARCHAR(255) NULL AFTER lead_name');

        self::addColumnIfMissing($pdo, 'assets', 'description', 'VARCHAR(500) NULL AFTER name');
        self::addColumnIfMissing($pdo, 'assets', 'brand', 'VARCHAR(120) NULL AFTER serial_number');
        self::addColumnIfMissing($pdo, 'assets', 'supplier_name', 'VARCHAR(160) NULL AFTER model');
        self::addColumnIfMissing($pdo, 'assets', 'acquisition_year', 'SMALLINT UNSIGNED NULL AFTER acquisition_date_ec');
        self::addColumnIfMissing($pdo, 'assets', 'acquisition_month', 'TINYINT UNSIGNED NULL AFTER acquisition_year');
        self::addColumnIfMissing($pdo, 'assets', 'acquisition_day', 'TINYINT UNSIGNED NULL AFTER acquisition_month');
        self::addColumnIfMissing($pdo, 'assets', 'warranty_expiry_ec', 'VARCHAR(16) NULL AFTER acquisition_day');
        self::addColumnIfMissing($pdo, 'assets', 'depreciation_method', "ENUM('straight_line','none') NOT NULL DEFAULT 'straight_line' AFTER warranty_expiry_ec");
        self::addColumnIfMissing($pdo, 'assets', 'source_type', "ENUM('manual','expense','purchase') NOT NULL DEFAULT 'manual' AFTER useful_life_months");

        $pdo->exec("ALTER TABLE assets MODIFY COLUMN status ENUM('in_service','under_repair','missing','retired','disposed') NOT NULL DEFAULT 'in_service'");

        if (!self::indexExists($pdo, 'assets', 'ix_assets_acq_ymd')) {
            $pdo->exec('ALTER TABLE assets ADD KEY ix_assets_acq_ymd (acquisition_year, acquisition_month, acquisition_day)');
        }

        self::addColumnIfMissing($pdo, 'asset_requests', 'asset_id', 'BIGINT UNSIGNED NULL AFTER reference_code');
        self::addColumnIfMissing($pdo, 'asset_requests', 'reason', 'TEXT NULL AFTER summary');
        self::addColumnIfMissing($pdo, 'asset_requests', 'disposal_method', 'VARCHAR(60) NULL AFTER reason');
        self::addColumnIfMissing($pdo, 'asset_requests', 'requested_by_user_id', 'BIGINT UNSIGNED NULL AFTER is_urgent');
        self::addColumnIfMissing($pdo, 'asset_requests', 'requested_by_name', 'VARCHAR(160) NULL AFTER requested_by_user_id');

        if (!self::indexExists($pdo, 'asset_requests', 'ix_asset_requests_asset')) {
            $pdo->exec('ALTER TABLE asset_requests ADD KEY ix_asset_requests_asset (asset_id)');
        }
        if (!self::constraintExists($pdo, 'asset_requests', 'fk_asset_requests_asset')) {
            $pdo->exec('ALTER TABLE asset_requests ADD CONSTRAINT fk_asset_requests_asset FOREIGN KEY (asset_id) REFERENCES assets(id) ON DELETE SET NULL');
        }

        $pdo->exec(
            "CREATE TABLE IF NOT EXISTS business_audit_events (
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                module VARCHAR(32) NOT NULL,
                actor_user_id BIGINT UNSIGNED NULL,
                actor_name VARCHAR(160) NOT NULL,
                operation VARCHAR(64) NOT NULL,
                entity_type VARCHAR(48) NOT NULL,
                entity_id BIGINT UNSIGNED NULL,
                entity_code VARCHAR(40) NULL,
                summary VARCHAR(255) NOT NULL,
                before_json LONGTEXT NULL,
                after_json LONGTEXT NULL,
                outcome ENUM('success','rejected','failure') NOT NULL DEFAULT 'success',
                source VARCHAR(24) NOT NULL DEFAULT 'web',
                occurred_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
                KEY ix_bae_entity (entity_type, entity_id, occurred_at),
                KEY ix_bae_module_time (module, occurred_at),
                KEY ix_bae_actor (actor_user_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );

        foreach (self::NEW_POLICIES as [$resource, $action]) {
            $hashHex = self::ruleHashHex($resource, $action);
            $this->execute(
                "INSERT IGNORE INTO casbin_rule (ptype, v0, v1, v2, v3, v4, v5, rule_hash)
                 SELECT 'p', 'asset_manager', '{$resource}', '{$action}', '', '', '', UNHEX('{$hashHex}')
                   FROM DUAL
                  WHERE EXISTS (SELECT 1 FROM installation_state WHERE id = 1)
                    AND EXISTS (SELECT 1 FROM roles WHERE name = 'asset_manager')"
            );
        }
    }

    public function down(): void
    {
        $pdo = $this->getAdapter()->getConnection();

        foreach (self::NEW_POLICIES as [$resource, $action]) {
            $hashHex = self::ruleHashHex($resource, $action);
            $this->execute(
                "DELETE FROM casbin_rule
                  WHERE ptype = 'p'
                    AND v0 = 'asset_manager'
                    AND v1 = '{$resource}'
                    AND v2 = '{$action}'
                    AND rule_hash = UNHEX('{$hashHex}')"
            );
        }

        $pdo->exec('DROP TABLE IF EXISTS business_audit_events');

        if (self::constraintExists($pdo, 'asset_requests', 'fk_asset_requests_asset')) {
            $pdo->exec('ALTER TABLE asset_requests DROP FOREIGN KEY fk_asset_requests_asset');
        }
        if (self::indexExists($pdo, 'asset_requests', 'ix_asset_requests_asset')) {
            $pdo->exec('ALTER TABLE asset_requests DROP KEY ix_asset_requests_asset');
        }
        foreach (['requested_by_name', 'requested_by_user_id', 'disposal_method', 'reason', 'asset_id'] as $col) {
            self::dropColumnIfPresent($pdo, 'asset_requests', $col);
        }

        if (self::indexExists($pdo, 'assets', 'ix_assets_acq_ymd')) {
            $pdo->exec('ALTER TABLE assets DROP KEY ix_assets_acq_ymd');
        }
        $pdo->exec("UPDATE assets SET status = 'retired' WHERE status = 'missing'");
        $pdo->exec("ALTER TABLE assets MODIFY COLUMN status ENUM('in_service','under_repair','retired','disposed') NOT NULL DEFAULT 'in_service'");
        foreach (['source_type', 'depreciation_method', 'warranty_expiry_ec', 'acquisition_day', 'acquisition_month', 'acquisition_year', 'supplier_name', 'brand', 'description'] as $col) {
            self::dropColumnIfPresent($pdo, 'assets', $col);
        }

        foreach (['description', 'lead_name', 'location_type'] as $col) {
            self::dropColumnIfPresent($pdo, 'asset_locations', $col);
        }
        self::dropColumnIfPresent($pdo, 'asset_categories', 'description');
    }

    private static function addColumnIfMissing(PDO $pdo, string $table, string $column, string $definition): void
    {
        if (!self::columnExists($pdo, $table, $column)) {
            $pdo->exec("ALTER TABLE `{$table}` ADD COLUMN `{$column}` {$definition}");
        }
    }

    private static function dropColumnIfPresent(PDO $pdo, string $table, string $column): void
    {
        if (self::columnExists($pdo, $table, $column)) {
            $pdo->exec("ALTER TABLE `{$table}` DROP COLUMN `{$column}`");
        }
    }

    private static function columnExists(PDO $pdo, string $table, string $column): bool
    {
        $stmt = $pdo->prepare(
            'SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
              WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :tbl AND COLUMN_NAME = :col'
        );
        $stmt->execute([':tbl' => $table, ':col' => $column]);
        return (int) $stmt->fetchColumn() > 0;
    }

    private static function indexExists(PDO $pdo, string $table, string $index): bool
    {
        $stmt = $pdo->prepare(
            'SELECT COUNT(*) FROM INFORMATION_SCHEMA.STATISTICS
              WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :tbl AND INDEX_NAME = :idx'
        );
        $stmt->execute([':tbl' => $table, ':idx' => $index]);
        return (int) $stmt->fetchColumn() > 0;
    }

    private static function constraintExists(PDO $pdo, string $table, string $constraint): bool
    {
        $stmt = $pdo->prepare(
            'SELECT COUNT(*) FROM INFORMATION_SCHEMA.TABLE_CONSTRAINTS
              WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :tbl AND CONSTRAINT_NAME = :cst'
        );
        $stmt->execute([':tbl' => $table, ':cst' => $constraint]);
        return (int) $stmt->fetchColumn() > 0;
    }

    private static function ruleHashHex(string $resource, string $action): string
    {
        $padded = [self::ROLE_NAME, $resource, $action, '', '', ''];
        return hash('sha256', json_encode(['p', $padded], JSON_THROW_ON_ERROR));
    }
}
