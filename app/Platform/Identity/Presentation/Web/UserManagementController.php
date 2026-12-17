<?php

declare(strict_types=1);

namespace App\Platform\Identity\Presentation\Web;

use App\Core\Errors\ErrorPage;
use App\Core\Http\AssetUrl;
use App\Core\Security\AccessDeniedException;
use App\Platform\Access\AuthorizationGuard;
use App\Platform\Access\CasbinAuthorizer;
use App\Platform\I18n\Translator;
use App\Platform\Identity\AccountManagementService;
use App\Platform\Identity\Authentication\LoginThrottle;
use App\Platform\Identity\Authentication\SessionManager;
use PDO;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Throwable;

final class UserManagementController
{
    private const RESOURCE = 'platform:identity:accounts';
    private const OVERVIEW_RESOURCE = 'platform:system:overview';
    private const PAGE_SIZE = 25;

    public function __construct(
        private readonly PDO $pdo,
        private readonly SessionManager $sessions,
        private readonly AuthorizationGuard $authorization,
        private readonly CasbinAuthorizer $authorizer,
        private readonly AccountManagementService $accounts,
        private readonly LoginThrottle $throttle,
        private readonly string $environment = 'production',
        private readonly bool $isProduction = true,
    ) {
    }

    public function index(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        $actor = $this->requirePermission('view');
        $actorId = (int)$actor['id'];
        $query = $request->getQueryParams();

        $search = is_string($query['q'] ?? null) ? trim($query['q']) : '';
        $statusFilter = is_string($query['status'] ?? null) ? trim($query['status']) : '';
        if (!in_array($statusFilter, ['active', 'disabled', 'locked'], true)) {
            $statusFilter = '';
        }
        $roleFilter = is_string($query['role'] ?? null) ? trim($query['role']) : '';
        if (preg_match('/^[a-z][a-z0-9_]{1,79}$/D', $roleFilter) !== 1) {
            $roleFilter = '';
        }
        $requestedPage = max(1, (int)($query['page'] ?? 1));
        $requestedPanel = is_string($query['panel'] ?? null) ? trim($query['panel']) : '';
        if ($requestedPanel !== 'create') {
            $requestedPanel = '';
        }

        $summary = $this->accounts->summaryCounts();
        $filteredTotal = $this->accounts->countAccounts(
            $search !== '' ? $search : null,
            $statusFilter !== '' ? $statusFilter : null,
            $roleFilter !== '' ? $roleFilter : null,
        );
        $totalPages = max(1, (int)ceil($filteredTotal / self::PAGE_SIZE));
        $page = min($requestedPage, $totalPages);
        $accounts = $this->accounts->listAccounts(
            self::PAGE_SIZE,
            ($page - 1) * self::PAGE_SIZE,
            $search !== '' ? $search : null,
            $statusFilter !== '' ? $statusFilter : null,
            $roleFilter !== '' ? $roleFilter : null,
        );
        $roleDetails = $this->accounts->configuredRoleDetails();
        $roles = array_column($roleDetails, 'name');

        $flash = $_SESSION['flash'] ?? null;
        unset($_SESSION['flash']);
        $openPanel = $requestedPanel;
        $openUserId = 0;
        if (is_array($flash)) {
            if ($openPanel === '' && ($flash['open_panel'] ?? null) === 'create') {
                $openPanel = 'create';
            }
            if (is_int($flash['open_user_id'] ?? null) && $flash['open_user_id'] > 0) {
                $openUserId = $flash['open_user_id'];
            }
        }

        $permissions = [
            'overview' => $this->authorizer->allows($actorId, self::OVERVIEW_RESOURCE, 'view'),
            'roles' => $this->authorizer->allows($actorId, 'platform:identity:roles', 'view'),
            'is_super_admin' => $this->authorizer->isSuperAdmin($actorId),
            'create' => $this->authorizer->allows($actorId, self::RESOURCE, 'create'),
            'update' => $this->authorizer->allows($actorId, self::RESOURCE, 'update'),
            'deactivate' => $this->authorizer->allows($actorId, self::RESOURCE, 'deactivate'),
            'reset' => $this->authorizer->allows($actorId, self::RESOURCE, 'reset'),
        ];

        $html = self::renderHtml(
            $actor,
            $accounts,
            $roles,
            $roleDetails,
            $summary,
            $permissions,
            [
                'q' => $search,
                'status' => $statusFilter,
                'role' => $roleFilter,
                'page' => $page,
                'page_size' => self::PAGE_SIZE,
                'total_pages' => $totalPages,
                'filtered_total' => $filteredTotal,
                'open_panel' => $openPanel,
                'open_user_id' => $openUserId,
            ],
            $this->sessions->csrfToken(),
            is_array($flash) ? $flash : null,
            self::sanitizeEnvironment($this->environment),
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
        $data = $request->getParsedBody();
        $data = is_array($data) ? $data : [];
        $actorId = (int)($_SESSION['user_id'] ?? 0);
        $action = $data['action'] ?? null;
        $requiredAction = match ($action) {
            'create' => 'create',
            'update' => 'update',
            'deactivate', 'activate' => 'deactivate',
            'reset_password' => 'reset',
            default => '',
        };
        if ($requiredAction === '') {
            return $this->redirectWithMessage($response, Translator::text('admin.flash_invalid_action'), true);
        }
        try {
            $this->authorization->require($actorId, self::RESOURCE, $requiredAction);
        } catch (AccessDeniedException) {
            return $this->forbiddenErrorPage($response, $actorId);
        }
        if (!$this->sessions->validCsrf($data['_csrf'] ?? null)) {
            $referenceCode = self::newErrorCode('CSRF');
            $html = ErrorPage::html(
                $referenceCode,
                Translator::text('errors.csrf_title'),
                Translator::text('errors.csrf_users_msg'),
                '/admin/users',
                Translator::text('errors.return_users'),
                null,
                null,
                $this->sessions->csrfToken(),
            );
            $response->getBody()->write($html);
            return $response
                ->withStatus(403)
                ->withHeader('Content-Type', 'text/html; charset=utf-8')
                ->withHeader('Cache-Control', 'no-store, private')
                ->withHeader('X-Error-Code', $referenceCode);
        }

        $targetId = filter_var($data['user_id'] ?? null, FILTER_VALIDATE_INT);
        $requestId = $this->requestId();
        $ip = $_SERVER['REMOTE_ADDR'] ?? null;
        try {
            switch ($action) {
                case 'create':
                    $roles = $this->stringList($data['roles'] ?? []);
                    $this->accounts->create(
                        $actorId,
                        $this->stringField($data, 'username'),
                        $this->stringField($data, 'display_name'),
                        $this->optionalString($data['email'] ?? null),
                        $this->stringField($data, 'password'),
                        $this->stringField($data, 'password_confirmation'),
                        $roles,
                        $requestId,
                        is_string($ip) ? $ip : null,
                    );
                    $message = Translator::text('admin.flash_created');
                    break;
                case 'update':
                    if (!$targetId || $targetId < 1) {
                        throw new \InvalidArgumentException(Translator::text('admin.err_select_account'));
                    }
                    $this->accounts->update(
                        $actorId,
                        $targetId,
                        $this->stringField($data, 'username'),
                        $this->stringField($data, 'display_name'),
                        $this->optionalString($data['email'] ?? null),
                        $this->stringList($data['roles'] ?? []),
                        $requestId,
                        is_string($ip) ? $ip : null,
                    );
                    $message = Translator::text('admin.flash_updated');
                    break;
                case 'activate':
                case 'deactivate':
                    if (!$targetId || $targetId < 1) {
                        throw new \InvalidArgumentException(Translator::text('admin.err_select_account'));
                    }
                    $this->accounts->setActive($actorId, $targetId, $action === 'activate', $requestId, is_string($ip) ? $ip : null);
                    $message = Translator::text($action === 'activate' ? 'admin.flash_activated' : 'admin.flash_deactivated');
                    break;
                case 'reset_password':
                    if (!$targetId || $targetId < 1) {
                        throw new \InvalidArgumentException(Translator::text('admin.err_select_account'));
                    }
                    $actorQuota = $this->throttle->checkAndConsume('admin-reset-actor', (string)$actorId, 10, 3600);
                    $targetQuota = $this->throttle->checkAndConsume('admin-reset-target', (string)$targetId, 5, 900);
                    $ipQuota = $this->throttle->checkAndConsume('admin-reset-ip', is_string($ip) ? $ip : 'unknown', 20, 3600);
                    if (!$actorQuota['allowed'] || !$targetQuota['allowed'] || !$ipQuota['allowed']) {
                        throw new \DomainException(Translator::text('admin.flash_reset_rate'));
                    }
                    $this->accounts->resetPassword(
                        $actorId,
                        $targetId,
                        $this->stringField($data, 'password'),
                        $this->stringField($data, 'password_confirmation'),
                        $requestId,
                        is_string($ip) ? $ip : null,
                    );
                    $message = Translator::text('admin.flash_reset_done');
                    break;
                default:
                    return $this->redirectWithMessage($response, Translator::text('admin.flash_invalid_action'), true);
            }
            return $this->redirectWithMessage($response, $message);
        } catch (Throwable $error) {
            $isUserError = $error instanceof \DomainException || $error instanceof \InvalidArgumentException;
            $openPanel = $action === 'create' ? 'create' : null;
            $openUserId = ($openPanel === null && is_int($targetId) && $targetId > 0) ? $targetId : null;
            return $this->redirectWithMessage(
                $response,
                $isUserError ? Translator::message($error->getMessage()) : Translator::text('admin.flash_failed'),
                true,
                $openPanel,
                $openUserId,
            );
        }
    }

    /**
     * @param array<string,mixed> $actor
     * @param list<array<string,mixed>> $accounts
     * @param list<string> $roles
     * @param list<array{name:string,description:string,is_system:bool,user_count:int}> $roleDetails
     * @param array{total:int,active:int,disabled:int,locked:int,super_admins_active:int,roles:int} $summary
     * @param array<string,bool> $permissions
     * @param array<string,mixed> $viewState
     * @param ?array<string,mixed> $flash
     */
    public static function renderHtml(
        array $actor,
        array $accounts,
        array $roles,
        array $roleDetails,
        array $summary,
        array $permissions,
        array $viewState,
        string $csrfToken,
        ?array $flash,
        string $environment,
        bool $isProduction,
        string $assetRoot,
    ): string {
        $assetUrl = static fn(string $path): string => htmlspecialchars(
            AssetUrl::versioned($path, $assetRoot),
            ENT_QUOTES | ENT_SUBSTITUTE,
            'UTF-8',
        );
        $iconSprite = $assetUrl('/assets/icons/system.svg');
        $overviewStylesheet = $assetUrl('/assets/css/admin-overview.css');
        $adminStylesheet = $assetUrl('/assets/css/admin-users.css');
        $i18nStylesheet = $assetUrl('/assets/css/i18n.css');
        ob_start();
        try {
            require dirname(__DIR__, 5) . '/resources/views/platform/users.php';
            return (string)ob_get_clean();
        } catch (Throwable $error) {
            ob_end_clean();
            throw $error;
        }
    }

    private function forbiddenErrorPage(ResponseInterface $response, int $actorId): ResponseInterface
    {
        $referenceCode = self::newErrorCode('403');
        $authenticated = !empty($_SESSION['user_id']);
        $actionHref = $authenticated ? null : '/login';
        $actionLabel = $authenticated ? null : Translator::text('errors.go_sign_in');
        $signOutCsrf = null;
        if ($authenticated) {
            $signOutCsrf = $this->sessions->csrfToken();
            if ($this->authorizer->allows($actorId, self::RESOURCE, 'view')) {
                $actionHref = '/admin/users';
                $actionLabel = Translator::text('errors.return_users');
            } elseif ($this->authorizer->allows($actorId, self::OVERVIEW_RESOURCE, 'view')) {
                $actionHref = '/admin/overview';
                $actionLabel = Translator::text('errors.go_overview');
            }
        }
        $html = ErrorPage::html(
            $referenceCode,
            Translator::text('errors.e403_action_title'),
            Translator::text($authenticated ? 'errors.e403_action_msg_auth' : 'errors.e403_action_msg_anon'),
            $actionHref,
            $actionLabel,
            Translator::text('errors.e403_help'),
            $signOutCsrf,
            $this->sessions->csrfToken(),
        );
        $response->getBody()->write($html);
        return $response
            ->withStatus(403)
            ->withHeader('Content-Type', 'text/html; charset=utf-8')
            ->withHeader('Cache-Control', 'no-store, private')
            ->withHeader('X-Error-Code', $referenceCode);
    }

    private function requirePermission(string $action): array
    {
        $userId = (int)($_SESSION['user_id'] ?? 0);
        return $this->authorization->require($userId, self::RESOURCE, $action);
    }

    private function stringField(array $data, string $key): string
    {
        if (!isset($data[$key]) || !is_string($data[$key])) {
            throw new \InvalidArgumentException(Translator::text('admin.err_req_field'));
        }
        return $data[$key];
    }

    private function optionalString(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }
        if (!is_string($value)) {
            throw new \InvalidArgumentException(Translator::text('admin.err_opt_field'));
        }
        return $value;
    }

