<?php

declare(strict_types=1);

use App\Platform\Access\PlatformPolicyUpgrader;
use Phinx\Migration\AbstractMigration;

/**
 * Schema v1.7.0 — Procurement module (PRD §5.4 & §6.3, OD-15 PO required).
 *
 * Adds Procurement tables (suppliers, purchase requests & lines, quotations,
 * purchase orders & lines, goods received notes & lines), seeds permanent
 * numbering series (SUP, PR, PO, GRN), activates the procurement_officer role,
 * and seeds least-privilege procurement:* Casbin policies for active roles.
 * Never grants business permissions to super_admin, org_admin, or planned Finance roles.
 */
final class CreateProcurementModule extends AbstractMigration
{
    public function up(): void
    {
        require_once dirname(__DIR__, 2) . '/app/Platform/Access/PermissionCatalog.php';
        require_once dirname(__DIR__, 2) . '/app/Platform/Access/PlatformPolicyUpgrader.php';

        /** @var PDO $pdo */
        $pdo = $this->getAdapter()->getConnection();

        PlatformPolicyUpgrader::ensureProcurementSchema($pdo);
        PlatformPolicyUpgrader::seedDefaultAssetSequences($pdo);
        PlatformPolicyUpgrader::applyV170ProcurementExpansion($pdo);

        if ($this->hasTable('installation_state')) {
            $pdo->exec("UPDATE installation_state SET schema_version = '1.7.0' WHERE id = 1");
        }
    }

    public function down(): void
    {
        /** @var PDO $pdo */
        $pdo = $this->getAdapter()->getConnection();

        $pdo->exec("DELETE FROM casbin_rule WHERE ptype = 'p' AND v1 LIKE 'procurement:%'");
        $pdo->exec(
            "DELETE FROM casbin_rule WHERE ptype = 'p' AND v0 = 'procurement_officer'
                AND ((v1 = 'assets:locations' AND v2 = 'view')
                  OR (v1 = 'assets:categories' AND v2 = 'view')
                  OR (v1 = 'assets:numbering' AND v2 = 'view')
                  OR (v1 = 'inventory:items' AND v2 = 'view'))"
        );
        $pdo->exec("DELETE FROM asset_sequences WHERE series_key IN ('SUP', 'PR', 'PO', 'GRN')");

        $tables = [
            'procurement_receipt_lines',
            'procurement_receipts',
            'procurement_order_lines',
            'procurement_orders',
            'procurement_quotations',
            'procurement_request_lines',
            'procurement_requests',
            'procurement_suppliers',
        ];
        foreach ($tables as $table) {
            if ($this->hasTable($table)) {
                $this->table($table)->drop()->save();
            }
        }

        if ($this->hasTable('roles')) {
            $pdo->exec(
                "UPDATE roles SET description = 'Coordinates purchase requests, suppliers, ordering, and receiving (default-deny until Procurement module ships)'
                  WHERE name = 'procurement_officer' AND is_system = 1"
            );
        }

        if ($this->hasTable('installation_state')) {
            $pdo->exec("UPDATE installation_state SET schema_version = '1.6.0' WHERE id = 1");
        }
    }
}
