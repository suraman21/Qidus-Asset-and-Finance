<?php

declare(strict_types=1);

namespace App\Platform\Identity;

use App\Platform\Access\PermissionCatalog;
use App\Platform\Audit\SecurityAuditWriter;
use PDO;
use PDOException;
use Throwable;

/** Account management use cases. Authorization is enforced by the route layer, with hard Super Admin invariants enforced here. */
final class AccountManagementService
{
    public function __construct(
        private readonly PDO $pdo,
        private readonly SecurityAuditWriter $audit,
    ) {
    }

    public function createRole(int $actorId, string $name, string $description, string $requestId, ?string $ip): void
    {
        $name = strtolower(trim($name));
        $description = trim($description);
        if (!preg_match('/^[a-z][a-z0-9_]{1,79}$/D', $name) || PermissionCatalog::isReservedRole($name)) {
            throw new \InvalidArgumentException('Role name must be 2–80 lowercase letters, numbers or underscores; reserved role names are not allowed.');
        }
        if (mb_strlen($description, 'UTF-8') > 255) {
            throw new \InvalidArgumentException('Role description must be 255 characters or fewer.');
        }
        try {
            $this->transaction(function () use ($actorId, $name, $description, $requestId, $ip): void {
                $statement = $this->pdo->prepare('INSERT INTO roles (name,description,is_system) VALUES (:name,:description,0)');
                $statement->execute(['name' => $name, 'description' => $description]);
                // Creating a role grants no permissions. Casbin's policy remains default-deny.
                $this->audit->record($actorId, 'identity.role.created', 'role', $name, 'success', $requestId, $ip);
            });
        } catch (PDOException $error) {
            if (self::isDuplicateKey($error)) {
                throw new \DomainException('A role with that key already exists.', 0, $error);
            }
            throw $error;
        }
    }

