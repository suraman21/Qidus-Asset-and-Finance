<?php

declare(strict_types=1);

use App\Core\Config\Settings;
use App\Core\Database\PdoFactory;
use App\Core\Errors\ErrorPage;
use App\Core\Security\AccessDeniedException;
use App\Modules\Assets\Infrastructure\Persistence\AssetDashboardReadModel;
use App\Modules\Assets\Presentation\Web\AssetDashboardController;
use App\Platform\Access\AuthorizationGuard;
use App\Platform\Access\CasbinAuthorizer;
use App\Platform\Access\PlatformPolicyUpgrader;
use App\Platform\Access\WorkspaceHomeResolver;
use App\Platform\Audit\SecurityAuditWriter;
use App\Platform\I18n\Locale;
use App\Platform\I18n\Translator;
use App\Platform\Identity\AccountManagementService;
use App\Platform\Identity\Authentication\LoginThrottle;
use App\Platform\Identity\Authentication\SessionManager;
use App\Platform\Identity\Presentation\Web\InstallerController;
use App\Platform\Identity\Presentation\Web\LoginController;
use App\Platform\Identity\Presentation\Web\UserManagementController;
use App\Platform\Monitoring\Application\SystemOverviewReadModel;
use App\Platform\Monitoring\Presentation\Web\SystemOverviewController;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Slim\Exception\HttpMethodNotAllowedException;
use Slim\Exception\HttpNotFoundException;
use Slim\Factory\AppFactory;
use Slim\Psr7\Response;

$projectRoot = dirname(__DIR__);
$newErrorCode = static function (string $category): string {
    try {
        $token = strtoupper(bin2hex(random_bytes(8)));
    } catch (Throwable) {
        $token = strtoupper(substr(hash('sha256', uniqid('', true)), 0, 16));
    }
    return 'QIDUS-' . strtoupper($category) . '-' . $token;
};

