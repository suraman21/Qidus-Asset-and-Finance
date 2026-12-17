<?php

declare(strict_types=1);

namespace App\Platform\Identity\Authentication;

use App\Core\Config\Settings;
use PDO;

final class SessionManager
{
    public function start(Settings $settings): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }
        ini_set('session.use_strict_mode', '1');
        ini_set('session.use_only_cookies', '1');
        ini_set('session.use_trans_sid', '0');
        ini_set('session.gc_maxlifetime', '28800');
        $privateSessionPath = dirname(__DIR__, 4) . '/storage/sessions';
        if (!is_dir($privateSessionPath) || !is_writable($privateSessionPath)) {
            throw new \RuntimeException('Private session storage is missing or not writable.');
        }
        if (session_save_path($privateSessionPath) === false) {
            throw new \RuntimeException('Could not configure private session storage.');
        }
        session_name('QIDUSSESSID');
        session_set_cookie_params([
            'lifetime' => 0,
            'path' => '/',
            'secure' => $settings->isProduction() || (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off'),
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        if (!session_start()) {
            throw new \RuntimeException('Could not start secure session.');
        }
    }

    public function signIn(array $account): void
    {
        $preservedLocale = isset($_SESSION['qidus_locale']) && in_array($_SESSION['qidus_locale'], ['en', 'am'], true)
            ? $_SESSION['qidus_locale']
            : null;
        if (!session_regenerate_id(true)) {
            throw new \RuntimeException('Could not rotate session identifier.');
        }
        $_SESSION = [];
        if ($preservedLocale !== null) {
            $_SESSION['qidus_locale'] = $preservedLocale;
        }
        $_SESSION['user_id'] = (int)$account['id'];
        $_SESSION['session_version'] = (int)$account['session_version'];
        $_SESSION['authz_version'] = (int)($account['authz_version'] ?? 1);
        $_SESSION['auth_started_at'] = time();
        $_SESSION['last_activity_at'] = time();
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }

    public function signOut(): void
    {
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();
            setcookie(session_name(), '', [
                'expires' => time() - 42000,
                'path' => $params['path'] ?: '/',
                'domain' => $params['domain'] ?? '',
                'secure' => (bool)$params['secure'],
                'httponly' => true,
                'samesite' => 'Lax',
            ]);
        }
        session_destroy();
    }

    public function csrfToken(): string
    {
        if (!isset($_SESSION['csrf_token']) || !is_string($_SESSION['csrf_token'])) {
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        }
        return $_SESSION['csrf_token'];
    }

    public function validCsrf(mixed $candidate): bool
    {
        return is_string($candidate)
            && isset($_SESSION['csrf_token'])
            && is_string($_SESSION['csrf_token'])
            && hash_equals($_SESSION['csrf_token'], $candidate);
    }

    /** Every protected request checks current account status and version. */
    public function currentUser(PDO $pdo): ?array
    {
        $userId = filter_var($_SESSION['user_id'] ?? null, FILTER_VALIDATE_INT);
        $startedAt = filter_var($_SESSION['auth_started_at'] ?? null, FILTER_VALIDATE_INT);
        $lastActivity = filter_var($_SESSION['last_activity_at'] ?? null, FILTER_VALIDATE_INT);
        if (!$userId || !$startedAt || !$lastActivity || time() - $startedAt > 28800 || time() - $lastActivity > 1800) {
            $this->clearCurrentSession();
            return null;
        }

        $statement = $pdo->prepare('SELECT id,username,display_name,status,session_version,authz_version FROM users WHERE id=:id LIMIT 1');
        $statement->execute(['id' => $userId]);
        $user = $statement->fetch(PDO::FETCH_ASSOC);
        if (!is_array($user) || $user['status'] !== 'active'
            || (int)$user['session_version'] !== (int)($_SESSION['session_version'] ?? 0)
            || (isset($_SESSION['authz_version']) && (int)$user['authz_version'] !== (int)$_SESSION['authz_version'])) {
            $this->clearCurrentSession();
            return null;
        }

        $_SESSION['last_activity_at'] = time();
        return $user;
    }

    private function clearCurrentSession(): void
    {
        $preservedLocale = isset($_SESSION['qidus_locale']) && in_array($_SESSION['qidus_locale'], ['en', 'am'], true)
            ? $_SESSION['qidus_locale']
            : null;
        $_SESSION = [];
        if ($preservedLocale !== null) {
            $_SESSION['qidus_locale'] = $preservedLocale;
        }
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_regenerate_id(true);
        }
    }
}
