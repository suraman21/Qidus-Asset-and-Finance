<?php

declare(strict_types=1);

namespace App\Platform\Notifications\Presentation\Web;

use App\Modules\Assets\Presentation\Web\AssetWorkspaceContext;
use App\Platform\Notifications\Infrastructure\NotificationRepository;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

final class NotificationController
{
    public function __construct(
        private readonly AssetWorkspaceContext $context,
        private readonly NotificationRepository $notifications,
    ) {
    }

    public function index(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        $actor = $this->context->requireBusinessUser();
        $userId = (int)$actor['id'];
        return $this->context->renderView(
            $response,
            'notifications/index.php',
            (string)$actor['display_name'],
            'notifications',
            \App\Platform\I18n\Translator::text('assets.notifications_title'),
            \App\Platform\I18n\Translator::text('assets.notifications_title'),
            [['label' => \App\Platform\I18n\Translator::text('assets.notifications_title'), 'url' => '/asset/notifications']],
            [
                'notifications' => $this->notifications->listForUser($userId),
                'unreadCount' => $this->notifications->unreadCount($userId),
            ],
        );
    }

    public function markRead(ServerRequestInterface $request, ResponseInterface $response, array $args): ResponseInterface
    {
        $actor = $this->context->requireBusinessUser();
        $body = $request->getParsedBody();
        $body = is_array($body) ? $body : [];
        if (!$this->context->validCsrf($body['_csrf'] ?? null)) {
            return $response->withStatus(403)->withHeader('Cache-Control', 'no-store, private');
        }
        $id = filter_var($args['id'] ?? null, FILTER_VALIDATE_INT);
        if (is_int($id) && $id > 0) {
            // Ownership is enforced in the UPDATE predicate; other users' IDs are indistinguishable from missing rows.
            $this->notifications->markRead((int)$actor['id'], $id);
        }
        return $response->withStatus(303)->withHeader('Location', '/asset/notifications')->withHeader('Cache-Control', 'no-store, private');
    }
}