// Require these dependency-free error/asset/i18n helpers directly so stale Composer
// class maps cannot break error rendering after a source-only deployment.
try {
    require_once $projectRoot . '/app/Core/Http/AssetUrl.php';
    require_once $projectRoot . '/app/Platform/I18n/Locale.php';
    require_once $projectRoot . '/app/Platform/I18n/Translator.php';
    require_once $projectRoot . '/app/Core/Errors/ErrorPage.php';
    require_once $projectRoot . '/app/Platform/Access/PermissionCatalog.php';
    Locale::set(Locale::detectFromGlobals());
} catch (Throwable $error) {
    $referenceCode = $newErrorCode('DEP');
    error_log('QIDUS startup failure ' . json_encode([
        'reference' => $referenceCode,
        'reason' => 'error_support_files_unavailable',
        'exception' => get_class($error),
        'file' => basename($error->getFile()),
        'line' => $error->getLine(),
    ], JSON_INVALID_UTF8_SUBSTITUTE | JSON_UNESCAPED_SLASHES));
    http_response_code(503);
    header('Content-Type: text/html; charset=utf-8');
    header('Cache-Control: no-store, private');
    header('X-Error-Code: ' . $referenceCode);
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: DENY');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header("Content-Security-Policy: default-src 'none'; base-uri 'none'; form-action 'none'; frame-ancestors 'none'; script-src 'none'; style-src 'none'");
    echo '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Qidus temporarily unavailable</title></head><body><main><h1>Qidus is temporarily unavailable</h1><p>The application release is incomplete. Please contact your system administrator.</p><p>Reference code: <code>' . htmlspecialchars($referenceCode, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '</code></p><p><a href="/">Try again</a></p></main></body></html>';
    exit;
}

$securityHeaders = static function (): void {
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: DENY');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header('Permissions-Policy: camera=(), microphone=(), geolocation=()');
    header('X-Robots-Tag: noindex, nofollow');
    header("Content-Security-Policy: default-src 'self'; base-uri 'self'; form-action 'self'; frame-ancestors 'none'; object-src 'none'; script-src 'none'; style-src 'self'");
    if (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') {
        header('Strict-Transport-Security: max-age=15552000');
    }
};

$logFailure = static function (string $referenceCode, Throwable $error, string $method = 'GET', string $path = '/') use ($projectRoot): void {
    $safeMessage = preg_replace('/[\r\n\t]+/', ' ', $error->getMessage()) ?? 'unavailable';
    $record = [
        'reference' => $referenceCode,
        'exception' => get_class($error),
        'message' => substr($safeMessage, 0, 500),
        'file' => basename($error->getFile()),
        'line' => $error->getLine(),
        'method' => $method,
        'path' => $path,
    ];
    error_log('QIDUS application failure ' . json_encode($record, JSON_INVALID_UTF8_SUBSTITUTE | JSON_UNESCAPED_SLASHES));
    if (class_exists(\Monolog\Logger::class) && is_file($projectRoot . '/app/Platform/Logging/AppLogger.php')) {
        require_once $projectRoot . '/app/Platform/Logging/AppLogger.php';
        (new \App\Platform\Logging\AppLogger($projectRoot . '/storage/logs/app.log'))->error('application.failure', $record);
    }
};

$emitStartupError = static function (
    int $status,
    string $referenceCode,
    string $title,
    string $message,
    ?string $actionUrl,
    ?string $actionLabel,
    ?string $helpText = null,
) use ($securityHeaders): never {
    http_response_code($status);
    header('Content-Type: text/html; charset=utf-8');
    header('Cache-Control: no-store, private');
    if ($status === 503) {
        header('Retry-After: 60');
    }
    header('X-Error-Code: ' . $referenceCode);
    $securityHeaders();
    echo ErrorPage::html($referenceCode, $title, $message, $actionUrl, $actionLabel, $helpText);
    exit;
};

$logStartupFailure = static function (string $referenceCode, string $reason): void {
    error_log('QIDUS startup failure ' . json_encode([
        'reference' => $referenceCode,
        'reason' => $reason,
        'path' => parse_url((string)($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH) ?: '/',
    ], JSON_INVALID_UTF8_SUBSTITUTE | JSON_UNESCAPED_SLASHES));
};

$autoload = $projectRoot . '/vendor/autoload.php';
if (!is_file($autoload)) {
    $referenceCode = $newErrorCode('DEP');
    $logStartupFailure($referenceCode, 'composer_autoload_missing');
    $emitStartupError(
        503,
        $referenceCode,
        Translator::text('errors.dep_missing_title'),
        Translator::text('errors.dep_missing_msg'),
        '/',
        Translator::text('errors.try_again'),
        Translator::text('errors.dep_missing_help'),
    );
}
try {
    require $autoload;
} catch (Throwable $error) {
    $referenceCode = $newErrorCode('DEP');
    $logFailure($referenceCode, $error);
    $emitStartupError(503, $referenceCode, Translator::text('errors.dep_load_title'), Translator::text('errors.dep_load_msg'), '/', Translator::text('errors.try_again'));
}

try {
    $settings = Settings::fromEnvironment();
    $isHttps = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
    if ($settings->isProduction() && !$isHttps) {
        $referenceCode = $newErrorCode('SEC');
        $logStartupFailure($referenceCode, 'https_required');
        $emitStartupError(
            400,
            $referenceCode,
            Translator::text('errors.https_title'),
            Translator::text('errors.https_msg'),
            null,
            null,
            Translator::text('errors.https_help', ['code' => $referenceCode]),
        );
    }

    $builder = new DI\ContainerBuilder();
    $builder->addDefinitions([
        Settings::class => $settings,
        PDO::class => static fn() => PdoFactory::create($settings),
        SessionManager::class => new SessionManager(),
    ]);
    $container = $builder->build();
    $pdo = $container->get(PDO::class);
    $sessions = $container->get(SessionManager::class);
    $sessions->start($settings);
    Locale::set(Locale::detectFromGlobals());
} catch (Throwable $error) {
    $referenceCode = $newErrorCode('BOOT');
    $path = parse_url((string)($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH) ?: '/';
    $logFailure($referenceCode, $error, (string)($_SERVER['REQUEST_METHOD'] ?? 'GET'), $path);
    $emitStartupError(
        503,
        $referenceCode,
        Translator::text('errors.boot_title'),
        Translator::text('errors.boot_msg'),
        '/',
        Translator::text('errors.try_again'),
        Translator::text('errors.boot_help', ['code' => $referenceCode]),
    );
}

$securityHeaders();
try {
    $app = AppFactory::create();
    $app->addRoutingMiddleware();
    $errorMiddleware = $app->addErrorMiddleware(false, false, false);
} catch (Throwable $error) {
    $referenceCode = $newErrorCode('DEP');
    $logFailure($referenceCode, $error);
    $emitStartupError(503, $referenceCode, Translator::text('errors.dep_load_title'), Translator::text('errors.dep_component_msg'), '/', Translator::text('errors.try_again'));
}

$errorResponse = static function (
    ResponseInterface $response,
    int $status,
    string $referenceCode,
    string $title,
    string $message,
    ?string $actionUrl,
    ?string $actionLabel,
    ?string $helpText = null,
    ?string $signOutCsrf = null,
) use ($sessions): ResponseInterface {
    $localeCsrf = null;
    if (session_status() === PHP_SESSION_ACTIVE) {
        try {
            $localeCsrf = $sessions->csrfToken();
        } catch (Throwable) {
            $localeCsrf = null;
        }
    }
    $response->getBody()->write(ErrorPage::html($referenceCode, $title, $message, $actionUrl, $actionLabel, $helpText, $signOutCsrf, $localeCsrf));
    $response = $response
        ->withStatus($status)
        ->withHeader('Content-Type', 'text/html; charset=utf-8')
        ->withHeader('Cache-Control', 'no-store, private')
        ->withHeader('X-Error-Code', $referenceCode)
        ->withHeader('X-Content-Type-Options', 'nosniff')
        ->withHeader('X-Frame-Options', 'DENY')
        ->withHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
        ->withHeader('Permissions-Policy', 'camera=(), microphone=(), geolocation=()')
        ->withHeader('X-Robots-Tag', 'noindex, nofollow')
        ->withHeader('Content-Security-Policy', "default-src 'self'; base-uri 'self'; form-action 'self'; frame-ancestors 'none'; object-src 'none'; script-src 'none'; style-src 'self'");
    if ($status === 503) {
        $response = $response->withHeader('Retry-After', '60');
    }
    if (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') {
        $response = $response->withHeader('Strict-Transport-Security', 'max-age=15552000');
    }
    return $response;
};

$errorMiddleware->setDefaultErrorHandler(
    static function (
        ServerRequestInterface $request,
        Throwable $exception,
        bool $displayErrorDetails,
        bool $logErrors,
        bool $logErrorDetails,
    ) use ($newErrorCode, $logFailure, $errorResponse): ResponseInterface {
        $referenceCode = $newErrorCode('APP');
        $logFailure($referenceCode, $exception, $request->getMethod(), $request->getUri()->getPath());
        return $errorResponse(
            new Response(),
            500,
            $referenceCode,
            Translator::text('errors.e500_title'),
            Translator::text('errors.e500_msg'),
            '/',
            Translator::text('errors.return_start'),
        );
    }
);

$errorMiddleware->setErrorHandler(
    HttpNotFoundException::class,
    static function (ServerRequestInterface $request, Throwable $exception, bool $displayErrorDetails, bool $logErrors, bool $logErrorDetails) use ($newErrorCode, $errorResponse): ResponseInterface {
        $referenceCode = $newErrorCode('404');
        return $errorResponse(
            new Response(),
            404,
            $referenceCode,
            Translator::text('errors.e404_title'),
            Translator::text('errors.e404_msg'),
            '/login',
            Translator::text('errors.go_sign_in'),
            Translator::text('errors.e404_help'),
        );
    }
);

$errorMiddleware->setErrorHandler(
    HttpMethodNotAllowedException::class,
    static function (ServerRequestInterface $request, Throwable $exception, bool $displayErrorDetails, bool $logErrors, bool $logErrorDetails) use ($newErrorCode, $errorResponse): ResponseInterface {
        $referenceCode = $newErrorCode('405');
        $response = $errorResponse(
            new Response(),
            405,
            $referenceCode,
            Translator::text('errors.e405_title'),
            Translator::text('errors.e405_msg'),
            '/login',
            Translator::text('errors.go_sign_in'),
        );
        if ($exception instanceof HttpMethodNotAllowedException) {
            $response = $response->withHeader('Allow', implode(', ', $exception->getAllowedMethods()));
        }
        return $response;
    }
);

$authorizer = null;

$errorMiddleware->setErrorHandler(
    AccessDeniedException::class,
    static function (
        ServerRequestInterface $request,
        Throwable $exception,
        bool $displayErrorDetails,
        bool $logErrors,
        bool $logErrorDetails,
    ) use ($newErrorCode, $logFailure, $errorResponse, $sessions, &$authorizer, $projectRoot): ResponseInterface {
        if (empty($_SESSION['user_id'])) {
            return (new Response())
                ->withStatus(303)
                ->withHeader('Location', '/login')
                ->withHeader('Cache-Control', 'no-store, private');
        }
        $referenceCode = $newErrorCode('403');
        $logFailure($referenceCode, $exception, $request->getMethod(), $request->getUri()->getPath());
        $userId = (int)$_SESSION['user_id'];
        require_once $projectRoot . '/app/Platform/Access/WorkspaceHomeResolver.php';
        $fallback = WorkspaceHomeResolver::fallbackAction($authorizer, $userId);
        $actionUrl = $fallback['url'];
        $actionLabel = $fallback['label'] !== null ? Translator::message($fallback['label']) : null;
        return $errorResponse(
            new Response(),
            403,
            $referenceCode,
            Translator::text('errors.e403_title'),
            Translator::text('errors.e403_msg'),
            $actionUrl,
            $actionLabel,
            Translator::text('errors.e403_help'),
            $sessions->csrfToken(),
        );
    }
);

try {
    $audit = new SecurityAuditWriter($pdo);
    $rateKey = $settings->get('QIDUS_RATE_LIMIT_KEY', '');
    $throttle = new LoginThrottle($pdo, (string)$rateKey);
    $installer = new InstallerController($pdo, $settings, $sessions, $audit, $throttle);
    $homeResolver = static function (int $userId) use (&$authorizer, $projectRoot): string {
        require_once $projectRoot . '/app/Platform/Access/WorkspaceHomeResolver.php';
        return WorkspaceHomeResolver::homePath($authorizer, $userId);
    };
    $login = new LoginController($pdo, $sessions, $throttle, $audit, $settings, $homeResolver);
} catch (Throwable $error) {
    $referenceCode = $newErrorCode('BOOT');
    $logFailure($referenceCode, $error, (string)($_SERVER['REQUEST_METHOD'] ?? 'GET'), parse_url((string)($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH) ?: '/');
    $emitStartupError(503, $referenceCode, Translator::text('errors.boot_title'), Translator::text('errors.boot_services_msg'), '/', Translator::text('errors.try_again'));
}

$installed = false;
$schemaVersion = null;
try {
    $rawVersion = $pdo->query('SELECT schema_version FROM installation_state WHERE id = 1 LIMIT 1')->fetchColumn();
    if (is_string($rawVersion) && $rawVersion !== '') {
        $installed = true;
        $schemaVersion = $rawVersion;
    }
} catch (Throwable) {
    // Initial setup is the only path allowed when the installation marker is absent.
}

$app->get('/', static fn($request, $response) => $response->withStatus(303)->withHeader('Location', $installed ? '/login' : '/install'));
$app->get('/install', [$installer, 'show']);
$app->post('/install', [$installer, 'install']);
$app->get('/login', static function ($request, $response) use ($installed, $login) {
    return $installed ? $login->show($request, $response) : $response->withStatus(303)->withHeader('Location', '/install');
});
$app->post('/login', [$login, 'signIn']);
$app->post('/logout', static function ($request, $response) use ($sessions, $newErrorCode, $errorResponse, &$authorizer, $projectRoot) {
    $body = $request->getParsedBody();
    $body = is_array($body) ? $body : [];
    if (!$sessions->validCsrf($body['_csrf'] ?? null)) {
        $referenceCode = $newErrorCode('CSRF');
        require_once $projectRoot . '/app/Platform/Access/WorkspaceHomeResolver.php';
        $fallback = WorkspaceHomeResolver::fallbackAction($authorizer, (int)($_SESSION['user_id'] ?? 0));
        return $errorResponse(
            $response,
            403,
            $referenceCode,
            Translator::text('errors.csrf_title'),
            Translator::text('errors.csrf_logout_msg'),
            $fallback['url'] ?? '/login',
            $fallback['label'] !== null ? Translator::message($fallback['label']) : Translator::text('errors.return_sign_in'),
        );
    }
    $sessions->signOut();
    return $response->withStatus(303)->withHeader('Location', '/login')->withHeader('Cache-Control', 'no-store');
});

$app->post('/locale', static function ($request, $response) use ($sessions, $settings, $installed, $newErrorCode, $errorResponse) {
    $body = $request->getParsedBody();
    $body = is_array($body) ? $body : [];
    $fallback = $installed ? '/login' : '/install';
    $returnTo = Locale::safeReturnPath($body['next'] ?? null, $fallback);
    if (!$sessions->validCsrf($body['_csrf'] ?? null)) {
        return $errorResponse(
            $response,
            403,
            $newErrorCode('CSRF'),
            Translator::text('errors.csrf_title'),
            Translator::text('errors.csrf_locale_msg'),
            $returnTo,
            Translator::text('errors.reload_page'),
        );
    }
    $requested = $body['locale'] ?? null;
    if (!Locale::isSupported($requested)) {
        return $errorResponse(
            $response,
            422,
            $newErrorCode('LOCALE'),
            Translator::text('errors.locale_invalid_title'),
            Translator::text('errors.locale_invalid_msg'),
            $returnTo,
            Translator::text('errors.reload_page'),
        );
    }
    $locale = (string) $requested;
    Locale::set($locale);
    if (session_status() === PHP_SESSION_ACTIVE) {
        $_SESSION[Locale::SESSION_KEY] = $locale;
    }
    $isHttps = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
    return $response
        ->withStatus(303)
        ->withHeader('Location', $returnTo)
        ->withHeader('Cache-Control', 'no-store, private')
        ->withAddedHeader('Set-Cookie', Locale::buildSetCookieHeader($locale, $isHttps || $settings->isProduction()));
});

if ($installed) {
    require_once $projectRoot . '/app/Platform/Access/PlatformPolicyUpgrader.php';
    if (PlatformPolicyUpgrader::needsUpgrade($schemaVersion)) {
        $schemaVersion = PlatformPolicyUpgrader::upgradeIfNeeded($pdo, (string) $schemaVersion);
    }
    $authorizer = new CasbinAuthorizer($pdo, $projectRoot . '/config/casbin-model.conf');
    $guard = new AuthorizationGuard($pdo, $sessions, $authorizer);
    $accountService = new AccountManagementService($pdo, $audit);
    $users = new UserManagementController(
        $pdo,
        $sessions,
        $guard,
        $authorizer,
        $accountService,
        $throttle,
        (string)$settings->get('APP_ENV', 'production'),
        $settings->isProduction(),
    );
    // Load the monitoring classes only when /admin/overview is requested. This
    // keeps established identity pages usable during a partial deployment with
    // a stale authoritative Composer class map.
    $app->get('/admin/overview', static function ($request, $response) use ($projectRoot, $pdo, $sessions, $guard, $authorizer, $settings) {
        require_once $projectRoot . '/app/Platform/Monitoring/Application/SystemOverviewSnapshot.php';
        require_once $projectRoot . '/app/Platform/Monitoring/Application/SystemOverviewReadModel.php';
        require_once $projectRoot . '/app/Platform/Monitoring/Presentation/Web/SystemOverviewController.php';
        $installKey = $settings->get('QIDUS_INSTALL_KEY', '');
        $readModel = new SystemOverviewReadModel(
            $pdo,
            (string)$settings->get('APP_ENV', 'production'),
            $settings->isProduction(),
            $installKey !== null && $installKey !== '',
            $projectRoot . '/storage/sessions',
            $projectRoot . '/config/casbin-model.conf',
        );
        $overview = new SystemOverviewController($sessions, $guard, $authorizer, $readModel);
        return $overview->index($request, $response);
    });
    $app->get('/admin', static fn($request, $response) => $response->withStatus(303)->withHeader('Location', WorkspaceHomeResolver::homePath($authorizer, (int)($_SESSION['user_id'] ?? 0))));
    $app->get('/admin/users', [$users, 'index']);
    $app->post('/admin/users', [$users, 'mutate']);
    $loadRoleController = static function () use ($projectRoot, $pdo, $sessions, $guard, $authorizer, $accountService, $audit, $settings): \App\Platform\Access\Presentation\Web\RolePermissionController {
        require_once $projectRoot . '/app/Platform/Access/RolePermissionService.php';
        require_once $projectRoot . '/app/Platform/Access/Presentation/Web/RolePermissionController.php';
        return new \App\Platform\Access\Presentation\Web\RolePermissionController(
            $sessions,
            $guard,
            $authorizer,
            new \App\Platform\Access\RolePermissionService($pdo, $accountService, $audit),
            (string)$settings->get('APP_ENV', 'production'),
            $settings->isProduction(),
        );
    };
    $app->get('/admin/roles', static fn($request, $response) => $loadRoleController()->index($request, $response));
    $app->post('/admin/roles', static fn($request, $response) => $loadRoleController()->mutate($request, $response));

    // Dedicated Asset & Inventory department workspace (/asset/* avoids colliding
    // with the public/assets/ static browser-asset directory; lazy-loaded to remain
    // resilient against stale Composer authoritative class maps on source-only deploys).
    $loadSettingsRepo = static function () use ($projectRoot, $pdo): \App\Platform\Settings\Infrastructure\PlatformSettingsRepository {
        static $repo = null;
        if ($repo instanceof \App\Platform\Settings\Infrastructure\PlatformSettingsRepository) {
            return $repo;
        }
        require_once $projectRoot . '/app/Platform/Settings/Domain/DepartmentSettingsCatalog.php';
        require_once $projectRoot . '/app/Platform/Settings/Domain/SettingsSnapshot.php';
        require_once $projectRoot . '/app/Platform/Settings/Infrastructure/PlatformSettingsRepository.php';
        $repo = new \App\Platform\Settings\Infrastructure\PlatformSettingsRepository($pdo);
        return $repo;
    };

    $app->get('/asset', static fn($request, $response) => $response->withStatus(303)->withHeader('Location', WorkspaceHomeResolver::homePath($authorizer, (int)($_SESSION['user_id'] ?? 0))));
    $app->get('/asset/dashboard', static function ($request, $response) use ($projectRoot, $pdo, $sessions, $guard, $authorizer, $loadSettingsRepo) {
        require_once $projectRoot . '/app/Core/Security/AccessDeniedException.php';
        require_once $projectRoot . '/app/Modules/Assets/Application/DTOs/AssetDashboardSnapshot.php';
        require_once $projectRoot . '/app/Modules/Assets/Infrastructure/Persistence/AssetDashboardReadModel.php';
        require_once $projectRoot . '/app/Modules/Assets/Presentation/Web/AssetWorkspaceContext.php';
        require_once $projectRoot . '/app/Modules/Assets/Presentation/Web/AssetDashboardController.php';
        $controller = new AssetDashboardController(
            $sessions,
            $guard,
            $authorizer,
            new AssetDashboardReadModel($pdo),
            $pdo,
            $loadSettingsRepo(),
        );
        return $controller->index($request, $response);
    });

    // Shared lazy-loader for Fixed Assets core routes (A-02..A-04, A-21, categories, numbering).
    $loadAssetCore = static function () use ($projectRoot, $pdo, $sessions, $guard, $authorizer, $audit, $loadSettingsRepo): array {
        static $bag = null;
        if (is_array($bag)) {
            return $bag;
        }
        $files = [
            '/app/Platform/Calendar/EthiopianDate.php',
            '/app/Platform/Calendar/EthiopianCalendar.php',
            '/app/Platform/Money/EtbMoney.php',
            '/app/Platform/Units/UnitCatalog.php',
            '/app/Platform/Numbering/SequenceNumberGenerator.php',
            '/app/Platform/Numbering/NumberingValidationException.php',
            '/app/Platform/Numbering/ManageNumberingSeriesUseCase.php',
            '/app/Platform/Identification/QrCodeRenderer.php',
            '/app/Platform/Export/CsvExporter.php',
            '/app/Platform/Audit/BusinessAuditWriter.php',
            '/app/Platform/Documents/Domain/DocumentValidationException.php',
            '/app/Platform/Documents/Domain/DocumentCatalog.php',
            '/app/Platform/Documents/Domain/DocumentFileValidator.php',
            '/app/Platform/Documents/Infrastructure/DocumentRepository.php',
            '/app/Modules/Assets/Application/DTOs/AssetDashboardSnapshot.php',
            '/app/Modules/Assets/Domain/AssetStatusWorkflow.php',
            '/app/Modules/Assets/Domain/AssetValidationException.php',
            '/app/Modules/Assets/Domain/AssetLabelTemplateDefinition.php',
            '/app/Modules/Assets/Domain/AssetStockProfileGeometry.php',
            '/app/Modules/Assets/Domain/AssetStockProfilePrintEligibility.php',
            '/app/Modules/Assets/Infrastructure/Repositories/AssetStockProfileRepository.php',
            '/app/Modules/Assets/Infrastructure/Repositories/AssetLabelTemplateRepository.php',
            '/app/Modules/Assets/Application/UseCases/SelectAssetStockProfileUseCase.php',
            '/app/Platform/Identification/Code128SvgRenderer.php',
            '/app/Modules/Assets/Infrastructure/Rendering/AssetLabelSvgRenderer.php',
            '/app/Platform/Pdf/Domain/PdfRendererInterface.php',
            '/app/Platform/Pdf/Infrastructure/DompdfRenderer.php',
            '/app/Modules/Assets/Domain/LocationHierarchy.php',
            '/app/Modules/Assets/Infrastructure/Repositories/AssetCategoryRepository.php',
            '/app/Modules/Assets/Infrastructure/Repositories/AssetLocationRepository.php',
            '/app/Modules/Assets/Infrastructure/Persistence/LocationDetailReadModel.php',
            '/app/Modules/Assets/Domain/MaintenanceWorkflow.php',
            '/app/Modules/Assets/Infrastructure/Repositories/AssetRepository.php',
            '/app/Modules/Assets/Infrastructure/Repositories/AssetCustodyRepository.php',
            '/app/Modules/Assets/Infrastructure/Repositories/AssetMaintenanceRepository.php',
            '/app/Modules/Assets/Infrastructure/Repositories/AssetApprovalRepository.php',
            '/app/Modules/Assets/Application/UseCases/RegisterAssetsUseCase.php',
            '/app/Modules/Assets/Application/UseCases/ManageAssetUseCase.php',
            '/app/Modules/Assets/Application/UseCases/ManageLocationsAndCategoriesUseCase.php',
            '/app/Modules/Assets/Application/UseCases/ManageCustodyUseCase.php',
            '/app/Modules/Assets/Application/UseCases/ManageMaintenanceUseCase.php',
            '/app/Modules/Assets/Application/UseCases/DecideApprovalUseCase.php',
            '/app/Modules/Assets/Presentation/Web/AssetWorkspaceContext.php',
            '/app/Modules/Assets/Presentation/Web/AssetRegisterController.php',
            '/app/Modules/Assets/Presentation/Web/AssetDetailController.php',
            '/app/Modules/Assets/Presentation/Web/AssetDirectoryController.php',
            '/app/Modules/Assets/Presentation/Web/AssetLocationDetailController.php',
            '/app/Modules/Assets/Presentation/Web/AssetCustodyController.php',
            '/app/Modules/Assets/Presentation/Web/AssetMaintenanceController.php',
            '/app/Modules/Assets/Presentation/Web/AssetApprovalController.php',
        ];
        foreach ($files as $rel) {
            require_once $projectRoot . $rel;
        }
        $ctx = new \App\Modules\Assets\Presentation\Web\AssetWorkspaceContext($pdo, $sessions, $guard, $authorizer);
        $categories = new \App\Modules\Assets\Infrastructure\Repositories\AssetCategoryRepository($pdo);
        $locations = new \App\Modules\Assets\Infrastructure\Repositories\AssetLocationRepository($pdo);
        $locationDetail = new \App\Modules\Assets\Infrastructure\Persistence\LocationDetailReadModel($pdo);
        $assets = new \App\Modules\Assets\Infrastructure\Repositories\AssetRepository($pdo);
        $custodyRepo = new \App\Modules\Assets\Infrastructure\Repositories\AssetCustodyRepository($pdo);
        $maintenanceRepo = new \App\Modules\Assets\Infrastructure\Repositories\AssetMaintenanceRepository($pdo);
        $approvalRepo = new \App\Modules\Assets\Infrastructure\Repositories\AssetApprovalRepository($pdo);
        $sequences = new \App\Platform\Numbering\SequenceNumberGenerator($pdo);
        $businessAudit = new \App\Platform\Audit\BusinessAuditWriter($pdo);
        $documentsRepo = new \App\Platform\Documents\Infrastructure\DocumentRepository($pdo);
        $deptSettingsRepo = $loadSettingsRepo();

        $bag = [
            'register' => new \App\Modules\Assets\Presentation\Web\AssetRegisterController(
                $ctx,
                $assets,
                $categories,
                $locations,
                $sequences,
                new \App\Modules\Assets\Application\UseCases\RegisterAssetsUseCase($pdo, $categories, $locations, $sequences, $businessAudit),
                $audit,
                $deptSettingsRepo,
            ),
            'detail' => new \App\Modules\Assets\Presentation\Web\AssetDetailController(
                $ctx,
                $assets,
                $categories,
                $locations,
                new \App\Modules\Assets\Application\UseCases\ManageAssetUseCase($pdo, $assets, $categories, $locations, $sequences, $businessAudit),
                $custodyRepo,
                $maintenanceRepo,
                $documentsRepo,
                new \App\Modules\Assets\Infrastructure\Repositories\AssetStockProfileRepository($pdo),
                new \App\Modules\Assets\Infrastructure\Repositories\AssetLabelTemplateRepository($pdo),
                $deptSettingsRepo,
                new \App\Platform\Pdf\Infrastructure\DompdfRenderer($projectRoot),
            ),
            'directory' => new \App\Modules\Assets\Presentation\Web\AssetDirectoryController(
                $ctx,
                $locations,
                $categories,
                new \App\Modules\Assets\Application\UseCases\ManageLocationsAndCategoriesUseCase($locations, $categories, $businessAudit),
                $sequences,
                $locationDetail,
                new \App\Platform\Numbering\ManageNumberingSeriesUseCase($pdo, $businessAudit),
            ),
            'location_detail' => new \App\Modules\Assets\Presentation\Web\AssetLocationDetailController(
                $ctx,
                $locations,
                $locationDetail,
                $documentsRepo,
            ),
            'custody' => new \App\Modules\Assets\Presentation\Web\AssetCustodyController(
                $ctx,
                $custodyRepo,
                $locations,
                new \App\Modules\Assets\Application\UseCases\ManageCustodyUseCase($pdo, $locations, $sequences, $businessAudit, $deptSettingsRepo),
                $deptSettingsRepo,
            ),
            'maintenance' => new \App\Modules\Assets\Presentation\Web\AssetMaintenanceController(
                $ctx,
                $maintenanceRepo,
                $custodyRepo,
                new \App\Modules\Assets\Application\UseCases\ManageMaintenanceUseCase($pdo, $maintenanceRepo, $sequences, $businessAudit, $deptSettingsRepo),
                $documentsRepo,
                $deptSettingsRepo,
            ),
            'approvals' => new \App\Modules\Assets\Presentation\Web\AssetApprovalController(
                $ctx,
                $approvalRepo,
                new \App\Modules\Assets\Application\UseCases\DecideApprovalUseCase($pdo, $businessAudit),
                $documentsRepo,
            ),
        ];
        return $bag;
    };

    $app->get('/asset/register', static fn($req, $res) => $loadAssetCore()['register']->index($req, $res));
    $app->get('/asset/register/export.csv', static fn($req, $res) => $loadAssetCore()['register']->exportCsv($req, $res));
    $app->get('/asset/register/new', static fn($req, $res) => $loadAssetCore()['register']->createForm($req, $res));
    $app->post('/asset/register/new', static fn($req, $res) => $loadAssetCore()['register']->createSubmit($req, $res));

    $app->get('/asset/items/{id:[0-9]+}', static fn($req, $res, $args) => $loadAssetCore()['detail']->show($req, $res, $args));
    $app->post('/asset/items/{id:[0-9]+}', static fn($req, $res, $args) => $loadAssetCore()['detail']->handleAction($req, $res, $args));
    $app->get('/asset/items/{id:[0-9]+}/qr.svg', static fn($req, $res, $args) => $loadAssetCore()['detail']->qrSvg($req, $res, $args));
    $app->get('/asset/items/{id:[0-9]+}/label', static fn($req, $res, $args) => $loadAssetCore()['detail']->printLabel($req, $res, $args));
    $app->get('/asset/items/{id:[0-9]+}/label.svg', static fn($req, $res, $args) => $loadAssetCore()['detail']->printLabelSvg($req, $res, $args));
    $app->get('/asset/items/{id:[0-9]+}/label.pdf', static fn($req, $res, $args) => $loadAssetCore()['detail']->printLabelPdf($req, $res, $args));

    $app->get('/asset/locations', static fn($req, $res) => $loadAssetCore()['directory']->locationsIndex($req, $res));
    $app->post('/asset/locations', static fn($req, $res) => $loadAssetCore()['directory']->locationsSubmit($req, $res));
    $app->get('/asset/locations/{id:[0-9]+}', static fn($req, $res, $args) => $loadAssetCore()['location_detail']->show($req, $res, $args));
    $app->get('/asset/categories', static fn($req, $res) => $loadAssetCore()['directory']->categoriesIndex($req, $res));
    $app->post('/asset/categories', static fn($req, $res) => $loadAssetCore()['directory']->categoriesSubmit($req, $res));
    $app->get('/asset/numbering', static fn($req, $res) => $loadAssetCore()['directory']->numberingIndex($req, $res));
    $app->post('/asset/numbering', static fn($req, $res) => $loadAssetCore()['directory']->numberingSubmit($req, $res));

    $app->get('/asset/custody', static fn($req, $res) => $loadAssetCore()['custody']->index($req, $res));
    $app->post('/asset/custody', static fn($req, $res) => $loadAssetCore()['custody']->submit($req, $res));
    $app->get('/asset/custody/{id:[0-9]+}/certificate', static fn($req, $res, $args) => $loadAssetCore()['custody']->certificate($req, $res, $args));
    $app->get('/asset/custody/{id:[0-9]+}/qr.svg', static fn($req, $res, $args) => $loadAssetCore()['custody']->qrSvg($req, $res, $args));
    $app->get('/asset/maintenance', static fn($req, $res) => $loadAssetCore()['maintenance']->index($req, $res));
    $app->post('/asset/maintenance', static fn($req, $res) => $loadAssetCore()['maintenance']->submit($req, $res));
    $app->get('/asset/approvals', static fn($req, $res) => $loadAssetCore()['approvals']->index($req, $res));
    $app->post('/asset/approvals', static fn($req, $res) => $loadAssetCore()['approvals']->submit($req, $res));

    // Lazy-loader for Inventory & Consumables routes (PRD §5.3, INV-01..03, v1.6.0).
    $loadInventoryCore = static function () use ($projectRoot, $pdo, $sessions, $guard, $authorizer): array {
        static $bag = null;
        if (is_array($bag)) {
            return $bag;
        }
        $files = [
            '/app/Platform/Calendar/EthiopianDate.php',
            '/app/Platform/Calendar/EthiopianCalendar.php',
            '/app/Platform/Money/EtbMoney.php',
            '/app/Platform/Units/UnitCatalog.php',
            '/app/Platform/Numbering/SequenceNumberGenerator.php',
            '/app/Platform/Export/CsvExporter.php',
            '/app/Platform/Audit/BusinessAuditWriter.php',
            '/app/Platform/Documents/Domain/DocumentValidationException.php',
            '/app/Platform/Documents/Domain/DocumentCatalog.php',
            '/app/Platform/Documents/Domain/DocumentFileValidator.php',
            '/app/Platform/Documents/Infrastructure/DocumentRepository.php',
            '/app/Modules/Assets/Presentation/Web/AssetWorkspaceContext.php',
            '/app/Modules/Inventory/Domain/InventoryValidationException.php',
            '/app/Modules/Inventory/Domain/InventoryRules.php',
            '/app/Modules/Inventory/Infrastructure/Repositories/InventoryCatalogRepository.php',
            '/app/Modules/Inventory/Infrastructure/Repositories/InventoryMovementRepository.php',
            '/app/Modules/Inventory/Infrastructure/Repositories/InventoryAdjustmentRepository.php',
            '/app/Modules/Inventory/Infrastructure/Repositories/InventoryStocktakeRepository.php',
            '/app/Modules/Inventory/Application/UseCases/ManageInventoryCatalogUseCase.php',
            '/app/Modules/Inventory/Application/UseCases/RecordStockMovementUseCase.php',
            '/app/Modules/Inventory/Application/UseCases/ManageStockAdjustmentUseCase.php',
            '/app/Modules/Inventory/Application/UseCases/ManageStocktakeUseCase.php',
            '/app/Modules/Inventory/Presentation/Web/InventoryCatalogController.php',
            '/app/Modules/Inventory/Presentation/Web/InventoryMovementController.php',
            '/app/Modules/Inventory/Presentation/Web/InventoryAdjustmentController.php',
            '/app/Modules/Inventory/Presentation/Web/InventoryStocktakeController.php',
        ];
        foreach ($files as $rel) {
            require_once $projectRoot . $rel;
        }
        $ctx = new \App\Modules\Assets\Presentation\Web\AssetWorkspaceContext($pdo, $sessions, $guard, $authorizer);
        $catalog = new \App\Modules\Inventory\Infrastructure\Repositories\InventoryCatalogRepository($pdo);
        $movements = new \App\Modules\Inventory\Infrastructure\Repositories\InventoryMovementRepository($pdo);
        $adjustments = new \App\Modules\Inventory\Infrastructure\Repositories\InventoryAdjustmentRepository($pdo);
        $stocktakes = new \App\Modules\Inventory\Infrastructure\Repositories\InventoryStocktakeRepository($pdo);
        $sequences = new \App\Platform\Numbering\SequenceNumberGenerator($pdo);
        $businessAudit = new \App\Platform\Audit\BusinessAuditWriter($pdo);
        $documentsRepo = new \App\Platform\Documents\Infrastructure\DocumentRepository($pdo);

        $bag = [
            'catalog' => new \App\Modules\Inventory\Presentation\Web\InventoryCatalogController(
                $ctx,
                $catalog,
                $movements,
                new \App\Modules\Inventory\Application\UseCases\ManageInventoryCatalogUseCase($pdo, $catalog, $sequences, $businessAudit),
                $documentsRepo,
            ),
            'movements' => new \App\Modules\Inventory\Presentation\Web\InventoryMovementController(
                $ctx,
                $catalog,
                $movements,
                new \App\Modules\Inventory\Application\UseCases\RecordStockMovementUseCase($pdo, $catalog, $movements, $sequences, $businessAudit),
            ),
            'adjustments' => new \App\Modules\Inventory\Presentation\Web\InventoryAdjustmentController(
                $ctx,
                $catalog,
                $adjustments,
                new \App\Modules\Inventory\Application\UseCases\ManageStockAdjustmentUseCase($pdo, $catalog, $movements, $adjustments, $sequences, $businessAudit),
            ),
            'stocktakes' => new \App\Modules\Inventory\Presentation\Web\InventoryStocktakeController(
                $ctx,
                $catalog,
                $stocktakes,
                new \App\Modules\Inventory\Application\UseCases\ManageStocktakeUseCase($pdo, $catalog, $movements, $adjustments, $stocktakes, $sequences, $businessAudit),
            ),
        ];
        return $bag;
    };

    $app->get('/asset/inventory', static fn($req, $res) => $loadInventoryCore()['catalog']->index($req, $res));
    $app->post('/asset/inventory', static fn($req, $res) => $loadInventoryCore()['catalog']->submit($req, $res));
    $app->get('/asset/inventory/export.csv', static fn($req, $res) => $loadInventoryCore()['catalog']->exportCsv($req, $res));
    $app->get('/asset/inventory/items/{id:[0-9]+}', static fn($req, $res, $args) => $loadInventoryCore()['catalog']->detail($req, $res, $args));
    $app->post('/asset/inventory/items/{id:[0-9]+}', static fn($req, $res, $args) => $loadInventoryCore()['catalog']->detailSubmit($req, $res, $args));
    $app->get('/asset/inventory/movements', static fn($req, $res) => $loadInventoryCore()['movements']->index($req, $res));
    $app->post('/asset/inventory/movements', static fn($req, $res) => $loadInventoryCore()['movements']->submit($req, $res));
    $app->get('/asset/inventory/adjustments', static fn($req, $res) => $loadInventoryCore()['adjustments']->index($req, $res));
    $app->post('/asset/inventory/adjustments', static fn($req, $res) => $loadInventoryCore()['adjustments']->submit($req, $res));
    $app->get('/asset/inventory/stocktakes', static fn($req, $res) => $loadInventoryCore()['stocktakes']->index($req, $res));
    $app->post('/asset/inventory/stocktakes', static fn($req, $res) => $loadInventoryCore()['stocktakes']->submit($req, $res));

    // Lazy-loader for Procurement routes (PRD §5.4 & §6.3, OD-15 PO required, v1.7.0).
    $loadProcurementCore = static function () use ($projectRoot, $pdo, $sessions, $guard, $authorizer): array {
        static $bag = null;
        if (is_array($bag)) {
            return $bag;
        }
        $files = [
            '/app/Core/Errors/ErrorPage.php',
            '/app/Core/Security/AccessDeniedException.php',
            '/app/Platform/Calendar/EthiopianDate.php',
            '/app/Platform/Calendar/EthiopianCalendar.php',
            '/app/Platform/Money/EtbMoney.php',
            '/app/Platform/Units/UnitCatalog.php',
            '/app/Platform/Numbering/SequenceNumberGenerator.php',
            '/app/Platform/Export/CsvExporter.php',
            '/app/Platform/Audit/BusinessAuditWriter.php',
            '/app/Platform/Documents/Domain/DocumentValidationException.php',
            '/app/Platform/Documents/Domain/DocumentCatalog.php',
            '/app/Platform/Documents/Domain/DocumentFileValidator.php',
            '/app/Platform/Documents/Infrastructure/DocumentRepository.php',
            '/app/Modules/Assets/Domain/AssetStatusWorkflow.php',
            '/app/Modules/Assets/Domain/AssetValidationException.php',
            '/app/Modules/Assets/Domain/LocationHierarchy.php',
            '/app/Modules/Assets/Infrastructure/Repositories/AssetCategoryRepository.php',
            '/app/Modules/Assets/Infrastructure/Repositories/AssetLocationRepository.php',
            '/app/Modules/Assets/Application/UseCases/RegisterAssetsUseCase.php',
            '/app/Modules/Assets/Presentation/Web/AssetWorkspaceContext.php',
            '/app/Modules/Inventory/Domain/InventoryValidationException.php',
            '/app/Modules/Inventory/Domain/InventoryRules.php',
            '/app/Modules/Inventory/Infrastructure/Repositories/InventoryCatalogRepository.php',
            '/app/Modules/Inventory/Infrastructure/Repositories/InventoryMovementRepository.php',
            '/app/Modules/Inventory/Application/UseCases/RecordStockMovementUseCase.php',
            '/app/Modules/Procurement/Domain/ProcurementValidationException.php',
            '/app/Modules/Procurement/Domain/ProcurementRules.php',
            '/app/Modules/Procurement/Infrastructure/Repositories/SupplierRepository.php',
            '/app/Modules/Procurement/Infrastructure/Repositories/PurchaseRequestRepository.php',
            '/app/Modules/Procurement/Infrastructure/Repositories/PurchaseOrderRepository.php',
            '/app/Modules/Procurement/Infrastructure/Repositories/GoodsReceiptRepository.php',
            '/app/Modules/Procurement/Application/UseCases/ManageSuppliersUseCase.php',
            '/app/Modules/Procurement/Application/UseCases/ManagePurchaseRequestUseCase.php',
            '/app/Modules/Procurement/Application/UseCases/ManagePurchaseOrderUseCase.php',
            '/app/Modules/Procurement/Application/UseCases/RecordGoodsReceiptUseCase.php',
            '/app/Modules/Procurement/Presentation/Web/SupplierController.php',
            '/app/Modules/Procurement/Presentation/Web/PurchaseRequestController.php',
            '/app/Modules/Procurement/Presentation/Web/PurchaseOrderController.php',
            '/app/Modules/Procurement/Presentation/Web/GoodsReceiptController.php',
        ];
        foreach ($files as $rel) {
            require_once $projectRoot . $rel;
        }
        $ctx = new \App\Modules\Assets\Presentation\Web\AssetWorkspaceContext($pdo, $sessions, $guard, $authorizer);
        $sequences = new \App\Platform\Numbering\SequenceNumberGenerator($pdo);
        $businessAudit = new \App\Platform\Audit\BusinessAuditWriter($pdo);
        $assetCategories = new \App\Modules\Assets\Infrastructure\Repositories\AssetCategoryRepository($pdo);
        $assetLocations = new \App\Modules\Assets\Infrastructure\Repositories\AssetLocationRepository($pdo);
        $inventoryCatalog = new \App\Modules\Inventory\Infrastructure\Repositories\InventoryCatalogRepository($pdo);
        $inventoryMovements = new \App\Modules\Inventory\Infrastructure\Repositories\InventoryMovementRepository($pdo);
        $suppliers = new \App\Modules\Procurement\Infrastructure\Repositories\SupplierRepository($pdo);
        $requests = new \App\Modules\Procurement\Infrastructure\Repositories\PurchaseRequestRepository($pdo);
        $orders = new \App\Modules\Procurement\Infrastructure\Repositories\PurchaseOrderRepository($pdo);
        $receipts = new \App\Modules\Procurement\Infrastructure\Repositories\GoodsReceiptRepository($pdo);
        $documentsRepo = new \App\Platform\Documents\Infrastructure\DocumentRepository($pdo);

        $stockMovementsUc = new \App\Modules\Inventory\Application\UseCases\RecordStockMovementUseCase(
            $pdo,
            $inventoryCatalog,
            $inventoryMovements,
            $sequences,
            $businessAudit,
        );
        $registerAssetsUc = new \App\Modules\Assets\Application\UseCases\RegisterAssetsUseCase(
            $pdo,
            $assetCategories,
            $assetLocations,
            $sequences,
            $businessAudit,
        );

        $bag = [
            'suppliers' => new \App\Modules\Procurement\Presentation\Web\SupplierController(
                $ctx,
                $suppliers,
                new \App\Modules\Procurement\Application\UseCases\ManageSuppliersUseCase($pdo, $suppliers, $sequences, $businessAudit),
            ),
            'requests' => new \App\Modules\Procurement\Presentation\Web\PurchaseRequestController(
                $ctx,
                $requests,
                $suppliers,
                $inventoryCatalog,
                $assetCategories,
                new \App\Modules\Procurement\Application\UseCases\ManagePurchaseRequestUseCase(
                    $pdo,
                    $requests,
                    $suppliers,
                    $inventoryCatalog,
                    $assetCategories,
                    $sequences,
                    $businessAudit,
                ),
                $documentsRepo,
            ),
            'orders' => new \App\Modules\Procurement\Presentation\Web\PurchaseOrderController(
                $ctx,
                $orders,
                $requests,
                $suppliers,
                $inventoryCatalog,
                new \App\Modules\Procurement\Application\UseCases\ManagePurchaseOrderUseCase(
                    $pdo,
                    $orders,
                    $requests,
                    $suppliers,
                    $inventoryCatalog,
                    $sequences,
                    $businessAudit,
                ),
                $documentsRepo,
            ),
            'receipts' => new \App\Modules\Procurement\Presentation\Web\GoodsReceiptController(
                $ctx,
                $receipts,
                $orders,
                $inventoryCatalog,
                $assetCategories,
                new \App\Modules\Procurement\Application\UseCases\RecordGoodsReceiptUseCase(
                    $pdo,
                    $receipts,
                    $orders,
                    $requests,
                    $inventoryCatalog,
                    $assetCategories,
                    $stockMovementsUc,
                    $registerAssetsUc,
                    $sequences,
                    $businessAudit,
                ),
                $documentsRepo,
            ),
        ];
        return $bag;
    };

    $app->get('/asset/procurement', static fn($req, $res) => $loadProcurementCore()['requests']->index($req, $res));
    $app->post('/asset/procurement', static fn($req, $res) => $loadProcurementCore()['requests']->submit($req, $res));
    $app->get('/asset/procurement/export.csv', static fn($req, $res) => $loadProcurementCore()['requests']->exportCsv($req, $res));
    $app->get('/asset/procurement/requests/{id:[0-9]+}', static fn($req, $res, $args) => $loadProcurementCore()['requests']->detail($req, $res, $args));
    $app->post('/asset/procurement/requests/{id:[0-9]+}', static fn($req, $res, $args) => $loadProcurementCore()['requests']->detailSubmit($req, $res, $args));
    $app->get('/asset/procurement/orders', static fn($req, $res) => $loadProcurementCore()['orders']->index($req, $res));
    $app->post('/asset/procurement/orders', static fn($req, $res) => $loadProcurementCore()['orders']->submit($req, $res));
    $app->get('/asset/procurement/orders/{id:[0-9]+}', static fn($req, $res, $args) => $loadProcurementCore()['orders']->detail($req, $res, $args));
    $app->post('/asset/procurement/orders/{id:[0-9]+}', static fn($req, $res, $args) => $loadProcurementCore()['orders']->detailSubmit($req, $res, $args));
    $app->get('/asset/procurement/receipts', static fn($req, $res) => $loadProcurementCore()['receipts']->index($req, $res));
    $app->post('/asset/procurement/receipts', static fn($req, $res) => $loadProcurementCore()['receipts']->submit($req, $res));
    $app->get('/asset/procurement/receipts/{id:[0-9]+}', static fn($req, $res, $args) => $loadProcurementCore()['receipts']->detail($req, $res, $args));
    $app->post('/asset/procurement/receipts/{id:[0-9]+}', static fn($req, $res, $args) => $loadProcurementCore()['receipts']->detailSubmit($req, $res, $args));
    $app->get('/asset/procurement/suppliers', static fn($req, $res) => $loadProcurementCore()['suppliers']->index($req, $res));
    $app->post('/asset/procurement/suppliers', static fn($req, $res) => $loadProcurementCore()['suppliers']->submit($req, $res));

    // Lazy-loader for Shared Documents & Document Centre (PRD §5.6, §9.2, §12.4, AC-19, v1.9.0).
    $loadDocumentsCore = static function () use ($projectRoot, $pdo, $sessions, $guard, $authorizer): \App\Platform\Documents\Presentation\Web\DocumentController {
        static $controller = null;
        if ($controller instanceof \App\Platform\Documents\Presentation\Web\DocumentController) {
            return $controller;
        }
        $files = [
            '/app/Core/Security/AccessDeniedException.php',
            '/app/Platform/Calendar/EthiopianDate.php',
            '/app/Platform/Calendar/EthiopianCalendar.php',
            '/app/Platform/Numbering/SequenceNumberGenerator.php',
            '/app/Platform/Audit/BusinessAuditWriter.php',
            '/app/Platform/Storage/FileStorageInterface.php',
            '/app/Platform/Storage/LocalPrivateFileStorage.php',
            '/app/Platform/Documents/Domain/DocumentValidationException.php',
            '/app/Platform/Documents/Domain/DocumentCatalog.php',
            '/app/Platform/Documents/Domain/DocumentFileValidator.php',
            '/app/Platform/Documents/Infrastructure/DocumentRepository.php',
            '/app/Platform/Documents/Application/ManageDocumentsUseCase.php',
            '/app/Modules/Assets/Presentation/Web/AssetWorkspaceContext.php',
            '/app/Platform/Documents/Presentation/Web/DocumentController.php',
        ];
        foreach ($files as $rel) {
            require_once $projectRoot . $rel;
        }
        $ctx = new \App\Modules\Assets\Presentation\Web\AssetWorkspaceContext($pdo, $sessions, $guard, $authorizer);
        $repo = new \App\Platform\Documents\Infrastructure\DocumentRepository($pdo);
        $storage = new \App\Platform\Storage\LocalPrivateFileStorage($projectRoot . '/storage/app/private/documents');
        $validator = new \App\Platform\Documents\Domain\DocumentFileValidator();
        $sequences = new \App\Platform\Numbering\SequenceNumberGenerator($pdo);
        $businessAudit = new \App\Platform\Audit\BusinessAuditWriter($pdo);
        $useCase = new \App\Platform\Documents\Application\ManageDocumentsUseCase($pdo, $repo, $storage, $validator, $sequences, $businessAudit);
        $controller = new \App\Platform\Documents\Presentation\Web\DocumentController($ctx, $repo, $storage, $useCase, $validator);
        return $controller;
    };

    $app->get('/asset/documents', static fn($req, $res) => $loadDocumentsCore()->index($req, $res));
    $app->post('/asset/documents', static fn($req, $res) => $loadDocumentsCore()->upload($req, $res));
    $app->get('/asset/documents/{id:[0-9]+}/download', static fn($req, $res, $args) => $loadDocumentsCore()->download($req, $res, $args));
    $app->post('/asset/documents/{id:[0-9]+}/delete', static fn($req, $res, $args) => $loadDocumentsCore()->delete($req, $res, $args));

    // Lazy-loader for Activity & Audit viewer (PRD §5.6, §12.2–§12.3).
    $loadAuditCore = static function () use ($projectRoot, $pdo, $sessions, $guard, $authorizer, $audit): \App\Platform\Audit\Presentation\Web\AuditController {
        static $controller = null;
        if ($controller instanceof \App\Platform\Audit\Presentation\Web\AuditController) {
            return $controller;
        }
        $files = [
            '/app/Core/Security/AccessDeniedException.php',
            '/app/Platform/Calendar/EthiopianDate.php',
            '/app/Platform/Calendar/EthiopianCalendar.php',
            '/app/Platform/Money/EtbMoney.php',
            '/app/Platform/Export/CsvExporter.php',
            '/app/Platform/Audit/BusinessAuditWriter.php',
            '/app/Platform/Audit/SecurityAuditWriter.php',
            '/app/Platform/Audit/Domain/AuditCatalog.php',
            '/app/Platform/Audit/Domain/AuditDiff.php',
            '/app/Platform/Audit/Infrastructure/AuditReadRepository.php',
            '/app/Modules/Assets/Presentation/Web/AssetWorkspaceContext.php',
            '/app/Platform/Audit/Presentation/Web/AuditController.php',
        ];
        foreach ($files as $rel) {
            require_once $projectRoot . $rel;
        }
        $ctx = new \App\Modules\Assets\Presentation\Web\AssetWorkspaceContext($pdo, $sessions, $guard, $authorizer);
        $repo = new \App\Platform\Audit\Infrastructure\AuditReadRepository($pdo);
        $businessAudit = new \App\Platform\Audit\BusinessAuditWriter($pdo);
        $controller = new \App\Platform\Audit\Presentation\Web\AuditController($ctx, $repo, $businessAudit, $audit);
        return $controller;
    };

    $app->get('/asset/audit', static fn($req, $res) => $loadAuditCore()->index($req, $res));
    $app->get('/asset/audit/export', static fn($req, $res) => $loadAuditCore()->export($req, $res));

    // Lazy-loader for Asset Department Reports & Exports (PRD §14).
    $loadReportsCore = static function () use ($projectRoot, $pdo, $sessions, $guard, $authorizer, $audit, $loadSettingsRepo): \App\Platform\Reports\Presentation\Web\ReportController {
        static $controller = null;
        if ($controller instanceof \App\Platform\Reports\Presentation\Web\ReportController) {
            return $controller;
        }
        $files = [
            '/app/Core/Security/AccessDeniedException.php',
            '/app/Platform/Calendar/EthiopianDate.php',
            '/app/Platform/Calendar/EthiopianCalendar.php',
            '/app/Platform/Money/EtbMoney.php',
            '/app/Platform/Units/UnitCatalog.php',
            '/app/Platform/Export/CsvExporter.php',
            '/app/Platform/Pdf/Domain/PdfRendererInterface.php',
            '/app/Platform/Pdf/Infrastructure/DompdfRenderer.php',
            '/app/Platform/Audit/BusinessAuditWriter.php',
            '/app/Platform/Audit/SecurityAuditWriter.php',
            '/app/Platform/Reports/Domain/ReportCatalog.php',
            '/app/Platform/Reports/Domain/ReportResult.php',
            '/app/Platform/Reports/Infrastructure/AssetReportRepository.php',
            '/app/Platform/Reports/Application/RunAssetReportUseCase.php',
            '/app/Modules/Assets/Presentation/Web/AssetWorkspaceContext.php',
            '/app/Platform/Reports/Presentation/Web/ReportController.php',
        ];
        foreach ($files as $rel) {
            require_once $projectRoot . $rel;
        }
        $ctx = new \App\Modules\Assets\Presentation\Web\AssetWorkspaceContext($pdo, $sessions, $guard, $authorizer);
        $repo = new \App\Platform\Reports\Infrastructure\AssetReportRepository($pdo);
        $useCase = new \App\Platform\Reports\Application\RunAssetReportUseCase($repo);
        $businessAudit = new \App\Platform\Audit\BusinessAuditWriter($pdo);
        $controller = new \App\Platform\Reports\Presentation\Web\ReportController($ctx, $repo, $useCase, $businessAudit, $audit, $loadSettingsRepo(), new \App\Platform\Pdf\Infrastructure\DompdfRenderer($projectRoot));
        return $controller;
    };

    $app->get('/asset/reports', static fn($req, $res) => $loadReportsCore()->index($req, $res));
    $app->get('/asset/reports/{slug:[a-z0-9-]+}', static fn($req, $res, $args) => $loadReportsCore()->show($req, $res, $args));
    $app->get('/asset/reports/{slug:[a-z0-9-]+}/print', static fn($req, $res, $args) => $loadReportsCore()->printView($req, $res, $args));
    $app->get('/asset/reports/{slug:[a-z0-9-]+}/pdf', static fn($req, $res, $args) => $loadReportsCore()->pdf($req, $res, $args));
    $app->get('/asset/reports/{slug:[a-z0-9-]+}/export', static fn($req, $res, $args) => $loadReportsCore()->export($req, $res, $args));

    // Lazy-loader for Asset & Inventory Department Settings (PRD §5.6, §7.2, AST-03).
    $loadSettingsCore = static function () use ($projectRoot, $pdo, $sessions, $guard, $authorizer, $loadSettingsRepo): \App\Platform\Settings\Presentation\Web\DepartmentSettingsController {
        static $controller = null;
        if ($controller instanceof \App\Platform\Settings\Presentation\Web\DepartmentSettingsController) {
            return $controller;
        }
        $files = [
            '/app/Core/Security/AccessDeniedException.php',
            '/app/Platform/Calendar/EthiopianDate.php',
            '/app/Platform/Calendar/EthiopianCalendar.php',
            '/app/Platform/Audit/BusinessAuditWriter.php',
            '/app/Platform/Settings/Application/SaveDepartmentSettingsUseCase.php',
            '/app/Platform/Settings/Presentation/Web/DepartmentSettingsController.php',
            '/app/Modules/Assets/Presentation/Web/AssetWorkspaceContext.php',
        ];
        foreach ($files as $rel) {
            require_once $projectRoot . $rel;
        }
        $deptSettingsRepo = $loadSettingsRepo();
        $ctx = new \App\Modules\Assets\Presentation\Web\AssetWorkspaceContext($pdo, $sessions, $guard, $authorizer);
        $businessAudit = new \App\Platform\Audit\BusinessAuditWriter($pdo);
        $useCase = new \App\Platform\Settings\Application\SaveDepartmentSettingsUseCase($pdo, $deptSettingsRepo, $businessAudit);
        $controller = new \App\Platform\Settings\Presentation\Web\DepartmentSettingsController($ctx, $deptSettingsRepo, $useCase);
        return $controller;
    };

    $app->get('/asset/settings', static fn($req, $res) => $loadSettingsCore()->index($req, $res));
    $app->post('/asset/settings', static fn($req, $res) => $loadSettingsCore()->submit($req, $res));

    $loadOrganizationSettingsCore = static function () use ($projectRoot, $pdo, $sessions, $guard, $authorizer, $settings, $loadSettingsRepo): \App\Platform\Settings\Presentation\Web\OrganizationSettingsController {
        static $controller = null;
        if ($controller instanceof \App\Platform\Settings\Presentation\Web\OrganizationSettingsController) {
            return $controller;
        }
        require_once $projectRoot . '/app/Platform/Audit/BusinessAuditWriter.php';
        require_once $projectRoot . '/app/Platform/Settings/Application/SaveOrganizationIdentityUseCase.php';
        require_once $projectRoot . '/app/Platform/Settings/Presentation/Web/OrganizationSettingsController.php';
        $repository = $loadSettingsRepo();
        $businessAudit = new \App\Platform\Audit\BusinessAuditWriter($pdo);
        $useCase = new \App\Platform\Settings\Application\SaveOrganizationIdentityUseCase($pdo, $repository, $businessAudit);
        $controller = new \App\Platform\Settings\Presentation\Web\OrganizationSettingsController(
            $sessions,
            $guard,
            $authorizer,
            $repository,
            $useCase,
            (string) $settings->get('APP_ENV', 'production'),
            $settings->isProduction(),
            $projectRoot,
        );
        return $controller;
    };
    $app->get('/admin/settings', static fn($req, $res) => $loadOrganizationSettingsCore()->index($req, $res));
    $app->post('/admin/settings', static fn($req, $res) => $loadOrganizationSettingsCore()->submit($req, $res));

    // Lazy-loader for Asset label-stock profile administration (kept under department settings RBAC).
    $loadStockProfilesCore = static function () use ($projectRoot, $pdo, $sessions, $guard, $authorizer): \App\Modules\Assets\Presentation\Web\AssetStockProfileController {
        static $controller = null;
        if ($controller instanceof \App\Modules\Assets\Presentation\Web\AssetStockProfileController) {
            return $controller;
        }
        foreach ([
            '/app/Modules/Assets/Domain/AssetValidationException.php',
            '/app/Modules/Assets/Domain/AssetStockProfileGeometry.php',
            '/app/Modules/Assets/Infrastructure/Repositories/AssetStockProfileRepository.php',
            '/app/Platform/Audit/BusinessAuditWriter.php',
            '/app/Modules/Assets/Application/UseCases/ManageAssetStockProfilesUseCase.php',
            '/app/Modules/Assets/Presentation/Web/AssetWorkspaceContext.php',
            '/app/Modules/Assets/Presentation/Web/AssetStockProfileController.php',
        ] as $rel) {
            require_once $projectRoot . $rel;
        }
        $ctx = new \App\Modules\Assets\Presentation\Web\AssetWorkspaceContext($pdo, $sessions, $guard, $authorizer);
        $profiles = new \App\Modules\Assets\Infrastructure\Repositories\AssetStockProfileRepository($pdo);
        $auditWriter = new \App\Platform\Audit\BusinessAuditWriter($pdo);
        $useCase = new \App\Modules\Assets\Application\UseCases\ManageAssetStockProfilesUseCase($pdo, $profiles, $auditWriter);
        $controller = new \App\Modules\Assets\Presentation\Web\AssetStockProfileController($ctx, $profiles, $useCase);
        return $controller;
    };
    $app->get('/asset/settings/stock-profiles', static fn($req, $res) => $loadStockProfilesCore()->index($req, $res));
    $app->post('/asset/settings/stock-profiles', static fn($req, $res) => $loadStockProfilesCore()->submit($req, $res));

    // Lazy-loader for the structured label-template designer and audited persistence.
    $loadLabelTemplatesCore = static function () use ($projectRoot, $pdo, $sessions, $guard, $authorizer): \App\Modules\Assets\Presentation\Web\AssetLabelTemplateController {
        static $controller = null;
        if ($controller instanceof \App\Modules\Assets\Presentation\Web\AssetLabelTemplateController) {
            return $controller;
        }
        foreach ([
            '/app/Modules/Assets/Domain/AssetValidationException.php',
            '/app/Modules/Assets/Domain/AssetLabelTemplateDefinition.php',
            '/app/Modules/Assets/Infrastructure/Repositories/AssetLabelTemplateRepository.php',
            '/app/Platform/Audit/BusinessAuditWriter.php',
            '/app/Modules/Assets/Application/UseCases/ManageAssetLabelTemplatesUseCase.php',
            '/app/Modules/Assets/Presentation/Web/AssetWorkspaceContext.php',
            '/app/Modules/Assets/Presentation/Web/AssetLabelTemplateController.php',
        ] as $rel) {
            require_once $projectRoot . $rel;
        }
        $ctx = new \App\Modules\Assets\Presentation\Web\AssetWorkspaceContext($pdo, $sessions, $guard, $authorizer);
        $templates = new \App\Modules\Assets\Infrastructure\Repositories\AssetLabelTemplateRepository($pdo);
        $auditWriter = new \App\Platform\Audit\BusinessAuditWriter($pdo);
        $useCase = new \App\Modules\Assets\Application\UseCases\ManageAssetLabelTemplatesUseCase($pdo, $templates, $auditWriter);
        $controller = new \App\Modules\Assets\Presentation\Web\AssetLabelTemplateController($ctx, $templates, $useCase);
        return $controller;
    };
    $app->get('/asset/settings/label-templates', static fn($req, $res) => $loadLabelTemplatesCore()->index($req, $res));
    $app->post('/asset/settings/label-templates', static fn($req, $res) => $loadLabelTemplatesCore()->submit($req, $res));

    // Lazy-loader for shared Amharic-normalized Global Search (Track D PR #27, AC-16, AC-19).
    $loadSearchCore = static function () use ($projectRoot, $pdo, $sessions, $guard, $authorizer): \App\Platform\Search\Presentation\Web\SearchController {
        static $controller = null;
        if ($controller instanceof \App\Platform\Search\Presentation\Web\SearchController) {
            return $controller;
        }
        $files = [
            '/app/Core/Security/AccessDeniedException.php',
            '/app/Platform/Calendar/EthiopianDate.php',
            '/app/Platform/Calendar/EthiopianCalendar.php',
            '/app/Platform/Documents/Domain/DocumentCatalog.php',
            '/app/Platform/Search/Domain/TextNormalizerInterface.php',
            '/app/Platform/Search/Domain/SearchCatalog.php',
            '/app/Platform/Search/Domain/SearchHit.php',
            '/app/Platform/Search/Domain/SearchQuery.php',
            '/app/Platform/Search/Domain/SearchResult.php',
            '/app/Platform/Search/Domain/SearchEngineInterface.php',
            '/app/Platform/Search/Domain/AmharicNormalizer.php',
            '/app/Platform/Search/Domain/SearchHighlighter.php',
            '/app/Platform/Search/Infrastructure/SearchSourceExtractor.php',
            '/app/Platform/Search/Infrastructure/SearchIndexRepository.php',
            '/app/Platform/Search/Infrastructure/MariaDbSearchEngine.php',
            '/app/Platform/Search/Application/SearchIndexer.php',
            '/app/Platform/Search/Application/GlobalSearchUseCase.php',
            '/app/Platform/Search/Presentation/Web/SearchController.php',
            '/app/Modules/Assets/Presentation/Web/AssetWorkspaceContext.php',
        ];
        foreach ($files as $rel) {
            require_once $projectRoot . $rel;
        }
        $normalizer = new \App\Platform\Search\Domain\AmharicNormalizer();
        $indexer = new \App\Platform\Search\Application\SearchIndexer(
            new \App\Platform\Search\Infrastructure\SearchSourceExtractor($pdo),
            new \App\Platform\Search\Infrastructure\SearchIndexRepository($pdo, $normalizer),
        );
        $engine = new \App\Platform\Search\Infrastructure\MariaDbSearchEngine($pdo);
        $useCase = new \App\Platform\Search\Application\GlobalSearchUseCase($normalizer, $engine, $indexer);
        $ctx = new \App\Modules\Assets\Presentation\Web\AssetWorkspaceContext($pdo, $sessions, $guard, $authorizer);
        $controller = new \App\Platform\Search\Presentation\Web\SearchController($ctx, $useCase);
        return $controller;
    };

    $app->get('/asset/search', static fn($req, $res) => $loadSearchCore()->index($req, $res));

    $loadNotificationsCore = static function () use ($projectRoot, $pdo, $sessions, $guard, $authorizer): \App\Platform\Notifications\Presentation\Web\NotificationController {
        static $controller = null;
        if ($controller instanceof \App\Platform\Notifications\Presentation\Web\NotificationController) {
            return $controller;
        }
        foreach ([
            '/app/Core/Security/AccessDeniedException.php',
            '/app/Platform/Calendar/EthiopianDate.php',
            '/app/Platform/Calendar/EthiopianCalendar.php',
            '/app/Modules/Assets/Presentation/Web/AssetWorkspaceContext.php',
            '/app/Platform/Notifications/Infrastructure/NotificationRepository.php',
            '/app/Platform/Notifications/Presentation/Web/NotificationController.php',
        ] as $rel) {
            require_once $projectRoot . $rel;
        }
        $context = new \App\Modules\Assets\Presentation\Web\AssetWorkspaceContext($pdo, $sessions, $guard, $authorizer);
        $controller = new \App\Platform\Notifications\Presentation\Web\NotificationController(
            $context,
            new \App\Platform\Notifications\Infrastructure\NotificationRepository($pdo),
        );
        return $controller;
    };
    $app->get('/asset/notifications', static fn($req, $res) => $loadNotificationsCore()->index($req, $res));
    $app->post('/asset/notifications/{id:[0-9]+}/read', static fn($req, $res, $args) => $loadNotificationsCore()->markRead($req, $res, $args));
}

$app->run();
