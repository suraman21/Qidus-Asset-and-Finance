<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

/**
 * Expands the Asset schema to v1.4.0 (Fixed Assets Lifecycle: AST-02 custody, AST-03 transfers,
 * AST-04 maintenance & repairs, AST-05 disposal & approvals decision tracking) and grants
 * explicit asset_manager policies for custody, maintenance, and approvals.
 */
final class AddFixedAssetsLifecycle extends AbstractMigration
{
    private const ROLE_NAME = 'asset_manager';

    /** @var list<array{0:string,1:string}> */
    private const NEW_POLICIES = [
        ['assets:custody', 'view'],
        ['assets:custody', 'create'],
        ['assets:custody', 'acknowledge'],
        ['assets:maintenance', 'view'],
        ['assets:maintenance', 'create'],
        ['assets:maintenance', 'update'],
        ['assets:approvals', 'view'],
        ['assets:approvals', 'decide'],
    ];

    public function up(): void
    {
        $pdo = $this->getAdapter()->getConnection();

        self::addColumnIfMissing($pdo, 'asset_requests', 'decided_by_user_id', 'BIGINT UNSIGNED NULL AFTER decided_at');
        self::addColumnIfMissing($pdo, 'asset_requests', 'decided_by_name', 'VARCHAR(160) NULL AFTER decided_by_user_id');
        self::addColumnIfMissing($pdo, 'asset_requests', 'decision_note', 'TEXT NULL AFTER decided_by_name');
        self::addColumnIfMissing($pdo, 'asset_requests', 'final_date_ec', 'VARCHAR(16) NULL AFTER decision_note');
        self::addColumnIfMissing($pdo, 'asset_requests', 'payload_json', 'LONGTEXT NULL AFTER final_date_ec');

        if (!self::indexExists($pdo, 'asset_requests', 'ix_asset_requests_decided_by')) {
            $pdo->exec('ALTER TABLE asset_requests ADD KEY ix_asset_requests_decided_by (decided_by_user_id)');
        }
        if (!self::constraintExists($pdo, 'asset_requests', 'fk_asset_requests_decided_by')) {
            $pdo->exec('ALTER TABLE asset_requests ADD CONSTRAINT fk_asset_requests_decided_by FOREIGN KEY (decided_by_user_id) REFERENCES users(id) ON DELETE SET NULL');
        }

        $pdo->exec(
            "CREATE TABLE IF NOT EXISTS asset_custody_records (
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                reference_code VARCHAR(40) NOT NULL,
                asset_id BIGINT UNSIGNED NOT NULL,
                action_type ENUM('assign','transfer','return') NOT NULL,
                from_custodian_name VARCHAR(160) NULL,
                to_custodian_name VARCHAR(160) NULL,
                to_department VARCHAR(140) NULL,
                from_location_id BIGINT UNSIGNED NULL,
                to_location_id BIGINT UNSIGNED NULL,
                handover_date_ec VARCHAR(16) NOT NULL,
                handover_year SMALLINT UNSIGNED NOT NULL,
                handover_month TINYINT UNSIGNED NOT NULL,
                handover_day TINYINT UNSIGNED NOT NULL,
                expected_return_date_ec VARCHAR(16) NULL,
                condition_label VARCHAR(60) NOT NULL DEFAULT 'Good',
                acknowledged_by VARCHAR(160) NULL,
                acknowledged_at DATETIME(6) NULL,
                issuing_user_id BIGINT UNSIGNED NULL,
                issuing_user_name VARCHAR(160) NOT NULL,
                reason VARCHAR(255) NULL,
                notes TEXT NULL,
                is_current TINYINT(1) NOT NULL DEFAULT 1,
                created_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
                UNIQUE KEY uq_custody_reference (reference_code),
                KEY ix_custody_asset_created (asset_id, created_at),
                KEY ix_custody_current (is_current, action_type),
                KEY ix_custody_date (handover_year, handover_month, handover_day),
                KEY ix_custody_from_loc (from_location_id),
                KEY ix_custody_to_loc (to_location_id),
                CONSTRAINT fk_custody_asset FOREIGN KEY (asset_id) REFERENCES assets(id) ON DELETE RESTRICT,
                CONSTRAINT fk_custody_from_loc FOREIGN KEY (from_location_id) REFERENCES asset_locations(id) ON DELETE SET NULL,
                CONSTRAINT fk_custody_to_loc FOREIGN KEY (to_location_id) REFERENCES asset_locations(id) ON DELETE SET NULL,
                CONSTRAINT fk_custody_issuer FOREIGN KEY (issuing_user_id) REFERENCES users(id) ON DELETE SET NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );

        $pdo->exec(
            "CREATE TABLE IF NOT EXISTS asset_maintenance_records (
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                reference_code VARCHAR(40) NOT NULL,
                asset_id BIGINT UNSIGNED NOT NULL,
                status ENUM('reported','approved','in_progress','waiting_for_parts','completed','cancelled') NOT NULL DEFAULT 'reported',
                priority ENUM('low','medium','high','critical') NOT NULL DEFAULT 'medium',
                title VARCHAR(180) NOT NULL,
                problem_description TEXT NOT NULL,
                provider_name VARCHAR(160) NULL,
                finance_reference VARCHAR(40) NULL,
                estimated_cost_cents BIGINT UNSIGNED NULL,
                actual_cost_cents BIGINT UNSIGNED NULL,
                reported_date_ec VARCHAR(16) NOT NULL,
                reported_year SMALLINT UNSIGNED NOT NULL,
                reported_month TINYINT UNSIGNED NOT NULL,
                reported_day TINYINT UNSIGNED NOT NULL,
                completed_date_ec VARCHAR(16) NULL,
                resolution_notes TEXT NULL,
                reported_by_user_id BIGINT UNSIGNED NULL,
                reported_by_name VARCHAR(160) NOT NULL,
                updated_by_user_id BIGINT UNSIGNED NULL,
                updated_by_name VARCHAR(160) NULL,
                created_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
                updated_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6) ON UPDATE CURRENT_TIMESTAMP(6),
                UNIQUE KEY uq_maint_reference (reference_code),
                KEY ix_maint_asset_status (asset_id, status),
                KEY ix_maint_status_priority (status, priority, created_at),
                KEY ix_maint_date (reported_year, reported_month, reported_day),
                CONSTRAINT fk_maint_asset FOREIGN KEY (asset_id) REFERENCES assets(id) ON DELETE RESTRICT,
                CONSTRAINT fk_maint_reporter FOREIGN KEY (reported_by_user_id) REFERENCES users(id) ON DELETE SET NULL,
                CONSTRAINT fk_maint_updater FOREIGN KEY (updated_by_user_id) REFERENCES users(id) ON DELETE SET NULL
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

        $pdo->exec('DROP TABLE IF EXISTS asset_maintenance_records');
        $pdo->exec('DROP TABLE IF EXISTS asset_custody_records');

        if (self::constraintExists($pdo, 'asset_requests', 'fk_asset_requests_decided_by')) {
            $pdo->exec('ALTER TABLE asset_requests DROP FOREIGN KEY fk_asset_requests_decided_by');
        }
        if (self::indexExists($pdo, 'asset_requests', 'ix_asset_requests_decided_by')) {
            $pdo->exec('ALTER TABLE asset_requests DROP KEY ix_asset_requests_decided_by');
        }
        foreach (['payload_json', 'final_date_ec', 'decision_note', 'decided_by_name', 'decided_by_user_id'] as $col) {
            self::dropColumnIfPresent($pdo, 'asset_requests', $col);
        }
    }

