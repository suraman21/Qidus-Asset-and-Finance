<?php

declare(strict_types=1);

namespace App\Platform\Access;

use App\Platform\Audit\SecurityAuditWriter;
use PDO;
use RuntimeException;
use Throwable;

/**
 * Applies one-time, version-gated, audited platform schema and built-in role
 * upgrades for installations bootstrapped on an earlier schema_version.
 *
 * DDL runs outside the transaction (MariaDB implicitly commits on CREATE/ALTER TABLE)
 * while holding the advisory lock. Never grants business permissions to
 * super_admin and never re-grants policies once upgraded.
 */
final class PlatformPolicyUpgrader
{
    public const string CURRENT_SCHEMA_VERSION = '1.13.0';
    public const string ASSET_MANAGER_ROLE = 'asset_manager';
    public const string ASSET_MANAGER_DESCRIPTION = 'Asset & Inventory department manager — dedicated Asset workspace only (no Finance or System Administration access)';
    public const string ASSETS_DASHBOARD_RESOURCE = 'assets:dashboard';

    /** @var list<array{0:string,1:string}> */
    public const array ASSET_MANAGER_V130_POLICIES = [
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

    /** @var list<array{0:string,1:string}> */
    public const array ASSET_MANAGER_V140_POLICIES = [
        ['assets:custody', 'view'],
        ['assets:custody', 'create'],
        ['assets:custody', 'acknowledge'],
        ['assets:maintenance', 'view'],
        ['assets:maintenance', 'create'],
        ['assets:maintenance', 'update'],
        ['assets:approvals', 'view'],
        ['assets:approvals', 'decide'],
    ];

    /** @var list<array{0:string,1:string}> All explicit grants for a fresh asset_manager installation (v1.5.0). */
    public const array ASSET_MANAGER_POLICIES = [
        [self::ASSETS_DASHBOARD_RESOURCE, 'view'],
        ['assets:register', 'view'],
        ['assets:register', 'create'],
        ['assets:register', 'edit'],
        ['assets:register', 'export'],
        ['assets:register', 'transition'],
        ['assets:register', 'dispose_request'],
        ['assets:audit', 'view'],
        ['assets:locations', 'view'],
        ['assets:locations', 'create'],
        ['assets:locations', 'edit'],
        ['assets:locations', 'deactivate'],
        ['assets:categories', 'view'],
        ['assets:categories', 'create'],
        ['assets:categories', 'edit'],
        ['assets:categories', 'deactivate'],
        ['assets:custody', 'view'],
        ['assets:custody', 'create'],
        ['assets:custody', 'acknowledge'],
        ['assets:maintenance', 'view'],
        ['assets:maintenance', 'create'],
        ['assets:maintenance', 'update'],
        ['assets:maintenance', 'approve'],
        ['assets:maintenance', 'cancel'],
        ['assets:approvals', 'view'],
        ['assets:approvals', 'approve'],
        ['assets:approvals', 'reject'],
        ['assets:approvals', 'cancel'],
        ['assets:numbering', 'view'],
        ['assets:numbering', 'edit'],
        ['inventory:items', 'view'],
        ['inventory:items', 'create'],
        ['inventory:items', 'edit'],
        ['inventory:items', 'export'],
        ['inventory:items', 'deactivate'],
        ['inventory:movements', 'view'],
        ['inventory:movements', 'receive'],
        ['inventory:movements', 'issue'],
        ['inventory:movements', 'return'],
        ['inventory:movements', 'acknowledge'],
        ['inventory:adjustments', 'view'],
        ['inventory:adjustments', 'create'],
        ['inventory:adjustments', 'approve'],
        ['inventory:adjustments', 'reject'],
        ['inventory:adjustments', 'cancel'],
        ['inventory:stocktakes', 'view'],
        ['inventory:stocktakes', 'create'],
        ['inventory:stocktakes', 'count'],
        ['inventory:stocktakes', 'submit'],
        ['inventory:stocktakes', 'approve'],
        ['inventory:stocktakes', 'cancel'],
        ['procurement:suppliers', 'view'],
        ['procurement:suppliers', 'create'],
        ['procurement:suppliers', 'edit'],
        ['procurement:suppliers', 'deactivate'],
        ['procurement:requests', 'view'],
        ['procurement:requests', 'create'],
        ['procurement:requests', 'edit'],
        ['procurement:requests', 'submit'],
        ['procurement:requests', 'approve'],
        ['procurement:requests', 'reject'],
        ['procurement:requests', 'return'],
        ['procurement:requests', 'cancel'],
        ['procurement:requests', 'export'],
        ['procurement:orders', 'view'],
        ['procurement:orders', 'create'],
        ['procurement:orders', 'edit'],
        ['procurement:orders', 'cancel'],
        ['procurement:orders', 'close'],
        ['procurement:receipts', 'view'],
        ['procurement:receipts', 'create'],
        ['procurement:receipts', 'post'],
        ['documents:files', 'view'],
        ['documents:files', 'upload'],
        ['documents:files', 'delete'],
        ['assets:settings', 'view'],
        ['assets:settings', 'edit'],
    ];

    private const array UPGRADEABLE_VERSIONS = ['1.0.0', '1.1.0', '1.2.0', '1.3.0', '1.4.0', '1.5.0', '1.6.0', '1.7.0', '1.8.0', '1.9.0', '1.10.0', '1.11.0', '1.12.0'];
    private const string LOCK_NAME = 'qidus_identity_upgrade';

    public static function needsUpgrade(?string $schemaVersion): bool
    {
        return is_string($schemaVersion) && in_array($schemaVersion, self::UPGRADEABLE_VERSIONS, true);
    }

    public static function upgradeIfNeeded(PDO $pdo, string $currentVersion): string
    {
        if (!in_array($currentVersion, self::UPGRADEABLE_VERSIONS, true)) {
            return $currentVersion;
        }

        $locked = false;
        try {
            $lock = $pdo->query("SELECT GET_LOCK('" . self::LOCK_NAME . "', 5)")->fetchColumn();
            if ((int) $lock !== 1) {
                return $currentVersion;
            }
            $locked = true;

            $observed = $pdo->query('SELECT schema_version FROM installation_state WHERE id = 1 LIMIT 1')->fetchColumn();
            if (!is_string($observed) || !in_array($observed, self::UPGRADEABLE_VERSIONS, true)) {
                return is_string($observed) ? $observed : $currentVersion;
            }

            // Ensure Asset tables and v1.3.0/v1.4.0 additive columns exist before opening the
            // transaction because MariaDB executes an implicit commit on DDL.
            self::ensureAssetSchema($pdo);
            self::ensureAssetV130Columns($pdo);
            self::ensureAssetV140Columns($pdo);
            self::ensureAssetV180Columns($pdo);
            self::ensureInventorySchema($pdo);
            self::ensureProcurementSchema($pdo);
            self::ensureDocumentsSchema($pdo);
            self::ensureSettingsSchema($pdo);
            self::ensureSearchSchema($pdo);
            self::ensureJobsNotificationsSchema($pdo);

            $pdo->beginTransaction();
            $version = $pdo->query('SELECT schema_version FROM installation_state WHERE id = 1 FOR UPDATE')->fetchColumn();
            if (!is_string($version) || !in_array($version, self::UPGRADEABLE_VERSIONS, true)) {
                $pdo->commit();
                return is_string($version) ? $version : $currentVersion;
            }

            $policiesAdded = 0;
            $rolesAdded = 0;

            if ($version === '1.0.0') {
                $policiesAdded += self::insertPolicyIfRoleExists($pdo, 'super_admin', 'platform:system:overview', 'view');
            }

            if (in_array($version, ['1.0.0', '1.1.0'], true)) {
                $roleInsert = $pdo->prepare(
                    'INSERT IGNORE INTO roles (name, description, is_system) VALUES (:name, :description, 1)'
                );
                $roleInsert->execute([
                    'name' => self::ASSET_MANAGER_ROLE,
                    'description' => self::ASSET_MANAGER_DESCRIPTION,
                ]);
                $rolesAdded += $roleInsert->rowCount();

                $policiesAdded += self::insertPolicyIfRoleExists(
                    $pdo,
                    self::ASSET_MANAGER_ROLE,
                    self::ASSETS_DASHBOARD_RESOURCE,
                    'view',
                );

                self::seedDefaultAssetSequences($pdo);
            }

            if (in_array($version, ['1.0.0', '1.1.0', '1.2.0'], true)) {
                foreach (self::ASSET_MANAGER_V130_POLICIES as [$resource, $action]) {
                    $policiesAdded += self::insertPolicyIfRoleExists($pdo, self::ASSET_MANAGER_ROLE, $resource, $action);
                }
            }

            if (in_array($version, ['1.0.0', '1.1.0', '1.2.0', '1.3.0'], true)) {
                foreach (self::ASSET_MANAGER_V140_POLICIES as [$resource, $action]) {
                    $policiesAdded += self::insertPolicyIfRoleExists($pdo, self::ASSET_MANAGER_ROLE, $resource, $action);
                }
            }

            if (in_array($version, ['1.0.0', '1.1.0', '1.2.0', '1.3.0', '1.4.0'], true)) {
                [$v150Roles, $v150Policies] = self::applyV150RbacExpansion($pdo);
                $rolesAdded += $v150Roles;
                $policiesAdded += $v150Policies;
            }

            if (in_array($version, ['1.0.0', '1.1.0', '1.2.0', '1.3.0', '1.4.0', '1.5.0'], true)) {
                self::seedDefaultAssetSequences($pdo);
                $policiesAdded += self::applyV160InventoryExpansion($pdo);
            }

            if (in_array($version, ['1.0.0', '1.1.0', '1.2.0', '1.3.0', '1.4.0', '1.5.0', '1.6.0'], true)) {
                self::seedDefaultAssetSequences($pdo);
                $policiesAdded += self::applyV170ProcurementExpansion($pdo);
            }

            if (in_array($version, ['1.0.0', '1.1.0', '1.2.0', '1.3.0', '1.4.0', '1.5.0', '1.6.0', '1.7.0', '1.8.0'], true)) {
                self::seedDefaultAssetSequences($pdo);
                $policiesAdded += self::applyV190DocumentsExpansion($pdo);
            }

            if (in_array($version, ['1.0.0', '1.1.0', '1.2.0', '1.3.0', '1.4.0', '1.5.0', '1.6.0', '1.7.0', '1.8.0', '1.9.0'], true)) {
                $policiesAdded += self::applyV1100SettingsExpansion($pdo);
            }

            if (in_array($version, ['1.0.0', '1.1.0', '1.2.0', '1.3.0', '1.4.0', '1.5.0', '1.6.0', '1.7.0', '1.8.0', '1.9.0', '1.10.0'], true)) {
                $policiesAdded += self::applyV1110NumberingExpansion($pdo);
            }

            $update = $pdo->prepare('UPDATE installation_state SET schema_version = :version WHERE id = 1');
            $update->execute(['version' => self::CURRENT_SCHEMA_VERSION]);

            $requestId = sprintf(
                '%08x-%04x-4%03x-%04x-%012x',
                random_int(0, 0xffffffff),
                random_int(0, 0xffff),
                random_int(0, 0xfff),
                random_int(0, 0x3fff) | 0x8000,
                random_int(0, 0xffffffffffff),
            );
            (new SecurityAuditWriter($pdo))->record(
                null,
                'identity.schema.upgraded',
                'installation',
                '1',
                'success',
                $requestId,
                null,
                [
                    'from' => $version,
                    'to' => self::CURRENT_SCHEMA_VERSION,
                    'roles_added' => $rolesAdded,
                    'policies_added' => $policiesAdded,
                ],
            );

            $pdo->commit();
            return self::CURRENT_SCHEMA_VERSION;
        } catch (Throwable $error) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('QIDUS policy upgrade failed ' . json_encode([
                'from' => $currentVersion,
                'to' => self::CURRENT_SCHEMA_VERSION,
                'exception' => get_class($error),
                'file' => basename($error->getFile()),
                'line' => $error->getLine(),
            ], JSON_INVALID_UTF8_SUBSTITUTE | JSON_UNESCAPED_SLASHES));
            return $currentVersion;
        } finally {
            if ($locked) {
                try {
                    $pdo->query("SELECT RELEASE_LOCK('" . self::LOCK_NAME . "')");
                } catch (Throwable) {
                }
            }
        }
    }

