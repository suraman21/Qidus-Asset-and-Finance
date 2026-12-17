<?php

declare(strict_types=1);

namespace App\Modules\Assets\Presentation\Web;

use App\Core\Http\AssetUrl;
use App\Core\Security\AccessDeniedException;
use App\Modules\Assets\Application\DTOs\AssetDashboardSnapshot;
use App\Modules\Assets\Infrastructure\Persistence\AssetDashboardReadModel;
use App\Platform\Access\AuthorizationGuard;
use App\Platform\Access\CasbinAuthorizer;
use App\Platform\I18n\Translator;
use App\Platform\Identity\Authentication\SessionManager;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Throwable;

/**
 * Dedicated Asset & Inventory department dashboard controller (A-01).
 * Strictly isolated from System Administration and Finance workspaces.
 */
final class AssetDashboardController
{
    public const RESOURCE = 'assets:dashboard';
    private const SA_OVERVIEW_RESOURCE = 'platform:system:overview';

    public function __construct(
        private readonly SessionManager $sessions,
        private readonly AuthorizationGuard $authorization,
        private readonly CasbinAuthorizer $authorizer,
        private readonly AssetDashboardReadModel $readModel,
    ) {
    }

    public function index(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        $actor = $this->authorization->require((int)($_SESSION['user_id'] ?? 0), self::RESOURCE, 'view');
        $actorId = (int)($actor['id'] ?? 0);

        // Defense in depth: technical Super Administrator accounts never view department records.
        if ($this->authorizer->allows($actorId, self::SA_OVERVIEW_RESOURCE, 'view')) {
            throw new AccessDeniedException('Technical administrator accounts cannot access department dashboards.');
        }

        $query = $request->getQueryParams();
        $period = is_string($query['period'] ?? null) ? $query['period'] : null;
        $snapshot = $this->readModel->collect($period);
        $actorName = (string)($actor['display_name'] ?? 'Asset Manager');

        $html = self::renderHtml(
            $snapshot,
            $actorName,
            $this->sessions->csrfToken(),
            dirname(__DIR__, 5) . '/public',
        );
        $response->getBody()->write($html);
        return $response
            ->withHeader('Content-Type', 'text/html; charset=utf-8')
            ->withHeader('Cache-Control', 'no-store, private');
    }

    public static function renderHtml(
        AssetDashboardSnapshot $snapshot,
        string $actorName,
        string $csrfToken,
        string $assetRoot,
        string $roleLabel = 'Asset Manager',
    ): string {
        $assetUrl = static fn(string $path): string => htmlspecialchars(
            AssetUrl::versioned($path, $assetRoot),
            ENT_QUOTES | ENT_SUBSTITUTE,
            'UTF-8',
        );
        $iconSprite = $assetUrl('/assets/icons/system.svg');
        $stylesheet = $assetUrl('/assets/css/asset-dashboard.css');
        $i18nStylesheet = $assetUrl('/assets/css/i18n.css');
        if ($roleLabel === 'Asset Manager') {
            $roleLabel = Translator::text('assets.role_asset_manager');
        }
        ob_start();
        try {
            require dirname(__DIR__, 5) . '/resources/views/assets/dashboard.php';
            return (string)ob_get_clean();
        } catch (Throwable $error) {
            ob_end_clean();
            throw $error;
        }
    }
}
