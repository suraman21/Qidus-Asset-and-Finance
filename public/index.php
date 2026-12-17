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
use App\Platform\Identity\AccountManagementService;
use App\Platform\Identity\Authentication\LoginThrottle;
use App\Platform\Identity\Authentication\SessionManager;
use App\Platform\Identity\Presentation\Web\InstallerController;
use App\Platform\Identity\Presentation\Web\LoginController;
use App\Platform\Identity\Presentation\Web\UserManagementController;
use App\Platform\Monitoring\Application\SystemOverviewReadModel;
use App\Platform\Monitoring\Presentation\Web\SystemOverviewController;
use PDO;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Slim\Exception\HttpMethodNotAllowedException;
use Slim\Exception\HttpNotFoundException;
use Slim\Factory\AppFactory;
use Slim\Psr7\Response;
use Throwable;

$projectRoot = dirname(__DIR__);
$newErrorCode = static function (string $category): string {
    try {
        $token = strtoupper(bin2hex(random_bytes(8)));
    } catch (Throwable) {
        $token = strtoupper(substr(hash('sha256', uniqid('', true)), 0, 16));
    }
    return 'QIDUS-' . strtoupper($category) . '-' . $token;
};

// Require these dependency-free error/asset helpers directly so stale Composer
// class maps cannot break error rendering after a source-only deployment.
try {
    require_once $projectRoot . '/app/Core/Http/AssetUrl.php';
    require_once $projectRoot . '/app/Core/Errors/ErrorPage.php';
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
    string $helpText = 'If the problem continues, contact your system administrator and provide the reference code above.',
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
        'Qidus is not ready yet',
        'The application dependencies are not installed for this release.',
        '/',
        'Try again',
        'If this message continues, ask the system administrator to complete the release setup and provide the reference code above.',
    );
}
try {
    require $autoload;
} catch (Throwable $error) {
    $referenceCode = $newErrorCode('DEP');
    $logFailure($referenceCode, $error);
    $emitStartupError(503, $referenceCode, 'Qidus could not start', 'The application release could not load its dependencies.', '/', 'Try again');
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
            'Secure connection required',
            'For your security, this application is available only over HTTPS. Change the site address to begin with https://, then reload.',
            null,
            null,
            'If you are already using HTTPS, ask your hosting administrator to check how the web server reports secure requests to PHP. Reference code: ' . $referenceCode,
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
} catch (Throwable $error) {
    $referenceCode = $newErrorCode('BOOT');
    $path = parse_url((string)($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH) ?: '/';
    $logFailure($referenceCode, $error, (string)($_SERVER['REQUEST_METHOD'] ?? 'GET'), $path);
    $emitStartupError(
        503,
        $referenceCode,
        'Qidus is temporarily unavailable',
        'We could not connect to the services needed to start this page. Please try again shortly.',
        '/',
        'Try again',
        'If the problem continues, contact your system administrator and share this reference code: ' . $referenceCode,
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
    $emitStartupError(503, $referenceCode, 'Qidus could not start', 'A required application component could not be loaded.', '/', 'Try again');
}

$errorResponse = static function (
    ResponseInterface $response,
    int $status,
    string $referenceCode,
    string $title,
    string $message,
    ?string $actionUrl,
    ?string $actionLabel,
    string $helpText = 'If the problem continues, contact your system administrator and provide the reference code above.',
    ?string $signOutCsrf = null,
): ResponseInterface {
    $response->getBody()->write(ErrorPage::html($referenceCode, $title, $message, $actionUrl, $actionLabel, $helpText, $signOutCsrf));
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
            'Something went wrong',
            'Qidus could not complete this request. Your account information has not been shown on this error page.',
            '/',
            'Return to start',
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
            'Page not found',
            'The address may be incorrect, or this page may have moved.',
            '/login',
            'Go to sign in',
            'Check the address and try again. If you followed a link from inside Qidus, contact your administrator and share the reference code.',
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
            'Action not available',
            'This page does not support that kind of request. Return to the sign-in page and try the action again.',
            '/login',
            'Go to sign in',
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
        $actionLabel = $fallback['label'];
        return $errorResponse(
            new Response(),
            403,
            $referenceCode,
            'You do not have access to this page',
            'Your current account is not authorized to perform this action.',
            $actionUrl,
            $actionLabel,
            'Contact your Super Administrator if you believe your account should have access. Share the reference code above.',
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
    $emitStartupError(503, $referenceCode, 'Qidus is temporarily unavailable', 'We could not prepare the services needed to handle this page.', '/', 'Try again');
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
            'This form has expired',
            'For your security, we did not complete the sign-out request. Reload the page and try again.',
            $fallback['url'] ?? '/login',
            $fallback['label'] ?? 'Return to sign in',
        );
    }
    $sessions->signOut();
    return $response->withStatus(303)->withHeader('Location', '/login')->withHeader('Cache-Control', 'no-store');
});