    public static function ensureAssetSchema(PDO $pdo): void
    {
        self::executeSchemaFile($pdo, dirname(__DIR__, 3) . '/database/schema/assets.sql', 'Asset');
    }

    public static function ensureAssetStockProfilesSchema(PDO $pdo): void
    {
        self::executeSchemaFile($pdo, dirname(__DIR__, 3) . '/database/schema/asset_stock_profiles.sql', 'Asset stock profiles');
    }

    public static function ensureAssetLabelTemplatesSchema(PDO $pdo): void
    {
        self::executeSchemaFile($pdo, dirname(__DIR__, 3) . '/database/schema/asset_label_templates.sql', 'Asset label templates');
    }

    public static function ensureInventorySchema(PDO $pdo): void
    {
        self::executeSchemaFile($pdo, dirname(__DIR__, 3) . '/database/schema/inventory.sql', 'Inventory');
    }

    public static function ensureProcurementSchema(PDO $pdo): void
    {
        self::executeSchemaFile($pdo, dirname(__DIR__, 3) . '/database/schema/procurement.sql', 'Procurement');
    }

    public static function ensureDocumentsSchema(PDO $pdo): void
    {
        self::executeSchemaFile($pdo, dirname(__DIR__, 3) . '/database/schema/documents.sql', 'Documents');
    }

