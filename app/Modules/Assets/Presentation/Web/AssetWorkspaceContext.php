<?php

declare(strict_types=1);

namespace App\Modules\Assets\Presentation\Web;

use App\Core\Http\AssetUrl;
use App\Core\Security\AccessDeniedException;
use App\Platform\Access\AuthorizationGuard;
use App\Platform\Access\CasbinAuthorizer;
use App\Platform\Calendar\EthiopianCalendar;
use App\Platform\I18n\Translator;
use App\Platform\Identity\Authentication\SessionManager;
use PDO;
use Psr\Http\Message\ResponseInterface;
use Throwable;

/**
 * Shared authorization, strict department isolation, CSRF, flash messaging,
 * and shell-rendering helper for all Asset & Inventory department controllers.
 */
final class AssetWorkspaceContext
{
    private const string SA_OVERVIEW_RESOURCE = 'platform:system:overview';
    private const string FLASH_KEY = '_qidus_asset_flash';
    private const string CSP_DATEPICKER = "default-src 'self'; base-uri 'self'; form-action 'self'; frame-ancestors 'none'; object-src 'none'; script-src 'self'; style-src 'self'";

    public function __construct(
        private readonly PDO $pdo,
        private readonly SessionManager $sessions,
        private readonly AuthorizationGuard $authorization,
        private readonly CasbinAuthorizer $authorizer,
    ) {
    }

    /**
     * Authorizes the signed-in user for ($resource, $action) and blocks Super Administrators.
     *
     * @return array{id:int, display_name:string}
     */
    public function requireAccess(string $resource, string $action): array
    {
        $actor = $this->authorization->require((int) ($_SESSION['user_id'] ?? 0), $resource, $action);
        $actorId = (int) ($actor['id'] ?? 0);

        if ($this->isTechnicalAccount($actorId)) {
            throw new AccessDeniedException('Technical administrator accounts cannot access department records.');
        }

        return [
            'id' => $actorId,
            'display_name' => (string) ($actor['display_name'] ?? 'Asset Manager'),
        ];
    }

    /**
     * Revalidates the signed-in user and blocks technical/Super Admin accounts without
     * requiring a single named Casbin permission (used by multi-permission hubs such as
     * `/asset/reports`, which then enforces per-report module permissions).
     *
     * @return array{id:int, display_name:string}
     */
    public function requireBusinessUser(): array
    {
        $userId = (int) ($_SESSION['user_id'] ?? 0);
        $user = $userId > 0 ? $this->sessions->currentUser($this->pdo) : null;
        if ($user === null || (int) $user['id'] !== $userId) {
            throw new AccessDeniedException('Authentication required.');
        }

        if ($this->isTechnicalAccount($userId)) {
            throw new AccessDeniedException('Technical administrator accounts cannot access department records.');
        }

        return [
            'id' => $userId,
            'display_name' => (string) ($user['display_name'] ?? 'Asset Manager'),
        ];
    }

    public function allows(int $actorId, string $resource, string $action): bool
    {
        if ($this->isTechnicalAccount($actorId)) {
            return false;
        }
        return $this->authorizer->allows($actorId, $resource, $action);
    }

    public function isTechnicalAccount(int $actorId): bool
    {
        return $this->authorizer->isSuperAdmin($actorId)
            || $this->authorizer->allows($actorId, self::SA_OVERVIEW_RESOURCE, 'view');
    }

    /**
     * Returns true when the caller may open the unified `/asset/approvals` inbox —
     * either via `assets:approvals:view` or by holding a module approval decision right.
     *
     * @param callable(string, string): bool $allows
     */
    public static function canAccessApprovals(callable $allows): bool
    {
        return $allows('assets:approvals', 'view')
            || $allows('inventory:adjustments', 'approve')
            || $allows('inventory:stocktakes', 'approve')
            || $allows('procurement:requests', 'approve');
    }

    /**
     * Counts pending approval items visible to the caller across Fixed Assets (which
     * includes mirrored Purchase Requests), Inventory adjustments, Inventory stocktakes,
     * and any unmirrored submitted Purchase Requests without double-counting.
     *
     * @param callable(string, string): bool $allows
     */
    public static function unifiedPendingApprovalsCount(PDO $pdo, callable $allows): int
    {
        if (!self::canAccessApprovals($allows)) {
            return 0;
        }
        try {
            $total = 0;
            $hasAssetMirror = $allows('assets:approvals', 'view') && self::hasTable($pdo, 'asset_requests');
            if ($hasAssetMirror) {
                $total += (int) $pdo->query("SELECT COUNT(*) FROM asset_requests WHERE status = 'pending'")->fetchColumn();
            }
            if (($allows('inventory:adjustments', 'view') || $allows('inventory:adjustments', 'approve')) && self::hasTable($pdo, 'inventory_adjustments')) {
                $total += (int) $pdo->query("SELECT COUNT(*) FROM inventory_adjustments WHERE status = 'pending'")->fetchColumn();
            }
            if (($allows('inventory:stocktakes', 'view') || $allows('inventory:stocktakes', 'approve')) && self::hasTable($pdo, 'inventory_stocktakes')) {
                $total += (int) $pdo->query("SELECT COUNT(*) FROM inventory_stocktakes WHERE status = 'submitted'")->fetchColumn();
            }
            if ($allows('procurement:requests', 'approve') && self::hasTable($pdo, 'procurement_requests')) {
                if ($hasAssetMirror) {
                    $total += (int) $pdo->query(
                        "SELECT COUNT(*) FROM procurement_requests pr
                          WHERE pr.status = 'submitted'
                            AND NOT EXISTS (
                                SELECT 1 FROM asset_requests ar
                                 WHERE ar.request_type = 'purchase'
                                   AND ar.reference_code = pr.request_number
                                   AND ar.status = 'pending'
                            )"
                    )->fetchColumn();
                } else {
                    $total += (int) $pdo->query("SELECT COUNT(*) FROM procurement_requests WHERE status = 'submitted'")->fetchColumn();
                }
            }
            return $total;
        } catch (Throwable) {
            return 0;
        }
    }