if ($installed) {
    if (in_array($schemaVersion, ['1.0.0', '1.1.0', '1.2.0'], true)) {
        require_once $projectRoot . '/app/Platform/Access/PlatformPolicyUpgrader.php';
        $schemaVersion = PlatformPolicyUpgrader::upgradeIfNeeded($pdo, $schemaVersion);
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
    $app->get('/admin', static fn($request, $response) => $response->withStatus(303)->withHeader('Location', '/admin/overview'));
    $app->get('/admin/users', [$users, 'index']);
    $app->post('/admin/users', [$users, 'mutate']);

    // Dedicated Asset & Inventory department workspace (/asset/* avoids colliding
    // with the public/assets/ static browser-asset directory; lazy-loaded to remain
    // resilient against stale Composer authoritative class maps on source-only deploys).
    $app->get('/asset', static fn($request, $response) => $response->withStatus(303)->withHeader('Location', '/asset/dashboard'));
    $app->get('/asset/dashboard', static function ($request, $response) use ($projectRoot, $pdo, $sessions, $guard, $authorizer) {
        require_once $projectRoot . '/app/Modules/Assets/Application/DTOs/AssetDashboardSnapshot.php';
        require_once $projectRoot . '/app/Modules/Assets/Infrastructure/Persistence/AssetDashboardReadModel.php';
        require_once $projectRoot . '/app/Modules/Assets/Presentation/Web/AssetDashboardController.php';
        $controller = new AssetDashboardController(
            $sessions,
            $guard,
            $authorizer,
            new AssetDashboardReadModel($pdo),
        );
        return $controller->index($request, $response);
    });

    // Shared lazy-loader for Fixed Assets core routes (A-02..A-04, A-21, categories, numbering).
    $loadAssetCore = static function () use ($projectRoot, $pdo, $sessions, $guard, $authorizer, $audit): array {
        static $bag = null;
        if (is_array($bag)) {
            return $bag;
        }
        $files = [
            '/app/Platform/Calendar/EthiopianDate.php',
            '/app/Platform/Calendar/EthiopianCalendar.php',
            '/app/Platform/Money/EtbMoney.php',
            '/app/Platform/Numbering/SequenceNumberGenerator.php',
            '/app/Platform/Identification/QrCodeRenderer.php',
            '/app/Platform/Export/CsvExporter.php',
            '/app/Platform/Audit/BusinessAuditWriter.php',
            '/app/Modules/Assets/Application/DTOs/AssetDashboardSnapshot.php',
            '/app/Modules/Assets/Domain/AssetStatusWorkflow.php',
            '/app/Modules/Assets/Domain/AssetValidationException.php',
            '/app/Modules/Assets/Infrastructure/Repositories/AssetCategoryRepository.php',
            '/app/Modules/Assets/Infrastructure/Repositories/AssetLocationRepository.php',
            '/app/Modules/Assets/Infrastructure/Repositories/AssetRepository.php',
            '/app/Modules/Assets/Application/UseCases/RegisterAssetsUseCase.php',
            '/app/Modules/Assets/Application/UseCases/ManageAssetUseCase.php',
            '/app/Modules/Assets/Application/UseCases/ManageLocationsAndCategoriesUseCase.php',
            '/app/Modules/Assets/Presentation/Web/AssetWorkspaceContext.php',
            '/app/Modules/Assets/Presentation/Web/AssetRegisterController.php',
            '/app/Modules/Assets/Presentation/Web/AssetDetailController.php',
            '/app/Modules/Assets/Presentation/Web/AssetDirectoryController.php',
        ];
        foreach ($files as $rel) {
            require_once $projectRoot . $rel;
        }
        $ctx = new \App\Modules\Assets\Presentation\Web\AssetWorkspaceContext($pdo, $sessions, $guard, $authorizer);
        $categories = new \App\Modules\Assets\Infrastructure\Repositories\AssetCategoryRepository($pdo);
        $locations = new \App\Modules\Assets\Infrastructure\Repositories\AssetLocationRepository($pdo);
        $assets = new \App\Modules\Assets\Infrastructure\Repositories\AssetRepository($pdo);
        $sequences = new \App\Platform\Numbering\SequenceNumberGenerator($pdo);
        $businessAudit = new \App\Platform\Audit\BusinessAuditWriter($pdo);

        $bag = [
            'register' => new \App\Modules\Assets\Presentation\Web\AssetRegisterController(
                $ctx,
                $assets,
                $categories,
                $locations,
                $sequences,
                new \App\Modules\Assets\Application\UseCases\RegisterAssetsUseCase($pdo, $categories, $locations, $sequences, $businessAudit),
                $audit,
            ),
            'detail' => new \App\Modules\Assets\Presentation\Web\AssetDetailController(
                $ctx,
                $assets,
                $categories,
                $locations,
                new \App\Modules\Assets\Application\UseCases\ManageAssetUseCase($pdo, $assets, $categories, $locations, $sequences, $businessAudit),
            ),
            'directory' => new \App\Modules\Assets\Presentation\Web\AssetDirectoryController(
                $ctx,
                $locations,
                $categories,
                new \App\Modules\Assets\Application\UseCases\ManageLocationsAndCategoriesUseCase($locations, $categories, $businessAudit),
                $sequences,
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

    $app->get('/asset/locations', static fn($req, $res) => $loadAssetCore()['directory']->locationsIndex($req, $res));
    $app->post('/asset/locations', static fn($req, $res) => $loadAssetCore()['directory']->locationsSubmit($req, $res));
    $app->get('/asset/categories', static fn($req, $res) => $loadAssetCore()['directory']->categoriesIndex($req, $res));
    $app->post('/asset/categories', static fn($req, $res) => $loadAssetCore()['directory']->categoriesSubmit($req, $res));
    $app->get('/asset/numbering', static fn($req, $res) => $loadAssetCore()['directory']->numberingIndex($req, $res));
}

$app->run();
