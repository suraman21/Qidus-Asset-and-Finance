<?php

declare(strict_types=1);

namespace App\Platform\Access;

use App\Platform\Audit\SecurityAuditWriter;
use App\Platform\Identity\AccountManagementService;
use DomainException;
use InvalidArgumentException;
use PDO;
use Throwable;

/**
 * Manages role definitions and Casbin (p, role, resource, action) policies for
 * /admin/roles while enforcing hard technical-vs-business separation invariants.
 */
final class RolePermissionService
{
    public function __construct(
        private readonly PDO $pdo,
        private readonly AccountManagementService $accounts,
        private readonly SecurityAuditWriter $audit,
    ) {
    }

    /**
     * @return list<array{
     *     name:string,
     *     description:string,
     *     is_system:bool,
     *     is_locked:bool,
     *     scope:string,
     *     status:string,
     *     user_count:int,
     *     policy_count:int
     * }>
     */
    public function listRoles(): array
    {
        $rows = $this->pdo->query(
            "SELECT r.name,
                    r.description,
                    r.is_system,
                    (SELECT COUNT(*) FROM user_roles ur WHERE ur.role_id = r.id) AS user_count,
                    (SELECT COUNT(*) FROM casbin_rule cr WHERE cr.ptype = 'p' AND cr.v0 = r.name) AS policy_count
               FROM roles r
              ORDER BY r.is_system DESC, r.name ASC"
        )->fetchAll(PDO::FETCH_ASSOC);

        $scopeOrder = ['technical' => 0, 'organization' => 1, 'business' => 2, 'custom' => 3];
        $out = [];
        foreach ($rows as $row) {
            $name = (string) $row['name'];
            $scope = PermissionCatalog::roleScope($name);
            $out[] = [
                'name' => $name,
                'description' => (string) ($row['description'] ?? ''),
                'is_system' => (int) ($row['is_system'] ?? 0) === 1,
                'is_locked' => $name === PermissionCatalog::SUPER_ADMIN_ROLE,
                'scope' => $scope,
                'status' => PermissionCatalog::roleStatus($name),
                'user_count' => max(0, (int) ($row['user_count'] ?? 0)),
                'policy_count' => max(0, (int) ($row['policy_count'] ?? 0)),
                '_order' => $scopeOrder[$scope] ?? 9,
            ];
        }
        usort($out, static function (array $a, array $b): int {
            return [$a['_order'], $a['name'] === 'super_admin' ? 0 : 1, $a['status'] === 'active' ? 0 : 1, $a['name']]
                <=> [$b['_order'], $b['name'] === 'super_admin' ? 0 : 1, $b['status'] === 'active' ? 0 : 1, $b['name']];
        });
        return array_map(static function (array $item): array {
            unset($item['_order']);
            return $item;
        }, $out);
    }

    /** @return array{total_roles:int, builtin_roles:int, custom_roles:int, total_policies:int} */
    public function summary(): array
    {
        $roles = $this->listRoles();
        $builtin = 0;
        $custom = 0;
        $policies = 0;
        foreach ($roles as $r) {
            if ($r['is_system']) {
                $builtin++;
            } else {
                $custom++;
            }
            $policies += $r['policy_count'];
        }
        return [
            'total_roles' => count($roles),
            'builtin_roles' => $builtin,
            'custom_roles' => $custom,
            'total_policies' => $policies,
        ];
    }

    /**
     * @return ?array{
     *     name:string,
     *     description:string,
     *     is_system:bool,
     *     is_locked:bool,
     *     scope:string,
     *     status:string,
     *     user_count:int,
     *     policies:array<string, true>
     * }
     */
    public function findRole(string $name): ?array
    {
        $name = strtolower(trim($name));
        if ($name === '' || preg_match('/^[a-z][a-z0-9_]{1,79}$/D', $name) !== 1) {
            return null;
        }
        $stmt = $this->pdo->prepare(
            'SELECT r.id, r.name, r.description, r.is_system,
                    (SELECT COUNT(*) FROM user_roles ur WHERE ur.role_id = r.id) AS user_count
               FROM roles r
              WHERE r.name = :name
              LIMIT 1'
        );
        $stmt->execute([':name' => $name]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!is_array($row)) {
            return null;
        }

        $pStmt = $this->pdo->prepare("SELECT v1, v2 FROM casbin_rule WHERE ptype = 'p' AND v0 = :role");
        $pStmt->execute([':role' => $name]);
        $policies = [];
        foreach ($pStmt->fetchAll(PDO::FETCH_ASSOC) as $pr) {
            $policies[(string) $pr['v1'] . '|' . (string) $pr['v2']] = true;
        }

        return [
            'name' => $name,
            'description' => (string) ($row['description'] ?? ''),
            'is_system' => (int) ($row['is_system'] ?? 0) === 1,
            'is_locked' => $name === PermissionCatalog::SUPER_ADMIN_ROLE,
            'scope' => PermissionCatalog::roleScope($name),
            'status' => PermissionCatalog::roleStatus($name),
            'user_count' => max(0, (int) ($row['user_count'] ?? 0)),
            'policies' => $policies,
        ];
    }

