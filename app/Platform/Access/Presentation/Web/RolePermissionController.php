<?php

declare(strict_types=1);

namespace App\Platform\Access\Presentation\Web;

use App\Core\Http\AssetUrl;
use App\Platform\Access\AuthorizationGuard;
use App\Platform\Access\CasbinAuthorizer;
use App\Platform\Access\PermissionCatalog;
use App\Platform\Access\RolePermissionService;
use App\Platform\I18n\Translator;
use App\Platform\Identity\Authentication\SessionManager;
use DomainException;
use InvalidArgumentException;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Throwable;

/**
 * Dedicated /admin/roles management screen for viewing PRD §4.1 built-in roles,
 * creating default-deny custom roles, and updating Casbin permission matrices.
 */
final class RolePermissionController
{
    public const string RESOURCE = 'platform:identity:roles';
    private const string OVERVIEW_RESOURCE = 'platform:system:overview';
    private const string ACCOUNTS_RESOURCE = 'platform:identity:accounts';

    public function __construct(
        private readonly SessionManager $sessions,
        private readonly AuthorizationGuard $authorization,
        private readonly CasbinAuthorizer $authorizer,
        private readonly RolePermissionService $roles,
        private readonly string $environment,
        private readonly bool $isProduction,
    ) {
    }

    public function index(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        $actor = $this->authorization->require((int) ($_SESSION['user_id'] ?? 0), self::RESOURCE, 'view');
        $actorId = (int) $actor['id'];

        $query = $request->getQueryParams();
        $selectedName = is_string($query['role'] ?? null) ? strtolower(trim($query['role'])) : '';
        $openCreate = ($query['panel'] ?? '') === 'create';

        $roleList = $this->roles->listRoles();
        $summary = $this->roles->summary();

        $selectedRole = $selectedName !== '' ? $this->roles->findRole($selectedName) : null;
        if ($selectedRole === null && $roleList !== []) {
            $selectedRole = $this->roles->findRole($roleList[0]['name']);
        }

        $flash = $_SESSION['roles_flash'] ?? null;
        unset($_SESSION['roles_flash']);
        if (!is_array($flash)) {
            $flash = null;
        }
        if ($flash !== null && ($flash['open_create'] ?? false) === true) {
            $openCreate = true;
        }

        $permissions = [
            'overview' => $this->authorizer->allows($actorId, self::OVERVIEW_RESOURCE, 'view'),
            'accounts' => $this->authorizer->allows($actorId, self::ACCOUNTS_RESOURCE, 'view'),
            'create' => $this->authorizer->allows($actorId, self::RESOURCE, 'create'),
            'assign' => $this->authorizer->allows($actorId, self::RESOURCE, 'assign'),
            'is_super_admin' => $this->authorizer->isSuperAdmin($actorId),
        ];

        $actorRoles = $this->authorizer->rolesForUser($actorId);
        $html = self::renderHtml(
            $actor,
            $actorRoles,
            $roleList,
            $selectedRole,
            $summary,
            $permissions,
            $openCreate,
            $this->sessions->csrfToken(),
            $flash,
            $this->environment,
            $this->isProduction,
            dirname(__DIR__, 5) . '/public',
        );

        $response->getBody()->write($html);
        return $response
            ->withHeader('Content-Type', 'text/html; charset=utf-8')
            ->withHeader('Cache-Control', 'no-store, private');
    }

