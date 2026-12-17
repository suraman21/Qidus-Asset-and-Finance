<?php

declare(strict_types=1);

namespace App\Platform\Identity\Presentation\Web;

use App\Core\Security\AccessDeniedException;
use App\Platform\Access\AuthorizationGuard;
use App\Platform\Identity\AccountManagementService;
use App\Platform\Identity\Authentication\LoginThrottle;
use App\Platform\Identity\Authentication\SessionManager;
use PDO;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

final class UserManagementController
{
    private const RESOURCE = 'platform:identity:accounts';

    public function __construct(
        private readonly PDO $pdo,
        private readonly SessionManager $sessions,
        private readonly AuthorizationGuard $authorization,
        private readonly AccountManagementService $accounts,
        private readonly LoginThrottle $throttle,
    ) {
    }

    public function index(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        $actor = $this->requirePermission('view');
        $page = max(1, (int)($request->getQueryParams()['page'] ?? 1));
        $limit = 50;
        $accounts = $this->accounts->listAccounts($limit, ($page - 1) * $limit);
        $roles = $this->accounts->configuredRoles();
        $csrfToken = $this->sessions->csrfToken();
        $flash = $_SESSION['flash'] ?? null;
        unset($_SESSION['flash']);
        ob_start();
        require dirname(__DIR__, 5) . '/resources/views/platform/users.php';
        $response->getBody()->write((string)ob_get_clean());
        return $response->withHeader('Content-Type', 'text/html; charset=utf-8')->withHeader('Cache-Control', 'no-store, private');
    }

    public function mutate(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        $data = $request->getParsedBody();
        $data = is_array($data) ? $data : [];
        $actorId = (int)($_SESSION['user_id'] ?? 0);
        $action = $data['action'] ?? null;
        $requiredAction = match ($action) {
            'create' => 'create', 'create_role' => 'role_create', 'update' => 'update', 'deactivate', 'activate' => 'deactivate', 'reset_password' => 'reset',
            default => '',
        };
        if ($requiredAction === '') {
            return $this->redirectWithMessage($response, 'Invalid account action.', true);
        }
        $resource = $action === 'create_role' ? 'platform:identity:roles' : self::RESOURCE;
        $permissionAction = $action === 'create_role' ? 'create' : $requiredAction;
        try {
            $this->authorization->require($actorId, $resource, $permissionAction);
        } catch (AccessDeniedException) {
            return $this->redirectWithMessage($response, 'You are not authorized to manage accounts.', true, 403);
        }
        if (!$this->sessions->validCsrf($data['_csrf'] ?? null)) {
            return $this->redirectWithMessage($response, 'Your form expired. Reload and try again.', true, 403);
        }

        $targetId = filter_var($data['user_id'] ?? null, FILTER_VALIDATE_INT);
        $requestId = $this->requestId();
        $ip = $_SERVER['REMOTE_ADDR'] ?? null;
        try {
            switch ($action) {
                case 'create_role':
                    $this->accounts->createRole($actorId, $this->stringField($data, 'role_name'), $this->optionalString($data['role_description'] ?? null) ?? '', $requestId, is_string($ip) ? $ip : null);
                    $message = 'Role created with no permissions. Authorization remains default-deny.';
                    break;
                case 'create':
                    $roles = $this->stringList($data['roles'] ?? []);
                    $this->accounts->create($actorId, $this->stringField($data, 'username'), $this->stringField($data, 'display_name'), $this->optionalString($data['email'] ?? null), $this->stringField($data, 'password'), $this->stringField($data, 'password_confirmation'), $roles, $requestId, is_string($ip) ? $ip : null);
                    $message = 'Account created.';
                    break;
                case 'update':
                    if (!$targetId || $targetId < 1) { throw new \InvalidArgumentException('Select an account.'); }
                    $this->accounts->update($actorId, $targetId, $this->stringField($data, 'username'), $this->stringField($data, 'display_name'), $this->optionalString($data['email'] ?? null), $this->stringList($data['roles'] ?? []), $requestId, is_string($ip) ? $ip : null);
                    $message = 'Account updated. Existing sessions have been revoked; sign in again.';
                    break;
                case 'activate':
                case 'deactivate':
                    if (!$targetId || $targetId < 1) { throw new \InvalidArgumentException('Select an account.'); }
                    $this->accounts->setActive($actorId, $targetId, $action === 'activate', $requestId, is_string($ip) ? $ip : null);
                    $message = $action === 'activate' ? 'Account activated.' : 'Account deactivated and its sessions revoked.';
                    break;
                case 'reset_password':
                    if (!$targetId || $targetId < 1) { throw new \InvalidArgumentException('Select an account.'); }
                    $actorQuota = $this->throttle->checkAndConsume('admin-reset-actor', (string)$actorId, 10, 3600);
                    $targetQuota = $this->throttle->checkAndConsume('admin-reset-target', (string)$targetId, 5, 900);
                    $ipQuota = $this->throttle->checkAndConsume('admin-reset-ip', is_string($ip) ? $ip : 'unknown', 20, 3600);
                    if (!$actorQuota['allowed'] || !$targetQuota['allowed'] || !$ipQuota['allowed']) {
                        throw new \DomainException('Too many password reset attempts. Wait before trying again.');
                    }
                    $this->accounts->resetPassword($actorId, $targetId, $this->stringField($data, 'password'), $this->stringField($data, 'password_confirmation'), $requestId, is_string($ip) ? $ip : null);
                    $message = 'Password reset. The user must sign in again using the new password.';
                    break;
            }
            return $this->redirectWithMessage($response, $message);
        } catch (\Throwable $error) {
            return $this->redirectWithMessage($response, $error instanceof \DomainException || $error instanceof \InvalidArgumentException ? $error->getMessage() : 'The account change could not be completed.', true);
        }
    }

    private function requirePermission(string $action): array
    {
        $userId = (int)($_SESSION['user_id'] ?? 0);
        return $this->authorization->require($userId, self::RESOURCE, $action);
    }

    private function stringField(array $data, string $key): string
    {
        if (!isset($data[$key]) || !is_string($data[$key])) {
            throw new \InvalidArgumentException('Required form value is invalid.');
        }
        return $data[$key];
    }

    private function optionalString(mixed $value): ?string
    {
        if ($value === null || $value === '') { return null; }
        if (!is_string($value)) { throw new \InvalidArgumentException('Form value is invalid.'); }
        return $value;
    }

    /** @return list<string> */
    private function stringList(mixed $value): array
    {
        if (!is_array($value)) { throw new \InvalidArgumentException('Role selection is invalid.'); }
        foreach ($value as $item) {
            if (!is_string($item)) { throw new \InvalidArgumentException('Role selection is invalid.'); }
        }
        return array_values($value);
    }

    private function redirectWithMessage(ResponseInterface $response, string $message, bool $error = false, int $status = 303): ResponseInterface
    {
        $_SESSION['flash'] = ['message' => $message, 'error' => $error];
        return $response->withStatus($status)->withHeader('Location', '/admin/users')->withHeader('Cache-Control', 'no-store');
    }

    private function requestId(): string
    {
        return bin2hex(random_bytes(16));
    }
}