    private static function hasTable(PDO $pdo, string $table): bool
    {
        $stmt = $pdo->prepare(
            'SELECT 1 FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :t LIMIT 1'
        );
        $stmt->execute([':t' => $table]);
        return $stmt->fetchColumn() !== false;
    }

    /** @return array<string, bool> */
    public function navPermissions(int $actorId): array
    {
        $allows = fn (string $res, string $act): bool => $this->allows($actorId, $res, $act);
        $invItems = $allows('inventory:items', 'view');
        $invMovements = $allows('inventory:movements', 'view');
        $invAdjustments = $allows('inventory:adjustments', 'view');
        $invStocktakes = $allows('inventory:stocktakes', 'view');
        $procRequests = $allows('procurement:requests', 'view');
        $procOrders = $allows('procurement:orders', 'view');
        $procReceipts = $allows('procurement:receipts', 'view');
        $procSuppliers = $allows('procurement:suppliers', 'view');
        $regView = $allows('assets:register', 'view');
        $locView = $allows('assets:locations', 'view');
        $appView = $allows('assets:approvals', 'view');
        $assetReports = $regView || $locView || $appView;
        $anyReports = $assetReports || $invItems || $procRequests || $procOrders || $procReceipts;
        return [
            'dashboard' => $allows('assets:dashboard', 'view'),
            'register' => $regView,
            'register_create' => $allows('assets:register', 'create'),
            'categories' => $allows('assets:categories', 'view'),
            'custody' => $allows('assets:custody', 'view'),
            'maintenance' => $allows('assets:maintenance', 'view'),
            'inventory' => $invItems || $invMovements || $invAdjustments || $invStocktakes,
            'inventory_items' => $invItems,
            'inventory_movements' => $invMovements,
            'inventory_adjustments' => $invAdjustments,
            'inventory_stocktakes' => $invStocktakes,
            'procurement' => $procRequests || $procOrders || $procReceipts || $procSuppliers,
            'procurement_requests' => $procRequests,
            'procurement_requests_create' => $allows('procurement:requests', 'create'),
            'procurement_orders' => $procOrders,
            'procurement_receipts' => $procReceipts,
            'procurement_suppliers' => $procSuppliers,
            'locations' => $locView,
            'asset_reports' => $assetReports,
            'approvals' => self::canAccessApprovals($allows),
            'reports' => $anyReports,
            'audit' => $allows('assets:audit', 'view'),
            'documents' => $allows('documents:files', 'view'),
            'numbering' => $allows('assets:numbering', 'view'),
            'settings' => $allows('assets:settings', 'view'),
        ];
    }

    public function roleLabelFor(int $actorId): string
    {
        $roles = $this->authorizer->rolesForUser($actorId);
        if ($roles === []) {
            return Translator::text('assets.role_asset_manager');
        }
        $labels = [];
        foreach ($roles as $role) {
            $key = 'admin.role_name_' . $role;
            $translated = Translator::text($key);
            $labels[] = ($translated !== $key && $translated !== $role) ? $translated : ucwords(str_replace('_', ' ', $role));
        }
        return implode(', ', $labels);
    }

    public function validCsrf(mixed $token): bool
    {
        return $this->sessions->validCsrf($token);
    }

    public function csrfToken(): string
    {
        return $this->sessions->csrfToken();
    }

    public function flash(string $tone, string $message): void
    {
        $_SESSION[self::FLASH_KEY] = ['tone' => $tone, 'message' => $message];
    }

    /** @return ?array{tone:string, message:string} */
    public function pullFlash(): ?array
    {
        $value = $_SESSION[self::FLASH_KEY] ?? null;
        unset($_SESSION[self::FLASH_KEY]);
        if (is_array($value) && is_string($value['tone'] ?? null) && is_string($value['message'] ?? null)) {
            return ['tone' => $value['tone'], 'message' => $value['message']];
        }
        return null;
    }

