<?php

declare(strict_types=1);

namespace App\Platform\Logging;

use DateTimeZone;
use Monolog\Formatter\LineFormatter;
use Monolog\Handler\StreamHandler;
use Monolog\Level;
use Monolog\Logger;
use Throwable;

/**
 * Structured technical logger backed by Monolog.
 * Writes append-only lines under storage/logs/app.log; never logs secrets or crashes requests.
 */
final class AppLogger
{
    private ?Logger $logger = null;

    public function __construct(private readonly string $logFilePath)
    {
        try {
            $dir = dirname($logFilePath);
            if (is_dir($dir) && is_writable($dir)) {
                $handler = new StreamHandler($logFilePath, Level::Info, true, 0640);
                $handler->setFormatter(new LineFormatter("[%datetime%] %level_name%: %message% %context%\n", 'Y-m-d\TH:i:sP', false, true));
                $logger = new Logger('qidus', [$handler], [], new DateTimeZone('UTC'));
                $this->logger = $logger;
            }
        } catch (Throwable) {
            $this->logger = null;
        }
    }

    /** @param array<string, scalar|null> $context */
    public function info(string $message, array $context = []): void
    {
        $this->write('info', $message, $context);
    }

    /** @param array<string, scalar|null> $context */
    public function warning(string $message, array $context = []): void
    {
        $this->write('warning', $message, $context);
    }

    /** @param array<string, scalar|null> $context */
    public function error(string $message, array $context = []): void
    {
        $this->write('error', $message, $context);
    }

    /** @param array<string, scalar|null> $context */
    private function write(string $level, string $message, array $context): void
    {
        $safeMsg = preg_replace('/[\r\n\t]+/', ' ', $message) ?? $message;
        try {
            if ($this->logger !== null) {
                $this->logger->{$level}($safeMsg, $context);
                return;
            }
        } catch (Throwable) {
            // Fall through to PHP error_log below.
        }
        error_log('QIDUS ' . strtoupper($level) . ' ' . $safeMsg . ' ' . json_encode($context, JSON_INVALID_UTF8_SUBSTITUTE | JSON_UNESCAPED_SLASHES));
    }
}
