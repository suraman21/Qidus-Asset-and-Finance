<?php

declare(strict_types=1);

namespace App\Platform\Monitoring\Presentation\Web;

use App\Core\Http\AssetUrl;
use App\Platform\Access\AuthorizationGuard;
use App\Platform\Access\CasbinAuthorizer;
use App\Platform\Identity\Authentication\SessionManager;
use App\Platform\Monitoring\Application\SystemOverviewReadModel;
use App\Platform\Monitoring\Application\SystemOverviewSnapshot;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Throwable;

final class SystemOverviewController
{
    private const RESOURCE = 'platform:system:overview';
    private const ACCOUNTS_RESOURCE = 'platform:identity:accounts';

    public function __construct(
        private readonly SessionManager $sessions,
        private readonly AuthorizationGuard $authorization,
        private readonly CasbinAuthorizer $authorizer,
        private readonly SystemOverviewReadModel $readModel,
    ) {
    }

    public function index(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        $actor = $this->authorization->require((int)($_SESSION['user_id'] ?? 0), self::RESOURCE, 'view');
        $httpsActive = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
        $snapshot = $this->readModel->collect($httpsActive);
        $actorName = (string)($actor['display_name'] ?? 'Administrator');
        $actorId = (int)$actor['id'];
        $canViewAccounts = $this->authorizer->allows($actorId, self::ACCOUNTS_RESOURCE, 'view');
        $canViewRoles = $this->authorizer->allows($actorId, 'platform:identity:roles', 'view');
        $html = self::renderHtml(
            $snapshot,
            $actorName,
            $this->sessions->csrfToken(),
            $canViewAccounts,
            dirname(__DIR__, 5) . '/public',
            $canViewRoles,
            $this->authorizer->isSuperAdmin($actorId),
        );
        $response->getBody()->write($html);
        return $response
            ->withHeader('Content-Type', 'text/html; charset=utf-8')
            ->withHeader('Cache-Control', 'no-store, private');
    }

    public static function renderHtml(
        SystemOverviewSnapshot $snapshot,
        string $actorName,
        string $csrfToken,
        bool $canViewAccounts,
        string $assetRoot,
        bool $canViewRoles = false,
        bool $canManageSystemSettings = false,
    ): string {
        $assetUrl = static fn(string $path): string => htmlspecialchars(
            AssetUrl::versioned($path, $assetRoot),
            ENT_QUOTES | ENT_SUBSTITUTE,
            'UTF-8',
        );
        $iconSprite = $assetUrl('/assets/icons/system.svg');
        $stylesheet = $assetUrl('/assets/css/admin-overview.css');
        $i18nStylesheet = $assetUrl('/assets/css/i18n.css');
        ob_start();
        try {
            require dirname(__DIR__, 5) . '/resources/views/platform/overview.php';
            return (string)ob_get_clean();
        } catch (Throwable $error) {
            ob_end_clean();
            throw $error;
        }
    }
}
