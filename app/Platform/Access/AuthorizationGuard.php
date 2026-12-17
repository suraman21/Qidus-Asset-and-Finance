<?php

declare(strict_types=1);

namespace App\Platform\Access;

use App\Core\Security\AccessDeniedException;
use App\Platform\Identity\Authentication\SessionManager;
use PDO;

final class AuthorizationGuard
{
    public function __construct(
        private readonly PDO $pdo,
        private readonly SessionManager $sessions,
        private readonly CasbinAuthorizer $authorizer,
    ) {
    }

    /** Returns the revalidated account or throws; no client-supplied role is trusted. */
    public function require(int $userId, string $resource, string $action): array
    {
        $user = $this->sessions->currentUser($this->pdo);
        if ($user === null || (int)$user['id'] !== $userId) {
            throw new AccessDeniedException('Authentication required.');
        }
        if (!$this->authorizer->allows($userId, $resource, $action)) {
            throw new AccessDeniedException('Permission denied.');
        }
        return $user;
    }
}
