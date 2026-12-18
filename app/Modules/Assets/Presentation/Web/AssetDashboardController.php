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
use App\Platform\Settings\Infrastructure\PlatformSettingsRepository;
use PDO;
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
        private readonly ?PDO $pdo = null,
        private readonly ?PlatformSettingsRepository $settings = null,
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

        $allows = fn (string $res, string $act): bool => $this->authorizer->allows($actorId, $res, $act);
        $canInvItems = $allows('inventory:items', 'view');
        $canInvAdj = $allows('inventory:adjustments', 'view') || $allows('inventory:adjustments', 'approve');
        $canInvStk = $allows('inventory:stocktakes', 'view') || $allows('inventory:stocktakes', 'approve');
        $lowStockEnabled = $this->settings !== null ? $this->settings->load()->lowStockAlertEnabled() : true;

        $query = $request->getQueryParams();
        $period = is_string($query['period'] ?? null) ? $query['period'] : null;
        $snapshot = $this->readModel->collect($period, null, [
            'include_inventory_adjustments' => $canInvAdj,
            'include_inventory_stocktakes' => $canInvStk,
            'include_low_stock' => $canInvItems && $lowStockEnabled,
        ]);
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
        $invMovements = $allows('inventory:movements', 'view');
        $invAdjustmentsView = $allows('inventory:adjustments', 'view');
        $invStocktakesView = $allows('inventory:stocktakes', 'view');
        $procRequests = $allows('procurement:requests', 'view');
        $procOrders = $allows('procurement:orders', 'view');
        $procReceipts = $allows('procurement:receipts', 'view');
        $procSuppliers = $allows('procurement:suppliers', 'view');
        $regView = $allows('assets:register', 'view');
        $locView = $allows('assets:locations', 'view');
        $appView = $allows('assets:approvals', 'view');
        $assetReports = $regView || $locView || $appView;
        $navPerms = [
            'dashboard' => true,
            'register' => $regView,
            'register_create' => $allows('assets:register', 'create'),
            'categories' => $allows('assets:categories', 'view'),
            'custody' => $allows('assets:custody', 'view'),
            'maintenance' => $allows('assets:maintenance', 'view'),
            'inventory' => $canInvItems || $invMovements || $invAdjustmentsView || $invStocktakesView,
            'inventory_items' => $canInvItems,
            'inventory_movements' => $invMovements,
            'inventory_adjustments' => $invAdjustmentsView,
            'inventory_stocktakes' => $invStocktakesView,
            'procurement' => $procRequests || $procOrders || $procReceipts || $procSuppliers,
            'procurement_requests' => $procRequests,
            'procurement_requests_create' => $allows('procurement:requests', 'create'),
            'procurement_orders' => $procOrders,
            'procurement_receipts' => $procReceipts,
            'procurement_suppliers' => $procSuppliers,
            'locations' => $locView,
            'asset_reports' => $assetReports,
            'approvals' => $appView
                || $allows('inventory:adjustments', 'approve')
                || $allows('inventory:stocktakes', 'approve')
                || $allows('procurement:requests', 'approve'),
            'reports' => $assetReports || $canInvItems || $procRequests || $procOrders || $procReceipts,
            'audit' => $allows('assets:audit', 'view'),
            'documents' => $allows('documents:files', 'view'),
            'numbering' => $allows('assets:numbering', 'view'),
            'settings' => $allows('assets:settings', 'view'),
        ];

        $pendingBadge = ($this->pdo !== null && class_exists(AssetWorkspaceContext::class))
            ? AssetWorkspaceContext::unifiedPendingApprovalsCount($this->pdo, $allows)
            : ($navPerms['approvals'] ? ($snapshot->awaitingCount + $snapshot->pendingInventoryCount) : 0);

        $html = self::renderHtml(
            $snapshot,
            $actorName,
            $this->sessions->csrfToken(),
            dirname(__DIR__, 5) . '/public',
            $roleLabel,
            $navPerms,
            $pendingBadge,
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
        ?int $pendingApprovalsBadge = null,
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