    public static function ensureSettingsSchema(PDO $pdo): void
    {
        self::executeSchemaFile($pdo, dirname(__DIR__, 3) . '/database/schema/settings.sql', 'Settings');
    }

    public static function ensureSearchSchema(PDO $pdo): void
    {
        self::executeSchemaFile($pdo, dirname(__DIR__, 3) . '/database/schema/search.sql', 'Search');
    }

    public static function ensureJobsNotificationsSchema(PDO $pdo): void
    {
        self::executeSchemaFile($pdo, dirname(__DIR__, 3) . '/database/schema/jobs_notifications.sql', 'Jobs and notifications');
    }

    private static function executeSchemaFile(PDO $pdo, string $path, string $label): void
    {
        if (!is_readable($path)) {
            throw new RuntimeException($label . ' schema source is unavailable.');
        }
        $sql = file_get_contents($path);
        if (!is_string($sql)) {
            throw new RuntimeException($label . ' schema source could not be read.');
        }
        $sql = preg_replace('/^\s*--.*$/m', '', $sql) ?? $sql;
        foreach (preg_split('/;\s*(?:\r?\n|$)/', $sql, -1, PREG_SPLIT_NO_EMPTY) as $statement) {
            $statement = trim($statement);
            if ($statement !== '') {
                $pdo->exec($statement);
            }
        }
    }