    private static function addColumnIfMissing(PDO $pdo, string $table, string $column, string $definition): void
    {
        $stmt = $pdo->prepare(
            'SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
              WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :tbl AND COLUMN_NAME = :col'
        );
        $stmt->execute(['tbl' => $table, 'col' => $column]);
        if ((int) $stmt->fetchColumn() === 0) {
            $pdo->exec("ALTER TABLE `{$table}` ADD COLUMN `{$column}` {$definition}");
        }
    }

    private static function dropColumnIfPresent(PDO $pdo, string $table, string $column): void
    {
        $stmt = $pdo->prepare(
            'SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
              WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :tbl AND COLUMN_NAME = :col'
        );
        $stmt->execute(['tbl' => $table, 'col' => $column]);
        if ((int) $stmt->fetchColumn() > 0) {
            $pdo->exec("ALTER TABLE `{$table}` DROP COLUMN `{$column}`");
        }
    }

    private static function indexExists(PDO $pdo, string $table, string $index): bool
    {
        $stmt = $pdo->prepare(
            'SELECT COUNT(*) FROM INFORMATION_SCHEMA.STATISTICS
              WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :tbl AND INDEX_NAME = :idx'
        );
        $stmt->execute(['tbl' => $table, 'idx' => $index]);
        return (int) $stmt->fetchColumn() > 0;
    }

    private static function constraintExists(PDO $pdo, string $table, string $constraint): bool
    {
        $stmt = $pdo->prepare(
            'SELECT COUNT(*) FROM INFORMATION_SCHEMA.TABLE_CONSTRAINTS
              WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :tbl AND CONSTRAINT_NAME = :cst'
        );
        $stmt->execute(['tbl' => $table, 'cst' => $constraint]);
        return (int) $stmt->fetchColumn() > 0;
    }

    private static function ruleHashHex(string $resource, string $action): string
    {
        $padded = [self::ROLE_NAME, $resource, $action, '', '', ''];
        return hash('sha256', json_encode(['p', $padded], JSON_THROW_ON_ERROR));
    }
}
