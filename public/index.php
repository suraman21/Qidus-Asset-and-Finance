<?php

declare(strict_types=1);

use App\Core\Config\Settings;
use App\Core\Database\PdoFactory;
use App\Platform\Access\AuthorizationGuard;
use App\Platform\Access\CasbinAuthorizer;
use App\Platform\Audit\SecurityAuditWriter;
use App\Platform\Identity\AccountManagementService;
use App\Platform\Identity\Authentication\LoginThrottle;
use App\Platform\Identity\Authentication\SessionManager;
use App\Platform\Identity\Presentation\Web\InstallerController;
use App\Platform\Identity\Presentation\Web\LoginController;
use App\Platform\Identity\Presentation\Web\UserManagementController;
use App\Core\Security\AccessDeniedException;
use DI\ContainerBuilder;
use Slim\Factory\AppFactory;
use Slim\Psr7\Response;

$autoload = dirname(__DIR__) . '/vendor/autoload.php';
if (!is_file($autoload)) {
    http_response_code(503);
    header('Content-Type: text/plain; charset=utf-8');
    header('Cache-Control: no-store');
    echo 'Qidus dependencies have not been installed for this release.';
    exit;
}
require $autoload;

$settings = Settings::fromEnvironment();
$isHttps = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
if ($settings->isProduction() && !$isHttps) {
    http_response_code(400);
    header('Content-Type: text/plain; charset=utf-8');
    header('Cache-Control: no-store');
    echo 'HTTPS is required.';
    exit;
}
try {
    $builder = new ContainerBuilder();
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
    error_log('Qidus bootstrap unavailable; type=' . get_class($error));
    http_response_code(503);
    header('Content-Type: text/plain; charset=utf-8');
    header('Cache-Control: no-store');
    echo 'Qidus is temporarily unavailable. Verify the application environment and database connection.';
    exit;
}

header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('Referrer-Policy: strict-origin-when-cross-origin');
header('Permissions-Policy: camera=(), microphone=(), geolocation=()');
if ($isHttps) {
    header('Strict-Transport-Security: max-age=15552000');
}
header("Content-Security-Policy: default-src 'self'; base-uri 'self'; form-action 'self'; frame-ancestors 'none'; object-src 'none'; script-src 'self'; style-src 'self'");

$app = AppFactory::create();
$app->addRoutingMiddleware();
$app->addErrorMiddleware(false, false, false);

$audit = new SecurityAuditWriter($pdo);
$rateKey = $settings->get('QIDUS_RATE_LIMIT_KEY', '');
$throttle = new LoginThrottle($pdo, (string)$rateKey);
$installer = new InstallerController($pdo, $settings, $sessions, $audit, $throttle);
$login = new LoginController($pdo, $sessions, $throttle, $audit, $settings);
$installed = false;
try {
    $installed = (int)$pdo->query('SELECT COUNT(*) FROM installation_state WHERE id=1')->fetchColumn() === 1;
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
$app->post('/logout', static function ($request, $response) use ($sessions) {
    $body = $request->getParsedBody();
    $body = is_array($body) ? $body : [];
    if (!$sessions->validCsrf($body['_csrf'] ?? null)) {
        return $response->withStatus(403)->withHeader('Cache-Control', 'no-store');
    }
    $sessions->signOut();
    return $response->withStatus(303)->withHeader('Location', '/login')->withHeader('Cache-Control', 'no-store');
});

if ($installed) {
    $authorizer = new CasbinAuthorizer($pdo, dirname(__DIR__) . '/config/casbin-model.conf');
    $guard = new AuthorizationGuard($pdo, $sessions, $authorizer);
    $accountService = new AccountManagementService($pdo, $audit);
    $users = new UserManagementController($pdo, $sessions, $guard, $accountService, $throttle);
    $app->get('/admin/users', [$users, 'index']);
    $app->post('/admin/users', [$users, 'mutate']);
}

$app->add(static function ($request, $handler) {
    try {
        return $handler->handle($request);
    } catch (AccessDeniedException $error) {
        $response = new Response();
        if (empty($_SESSION['user_id'])) {
            return $response->withStatus(303)->withHeader('Location', '/login')->withHeader('Cache-Control', 'no-store');
        }
        $response->getBody()->write('Access denied.');
        return $response->withStatus(403)->withHeader('Content-Type', 'text/plain; charset=utf-8')->withHeader('Cache-Control', 'no-store');
    }
});

$app->run();
