<?php

declare(strict_types=1);

namespace App\Platform\Monitoring\Presentation\Web;

use App\Platform\Access\AuthorizationGuard;
use App\Platform\Identity\Authentication\SessionManager;
use PDO;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Throwable;

final class SystemOverviewController
{
    private const RESOURCE = 'platform:system:overview';

    public function __construct(
        private readonly PDO $pdo,
        private readonly SessionManager $sessions,
        private readonly AuthorizationGuard $authorization,
    ) {
    }

    public function index(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        $actor = $this->authorization->require((int)($_SESSION['user_id'] ?? 0), self::RESOURCE, 'view');
        $counts = ['total' => null, 'active' => null, 'disabled' => null, 'locked' => null];
        $databaseStatus = 'unavailable';
        try {
            $this->pdo->query('SELECT 1')->fetchColumn();
            $databaseStatus = 'connected';
            $counts = ['total' => 0, 'active' => 0, 'disabled' => 0, 'locked' => 0];
            $statement = $this->pdo->query("SELECT status, COUNT(*) AS total FROM users GROUP BY status");
            foreach ($statement->fetchAll(PDO::FETCH_ASSOC) as $row) {
                $status = (string)($row['status'] ?? '');
                $count = (int)($row['total'] ?? 0);
                if (array_key_exists($status, $counts)) {
                    $counts[$status] = $count;
                    $counts['total'] += $count;
                }
            }
        } catch (Throwable) {
            // Do not render database exceptions or SQL details to the administrator.
            $databaseStatus = 'unavailable';
        }

        $actorName = (string)($actor['display_name'] ?? 'Administrator');
        $csrfToken = $this->sessions->csrfToken();
        $assetRoot = dirname(__DIR__, 5) . '/public';
        $assetUrl = static fn(string $path): string => htmlspecialchars(\App\Core\Http\AssetUrl::versioned($path, $assetRoot), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $iconSprite = $assetUrl('/assets/icons/system.svg');
        $stylesheet = $assetUrl('/assets/css/admin-overview.css');
        ob_start();
        require dirname(__DIR__, 5) . '/resources/views/platform/overview.php';
        $response->getBody()->write((string)ob_get_clean());
        return $response->withHeader('Content-Type', 'text/html; charset=utf-8')->withHeader('Cache-Control', 'no-store, private');
    }
}
