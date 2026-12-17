<?php

declare(strict_types=1);

namespace App\Platform\Identity\Presentation\Web;

use App\Core\Config\Settings;
use App\Platform\Access\PlatformPolicyUpgrader;
use App\Platform\Audit\SecurityAuditWriter;
use App\Platform\Identity\Authentication\LoginThrottle;
use App\Platform\Identity\Authentication\SessionManager;
use App\Platform\Identity\PasswordPolicy;
use PDO;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Throwable;

final class InstallerController
{
    public function __construct(
        private readonly PDO $pdo,
        private readonly Settings $settings,
        private readonly SessionManager $sessions,
        private readonly SecurityAuditWriter $audit,
        private readonly LoginThrottle $throttle,
    ) {
    }

    public function show(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        if ($this->isInstalled()) {
            return $response->withStatus(303)->withHeader('Location', '/login')->withHeader('Cache-Control', 'no-store');
        }
        return $this->render($response, null);
    }

    public function install(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        $data = $request->getParsedBody();
        $data = is_array($data) ? $data : [];
        if ($this->isInstalled()) {
            return $response->withStatus(303)->withHeader('Location', '/login')->withHeader('Cache-Control', 'no-store');
        }
        if (!$this->sessions->validCsrf($data['_csrf'] ?? null)) {
            return $this->render($response, 'Setup form expired. Reload and try again.', 403);
        }
        $ip = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
        $requestId = bin2hex(random_bytes(16));
        try {
            $expectedKey = $this->settings->get('QIDUS_INSTALL_KEY');
            $providedKey = $data['install_key'] ?? null;
            if (!is_string($expectedKey) || strlen($expectedKey) < 32 || !is_string($providedKey)
                || !hash_equals($expectedKey, $providedKey)) {
                return $this->render($response, 'Setup could not be authorized. Check the installation instructions.', 403);
            }
            $this->ensureSchema();
            $key = $this->settings->required('QIDUS_RATE_LIMIT_KEY');
            $throttle = new LoginThrottle($this->pdo, $key);
            $rate = $throttle->checkAndConsume('installer', (string)$ip, 5, 900);
            if (!$rate['allowed']) {
                $response = $response->withHeader('Retry-After', (string)max(1, $rate['retry_after']));
                return $this->render($response, 'Too many setup attempts. Wait before trying again.', 429);
            }

            $username = $data['username'] ?? null;
            $displayName = $data['display_name'] ?? null;
            $email = $data['email'] ?? null;
            $password = $data['password'] ?? null;
            $confirmation = $data['password_confirmation'] ?? null;
            foreach ([$username,$displayName,$password,$confirmation] as $value) {
                if (!is_string($value)) {
                    return $this->render($response, 'Complete all required fields with valid text.', 422);
                }
            }
            if ($email !== null && !is_string($email)) {
                return $this->render($response, 'Email must be text.', 422);
            }
            $username = trim($username);
            $displayName = trim($displayName);
            if (!preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]{2,63}$/D', $username)) {
                return $this->render($response, 'Choose a username of 3–64 letters, numbers, dots, dashes or underscores.', 422);
            }
            if ($displayName === '' || mb_strlen($displayName, 'UTF-8') > 160) {
                return $this->render($response, 'Display name is required and must be 160 characters or fewer.', 422);
            }
            if ($email !== null && trim($email) !== '' && (strlen($email) > 254 || !filter_var($email, FILTER_VALIDATE_EMAIL))) {
                return $this->render($response, 'Email address is invalid.', 422);
            }
            if (!hash_equals($password, $confirmation)) {
                return $this->render($response, 'Password confirmation does not match.', 422);
            }
            PasswordPolicy::validate($password);

            $lock = $this->pdo->query("SELECT GET_LOCK('qidus_identity_install', 10)")->fetchColumn();
            if ((int)$lock !== 1) {
                throw new \RuntimeException('Could not acquire installation lock.');
            }
            try {
                if ($this->isInstalled()) {
                    return $response->withStatus(303)->withHeader('Location', '/login')->withHeader('Cache-Control', 'no-store');
                }
                $this->pdo->beginTransaction();
                $role = $this->pdo->prepare("INSERT INTO roles (name,description,is_system) VALUES ('super_admin','Technical account and platform identity administration only',1)");
                $role->execute();
                $roleId = (int)$this->pdo->lastInsertId();
                $user = $this->pdo->prepare(
                    'INSERT INTO users (username,username_normalized,display_name,email,password_hash,status)
                     VALUES (:username,:normalized,:name,:email,:hash,\'active\')'
                );
                $email = is_string($email) && trim($email) !== '' ? mb_strtolower(trim($email), 'UTF-8') : null;
                $user->execute([
                    'username' => $username,
                    'normalized' => mb_strtolower($username, 'UTF-8'),
                    'name' => $displayName,
                    'email' => $email,
                    'hash' => password_hash($password, PASSWORD_DEFAULT),
                ]);
                $userId = (int)$this->pdo->lastInsertId();
                $assignment = $this->pdo->prepare('INSERT INTO user_roles (user_id,role_id) VALUES (:user,:role)');
                $assignment->execute(['user' => $userId, 'role' => $roleId]);
                $this->insertPolicy('g', ['user:' . $userId, 'super_admin']);
                foreach (['view','create','update','deactivate','reset'] as $action) {
                    $this->insertPolicy('p', ['super_admin','platform:identity:accounts',$action]);
                }
                foreach (['view','create','assign'] as $action) {
                    $this->insertPolicy('p', ['super_admin','platform:identity:roles',$action]);
                }
                $this->insertPolicy('p', ['super_admin','platform:system:overview','view']);
                $assetRole = $this->pdo->prepare(
                    'INSERT INTO roles (name,description,is_system) VALUES (:name,:description,1)'
                );
                $assetRole->execute([
                    'name' => PlatformPolicyUpgrader::ASSET_MANAGER_ROLE,
                    'description' => PlatformPolicyUpgrader::ASSET_MANAGER_DESCRIPTION,
                ]);
                foreach (PlatformPolicyUpgrader::ASSET_MANAGER_POLICIES as [$resource, $action]) {
                    $this->insertPolicy('p', [
                        PlatformPolicyUpgrader::ASSET_MANAGER_ROLE,
                        $resource,
                        $action,
                    ]);
                }
                PlatformPolicyUpgrader::seedDefaultAssetSequences($this->pdo);
                $this->audit->record($userId, 'identity.installation.bootstrap_completed', 'user', (string)$userId, 'success', $requestId, is_string($ip) ? $ip : null);
                $state = $this->pdo->prepare('INSERT INTO installation_state (id,installed_at,installed_by_user_id,schema_version) VALUES (1,UTC_TIMESTAMP(6),:user,:version)');
                $state->execute(['user' => $userId, 'version' => PlatformPolicyUpgrader::CURRENT_SCHEMA_VERSION]);
                $this->pdo->commit();
            } catch (Throwable $error) {
                if ($this->pdo->inTransaction()) { $this->pdo->rollBack(); }
                throw $error;
            } finally {
                $this->pdo->query("SELECT RELEASE_LOCK('qidus_identity_install')");
            }
            return $response->withStatus(303)->withHeader('Location', '/login?setup=complete')->withHeader('Cache-Control', 'no-store');
        } catch (Throwable $error) {
            error_log('Qidus first-admin setup failed; request=' . $requestId . '; type=' . get_class($error));
            return $this->render($response, 'Setup could not be completed. Verify the database and installation settings.', 503);
        }
    }

