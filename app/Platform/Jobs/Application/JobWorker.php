<?php

declare(strict_types=1);

namespace App\Platform\Jobs\Application;

use App\Platform\Jobs\Domain\JobHandlerInterface;
use App\Platform\Jobs\Domain\JobRetryPolicy;
use App\Platform\Jobs\Infrastructure\JobQueueRepository;
use App\Platform\Logging\AppLogger;
use Throwable;

final class JobWorker
{
    /** @param array<string, JobHandlerInterface> $handlers */
    public function __construct(
        private readonly JobQueueRepository $queue,
        private readonly array $handlers,
        private readonly JobRetryPolicy $retryPolicy,
        private readonly AppLogger $logger,
    ) {
    }

    /** @return array{processed:int,succeeded:int,failed:int} */
    public function run(string $queueName, int $maxJobs, int $timeLimitSeconds): array
    {
        $maxJobs = max(1, min(100, $maxJobs));
        $timeLimitSeconds = max(1, min(300, $timeLimitSeconds));
        $deadline = microtime(true) + $timeLimitSeconds;
        $result = ['processed' => 0, 'succeeded' => 0, 'failed' => 0];

        while ($result['processed'] < $maxJobs && microtime(true) < $deadline) {
            $job = $this->queue->claimNext($queueName);
            if ($job === null) {
                break;
            }
            $result['processed']++;
            try {
                $handler = $this->handlers[$job['type']] ?? null;
                if (!$handler instanceof JobHandlerInterface) {
                    throw new \RuntimeException('No registered handler for job type.');
                }
                $handler->handle($job['payload']);
                $this->queue->markSucceeded($job['id']);
                $result['succeeded']++;
                $this->logger->info('platform.job.succeeded', [
                    'job_type' => $job['type'],
                    'correlation_id' => $job['correlation_id'],
                ]);
            } catch (Throwable $error) {
                $this->queue->markFailed(
                    $job['id'],
                    $job['attempt'],
                    $job['max_attempts'],
                    get_class($error),
                    $this->retryPolicy->delaySeconds($job['attempt']),
                );
                $result['failed']++;
                // Never log job payloads, exception messages, or stack traces: a task can
                // carry business data and exception text can contain query/user input.
                $this->logger->error('platform.job.failed', [
                    'job_type' => $job['type'],
                    'correlation_id' => $job['correlation_id'],
                    'exception_class' => get_class($error),
                    'attempt' => $job['attempt'],
                ]);
            }
        }
        return $result;
    }
}