    public function mutate(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        $actor = $this->authorization->require((int) ($_SESSION['user_id'] ?? 0), self::RESOURCE, 'view');
        $actorId = (int) $actor['id'];

        $body = $request->getParsedBody();
        $body = is_array($body) ? $body : [];
        $action = is_string($body['action'] ?? null) ? trim($body['action']) : '';
        $roleName = is_string($body['role_name'] ?? null) ? strtolower(trim($body['role_name'])) : '';

        $targetUrl = '/admin/roles' . ($roleName !== '' && preg_match('/^[a-z][a-z0-9_]{1,79}$/D', $roleName) === 1
            ? '?role=' . rawurlencode($roleName)
            : '');

        if (!$this->sessions->validCsrf($body['_csrf'] ?? null)) {
            $_SESSION['roles_flash'] = ['tone' => 'danger', 'text' => Translator::text('admin.roles_flash_csrf')];
            return $this->redirect($response, $targetUrl);
        }

        $requestId = (string) ($request->getAttribute('request_id') ?? bin2hex(random_bytes(16)));
        $ip = $request->getServerParams()['REMOTE_ADDR'] ?? null;
        $ipStr = is_string($ip) ? $ip : null;

        try {
            if ($action === 'create_role') {
                $this->authorization->require($actorId, self::RESOURCE, 'create');
                $desc = is_string($body['role_description'] ?? null) ? trim($body['role_description']) : '';
                $this->roles->createCustomRole($actorId, $roleName, $desc, $requestId, $ipStr);
                $_SESSION['roles_flash'] = [
                    'tone' => 'ok',
                    'text' => Translator::text('admin.roles_flash_created', ['role' => $roleName]),
                ];
                return $this->redirect($response, '/admin/roles?role=' . rawurlencode($roleName));
            }

            if ($action === 'save_policies') {
                $this->authorization->require($actorId, self::RESOURCE, 'assign');
                $rawPerms = $body['permissions'] ?? [];
                $pairs = is_array($rawPerms) ? array_values(array_filter($rawPerms, 'is_string')) : [];
                $diff = $this->roles->updateRolePolicies($actorId, $roleName, $pairs, $requestId, $ipStr);
                $added = count($diff['added']);
                $removed = count($diff['removed']);
                $_SESSION['roles_flash'] = [
                    'tone' => 'ok',
                    'text' => ($added === 0 && $removed === 0)
                        ? Translator::text('admin.roles_flash_unchanged', ['role' => $roleName])
                        : Translator::text('admin.roles_flash_updated', ['role' => $roleName, 'added' => $added, 'removed' => $removed]),
                ];
                return $this->redirect($response, $targetUrl);
            }

            if ($action === 'delete_role') {
                $this->authorization->require($actorId, self::RESOURCE, 'assign');
                $this->roles->deleteCustomRole($actorId, $roleName, $requestId, $ipStr);
                $_SESSION['roles_flash'] = [
                    'tone' => 'ok',
                    'text' => Translator::text('admin.roles_flash_deleted', ['role' => $roleName]),
                ];
                return $this->redirect($response, '/admin/roles');
            }

            $_SESSION['roles_flash'] = ['tone' => 'danger', 'text' => Translator::text('admin.roles_flash_invalid')];
            return $this->redirect($response, '/admin/roles');
        } catch (InvalidArgumentException | DomainException $error) {
            $_SESSION['roles_flash'] = [
                'tone' => 'danger',
                'text' => Translator::message($error->getMessage()),
                'open_create' => $action === 'create_role',
            ];
            return $this->redirect($response, $action === 'create_role' ? '/admin/roles?panel=create' : $targetUrl);
        }
    }

    /**
     * @param array<string,mixed> $actor
     * @param list<string> $actorRoles
     * @param list<array<string,mixed>> $roleList
     * @param ?array<string,mixed> $selectedRole
     * @param array{total_roles:int,builtin_roles:int,custom_roles:int,total_policies:int} $summary
     * @param array<string,bool> $permissions
     * @param ?array<string,mixed> $flash
     */
    public static function renderHtml(
        array $actor,
        array $actorRoles,
        array $roleList,
        ?array $selectedRole,
        array $summary,
        array $permissions,
        bool $openCreate,
        string $csrfToken,
        ?array $flash,
        string $environment,
        bool $isProduction,
        string $assetRoot,
    ): string {
        $assetUrl = static fn (string $path): string => htmlspecialchars(
            AssetUrl::versioned($path, $assetRoot),
            ENT_QUOTES | ENT_SUBSTITUTE,
            'UTF-8',
        );
        $iconSprite = $assetUrl('/assets/icons/system.svg');
        $overviewStylesheet = $assetUrl('/assets/css/admin-overview.css');
        $adminStylesheet = $assetUrl('/assets/css/admin-users.css');
        $i18nStylesheet = $assetUrl('/assets/css/i18n.css');
        $technicalResources = PermissionCatalog::resourcesByDomain('technical');
        $businessResources = PermissionCatalog::resourcesByDomain('business');
        ob_start();
        try {
            require dirname(__DIR__, 5) . '/resources/views/platform/roles.php';
            return (string) ob_get_clean();
        } catch (Throwable $error) {
            ob_end_clean();
            throw $error;
        }
    }

    private function redirect(ResponseInterface $response, string $location): ResponseInterface
    {
        return $response
            ->withStatus(303)
            ->withHeader('Location', $location)
            ->withHeader('Cache-Control', 'no-store, private');
    }
}
