<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

/** Creates the Asset & Inventory department base schema, asset_manager role, and dashboard policy. */
final class CreateAssetDepartmentBase extends AbstractMigration
{
    private const ROLE_NAME = 'asset_manager';
    private const ROLE_DESCRIPTION = 'Asset & Inventory department manager — dedicated Asset workspace only (no Finance or System Administration access)';
    private const RESOURCE = 'assets:dashboard';
    private const ACTION = 'view';

    public function up(): void
    {
        $path = dirname(__DIR__) . '/schema/assets.sql';
        $sql = file_get_contents($path);
        if (!is_string($sql)) {
            throw new RuntimeException('Asset schema source is unavailable.');
        }
        $sql = preg_replace('/^\s*--.*$/m', '', $sql) ?? $sql;
        foreach (preg_split('/;\s*(?:\r?\n|$)/', $sql, -1, PREG_SPLIT_NO_EMPTY) as $statement) {
            $statement = trim($statement);
            if ($statement !== '') {
                $this->execute($statement);
            }
        }

        $this->execute(
            "INSERT IGNORE INTO asset_sequences (series_key, prefix, digits, next_number)
             VALUES ('AST', 'AST', 6, 1), ('CST', 'CST', 6, 1), ('DSP', 'DSP', 6, 1), ('MNT', 'MNT', 6, 1)"
        );

        $hashHex = self::ruleHashHex();
        $this->execute(
            "INSERT IGNORE INTO roles (name, description, is_system)
             SELECT 'asset_manager', " . $this->getAdapter()->getConnection()->quote(self::ROLE_DESCRIPTION) . ", 1
               FROM DUAL
              WHERE EXISTS (SELECT 1 FROM installation_state WHERE id = 1)"
        );
        $this->execute(
            "INSERT IGNORE INTO casbin_rule (ptype, v0, v1, v2, v3, v4, v5, rule_hash)
             SELECT 'p', 'asset_manager', 'assets:dashboard', 'view', '', '', '', UNHEX('{$hashHex}')
               FROM DUAL
              WHERE EXISTS (SELECT 1 FROM installation_state WHERE id = 1)
                AND EXISTS (SELECT 1 FROM roles WHERE name = 'asset_manager')"
        );
    }

    public function down(): void
    {
        $hashHex = self::ruleHashHex();
        $this->execute(
            "DELETE FROM casbin_rule
              WHERE ptype = 'p'
                AND v0 = 'asset_manager'
                AND v1 = 'assets:dashboard'
                AND v2 = 'view'
                AND rule_hash = UNHEX('{$hashHex}')"
        );
        $this->execute(
            "DELETE FROM roles
              WHERE name = 'asset_manager'
                AND NOT EXISTS (SELECT 1 FROM user_roles WHERE user_roles.role_id = roles.id)"
        );
        foreach (['asset_events', 'asset_requests', 'assets', 'asset_locations', 'asset_categories', 'asset_sequences'] as $table) {
            $this->execute('DROP TABLE IF EXISTS `' . $table . '`');
        }
    }

    private static function ruleHashHex(): string
    {
        $padded = [self::ROLE_NAME, self::RESOURCE, self::ACTION, '', '', ''];
        return hash('sha256', json_encode(['p', $padded], JSON_THROW_ON_ERROR));
    }
}
