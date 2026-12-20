<?php

declare(strict_types=1);

namespace App\Platform\Settings\Presentation\Web;

use App\Core\Http\AssetUrl;
use App\Core\Security\AccessDeniedException;
use App\Platform\Access\AuthorizationGuard;
use App\Platform\Access\CasbinAuthorizer;
use App\Platform\I18n\Translator;
use App\Platform\Identity\Authentication\SessionManager;
use App\Platform\Settings\Application\SaveOrganizationIdentityUseCase;
use App\Platform\Settings\Domain\DepartmentSettingsCatalog;
use App\Platform\Settings\Infrastructure\PlatformSettingsRepository;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Throwable;

/** Super Administrator-only configuration for organization identity used on printouts. */
final class OrganizationSettingsController
{
    private const string RESOURCE = 'platform:system:overview';
    private const string FLASH_KEY = 'organization_settings_flash';

    public function __construct(
        private readonly SessionManager $sessions,
        private readonly AuthorizationGuard $authorization,
        private readonly CasbinAuthorizer $authorizer,
        private readonly PlatformSettingsRepository $repository,
        private readonly SaveOrganizationIdentityUseCase $useCase,
        private readonly string $environment,
        private readonly bool $isProduction,
        private readonly string $projectRoot,
    ) {
    }

    public function index(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        $actor = $this->requireSuperAdmin();
        $flash = $_SESSION[self::FLASH_KEY] ?? null;
        unset($_SESSION[self::FLASH_KEY]);
        return $this->render(
            $response,
            $actor,
            DepartmentSettingsCatalog::toFormInput(
                $this->repository->load()->values,
                DepartmentSettingsCatalog::organizationIdentityKeys(),
            ),
            [],
            is_array($flash) ? $flash : null,
            200,
        );
    }

    public function submit(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        $actor = $this->requireSuperAdmin();
        $body = $request->getParsedBody();
        $body = is_array($body) ? $body : [];
        if (!$this->sessions->validCsrf($body['_csrf'] ?? null)) {
            $_SESSION[self::FLASH_KEY] = [
                'tone' => 'danger',
                'message' => Translator::text('admin.organization_settings_csrf'),
            ];
            return $response->withStatus(303)->withHeader('Location', '/admin/settings')->withHeader('Cache-Control', 'no-store, private');
        }

        $result = $this->useCase->save($body, (int) $actor['id'], (string) $actor['display_name']);
        if (!$result['ok']) {
            return $this->render(
                $response,
                $actor,
                array_replace(
                    DepartmentSettingsCatalog::toFormInput(
                        $this->repository->load()->values,
                        DepartmentSettingsCatalog::organizationIdentityKeys(),
                    ),
                    $this->normalizePostedInput($body),
                ),
                $result['errors'],
                null,
                422,
            );
        }

        $_SESSION[self::FLASH_KEY] = [
            'tone' => 'ok',
            'message' => Translator::text($result['changed'] === []
                ? 'admin.organization_settings_unchanged'
                : 'admin.organization_settings_saved'),
        ];
        return $response->withStatus(303)->withHeader('Location', '/admin/settings')->withHeader('Cache-Control', 'no-store, private');
    }

    /** @return array{id:int,display_name:string} */
    private function requireSuperAdmin(): array
    {
        $userId = (int) ($_SESSION['user_id'] ?? 0);
        $actor = $this->authorization->require($userId, self::RESOURCE, 'view');
        if (!$this->authorizer->isSuperAdmin($userId)) {
            throw new AccessDeniedException('Only the Super Administrator may change organization printout identity.');
        }
        return $actor;
    }

    /**
     * @param array<string,string> $formInput
     * @param array<string,string> $errors
     * @param ?array{tone:string,message:string} $flash
     */
    private function render(
        ResponseInterface $response,
        array $actor,
        array $formInput,
        array $errors,
        ?array $flash,
        int $status,
    ): ResponseInterface {
        $assetUrl = fn (string $path): string => htmlspecialchars(
            AssetUrl::versioned($path, $this->projectRoot . '/public'),
            ENT_QUOTES | ENT_SUBSTITUTE,
            'UTF-8',
        );
        $actorDisplay = trim((string) $actor['display_name']) ?: Translator::text('admin.default_admin_name');
        $initials = '';
        foreach (preg_split('/\s+/u', $actorDisplay, -1, PREG_SPLIT_NO_EMPTY) ?: [] as $part) {
            $initials .= mb_strtoupper(mb_substr($part, 0, 1, 'UTF-8'), 'UTF-8');
            if (mb_strlen($initials, 'UTF-8') >= 2) {
                break;
            }
        }
        if ($initials === '') {
            $initials = 'SA';
        }
        $csrfToken = $this->sessions->csrfToken();
        $canViewOverview = $this->authorizer->allows((int) $actor['id'], self::RESOURCE, 'view');
        $canViewAccounts = $this->authorizer->allows((int) $actor['id'], 'platform:identity:accounts', 'view');
        $canViewRoles = $this->authorizer->allows((int) $actor['id'], 'platform:identity:roles', 'view');
        $canManageSystemSettings = true;
        $pageTitle = Translator::text('admin.organization_settings_title');
        $pageDescription = Translator::text('admin.organization_settings_desc');
        $activeNav = 'settings';
        $iconSprite = $assetUrl('/assets/icons/system.svg');
        $overviewStylesheet = $assetUrl('/assets/css/admin-overview.css');
        $extraStylesheet = null;
        $i18nStylesheet = $assetUrl('/assets/css/i18n.css');
        $breadcrumbs = [
            ['label' => Translator::text('common.brand_admin'), 'href' => '/admin/overview'],
            ['label' => Translator::text('admin.organization_settings_title'), 'href' => null],
        ];
        $e = static fn (mixed $value): string => htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $html = '';
        ob_start();
        try {
            require $this->projectRoot . '/resources/views/layouts/admin-shell-start.php';
            require $this->projectRoot . '/resources/views/platform/organization-settings.php';
            $html = (string) ob_get_clean();
        } catch (Throwable $error) {
            ob_end_clean();
            throw $error;
        }
        $response->getBody()->write($html);
        return $response
            ->withStatus($status)
            ->withHeader('Content-Type', 'text/html; charset=utf-8')
            ->withHeader('Cache-Control', 'no-store, private');
    }

    /** @param array<string,mixed> $body @return array<string,string> */
    private function normalizePostedInput(array $body): array
    {
        $input = [];
        foreach (DepartmentSettingsCatalog::organizationIdentityKeys() as $key) {
            $field = DepartmentSettingsCatalog::DEFINITIONS[$key]['field'];
            if (array_key_exists($field, $body)) {
                $input[$field] = is_scalar($body[$field]) ? (string) $body[$field] : '';
            }
        }
        return $input;
    }
}
