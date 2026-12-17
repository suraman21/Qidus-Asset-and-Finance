<?php

declare(strict_types=1);

namespace App\Platform\Access;

use Casbin\Enforcer;
use PDO;

final class CasbinAuthorizer
{
    private Enforcer $enforcer;

    public function __construct(PDO $pdo, string $modelPath)
    {
        $this->enforcer = new Enforcer($modelPath, new PdoCasbinAdapter($pdo));
        $this->enforcer->enableAutoSave(false);
    }

    public function allows(int $userId, string $resource, string $action): bool
    {
        if ($userId < 1 || $resource === '' || $action === '') {
            return false;
        }
        return (bool)$this->enforcer->enforce('user:' . $userId, $resource, $action);
    }
}