    private function insertPolicy(string $type, array $values): void
    {
        $padded = array_pad($values, 6, '');
        $hash = hash('sha256', json_encode([$type, $padded], JSON_THROW_ON_ERROR), true);
        $statement = $this->pdo->prepare('INSERT INTO casbin_rule (ptype,v0,v1,v2,v3,v4,v5,rule_hash) VALUES (:ptype,:v0,:v1,:v2,:v3,:v4,:v5,:hash)');
        $statement->execute(['ptype' => $type, 'v0' => $padded[0], 'v1' => $padded[1], 'v2' => $padded[2], 'v3' => $padded[3], 'v4' => $padded[4], 'v5' => $padded[5], 'hash' => $hash]);
    }

    private function ensureSchema(): void
    {
        $schema = dirname(__DIR__, 5) . '/database/schema/identity.sql';
        if (!is_readable($schema)) { throw new \RuntimeException('Identity schema bootstrap is unavailable.'); }
        $sql = file_get_contents($schema);
        if (!is_string($sql)) { throw new \RuntimeException('Identity schema could not be read.'); }
        $sql = preg_replace('/^\s*--.*$/m', '', $sql) ?? $sql;
        foreach (preg_split('/;\s*(?:\r?\n|$)/', $sql, -1, PREG_SPLIT_NO_EMPTY) as $statement) {
            $statement = trim($statement);
            if ($statement !== '' && !str_starts_with($statement, '--')) {
                $this->pdo->exec($statement);
            }
        }
        require_once dirname(__DIR__, 3) . '/Access/PlatformPolicyUpgrader.php';
        PlatformPolicyUpgrader::ensureAssetSchema($this->pdo);
    }

    private function isInstalled(): bool
    {
        try {
            return (int)$this->pdo->query('SELECT COUNT(*) FROM installation_state WHERE id=1')->fetchColumn() === 1;
        } catch (Throwable) {
            return false;
        }
    }

    private function render(ResponseInterface $response, ?string $error, int $status = 200): ResponseInterface
    {
        $csrfToken = $this->sessions->csrfToken();
        $response = $response->withStatus($status)->withHeader('Content-Type', 'text/html; charset=utf-8')->withHeader('Cache-Control', 'no-store, private');
        ob_start();
        require dirname(__DIR__, 5) . '/resources/views/auth/installer.php';
        $response->getBody()->write((string)ob_get_clean());
        return $response;
    }
}