    public function redirect(ResponseInterface $response, string $location): ResponseInterface
    {
        return $response
            ->withStatus(303)
            ->withHeader('Location', $location)
            ->withHeader('Cache-Control', 'no-store, private');
    }

    public function pendingApprovalsCount(?int $actorId = null): int
    {
        $uid = $actorId ?? (int) ($_SESSION['user_id'] ?? 0);
        if ($uid > 0) {
            return self::unifiedPendingApprovalsCount(
                $this->pdo,
                fn (string $res, string $act): bool => $this->allows($uid, $res, $act),
            );
        }
        try {
            return (int) $this->pdo->query("SELECT COUNT(*) FROM asset_requests WHERE status = 'pending'")->fetchColumn();
        } catch (Throwable) {
            return 0;
        }
    }

    /**
     * @param array<string, mixed> $vars
     * @param list<array{label:string, href:?string}> $breadcrumbs
     */
    public function renderView(
        ResponseInterface $response,
        string $viewFile,
        string $actorDisplay,
        string $activeNav,
        string $pageTitle,
        string $pageDescription,
        array $breadcrumbs,
        array $vars = [],
        int $status = 200,
        bool $useShell = true,
        bool $includeDatepickerJs = false,
    ): ResponseInterface {
        $projectRoot = dirname(__DIR__, 5);
        $assetRoot = $projectRoot . '/public';
        $assetUrl = static fn (string $path): string => htmlspecialchars(
            AssetUrl::versioned($path, $assetRoot),
            ENT_QUOTES | ENT_SUBSTITUTE,
            'UTF-8',
        );
        $e = static fn (mixed $v): string => htmlspecialchars((string) $v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

        $iconSprite = $assetUrl('/assets/icons/system.svg');
        $stylesheet = $assetUrl('/assets/css/asset-dashboard.css');
        $extraStylesheet = $assetUrl('/assets/css/asset-pages.css');
        $i18nStylesheet = $assetUrl('/assets/css/i18n.css');
        $datepickerStylesheet = $includeDatepickerJs ? $assetUrl('/assets/css/ethiopian-datepicker.css') : null;
        $datepickerScript = $includeDatepickerJs ? $assetUrl('/assets/js/ethiopian-datepicker.js') : null;
        $csrfToken = $this->csrfToken();
        $sessionActorId = (int) ($_SESSION['user_id'] ?? 0);
        $navPerms = ($useShell && $sessionActorId > 0) ? $this->navPermissions($sessionActorId) : null;
        $roleLabel = $sessionActorId > 0 ? $this->roleLabelFor($sessionActorId) : Translator::text('assets.role_asset_manager');
        $initials = self::initials($actorDisplay);
        $todayEc = EthiopianCalendar::today();
        $fiscalYearLabel = $todayEc->year . ' ' . Translator::text('common.era');
        $pendingApprovalsCount = ($useShell && ($navPerms === null || !empty($navPerms['approvals'])))
            ? $this->pendingApprovalsCount()
            : 0;
        $flash = $this->pullFlash();
        $footerLeft = Translator::text('assets.footer_left_default', ['fy' => $fiscalYearLabel]);
        $footerRight = Translator::text('assets.footer_right_default');

        extract($vars, EXTR_SKIP);

        ob_start();
        try {
            if ($useShell) {
                require $projectRoot . '/resources/views/layouts/asset-shell-start.php';
            }
            require $projectRoot . '/resources/views/' . ltrim($viewFile, '/');
            if ($useShell) {
                require $projectRoot . '/resources/views/layouts/asset-shell-end.php';
            }
            $html = (string) ob_get_clean();
        } catch (Throwable $error) {
            ob_end_clean();
            throw $error;
        }

        $response->getBody()->write($html);
        $out = $response
            ->withStatus($status)
            ->withHeader('Content-Type', 'text/html; charset=utf-8')
            ->withHeader('Cache-Control', 'no-store, private');
        if ($includeDatepickerJs) {
            $out = $out->withHeader('Content-Security-Policy', self::CSP_DATEPICKER);
        }
        return $out;
    }

    public static function initials(string $name): string
    {
        $parts = preg_split('/\s+/u', trim($name), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        if ($parts === []) {
            return 'AM';
        }
        $first = mb_strtoupper(mb_substr($parts[0], 0, 1, 'UTF-8'), 'UTF-8');
        $second = count($parts) > 1
            ? mb_strtoupper(mb_substr($parts[count($parts) - 1], 0, 1, 'UTF-8'), 'UTF-8')
            : mb_strtoupper(mb_substr($parts[0], 1, 1, 'UTF-8'), 'UTF-8');
        return $first . ($second !== '' ? $second : '');
    }

    /** @param array<string, mixed> $params */
    public static function queryString(array $params): string
    {
        $filtered = [];
        foreach ($params as $k => $v) {
            if ($v !== null && $v !== '' && $v !== 0 && $v !== '0') {
                $filtered[$k] = (string) $v;
            }
        }
        return $filtered === [] ? '' : '?' . http_build_query($filtered);
    }
}