    /** Idempotently adds v1.3.0 columns/indexes for databases that already created the v1.2.0 tables. */
    public static function ensureAssetV130Columns(PDO $pdo): void
    {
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

        $colType = $pdo->prepare(
            "SELECT COLUMN_TYPE FROM INFORMATION_SCHEMA.COLUMNS
              WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'assets' AND COLUMN_NAME = 'status'"
        );
        $colType->execute();
        $enumDef = (string) $colType->fetchColumn();
        if (!str_contains($enumDef, "'missing'")) {
            $pdo->exec("ALTER TABLE assets MODIFY COLUMN status ENUM('in_service','under_repair','missing','retired','disposed') NOT NULL DEFAULT 'in_service'");
        }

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
    }

    /** Idempotently adds v1.4.0 columns/indexes for databases created on v1.3.0 or earlier. */
    public static function ensureAssetV140Columns(PDO $pdo): void
    {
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
    }

    /** Idempotently adds v1.8.0 parent-child hierarchy columns and constraints to asset_locations (PRD §5.5). */
    public static function ensureAssetV180Columns(PDO $pdo): void
    {
        if (!self::tableExists($pdo, 'asset_locations')) {
            return;
        }
        self::addColumnIfMissing($pdo, 'asset_locations', 'parent_id', 'BIGINT UNSIGNED NULL AFTER id');
        self::addColumnIfMissing(
            $pdo,
            'asset_locations',
            'parent_scope_id',
            'BIGINT UNSIGNED GENERATED ALWAYS AS (COALESCE(parent_id, 0)) STORED AFTER parent_id',
        );
        if (self::indexExists($pdo, 'asset_locations', 'uq_asset_locations_name')) {
            $pdo->exec('ALTER TABLE asset_locations DROP INDEX uq_asset_locations_name');
        }
        if (!self::indexExists($pdo, 'asset_locations', 'uq_asset_locations_parent_name')) {
            $pdo->exec('ALTER TABLE asset_locations ADD UNIQUE KEY uq_asset_locations_parent_name (parent_scope_id, name)');
        }
        if (!self::indexExists($pdo, 'asset_locations', 'ix_asset_locations_parent')) {
            $pdo->exec('ALTER TABLE asset_locations ADD KEY ix_asset_locations_parent (parent_id)');
        }
        if (!self::constraintExists($pdo, 'asset_locations', 'fk_asset_locations_parent')) {
            $pdo->exec('ALTER TABLE asset_locations ADD CONSTRAINT fk_asset_locations_parent FOREIGN KEY (parent_id) REFERENCES asset_locations(id) ON DELETE RESTRICT');
        }
    }

