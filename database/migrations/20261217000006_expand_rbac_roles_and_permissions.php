<?php

declare(strict_types=1);

use App\Platform\Access\PermissionCatalog;
use App\Platform\Access\PlatformPolicyUpgrader;
use Phinx\Migration\AbstractMigration;

/**
 * Expands RBAC to v1.5.0:
 * - Seeds all 14 built-in PRD §4.1 roles (12 new roles alongside super_admin and asset_manager).
 * - Grants least-privilege default policies for implemented Asset/Audit/Viewer roles;
 *   future Finance/Procurement roles and org_admin remain default-deny (0 policies).
 * - Splits coarse assets:approvals:decide into approve, reject, cancel and separates
 *   assets:audit:view and assets:maintenance:{approve,cancel}.
 * - Never grants business permissions to super_admin.
 */
final class ExpandRbacRolesAndPermissions extends AbstractMigration
{
    public function up(): void
    {
        require_once dirname(__DIR__, 2) . '/app/Platform/Access/PermissionCatalog.php';
        require_once dirname(__DIR__, 2) . '/app/Platform/Access/PlatformPolicyUpgrader.php';

        /** @var PDO $pdo */
        $pdo = $this->getAdapter()->getConnection();
        PlatformPolicyUpgrader::applyV150RbacExpansion($pdo);

        $pdo->exec("UPDATE installation_state SET schema_version = '1.5.0' WHERE id = 1");
    }

    public function down(): void
    {
        require_once dirname(__DIR__, 2) . '/app/Platform/Access/PermissionCatalog.php';

        /** @var PDO $pdo */
        $pdo = $this->getAdapter()->getConnection();

        // Restore coarse assets:approvals:decide where asset_manager held approve.
        $hasApprove = $pdo->query(
            "SELECT 1 FROM casbin_rule WHERE ptype = 'p' AND v0 = 'asset_manager' AND v1 = 'assets:approvals' AND v2 = 'approve' LIMIT 1"
        )->fetchColumn() !== false;

        $pdo->exec(
            "DELETE FROM casbin_rule
              WHERE ptype = 'p'
                AND ((v1 = 'assets:approvals' AND v2 IN ('approve', 'reject', 'cancel'))
                  OR (v1 = 'assets:maintenance' AND v2 IN ('approve', 'cancel'))
                  OR (v1 = 'assets:audit' AND v2 = 'view'))"
        );

        if ($hasApprove) {
            $padded = ['asset_manager', 'assets:approvals', 'decide', '', '', ''];
            $hashBin = hash('sha256', json_encode(['p', $padded], JSON_THROW_ON_ERROR), true);
            $stmt = $pdo->prepare(
                "INSERT IGNORE INTO casbin_rule (ptype, v0, v1, v2, v3, v4, v5, rule_hash)
                 VALUES ('p', 'asset_manager', 'assets:approvals', 'decide', '', '', '', :hash)"
            );
            $stmt->execute(['hash' => $hashBin]);
        }

        // Remove policies for the 12 v1.5.0 roles and remove those roles when unassigned.
        $delPol = $pdo->prepare("DELETE FROM casbin_rule WHERE ptype = 'p' AND v0 = :role");
        $delRole = $pdo->prepare(
            'DELETE FROM roles WHERE name = :role AND NOT EXISTS (SELECT 1 FROM user_roles ur WHERE ur.role_id = roles.id)'
        );
        foreach (PermissionCatalog::v150AddedRoleNames() as $roleName) {
            $delPol->execute(['role' => $roleName]);
            $delRole->execute(['role' => $roleName]);
        }

        $pdo->exec("UPDATE installation_state SET schema_version = '1.4.0' WHERE id = 1");
    }
}
