#!/usr/bin/env php
<?php

declare(strict_types=1);

use App\Core\Config\Settings;
use App\Core\Database\PdoFactory;
use App\Platform\Jobs\Application\JobWorker;
use App\Platform\Jobs\Domain\JobRetryPolicy;
use App\Platform\Jobs\Infrastructure\JobQueueRepository;
use App\Platform\Logging\AppLogger;
use App\Platform\Notifications\Application\PruneNotificationsJob;
use App\Platform\Notifications\Infrastructure\NotificationRepository;

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit(1);
}

$options = getopt('', ['queue:', 'max:', 'time-limit:', 'no-schedule', 'help']);
if (isset($options['help'])) {
    fwrite(STDOUT, "Usage: php bin/jobs-work.php [--queue=default] [--max=25] [--time-limit=45] [--no-schedule]\n");
    exit(0);
}

$queueName = is_string($options['queue'] ?? null) ? $options['queue'] : 'default';
$maxJobs = filter_var($options['max'] ?? 25, FILTER_VALIDATE_INT);
$timeLimit = filter_var($options['time-limit'] ?? 45, FILTER_VALIDATE_INT);
if (preg_match('/\A[a-z][a-z0-9_.-]{0,79}\z/D', $queueName) !== 1 || !is_int($maxJobs) || !is_int($timeLimit)) {
    fwrite(STDERR, "Invalid queue or numeric limit.\n");
    exit(2);
}

$root = dirname(__DIR__);
$autoload = $root . '/vendor/autoload.php';
if (!is_file($autoload)) {
    fwrite(STDERR, "Composer autoloader is missing.\n");
    exit(2);
}
require $autoload;

try {
    $settings = Settings::fromEnvironment();
    $pdo = PdoFactory::create($settings);
    $queue = new JobQueueRepository($pdo);
    $notifications = new NotificationRepository($pdo);

    // Daily idempotent maintenance task. Repeated cron invocations enqueue at most
    // one prune task per UTC date, even when multiple hosts run the same command.
    if (!isset($options['no-schedule'])) {
        $date = gmdate('Ymd');
        $queue->enqueue('notifications.prune', ['retention_days' => 180], $queueName, 'notifications-prune-' . $date, 3);
    }

    $worker = new JobWorker(
        $queue,
        ['notifications.prune' => new PruneNotificationsJob($notifications, $queue)],
        new JobRetryPolicy(),
        new AppLogger($root . '/storage/logs/app.log'),
    );
    $result = $worker->run($queueName, $maxJobs, $timeLimit);
    fwrite(STDOUT, json_encode($result, JSON_THROW_ON_ERROR) . PHP_EOL);
    exit($result['failed'] > 0 ? 1 : 0);
} catch (Throwable $error) {
    // Do not print exception message: database errors may contain SQL or host details.
    fwrite(STDERR, 'Job worker stopped (' . get_class($error) . ').' . PHP_EOL);
    exit(1);
}
