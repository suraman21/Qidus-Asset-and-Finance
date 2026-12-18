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
        if ($this->authorizer->isSuperAdmin($actorId) || $this->authorizer->allows($actorId, self::SA_OVERVIEW_RESOURCE, 'view')) {
            throw new AccessDeniedException('Technical administrator accounts cannot access department dashboards.');
        }

        $query = $request->getQueryParams();
        $period = is_string($query['period'] ?? null) ? $query['period'] : null;
        $snapshot = $this->readModel->collect($period);
        $actorName = (string)($actor['display_name'] ?? 'Asset Manager');

        $roles = $this->authorizer->rolesForUser($actorId);
        $roleLabel = Translator::text('assets.role_asset_manager');
        if ($roles !== []) {
            $roleLabel = implode(', ', array_map(static function (string $role): string {
                $key = 'admin.role_name_' . $role;
                $translated = Translator::text($key);
                return ($translated !== $key && $translated !== $role) ? $translated : ucwords(str_replace('_', ' ', $role));
            }, $roles));
        }
        $navPerms = [
            'dashboard' => true,
            'register' => $this->authorizer->allows($actorId, 'assets:register', 'view'),
            'register_create' => $this->authorizer->allows($actorId, 'assets:register', 'create'),
            'categories' => $this->authorizer->allows($actorId, 'assets:categories', 'view'),
            'custody' => $this->authorizer->allows($actorId, 'assets:custody', 'view'),
            'maintenance' => $this->authorizer->allows($actorId, 'assets:maintenance', 'view'),
            'inventory' => $this->authorizer->allows($actorId, 'inventory:items', 'view')
                || $this->authorizer->allows($actorId, 'inventory:movements', 'view')
                || $this->authorizer->allows($actorId, 'inventory:adjustments', 'view')
                || $this->authorizer->allows($actorId, 'inventory:stocktakes', 'view'),
            'inventory_items' => $this->authorizer->allows($actorId, 'inventory:items', 'view'),
            'inventory_movements' => $this->authorizer->allows($actorId, 'inventory:movements', 'view'),
            'inventory_adjustments' => $this->authorizer->allows($actorId, 'inventory:adjustments', 'view'),
            'inventory_stocktakes' => $this->authorizer->allows($actorId, 'inventory:stocktakes', 'view'),
            'procurement' => $this->authorizer->allows($actorId, 'procurement:requests', 'view')
                || $this->authorizer->allows($actorId, 'procurement:orders', 'view')
                || $this->authorizer->allows($actorId, 'procurement:receipts', 'view')
                || $this->authorizer->allows($actorId, 'procurement:suppliers', 'view'),
            'procurement_requests' => $this->authorizer->allows($actorId, 'procurement:requests', 'view'),
            'procurement_orders' => $this->authorizer->allows($actorId, 'procurement:orders', 'view'),
            'procurement_receipts' => $this->authorizer->allows($actorId, 'procurement:receipts', 'view'),
            'procurement_suppliers' => $this->authorizer->allows($actorId, 'procurement:suppliers', 'view'),
            'locations' => $this->authorizer->allows($actorId, 'assets:locations', 'view'),
            'asset_reports' => $this->authorizer->allows($actorId, 'assets:register', 'view')
                || $this->authorizer->allows($actorId, 'assets:locations', 'view')
                || $this->authorizer->allows($actorId, 'assets:approvals', 'view'),
            'approvals' => $this->authorizer->allows($actorId, 'assets:approvals', 'view'),
            'reports' => $this->authorizer->allows($actorId, 'assets:register', 'view')
                || $this->authorizer->allows($actorId, 'assets:locations', 'view')
                || $this->authorizer->allows($actorId, 'assets:approvals', 'view')
                || $this->authorizer->allows($actorId, 'inventory:items', 'view')
                || $this->authorizer->allows($actorId, 'procurement:requests', 'view')
                || $this->authorizer->allows($actorId, 'procurement:orders', 'view')
                || $this->authorizer->allows($actorId, 'procurement:receipts', 'view'),
            'audit' => $this->authorizer->allows($actorId, 'assets:audit', 'view'),
            'documents' => $this->authorizer->allows($actorId, 'documents:files', 'view'),
            'numbering' => $this->authorizer->allows($actorId, 'assets:numbering', 'view'),
        ];

        $html = self::renderHtml(
            $snapshot,
            $actorName,
            $this->sessions->csrfToken(),
            dirname(__DIR__, 5) . '/public',
            $roleLabel,
            $navPerms,
        );
        $response->getBody()->write($html);
        return $response
            ->withHeader('Content-Type', 'text/html; charset=utf-8')
            ->withHeader('Cache-Control', 'no-store, private');
    }

    /** @param ?array<string, bool> $navPerms */
    public static function renderHtml(
        AssetDashboardSnapshot $snapshot,
        string $actorName,
        string $csrfToken,
        string $assetRoot,
        string $roleLabel = 'Asset Manager',
        ?array $navPerms = null,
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
