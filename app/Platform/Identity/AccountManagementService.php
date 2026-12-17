<?php

declare(strict_types=1);

namespace App\Platform\Identity;

use App\Platform\Audit\SecurityAuditWriter;
use PDO;
use Throwable;

/** Super Administrator use cases. Authorization is enforced by the route layer. */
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
        if (!preg_match('/^[a-z][a-z0-9_]{1,79}$/D', $name) || $name === 'super_admin') {
            throw new \InvalidArgumentException('Role name must be 2–80 lowercase letters, numbers or underscores; reserved role names are not allowed.');
        }
        if (mb_strlen($description, 'UTF-8') > 255) {
            throw new \InvalidArgumentException('Role description must be 255 characters or fewer.');
        }
        $this->transaction(function () use ($actorId, $name, $description, $requestId, $ip): void {
            $statement = $this->pdo->prepare('INSERT INTO roles (name,description,is_system) VALUES (:name,:description,0)');
            $statement->execute(['name' => $name, 'description' => $description,]);
            // Creating a role grants no permissions. Casbin's policy remains default-deny.
            $this->audit->record($actorId, 'identity.role.created', 'role', $name, 'success', $requestId, $ip);
        });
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

        return $this->transaction(function () use ($actorId, $username, $displayName, $email, $password, $roles, $requestId, $ip): int {
            if (in_array('super_admin', $roles, true)) {
                $this->lockSuperAdminRole();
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
    }

    /** @param list<string> $roles */
    public function update(int $actorId, int $targetId, string $username, string $displayName, ?string $email, array $roles, string $requestId, ?string $ip): void
    {
        $this->validateProfile($username, $displayName, $email);
        $roles = $this->normalizeRoles($roles);
        if ($roles === []) {
            throw new \InvalidArgumentException('Assign at least one configured role.');
        }

        $this->transaction(function () use ($actorId, $targetId, $username, $displayName, $email, $roles, $requestId, $ip): void {
            $this->lockSuperAdminRole();
            $current = $this->lockUser($targetId);
            $isSuper = $this->hasRole($targetId, 'super_admin');
            $remainsSuper = in_array('super_admin', $roles, true);
            if ($isSuper && !$remainsSuper && $current['status'] === 'active') {
                $this->assertAnotherActiveSuperAdmin($targetId);
            }
            if ($actorId === $targetId && !$remainsSuper) {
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
    }

    public function setActive(int $actorId, int $targetId, bool $active, string $requestId, ?string $ip): void
    {
        if ($actorId === $targetId && !$active) {
            throw new \DomainException('You cannot deactivate your own account.');
        }
        $this->transaction(function () use ($actorId, $targetId, $active, $requestId, $ip): void {
            $this->lockSuperAdminRole();
            $user = $this->lockUser($targetId);
            if (!$active && $user['status'] === 'active' && $this->hasRole($targetId, 'super_admin')) {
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

    /** @return list<array{id:int,username:string,display_name:string,email:?string,status:string,roles:list<string>}> */
    public function listAccounts(int $limit = 50, int $offset = 0): array
    {
        $limit = min(100, max(1, $limit));
        $offset = max(0, $offset);
        $statement = $this->pdo->prepare(
            'SELECT u.id,u.username,u.display_name,u.email,u.status,
                    GROUP_CONCAT(r.name ORDER BY r.name SEPARATOR \'|\') AS role_names
               FROM users u LEFT JOIN user_roles ur ON ur.user_id=u.id LEFT JOIN roles r ON r.id=ur.role_id
              GROUP BY u.id,u.username,u.display_name,u.email,u.status,u.username_normalized
              ORDER BY u.username_normalized LIMIT :limit OFFSET :offset'
        );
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
                'roles' => $row['role_names'] === null || $row['role_names'] === '' ? [] : explode('|', (string)$row['role_names']),
            ];
        }
        return $accounts;
    }

    /** @return list<string> */
    public function configuredRoles(): array
    {
        $statement = $this->pdo->query('SELECT name FROM roles ORDER BY name');
        return array_map('strval', $statement->fetchAll(PDO::FETCH_COLUMN));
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