    private static function tableExists(PDO $pdo, string $table): bool
    {
        $stmt = $pdo->prepare(
            'SELECT COUNT(*) FROM INFORMATION_SCHEMA.TABLES
              WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :tbl'
        );
        $stmt->execute(['tbl' => $table]);
        return (int) $stmt->fetchColumn() > 0;
    }

    public static function seedDefaultAssetSequences(PDO $pdo): void
    {
        $pdo->exec(
            "INSERT IGNORE INTO asset_sequences (series_key, prefix, digits, next_number)
             VALUES
               ('AST', 'AST', 6, 1),
               ('CST', 'CST', 6, 1),
               ('DSP', 'DSP', 6, 1),
               ('MNT', 'MNT', 6, 1),
               ('ITM', 'ITM', 6, 1),
               ('RCV', 'RCV', 6, 1),
               ('ISS', 'ISS', 6, 1),
               ('RTN', 'RTN', 6, 1),
               ('ADJ', 'ADJ', 6, 1),
               ('STK', 'STK', 6, 1),
               ('SUP', 'SUP', 6, 1),
               ('PR', 'PR', 6, 1),
               ('PO', 'PO', 6, 1),
               ('GRN', 'GRN', 6, 1),
               ('DOC', 'DOC', 6, 1)"
        );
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

    private static function insertPolicyIfRoleExists(PDO $pdo, string $role, string $resource, string $action): int
    {
        $padded = [$role, $resource, $action, '', '', ''];
        $hashBin = hash('sha256', json_encode(['p', $padded], JSON_THROW_ON_ERROR), true);
        $insert = $pdo->prepare(
            "INSERT IGNORE INTO casbin_rule (ptype, v0, v1, v2, v3, v4, v5, rule_hash)
             SELECT 'p', :v0, :v1, :v2, '', '', '', :hash
               FROM DUAL
              WHERE EXISTS (SELECT 1 FROM roles WHERE name = :role_check)"
        );
        $insert->execute([
            'v0' => $role,
            'v1' => $resource,
            'v2' => $action,
            'hash' => $hashBin,
            'role_check' => $role,
        ]);
        return $insert->rowCount();
    }

    /**
     * Expands built-in PRD §4.1 roles (14 total) and splits coarse v1.4.0 permissions
     * (assets:approvals:decide -> approve/reject/cancel, adds assets:audit:view and
     * assets:maintenance:{approve,cancel} when the parent capability was not revoked).
     * Never grants business permissions to super_admin and never re-grants revoked policies.
     *
     * @return array{0:int, 1:int} [rolesAdded, policiesAdded]
     */
    public static function applyV150RbacExpansion(PDO $pdo): array
    {
        $rolesAdded = 0;
        $policiesAdded = 0;

        // 1. Seed the 12 additional PRD built-in roles; only seed default policies for newly inserted roles.
        $roleInsert = $pdo->prepare(
            'INSERT IGNORE INTO roles (name, description, is_system) VALUES (:name, :description, 1)'
        );
        foreach (PermissionCatalog::v150AddedRoleNames() as $roleName) {
            $meta = PermissionCatalog::BUILT_IN_ROLES[$roleName];
            $roleInsert->execute(['name' => $roleName, 'description' => $meta['description']]);
            if ($roleInsert->rowCount() === 1) {
                $rolesAdded++;
                if ($roleName === 'procurement_officer') {
                    continue;
                }
                foreach (PermissionCatalog::defaultPoliciesForRole($roleName) as [$resource, $action]) {
                    if (str_starts_with($resource, 'inventory:') || str_starts_with($resource, 'procurement:') || str_starts_with($resource, 'documents:') || $resource === 'assets:settings' || ($resource === 'assets:numbering' && $action === 'edit')) {
                        continue;
                    }
                    $policiesAdded += self::insertPolicyIfRoleExists($pdo, $roleName, $resource, $action);
                }
            }
        }

        // 2. Migrate coarse assets:approvals:decide -> approve, reject, cancel for any non-super_admin role.
        $decideRoles = $pdo->query(
            "SELECT DISTINCT v0 FROM casbin_rule WHERE ptype = 'p' AND v1 = 'assets:approvals' AND v2 = 'decide' AND v0 <> 'super_admin'"
        )->fetchAll(PDO::FETCH_COLUMN);
        foreach ($decideRoles as $roleName) {
            $roleStr = (string) $roleName;
            foreach (['approve', 'reject', 'cancel'] as $act) {
                $policiesAdded += self::insertPolicyIfRoleExists($pdo, $roleStr, 'assets:approvals', $act);
            }
        }
        $pdo->exec("DELETE FROM casbin_rule WHERE ptype = 'p' AND v1 = 'assets:approvals' AND v2 = 'decide'");

        // 3. Preserve operational parity for asset_manager only where parent v1.4.0 capabilities remain granted.
        if (self::policyExists($pdo, self::ASSET_MANAGER_ROLE, 'assets:maintenance', 'update')) {
            $policiesAdded += self::insertPolicyIfRoleExists($pdo, self::ASSET_MANAGER_ROLE, 'assets:maintenance', 'approve');
            $policiesAdded += self::insertPolicyIfRoleExists($pdo, self::ASSET_MANAGER_ROLE, 'assets:maintenance', 'cancel');
        }
        if (self::policyExists($pdo, self::ASSET_MANAGER_ROLE, 'assets:register', 'view')) {
            $policiesAdded += self::insertPolicyIfRoleExists($pdo, self::ASSET_MANAGER_ROLE, 'assets:audit', 'view');
        }

        return [$rolesAdded, $policiesAdded];
    }

    /**
     * Seeds least-privilege inventory:* Casbin policies for active Inventory roles
     * (v1.6.0) without touching existing assets:* or platform:* policies.
     * Never grants business permissions to super_admin, org_admin, or planned roles.
     */
    public static function applyV160InventoryExpansion(PDO $pdo): int
    {
        $policiesAdded = 0;
        foreach (PermissionCatalog::v160InventoryPoliciesByRole() as $roleName => $policies) {
            foreach ($policies as [$resource, $action]) {
                $policiesAdded += self::insertPolicyIfRoleExists($pdo, $roleName, $resource, $action);
            }
        }

        $upd = $pdo->prepare('UPDATE roles SET description = :desc WHERE name = :name AND is_system = 1');
        $upd->execute([
            'name' => 'inventory_manager',
            'desc' => PermissionCatalog::BUILT_IN_ROLES['inventory_manager']['description'],
        ]);
        $upd->execute([
            'name' => 'storekeeper',
            'desc' => PermissionCatalog::BUILT_IN_ROLES['storekeeper']['description'],
        ]);

        return $policiesAdded;
    }

    /**
     * Activates procurement_officer and seeds least-privilege procurement:* Casbin
     * policies (v1.7.0) without touching existing assets:*, inventory:*, or platform:*
     * policies on other roles. Never grants business permissions to super_admin,
     * org_admin, or planned Finance roles.
     */
    public static function applyV170ProcurementExpansion(PDO $pdo): int
    {
        $policiesAdded = 0;
        foreach (PermissionCatalog::v170ProcurementPoliciesByRole() as $roleName => $policies) {
            foreach ($policies as [$resource, $action]) {
                $policiesAdded += self::insertPolicyIfRoleExists($pdo, $roleName, $resource, $action);
            }
        }

        $upd = $pdo->prepare('UPDATE roles SET description = :desc WHERE name = :name AND is_system = 1');
        $upd->execute([
            'name' => 'procurement_officer',
            'desc' => PermissionCatalog::BUILT_IN_ROLES['procurement_officer']['description'],
        ]);

        return $policiesAdded;
    }

    /**
     * Seeds least-privilege documents:files Casbin policies (v1.9.0) across active
     * operational roles without touching existing assets:*, inventory:*, procurement:*,
     * or platform:* policies. Never grants business permissions to super_admin,
     * org_admin, or planned Finance roles.
     */
    public static function applyV190DocumentsExpansion(PDO $pdo): int
    {
        $policiesAdded = 0;
        foreach (PermissionCatalog::v190DocumentPoliciesByRole() as $roleName => $policies) {
            foreach ($policies as [$resource, $action]) {
                $policiesAdded += self::insertPolicyIfRoleExists($pdo, $roleName, $resource, $action);
            }
        }
        return $policiesAdded;
    }

    /**
     * Seeds least-privilege assets:settings Casbin policies (v1.10.0) across active
     * operational roles without touching existing policies. Never grants business
     * permissions to super_admin, org_admin, or planned Finance roles.
     */
    public static function applyV1100SettingsExpansion(PDO $pdo): int
    {
        $policiesAdded = 0;
        foreach (PermissionCatalog::v1100SettingsPoliciesByRole() as $roleName => $policies) {
            foreach ($policies as [$resource, $action]) {
                $policiesAdded += self::insertPolicyIfRoleExists($pdo, $roleName, $resource, $action);
            }
        }
        return $policiesAdded;
    }

    /**
     * Seeds least-privilege assets:numbering:edit Casbin policy (v1.11.0, asset_manager only)
     * without touching existing policies. Never grants business permissions to super_admin,
     * org_admin, or planned Finance roles.
     */
    public static function applyV1110NumberingExpansion(PDO $pdo): int
    {
        $policiesAdded = 0;
        foreach (PermissionCatalog::v1110NumberingPoliciesByRole() as $roleName => $policies) {
            foreach ($policies as [$resource, $action]) {
                $policiesAdded += self::insertPolicyIfRoleExists($pdo, $roleName, $resource, $action);
            }
        }
        return $policiesAdded;
    }

    /** Seeds all non-super_admin PRD §4.1 built-in roles and default policies during fresh installation. */
    public static function seedBuiltInNonAdminRoles(PDO $pdo): void
    {
        $roleInsert = $pdo->prepare(
            'INSERT IGNORE INTO roles (name, description, is_system) VALUES (:name, :description, 1)'
        );
        foreach (PermissionCatalog::BUILT_IN_ROLES as $roleName => $meta) {
            if ($roleName === PermissionCatalog::SUPER_ADMIN_ROLE) {
                continue;
            }
            $roleInsert->execute(['name' => $roleName, 'description' => $meta['description']]);
            foreach (PermissionCatalog::defaultPoliciesForRole($roleName) as [$resource, $action]) {
                self::insertPolicyIfRoleExists($pdo, $roleName, $resource, $action);
            }
        }
    }

    private static function policyExists(PDO $pdo, string $role, string $resource, string $action): bool
    {
        $stmt = $pdo->prepare(
            "SELECT 1 FROM casbin_rule WHERE ptype = 'p' AND v0 = :role AND v1 = :res AND v2 = :act LIMIT 1"
        );
        $stmt->execute(['role' => $role, 'res' => $resource, 'act' => $action]);
        return $stmt->fetchColumn() !== false;
    }
}
