<?php

declare(strict_types=1);

namespace App\Platform\Identity\Presentation\Web;

use App\Core\Config\Settings;
use App\Platform\Audit\SecurityAuditWriter;
use App\Platform\Identity\Authentication\LoginThrottle;
use App\Platform\Identity\Authentication\SessionManager;
use App\Platform\Identity\Authentication\UsernamePasswordAdapter;
use PDO;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

final class LoginController
{
    /** @var ?callable(int): string */
    private $homeResolver;

    /** @param ?callable(int): string $homeResolver */
    public function __construct(
        private readonly PDO $pdo,
        private readonly SessionManager $sessions,
        private readonly LoginThrottle $throttle,
        private readonly SecurityAuditWriter $audit,
        private readonly Settings $settings,
        ?callable $homeResolver = null,
    ) {
        $this->homeResolver = $homeResolver;
    }

    public function show(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        $current = $this->sessions->currentUser($this->pdo);
        if ($current !== null) {
            return $this->redirect($response, $this->resolveHome((int)($current['id'] ?? 0)));
        }
        return $this->render($response, 'auth/login.php', [
            'csrfToken' => $this->sessions->csrfToken(),
            'errorMessage' => null,
            'usernameValue' => '',
        ]);
    }

    public function signIn(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        $body = $request->getParsedBody();
        $data = is_array($body) ? $body : [];
        $username = $data['username'] ?? null;
        $password = $data['password'] ?? null;
        $ip = $this->clientIp();
        $requestId = $this->requestId();

        if (!$this->sessions->validCsrf($data['_csrf'] ?? null)) {
            return $this->renderError($response, 403, 'Your sign-in form expired. Refresh the page and try again.', is_string($username) ? $username : '');
        }
        if (!is_string($username) || !is_string($password) || strlen($username) > 64 || strlen($password) > 4096) {
            return $this->renderError($response, 422, 'Enter a valid username and password.', '');
        }
        $username = trim($username);
        if ($username === '' || $password === '') {
            return $this->renderError($response, 422, 'Enter your username and password.', $username);
        }

        try {
            $key = $this->settings->required('QIDUS_RATE_LIMIT_KEY');
            $accountLimit = $this->throttle->checkAndConsume('account', mb_strtolower($username, 'UTF-8'), 5, 900);
            $ipLimit = $this->throttle->checkAndConsume('ip', $ip, 30, 900);
            if (!$accountLimit['allowed'] || !$ipLimit['allowed']) {
                $retry = max($accountLimit['retry_after'], $ipLimit['retry_after']);
                $response = $response->withStatus(429)->withHeader('Retry-After', (string)max(1, $retry));
                return $this->render($response, 'auth/login.php', [
                    'csrfToken' => $this->sessions->csrfToken(),
                    'errorMessage' => 'Too many sign-in attempts. Please wait before trying again.',
                    'usernameValue' => $username,
                ]);
            }

            $adapter = new UsernamePasswordAdapter($this->pdo, $username, $password);
            $result = $adapter->authenticate();
            if (!$result->isValid() || $adapter->authenticatedAccount() === null) {
                $this->audit->record(null, 'identity.login.failed', 'login_identifier', hash_hmac('sha256', mb_strtolower($username, 'UTF-8'), $key), 'denied', $requestId, $ip);
                return $this->renderError($response, 401, 'Username or password is incorrect.', $username);
            }

            $account = $adapter->authenticatedAccount();
            $this->pdo->beginTransaction();
            try {
                $update = $this->pdo->prepare('UPDATE users SET last_login_at=UTC_TIMESTAMP(6) WHERE id=:id AND status=\'active\'');
                $update->execute(['id' => (int)$account['id']]);
                if ($update->rowCount() !== 1) {
                    throw new \RuntimeException('Account state changed during sign-in.');
                }
                $this->audit->record((int)$account['id'], 'identity.login.succeeded', 'user', (string)$account['id'], 'success', $requestId, $ip);
                $this->pdo->commit();
            } catch (\Throwable $error) {
                if ($this->pdo->inTransaction()) {
                    $this->pdo->rollBack();
                }
                throw $error;
            }

            $this->throttle->clear('account', mb_strtolower($username, 'UTF-8'));
            $this->sessions->signIn($account);
            return $this->redirect($response, $this->resolveHome((int)$account['id']));
        } catch (\Throwable $error) {
            error_log('Qidus sign-in failed; request=' . $requestId . '; type=' . get_class($error));
            return $this->renderError($response, 503, 'Sign-in is temporarily unavailable. Please try again.', $username);
        }
    }

    private function renderError(ResponseInterface $response, int $status, string $message, string $username): ResponseInterface
    {
        $response = $response->withStatus($status);
        return $this->render($response, 'auth/login.php', [
            'csrfToken' => $this->sessions->csrfToken(),
            'errorMessage' => $message,
            'usernameValue' => $username,
        ]);
    }

    private function render(ResponseInterface $response, string $view, array $variables): ResponseInterface
    {
        extract($variables, EXTR_SKIP);
        ob_start();
        require dirname(__DIR__, 5) . '/resources/views/' . $view;
        $html = ob_get_clean();
        $response->getBody()->write((string)$html);
        return $response->withHeader('Content-Type', 'text/html; charset=utf-8')->withHeader('Cache-Control', 'no-store, private');
    }

    private function resolveHome(int $userId): string
    {
        if ($this->homeResolver !== null) {
            return ($this->homeResolver)($userId);
        }
        return '/admin/overview';
    }

    private function redirect(ResponseInterface $response, string $path): ResponseInterface
    {
        return $response->withStatus(303)->withHeader('Location', $path)->withHeader('Cache-Control', 'no-store');
    }

    private function clientIp(): string
    {
        $remote = $_SERVER['REMOTE_ADDR'] ?? '';
        return is_string($remote) && filter_var($remote, FILTER_VALIDATE_IP) ? $remote : 'unknown';
    }

    private function requestId(): string
    {
        return sprintf('%08x-%04x-4%03x-%04x-%012x', random_int(0, 0xffffffff), random_int(0, 0xffff), random_int(0, 0xfff), random_int(0, 0x3fff) | 0x8000, random_int(0, 0xffffffffffff));
    }
}