    /** @return list<string> */
    private function stringList(mixed $value): array
    {
        if (!is_array($value)) {
            throw new \InvalidArgumentException(Translator::text('admin.err_role_selection'));
        }
        foreach ($value as $item) {
            if (!is_string($item)) {
                throw new \InvalidArgumentException(Translator::text('admin.err_role_selection'));
            }
        }
        return array_values($value);
    }

    private function redirectWithMessage(
        ResponseInterface $response,
        string $message,
        bool $error = false,
        ?string $openPanel = null,
        ?int $openUserId = null,
    ): ResponseInterface {
        $payload = ['message' => $message, 'error' => $error];
        if ($openPanel !== null) {
            $payload['open_panel'] = $openPanel;
        }
        if ($openUserId !== null) {
            $payload['open_user_id'] = $openUserId;
        }
        $_SESSION['flash'] = $payload;
        return $response
            ->withStatus(303)
            ->withHeader('Location', '/admin/users')
            ->withHeader('Cache-Control', 'no-store');
    }

    private function requestId(): string
    {
        return bin2hex(random_bytes(16));
    }

    private static function newErrorCode(string $category): string
    {
        try {
            return 'QIDUS-' . strtoupper($category) . '-' . strtoupper(bin2hex(random_bytes(8)));
        } catch (Throwable) {
            return 'QIDUS-' . strtoupper($category) . '-' . strtoupper(substr(hash('sha256', uniqid('', true)), 0, 16));
        }
    }

    private static function sanitizeEnvironment(string $raw): string
    {
        $clean = strtolower(trim($raw));
        $clean = preg_replace('/[^a-z0-9._-]/', '', $clean) ?? '';
        return $clean === '' ? 'production' : substr($clean, 0, 32);
    }
}
