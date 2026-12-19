# Cron-safe Jobs and In-app Notifications

Track D PR #28 introduces a dependency-free MariaDB-backed job queue and a private in-app notification inbox. It is designed for shared hosting: a host cron invokes a bounded CLI worker; HTTP requests never execute queued work.

## Operational contract

- Queue payloads are JSON objects (never PHP serialization), with a bounded payload size and an opaque correlation ID.
- Enqueue supports an optional idempotency key so retrying a business action cannot duplicate the same logical task.
- Workers claim work atomically, honor `available_at`, and cap both batch size and runtime. A process crash leaves a lease that can expire and be reclaimed.
- Failures use bounded exponential backoff. After the configured attempt limit, the job is terminally failed. Logs include only the job type, correlation ID, and exception class; payloads and exception messages are not logged or exposed in a web page.
- Jobs are registered by explicit type-to-handler mapping; there is no dynamic class loading or eval from stored data.
- The worker is CLI-only and refuses web execution. Cron examples use absolute paths and the application PHP binary.
- In-app notifications are addressed to an existing user, contain bounded plain text and a validated local path, and are read only by their owner. Mark-read requests require CSRF.
- No email/SMS delivery, third-party queue, or new Composer dependency is introduced in this release.

## Shared-host cron

Run `php /absolute/path/to/project/bin/jobs-work.php --max=25 --time-limit=45` once per minute. The worker idempotently schedules a daily cleanup (180-day notification retention and 30-day terminal-job retention); multiple hosts can safely invoke the same cron. The worker exits cleanly when no due jobs remain. Keep the process and batch bounds conservative for the host's execution limits.

## Storage

`platform_jobs` holds execution state, retry timing, idempotency and opaque diagnostics. `user_notifications` holds the user-owned inbox. Both are created by a Phinx migration and are also created by the installer for fresh installations.