    public function createCustomRole(int $actorId, string $name, string $description, string $requestId, ?string $ip): void
    {
        $this->accounts->createRole($actorId, $name, $description, $requestId, $ip);
    }

    /**
     * Replaces the known permission set for a non-locked role.
     *
     * @param list<string> $requestedKeys Entries formatted as "resource|action"
     * @return array{added:list<string>, removed:list<string>}
     */
    public function updateRolePolicies(
        int $actorId,
        string $roleName,
        array $requestedKeys,
        string $requestId,
        ?string $ip,
    ): array {
        $roleName = strtolower(trim($roleName));
        if ($roleName === PermissionCatalog::SUPER_ADMIN_ROLE) {
            throw new DomainException('The technical Super Administrator role policy set is locked and cannot be modified here.');
        }

        $desired = [];
        foreach ($requestedKeys as $raw) {
            if (!is_string($raw) || !str_contains($raw, '|')) {
                continue;
            }
            [$resource, $action] = explode('|', $raw, 2);
            if (!PermissionCatalog::isKnownPermission($resource, $action)) {
                throw new InvalidArgumentException('One or more submitted permissions are not in the catalog.');
            }
            $desired[$resource . '|' . $action] = [$resource, $action];
        }

        $startedTx = !$this->pdo->inTransaction();
        if ($startedTx) {
            $this->pdo->beginTransaction();
        }
        try {
            $roleStmt = $this->pdo->prepare('SELECT id, name, is_system FROM roles WHERE name = :name FOR UPDATE');
            $roleStmt->execute([':name' => $roleName]);
            $roleRow = $roleStmt->fetch(PDO::FETCH_ASSOC);
            if (!is_array($roleRow)) {
                throw new DomainException('Selected role was not found.');
            }
            $roleId = (int) $roleRow['id'];
            $actorIsSuper = $this->userHasRole($actorId, PermissionCatalog::SUPER_ADMIN_ROLE);

            // Check whether any user holding super_admin also holds this role.
            $sharedStmt = $this->pdo->prepare(
                "SELECT 1
                   FROM user_roles ur1
                   JOIN user_roles ur2 ON ur2.user_id = ur1.user_id
                   JOIN roles r_sa ON r_sa.id = ur2.role_id AND r_sa.name = 'super_admin'
                  WHERE ur1.role_id = :rid
                  LIMIT 1"
            );
            $sharedStmt->execute([':rid' => $roleId]);
            $sharedWithSuperAdmin = $sharedStmt->fetchColumn() !== false;

            $curStmt = $this->pdo->prepare("SELECT v1, v2 FROM casbin_rule WHERE ptype = 'p' AND v0 = :role FOR UPDATE");
            $curStmt->execute([':role' => $roleName]);
            $current = [];
            foreach ($curStmt->fetchAll(PDO::FETCH_ASSOC) as $pr) {
                $res = (string) $pr['v1'];
                $act = (string) $pr['v2'];
                $current[$res . '|' . $act] = [$res, $act];
            }

            $added = [];
            $removed = [];
            foreach ($desired as $key => [$res, $act]) {
                if (!isset($current[$key])) {
                    if ($sharedWithSuperAdmin && PermissionCatalog::isBusinessResource($res)) {
                        throw new DomainException('Cannot grant business permissions to a role assigned to a Super Administrator account.');
                    }
                    if (!$actorIsSuper && PermissionCatalog::isTechnicalResource($res)) {
                        throw new DomainException('Only a Super Administrator can grant or revoke technical platform permissions.');
                    }
                    if (PermissionCatalog::roleScope($roleName) === 'business' && PermissionCatalog::isTechnicalResource($res)) {
                        throw new DomainException('Built-in business roles cannot be granted technical platform administration permissions.');
                    }
                    $added[] = $key;
                }
            }
            foreach ($current as $key => [$res, $act]) {
                if (!isset($desired[$key])) {
                    if (!$actorIsSuper && PermissionCatalog::isTechnicalResource($res)) {
                        throw new DomainException('Only a Super Administrator can grant or revoke technical platform permissions.');
                    }
                    $removed[] = $key;
                }
            }

            if ($removed !== []) {
                $delStmt = $this->pdo->prepare(
                    "DELETE FROM casbin_rule WHERE ptype = 'p' AND v0 = :role AND v1 = :res AND v2 = :act"
                );
                foreach ($removed as $key) {
                    [$res, $act] = $current[$key];
                    $delStmt->execute([':role' => $roleName, ':res' => $res, ':act' => $act]);
                }
            }

            if ($added !== []) {
                $insStmt = $this->pdo->prepare(
                    "INSERT IGNORE INTO casbin_rule (ptype, v0, v1, v2, v3, v4, v5, rule_hash)
                     VALUES ('p', :role, :res, :act, '', '', '', :hash)"
                );
                foreach ($added as $key) {
                    [$res, $act] = $desired[$key];
                    $hash = hash('sha256', json_encode(['p', [$roleName, $res, $act, '', '', '']], JSON_THROW_ON_ERROR), true);
                    $insStmt->execute([':role' => $roleName, ':res' => $res, ':act' => $act, ':hash' => $hash]);
                }
            }

            if ($added !== [] || $removed !== []) {
                // Bump authz_version for all holders of this role so active sessions revalidate.
                $bumpSql = $removed !== []
                    ? 'UPDATE users u JOIN user_roles ur ON ur.user_id = u.id SET u.authz_version = u.authz_version + 1, u.session_version = u.session_version + 1 WHERE ur.role_id = :rid'
                    : 'UPDATE users u JOIN user_roles ur ON ur.user_id = u.id SET u.authz_version = u.authz_version + 1 WHERE ur.role_id = :rid';
                $bump = $this->pdo->prepare($bumpSql);
                $bump->execute([':rid' => $roleId]);

                sort($added);
                sort($removed);
                $this->audit->record(
                    $actorId,
                    'identity.role.policies_updated',
                    'role',
                    $roleName,
                    'success',
                    $requestId,
                    $ip,
                    ['added' => $added, 'removed' => $removed],
                );
            }

            if ($startedTx) {
                $this->pdo->commit();
            }
            return ['added' => $added, 'removed' => $removed];
        } catch (Throwable $error) {
            if ($startedTx && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $error;
        }
    }

    public function deleteCustomRole(int $actorId, string $roleName, string $requestId, ?string $ip): void
    {
        $roleName = strtolower(trim($roleName));
        if (PermissionCatalog::isReservedRole($roleName)) {
            throw new DomainException('Built-in system roles cannot be deleted.');
        }

        $startedTx = !$this->pdo->inTransaction();
        if ($startedTx) {
            $this->pdo->beginTransaction();
        }
        try {
            $stmt = $this->pdo->prepare('SELECT id, is_system FROM roles WHERE name = :name FOR UPDATE');
            $stmt->execute([':name' => $roleName]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!is_array($row)) {
                throw new DomainException('Selected role was not found.');
            }
            if ((int) $row['is_system'] === 1) {
                throw new DomainException('Built-in system roles cannot be deleted.');
            }
            $roleId = (int) $row['id'];

            $cnt = $this->pdo->prepare('SELECT COUNT(*) FROM user_roles WHERE role_id = :rid');
            $cnt->execute([':rid' => $roleId]);
            if ((int) $cnt->fetchColumn() > 0) {
                throw new DomainException('Reassign or remove users from this role before deleting it.');
            }

            $this->pdo->prepare("DELETE FROM casbin_rule WHERE ptype = 'p' AND v0 = :role")->execute([':role' => $roleName]);
            $this->pdo->prepare('DELETE FROM roles WHERE id = :rid')->execute([':rid' => $roleId]);
            $this->audit->record($actorId, 'identity.role.deleted', 'role', $roleName, 'success', $requestId, $ip);

            if ($startedTx) {
                $this->pdo->commit();
            }
        } catch (Throwable $error) {
            if ($startedTx && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $error;
        }
    }

    private function userHasRole(int $userId, string $roleName): bool
    {
        $stmt = $this->pdo->prepare(
            'SELECT 1 FROM user_roles ur JOIN roles r ON r.id = ur.role_id WHERE ur.user_id = :uid AND r.name = :role LIMIT 1'
        );
        $stmt->execute([':uid' => $userId, ':role' => $roleName]);
        return $stmt->fetchColumn() !== false;
    }
}
