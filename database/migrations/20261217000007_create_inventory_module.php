<?php

declare(strict_types=1);

use App\Platform\Access\PermissionCatalog;
use App\Platform\Access\PlatformPolicyUpgrader;
use Phinx\Migration\AbstractMigration;

/**
 * Schema v1.6.0 — Inventory & Consumables module (PRD §5.3, INV-01..03).
 *
 * Adds Inventory tables (items, categories, unit conversions, stock balances,
 * immutable stock movements, controlled adjustments, stocktakes & lines),
 * seeds Inventory numbering series (ITM, RCV, ISS, RTN, ADJ, STK), and seeds
 * least-privilege inventory:* Casbin policies for active Inventory roles.
 * Never grants business permissions to super_admin or planned Finance/Procurement roles.
 */
final class CreateInventoryModule extends AbstractMigration
{
    public function up(): void
    {
        require_once dirname(__DIR__, 2) . '/app/Platform/Access/PermissionCatalog.php';
        require_once dirname(__DIR__, 2) . '/app/Platform/Access/PlatformPolicyUpgrader.php';

        /** @var PDO $pdo */
        $pdo = $this->getAdapter()->getConnection();

        PlatformPolicyUpgrader::ensureInventorySchema($pdo);
        PlatformPolicyUpgrader::seedDefaultAssetSequences($pdo);
        PlatformPolicyUpgrader::applyV160InventoryExpansion($pdo);

        if ($this->hasTable('installation_state')) {
            $pdo->exec("UPDATE installation_state SET schema_version = '1.6.0' WHERE id = 1");
        }
    }

    public function down(): void
    {
        /** @var PDO $pdo */
        $pdo = $this->getAdapter()->getConnection();

        $pdo->exec("DELETE FROM casbin_rule WHERE ptype = 'p' AND v1 LIKE 'inventory:%'");
        $pdo->exec("DELETE FROM asset_sequences WHERE series_key IN ('ITM', 'RCV', 'ISS', 'RTN', 'ADJ', 'STK')");

        $tables = [
            'inventory_adjustments',
            'inventory_stocktake_lines',
            'inventory_stocktakes',
            'inventory_movements',
            'inventory_stock_balances',
            'inventory_unit_conversions',
            'inventory_items',
            'inventory_categories',
        ];
        foreach ($tables as $table) {
            if ($this->hasTable($table)) {
                $this->table($table)->drop()->save();
            }
        }

        if ($this->hasTable('roles')) {
            $pdo->exec(
                "UPDATE roles SET description = 'Controls inventory setup, stock levels, adjustments, and stocktaking (inventory screens coming next)'
                  WHERE name = 'inventory_manager' AND is_system = 1"
            );
        }

        if ($this->hasTable('installation_state')) {
            $pdo->exec("UPDATE installation_state SET schema_version = '1.5.0' WHERE id = 1");
        }
    }
}