    /** @param list<string> $roles */
    public function create(int $actorId, string $username, string $displayName, ?string $email, string $password, string $confirmation, array $roles, string $requestId, ?string $ip): int
    {
        $this->validateProfile($username, $displayName, $email);
        if (!hash_equals($password, $confirmation)) {
            throw new \InvalidArgumentException('Password confirmation does not match.');
        }
        PasswordPolicy::validate($password);
        $roles = $this->normalizeRoles($roles);
        if ($roles === []) {
            throw new \InvalidArgumentException('Assign at least one configured role.');
        }
        $this->assertNoPrivilegedDepartmentMix($roles);

        try {
            return $this->transaction(function () use ($actorId, $username, $displayName, $email, $password, $roles, $requestId, $ip): int {
                if (in_array('super_admin', $roles, true)) {
                    $this->lockSuperAdminRole();
                    if (!$this->hasRole($actorId, 'super_admin')) {
                        throw new \DomainException('Only a Super Administrator can assign the Super Administrator role.');
                    }
                }
                $insert = $this->pdo->prepare(
                    'INSERT INTO users (username,username_normalized,display_name,email,password_hash,status)
                     VALUES (:username,:normalized,:name,:email,:hash,\'active\')'
                );
                $insert->execute([
                    'username' => trim($username),
                    'normalized' => $this->normalizeUsername($username),
                    'name' => trim($displayName),
                    'email' => $email === null || trim($email) === '' ? null : mb_strtolower(trim($email), 'UTF-8'),
                    'hash' => password_hash($password, PASSWORD_DEFAULT),
                ]);
                $userId = (int)$this->pdo->lastInsertId();
                $this->assignRoles($userId, $roles, $actorId);
                $this->audit->record($actorId, 'identity.account.created', 'user', (string)$userId, 'success', $requestId, $ip, ['roles' => $roles]);
                return $userId;
            });
        } catch (PDOException $error) {
            if (self::isDuplicateKey($error)) {
                throw new \DomainException('That username is already in use. Choose a different username.', 0, $error);
            }
            throw $error;
        }
    }

    /** @param list<string> $roles */
    public function update(int $actorId, int $targetId, string $username, string $displayName, ?string $email, array $roles, string $requestId, ?string $ip): void
    {
        $this->validateProfile($username, $displayName, $email);
        $roles = $this->normalizeRoles($roles);
        if ($roles === []) {
            throw new \InvalidArgumentException('Assign at least one configured role.');
        }
        $this->assertNoPrivilegedDepartmentMix($roles);

        try {
            $this->transaction(function () use ($actorId, $targetId, $username, $displayName, $email, $roles, $requestId, $ip): void {
                $this->lockSuperAdminRole();
                $current = $this->lockUser($targetId);
                $isSuper = $this->hasRole($targetId, 'super_admin');
                $remainsSuper = in_array('super_admin', $roles, true);
                $actorIsSuper = $this->hasRole($actorId, 'super_admin');
                if (($isSuper || $remainsSuper) && !$actorIsSuper) {
                    throw new \DomainException('Only a Super Administrator can modify a Super Administrator account or assign that role.');
                }
                if ($isSuper && !$remainsSuper && $current['status'] === 'active') {
                    $this->assertAnotherActiveSuperAdmin($targetId);
                }
                if ($isSuper && $actorId === $targetId && !$remainsSuper) {
                    throw new \DomainException('You cannot remove your own Super Administrator access.');
                }

                $statement = $this->pdo->prepare(
                    'UPDATE users SET username=:username,username_normalized=:normalized,display_name=:name,email=:email,
                                      session_version=session_version+1,authz_version=authz_version+1 WHERE id=:id'
                );
                $statement->execute([
                    'username' => trim($username),
                    'normalized' => $this->normalizeUsername($username),
                    'name' => trim($displayName),
                    'email' => $email === null || trim($email) === '' ? null : mb_strtolower(trim($email), 'UTF-8'),
                    'id' => $targetId,
                ]);
                $this->replaceRoles($targetId, $roles, $actorId);
                $this->audit->record($actorId, 'identity.account.updated', 'user', (string)$targetId, 'success', $requestId, $ip, ['roles' => $roles]);
            });
        } catch (PDOException $error) {
            if (self::isDuplicateKey($error)) {
                throw new \DomainException('That username is already in use. Choose a different username.', 0, $error);
            }
            throw $error;
        }
    }

    public function setActive(int $actorId, int $targetId, bool $active, string $requestId, ?string $ip): void
    {
        if ($actorId === $targetId && !$active) {
            throw new \DomainException('You cannot deactivate your own account.');
        }
        $this->transaction(function () use ($actorId, $targetId, $active, $requestId, $ip): void {
            $this->lockSuperAdminRole();
            $user = $this->lockUser($targetId);
            $targetIsSuper = $this->hasRole($targetId, 'super_admin');
            if ($targetIsSuper && !$this->hasRole($actorId, 'super_admin')) {
                throw new \DomainException('Only a Super Administrator can change the status of a Super Administrator account.');
            }
            if (!$active && $user['status'] === 'active' && $targetIsSuper) {
                $this->assertAnotherActiveSuperAdmin($targetId);
            }
            $status = $active ? 'active' : 'disabled';
            $statement = $this->pdo->prepare(
                'UPDATE users SET status=:status,disabled_at=:disabled,
                                  session_version=session_version+1,authz_version=authz_version+1 WHERE id=:id'
            );
            $statement->execute(['status' => $status, 'disabled' => $active ? null : gmdate('Y-m-d H:i:s'), 'id' => $targetId]);
            $this->audit->record($actorId, $active ? 'identity.account.activated' : 'identity.account.deactivated', 'user', (string)$targetId, 'success', $requestId, $ip);
        });
    }

    public function resetPassword(int $actorId, int $targetId, string $newPassword, string $confirmation, string $requestId, ?string $ip): void
    {
        if (!hash_equals($newPassword, $confirmation)) {
            throw new \InvalidArgumentException('Password confirmation does not match.');
        }
        PasswordPolicy::validate($newPassword);
        $this->transaction(function () use ($actorId, $targetId, $newPassword, $requestId, $ip): void {
            $this->lockUser($targetId);
            if ($this->hasRole($targetId, 'super_admin') && !$this->hasRole($actorId, 'super_admin')) {
                throw new \DomainException('Only a Super Administrator can reset the password of a Super Administrator account.');
            }
            $statement = $this->pdo->prepare(
                'UPDATE users SET password_hash=:hash,credential_version=credential_version+1,
                                  session_version=session_version+1,updated_at=UTC_TIMESTAMP(6) WHERE id=:id'
            );
            $statement->execute(['hash' => password_hash($newPassword, PASSWORD_DEFAULT), 'id' => $targetId]);
            // The incremented session_version invalidates every prior browser session
            // on its next request. No raw session IDs or credentials are persisted.
            $this->audit->record($actorId, 'identity.account.password_reset', 'user', (string)$targetId, 'success', $requestId, $ip);
        });
    }

    /**
     * @return list<array{
     *     id:int,
     *     username:string,
     *     display_name:string,
     *     email:?string,
     *     status:string,
     *     last_login_at:?string,
     *     created_at:?string,
     *     roles:list<string>
     * }>
     */
    public function listAccounts(
        int $limit = 50,
        int $offset = 0,
        ?string $search = null,
        ?string $status = null,
        ?string $role = null,
    ): array {
        $limit = min(100, max(1, $limit));
        $offset = max(0, $offset);
        [$whereSql, $params] = $this->buildAccountFilter($search, $status, $role);
        $statement = $this->pdo->prepare(
            'SELECT u.id,u.username,u.display_name,u.email,u.status,u.last_login_at,u.created_at,
                    GROUP_CONCAT(r.name ORDER BY r.name SEPARATOR \'|\') AS role_names
               FROM users u LEFT JOIN user_roles ur ON ur.user_id=u.id LEFT JOIN roles r ON r.id=ur.role_id'
            . $whereSql
            . ' GROUP BY u.id,u.username,u.display_name,u.email,u.status,u.last_login_at,u.created_at,u.username_normalized
                ORDER BY u.username_normalized LIMIT :limit OFFSET :offset'
        );
        foreach ($params as $key => $value) {
            $statement->bindValue($key, $value);
        }
        $statement->bindValue('limit', $limit, PDO::PARAM_INT);
        $statement->bindValue('offset', $offset, PDO::PARAM_INT);
        $statement->execute();
        $accounts = [];
        foreach ($statement->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $accounts[] = [
                'id' => (int)$row['id'],
                'username' => (string)$row['username'],
                'display_name' => (string)$row['display_name'],
                'email' => $row['email'] === null ? null : (string)$row['email'],
                'status' => (string)$row['status'],
                'last_login_at' => self::formatDateTime(is_string($row['last_login_at'] ?? null) ? $row['last_login_at'] : null, true),
                'created_at' => self::formatDate(is_string($row['created_at'] ?? null) ? $row['created_at'] : null),
                'roles' => $row['role_names'] === null || $row['role_names'] === '' ? [] : explode('|', (string)$row['role_names']),
            ];
        }
        return $accounts;
    }

    public function countAccounts(?string $search = null, ?string $status = null, ?string $role = null): int
    {
        [$whereSql, $params] = $this->buildAccountFilter($search, $status, $role);
        $statement = $this->pdo->prepare('SELECT COUNT(*) FROM users u' . $whereSql);
        $statement->execute($params);
        return max(0, (int)$statement->fetchColumn());
    }

    /** @return array{total:int,active:int,disabled:int,locked:int,super_admins_active:int,roles:int} */
    public function summaryCounts(): array
    {
        $summary = ['total' => 0, 'active' => 0, 'disabled' => 0, 'locked' => 0, 'super_admins_active' => 0, 'roles' => 0];
        $statement = $this->pdo->query('SELECT status, COUNT(*) AS total FROM users GROUP BY status');
        foreach ($statement->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $status = (string)($row['status'] ?? '');
            $count = max(0, (int)($row['total'] ?? 0));
            if (in_array($status, ['active', 'disabled', 'locked'], true)) {
                $summary[$status] = $count;
                $summary['total'] += $count;
            }
        }
        $summary['super_admins_active'] = max(0, (int)$this->pdo->query(
            "SELECT COUNT(DISTINCT u.id)
               FROM users u
              INNER JOIN user_roles ur ON ur.user_id = u.id
              INNER JOIN roles r ON r.id = ur.role_id
              WHERE r.name = 'super_admin' AND u.status = 'active'"
        )->fetchColumn());
        $summary['roles'] = max(0, (int)$this->pdo->query('SELECT COUNT(*) FROM roles')->fetchColumn());
        return $summary;
    }

    /** @return list<string> */
    public function configuredRoles(): array
    {
        $statement = $this->pdo->query('SELECT name FROM roles ORDER BY name');
        return array_map('strval', $statement->fetchAll(PDO::FETCH_COLUMN));
    }

    /** @return list<array{name:string,description:string,is_system:bool,user_count:int}> */
    public function configuredRoleDetails(): array
    {
        $statement = $this->pdo->query(
            'SELECT r.name, r.description, r.is_system, COUNT(ur.user_id) AS user_count
               FROM roles r
               LEFT JOIN user_roles ur ON ur.role_id = r.id
              GROUP BY r.id, r.name, r.description, r.is_system
              ORDER BY r.is_system DESC, r.name ASC'
        );
        $details = [];
        foreach ($statement->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $details[] = [
                'name' => (string)$row['name'],
                'description' => (string)($row['description'] ?? ''),
                'is_system' => (int)($row['is_system'] ?? 0) === 1,
                'user_count' => max(0, (int)($row['user_count'] ?? 0)),
            ];
        }
        return $details;
    }

    private function assignRoles(int $userId, array $roles, int $actorId): void
    {
        $insert = $this->pdo->prepare(
            'INSERT INTO user_roles (user_id,role_id,assigned_by)
             SELECT :user_id,id,:actor FROM roles WHERE name=:role'
        );
        $grouping = $this->pdo->prepare(
            'INSERT INTO casbin_rule (ptype,v0,v1,rule_hash) VALUES (\'g\',:subject,:role,:hash)'
        );
        foreach ($roles as $role) {
            $insert->execute(['user_id' => $userId, 'actor' => $actorId, 'role' => $role]);
            if ($insert->rowCount() !== 1) {
                throw new \DomainException('A selected role is not configured.');
            }
            $subject = 'user:' . $userId;
            $hash = hash('sha256', json_encode(['g', array_pad([$subject, $role], 6, '')], JSON_THROW_ON_ERROR), true);
            $grouping->execute(['subject' => $subject, 'role' => $role, 'hash' => $hash]);
        }
    }

    private function replaceRoles(int $userId, array $roles, int $actorId): void
    {
        $this->pdo->prepare('DELETE FROM user_roles WHERE user_id=:id')->execute(['id' => $userId]);
        $this->pdo->prepare('DELETE FROM casbin_rule WHERE ptype=\'g\' AND v0=:subject')->execute(['subject' => 'user:' . $userId]);
        $this->assignRoles($userId, $roles, $actorId);
    }

    private function lockUser(int $id): array
    {
        $statement = $this->pdo->prepare('SELECT id,status FROM users WHERE id=:id FOR UPDATE');
        $statement->execute(['id' => $id]);
        $row = $statement->fetch(PDO::FETCH_ASSOC);
        if (!is_array($row)) {
            throw new \DomainException('Account not found.');
        }
        return $row;
    }

    private function hasRole(int $userId, string $role): bool
    {
        $statement = $this->pdo->prepare(
            'SELECT 1 FROM user_roles ur JOIN roles r ON r.id=ur.role_id WHERE ur.user_id=:id AND r.name=:role LIMIT 1'
        );
        $statement->execute(['id' => $userId, 'role' => $role]);
        return $statement->fetchColumn() !== false;
    }

    private function lockSuperAdminRole(): void
    {
        $statement = $this->pdo->query("SELECT id FROM roles WHERE name='super_admin' FOR UPDATE");
        if ($statement->fetchColumn() === false) {
            throw new \RuntimeException('The system Super Administrator role is missing.');
        }
    }

    private function assertAnotherActiveSuperAdmin(int $excludeId): void
    {
        $statement = $this->pdo->query(
            "SELECT u.id FROM users u JOIN user_roles ur ON ur.user_id=u.id JOIN roles r ON r.id=ur.role_id
              WHERE r.name='super_admin' AND u.status='active' ORDER BY u.id FOR UPDATE"
        );
        $activeIds = array_map('intval', $statement->fetchAll(PDO::FETCH_COLUMN));
        if (count(array_filter($activeIds, static fn(int $id): bool => $id !== $excludeId)) < 1) {
            throw new \DomainException('At least one active Super Administrator must remain.');
        }
    }

    /** @param list<string> $roles */
    private function assertNoPrivilegedDepartmentMix(array $roles): void
    {
        if (!in_array('super_admin', $roles, true) || count($roles) < 2) {
            return;
        }
        $checkBiz = $this->pdo->prepare(
            "SELECT DISTINCT v1 FROM casbin_rule WHERE ptype = 'p' AND v0 = :role"
        );
        foreach ($roles as $role) {
            if ($role === 'super_admin' || PermissionCatalog::isTechnicalRole($role)) {
                continue;
            }
            if (PermissionCatalog::isReservedRole($role)) {
                throw new \DomainException('Super Administrator accounts are technical-only and cannot be combined with department or organization roles. Create a separate account for non-technical access.');
            }
            $checkBiz->execute(['role' => $role]);
            foreach ($checkBiz->fetchAll(PDO::FETCH_COLUMN) as $resource) {
                if (PermissionCatalog::isBusinessResource((string) $resource)) {
                    throw new \DomainException('Super Administrator accounts are technical-only and cannot be combined with roles holding business permissions. Create a separate account for business access.');
                }
            }
        }
    }

    /** @return list<string> */
    private function normalizeRoles(array $roles): array
    {
        $clean = [];
        foreach ($roles as $role) {
            if (!is_string($role) || !preg_match('/^[a-z][a-z0-9_]{1,79}$/D', $role)) {
                throw new \InvalidArgumentException('Invalid role value.');
            }
            $clean[$role] = $role;
        }
        return array_values($clean);
    }

    private function validateProfile(string $username, string $displayName, ?string $email): void
    {
        if (!preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]{2,63}$/D', $username)) {
            throw new \InvalidArgumentException('Username must be 3–64 letters, numbers, dots, dashes or underscores.');
        }
        if (trim($displayName) === '' || mb_strlen(trim($displayName), 'UTF-8') > 160) {
            throw new \InvalidArgumentException('Display name is required and must be 160 characters or fewer.');
        }
        if ($email !== null && trim($email) !== '' && (strlen($email) > 254 || !filter_var($email, FILTER_VALIDATE_EMAIL))) {
            throw new \InvalidArgumentException('Email address is invalid.');
        }
    }

    private function normalizeUsername(string $username): string
    {
        return mb_strtolower(trim($username), 'UTF-8');
    }

    /** @return array{0:string,1:array<string,string>} */
    private function buildAccountFilter(?string $search, ?string $status, ?string $role): array
    {
        $clauses = [];
        $params = [];
        if ($status !== null && in_array($status, ['active', 'disabled', 'locked'], true)) {
            $clauses[] = 'u.status = :filter_status';
            $params['filter_status'] = $status;
        }
        if ($role !== null && preg_match('/^[a-z][a-z0-9_]{1,79}$/D', $role) === 1) {
            $clauses[] = 'EXISTS (SELECT 1 FROM user_roles urf INNER JOIN roles rf ON rf.id = urf.role_id WHERE urf.user_id = u.id AND rf.name = :filter_role)';
            $params['filter_role'] = $role;
        }
        if ($search !== null) {
            $trimmed = mb_strtolower(trim($search), 'UTF-8');
            if ($trimmed !== '') {
                $escaped = str_replace(['|', '%', '_'], ['||', '|%', '|_'], mb_substr($trimmed, 0, 100, 'UTF-8'));
                $pattern = '%' . $escaped . '%';
                $clauses[] = "(u.username_normalized LIKE :search_user ESCAPE '|' OR LOWER(u.display_name) LIKE :search_name ESCAPE '|')";
                $params['search_user'] = $pattern;
                $params['search_name'] = $pattern;
            }
        }
        return $clauses === [] ? ['', []] : [' WHERE ' . implode(' AND ', $clauses), $params];
    }

    private static function isDuplicateKey(PDOException $error): bool
    {
        return (string)$error->getCode() === '23000' || (int)($error->errorInfo[1] ?? 0) === 1062;
    }

    private static function formatDateTime(?string $raw, bool $appendUtc): ?string
    {
        if ($raw === null || preg_match('/^(\d{4}-\d{2}-\d{2})[ T](\d{2}:\d{2})/', trim($raw), $match) !== 1) {
            return null;
        }
        return $match[1] . ' ' . $match[2] . ($appendUtc ? ' UTC' : '');
    }

    private static function formatDate(?string $raw): ?string
    {
        if ($raw === null || preg_match('/^(\d{4}-\d{2}-\d{2})/', trim($raw), $match) !== 1) {
            return null;
        }
        return $match[1];
    }

    private function transaction(callable $operation): mixed
    {
        $this->pdo->beginTransaction();
        try {
            $result = $operation();
            $this->pdo->commit();
            return $result;
        } catch (Throwable $error) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $error;
        }
    }
}
