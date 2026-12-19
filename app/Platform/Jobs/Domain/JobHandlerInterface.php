<?php

declare(strict_types=1);

namespace App\Platform\Jobs\Domain;

interface JobHandlerInterface
{
    /** @param array<string, mixed> $payload */
    public function handle(array $payload): void;
}
