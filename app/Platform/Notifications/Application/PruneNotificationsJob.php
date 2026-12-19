<?php

declare(strict_types=1);

namespace App\Platform\Notifications\Application;

use App\Platform\Jobs\Domain\JobHandlerInterface;
use App\Platform\Jobs\Infrastructure\JobQueueRepository;
use App\Platform\Notifications\Infrastructure\NotificationRepository;

final class PruneNotificationsJob implements JobHandlerInterface
{
    public function __construct(
        private readonly NotificationRepository $notifications,
        private readonly JobQueueRepository $queue,
    )
    {
    }

    /** @param array<string, mixed> $payload */
    public function handle(array $payload): void
    {
        $days = filter_var($payload['retention_days'] ?? 180, FILTER_VALIDATE_INT);
        $this->notifications->pruneOlderThan(is_int($days) ? $days : 180);
        $this->queue->pruneFinishedOlderThan(30);
    }
}
