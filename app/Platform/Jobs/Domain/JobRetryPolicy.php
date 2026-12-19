<?php

declare(strict_types=1);

namespace App\Platform\Jobs\Domain;

final class JobRetryPolicy
{
    public const int MAX_ATTEMPTS = 8;
    public const int MAX_BACKOFF_SECONDS = 3600;

    public function delaySeconds(int $attempt): int
    {
        $attempt = max(1, min($attempt, 20));
        return min(self::MAX_BACKOFF_SECONDS, 15 * (2 ** ($attempt - 1)));
    }

    public function shouldRetry(int $attempt, int $maxAttempts): bool
    {
        return $attempt < max(1, min(self::MAX_ATTEMPTS, $maxAttempts));
    }
}
