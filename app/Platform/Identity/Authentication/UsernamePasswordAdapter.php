<?php

declare(strict_types=1);

namespace App\Platform\Identity\Authentication;

use Laminas\Authentication\Adapter\AdapterInterface;
use Laminas\Authentication\Result;
use PDO;
use Throwable;

/** Laminas Authentication adapter for Qidus usernames and password hashes. */
final class UsernamePasswordAdapter implements AdapterInterface
{
    private ?array $authenticatedAccount = null;
    private static ?string $dummyPasswordHash = null;

    public function __construct(
        private readonly PDO $pdo,
        private readonly string $username,
        private readonly string $password,
    ) {
    }

    public function authenticate(): Result
    {
        $this->authenticatedAccount = null;
        $dummyHash = self::dummyHash();
        if ($this->username === '' || $this->password === '' || strlen($this->password) > 4096) {
            return new Result(Result::FAILURE_CREDENTIAL_INVALID, null, ['Authentication failed.']);
        }

        try {
            $statement = $this->pdo->prepare(
                'SELECT id, username, display_name, password_hash, status, session_version, authz_version
                   FROM users
                  WHERE username_normalized = :username
                  LIMIT 1'
            );
            $statement->execute(['username' => mb_strtolower(trim($this->username), 'UTF-8')]);
            $account = $statement->fetch(PDO::FETCH_ASSOC);
            if (!is_array($account)) {
                // Pay the password-hash verification cost even for an unknown
                // username so response timing is less useful for enumeration.
                password_verify($this->password, $dummyHash);
                return new Result(Result::FAILURE_CREDENTIAL_INVALID, null, ['Authentication failed.']);
            }
            if (!password_verify($this->password, (string)$account['password_hash'])) {
                return new Result(Result::FAILURE_CREDENTIAL_INVALID, null, ['Authentication failed.']);
            }
            if ($account['status'] !== 'active') {
                return new Result(Result::FAILURE_CREDENTIAL_INVALID, null, ['Authentication failed.']);
            }

            if (password_needs_rehash((string)$account['password_hash'], PASSWORD_DEFAULT)) {
                $rehash = $this->pdo->prepare(
                    'UPDATE users SET password_hash = :hash, credential_version = credential_version + 1
                      WHERE id = :id AND password_hash = :old_hash'
                );
                $rehash->execute([
                    'hash' => password_hash($this->password, PASSWORD_DEFAULT),
                    'id' => (int)$account['id'],
                    'old_hash' => (string)$account['password_hash'],
                ]);
                if ($rehash->rowCount() === 1) {
                    $account['session_version'] = (int)$account['session_version'] + 1;
                }
            }

            unset($account['password_hash']);
            $this->authenticatedAccount = $account;
            return new Result(Result::SUCCESS, (int)$account['id'], []);
        } catch (Throwable) {
            // Do not leak SQL/runtime errors through the authentication response.
            return new Result(Result::FAILURE_UNCATEGORIZED, null, ['Authentication is temporarily unavailable.']);
        }
    }

    public function authenticatedAccount(): ?array
    {
        return $this->authenticatedAccount;
    }

    private static function dummyHash(): string
    {
        if (self::$dummyPasswordHash === null) {
            self::$dummyPasswordHash = password_hash(bin2hex(random_bytes(32)), PASSWORD_DEFAULT);
        }
        return self::$dummyPasswordHash;
    }
}
