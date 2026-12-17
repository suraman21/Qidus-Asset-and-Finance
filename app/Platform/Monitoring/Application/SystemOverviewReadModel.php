<?php

declare(strict_types=1);

namespace App\Platform\Monitoring\Application;

use DateTimeImmutable;
use DateTimeZone;
use PDO;
use Throwable;

/**
 * Bounded, read-only technical monitoring queries for /admin/overview.
 *
 * Accepts only non-secret configuration flags (never Settings or credentials)
 * and queries strictly allowlisted identity/security metadata tables.
 */
final class SystemOverviewReadModel
{
    private const RECENT_ACTIVITY_LIMIT = 10;
    private const FAILED_LOGIN_WARNING_THRESHOLD = 5;

    /** @var array<string,string> Allowlisted technical audit event labels. */
    private const EVENT_LABELS = [
        'identity.installation.bootstrap_completed' => 'Initial platform setup completed',
        'identity.schema.upgraded' => 'Platform policy schema upgraded',
        'identity.login.succeeded' => 'Account sign-in succeeded',
        'identity.login.failed' => 'Account sign-in denied',
        'identity.role.created' => 'Role definition created',
        'identity.account.created' => 'Platform account created',
        'identity.account.updated' => 'Platform account updated',
        'identity.account.activated' => 'Platform account activated',
        'identity.account.deactivated' => 'Platform account deactivated',
        'identity.account.password_reset' => 'Account password reset',
    ];

    public function __construct(
        private readonly PDO $pdo,
        private readonly string $environment,
        private readonly bool $isProduction,
        private readonly bool $installKeyConfigured,
        private readonly string $sessionPath,
        private readonly string $casbinModelPath,
    ) {
    }

    public function collect(bool $httpsActive, ?DateTimeImmutable $nowUtc = null): SystemOverviewSnapshot
    {
        $now = ($nowUtc ?? new DateTimeImmutable('now', new DateTimeZone('UTC')))
            ->setTimezone(new DateTimeZone('UTC'));
        $checkedAtUtc = $now->format('Y-m-d H:i:s') . ' UTC';
        $environment = self::sanitizeEnvironment($this->environment);
        $phpVersion = PHP_MAJOR_VERSION . '.' . PHP_MINOR_VERSION . '.' . PHP_RELEASE_VERSION;

        $sessionWritable = $this->sessionPath !== ''
            && is_dir($this->sessionPath)
            && is_writable($this->sessionPath);
        $casbinModelReadable = $this->casbinModelPath !== ''
            && is_file($this->casbinModelPath)
            && is_readable($this->casbinModelPath);

        $databaseStatus = 'unavailable';
        $databaseLatencyMs = null;
        $databaseEngine = null;
        $schemaVersion = null;
        $installedAtUtc = null;
        $identity = [
            'total' => null,
            'active' => null,
            'disabled' => null,
            'locked' => null,
            'super_admins_active' => null,
            'roles' => null,
            'policies' => null,
            'assignments' => null,
            'active_throttles' => null,
            'failed_logins_24h' => null,
            'last_login_at_utc' => null,
            'mfa_status' => 'not_configured',
        ];
        $auditAvailable = false;
        $recentActivity = [];

        try {
            $startedNs = hrtime(true);
            $this->pdo->query('SELECT 1')->fetchColumn();
            $databaseLatencyMs = max(0, (int)round((hrtime(true) - $startedNs) / 1_000_000));
            $databaseStatus = 'connected';
        } catch (Throwable) {
            $databaseStatus = 'unavailable';
        }

        if ($databaseStatus === 'connected') {
            $databaseEngine = $this->readDatabaseEngine();
            [$schemaVersion, $installedAtUtc] = $this->readInstallationState();
            $accountCounts = $this->readAccountCounts();
            if ($accountCounts !== null) {
                $identity['total'] = $accountCounts['total'];
                $identity['active'] = $accountCounts['active'];
                $identity['disabled'] = $accountCounts['disabled'];
                $identity['locked'] = $accountCounts['locked'];
            }
            $identity['last_login_at_utc'] = $this->readLastLoginUtc();
            $identity['super_admins_active'] = $this->readActiveSuperAdminCount();
            $identity['roles'] = $this->readScalarInt('SELECT COUNT(*) FROM roles');
            [$identity['policies'], $identity['assignments']] = $this->readCasbinCounts();
            $identity['active_throttles'] = $this->readScalarInt(
                'SELECT COUNT(*) FROM login_throttles WHERE blocked_until IS NOT NULL AND blocked_until > UTC_TIMESTAMP(6)'
            );
            $identity['failed_logins_24h'] = $this->readScalarInt(
                "SELECT COUNT(*) FROM security_audit_events
                  WHERE event_type = 'identity.login.failed'
                    AND outcome = 'denied'
                    AND occurred_at >= DATE_SUB(CURRENT_TIMESTAMP(6), INTERVAL 24 HOUR)"
            );
            $activityResult = $this->readRecentActivity();
            if ($activityResult !== null) {
                $auditAvailable = true;
                $recentActivity = $activityResult;
            }
        }

        $services = $this->buildServices(
            $databaseStatus,
            $databaseLatencyMs,
            $databaseEngine,
            $sessionWritable,
            $casbinModelReadable,
            $identity['policies'],
            $identity['assignments'],
            $httpsActive,
        );

        $verifiedChecksTotal = 0;
        $verifiedChecksPassing = 0;
        $unmonitoredServicesCount = 0;
        foreach ($services as $service) {
            if ($service['group'] === 'verified') {
                $verifiedChecksTotal++;
                if ($service['status'] === 'operational') {
                    $verifiedChecksPassing++;
                }
            } else {
                $unmonitoredServicesCount++;
            }
        }

        $alerts = $this->buildAlerts(
            $databaseStatus,
            $sessionWritable,
            $casbinModelReadable,
            $httpsActive,
            $environment,
            $identity,
            $auditAvailable,
        );

        $criticalAlertCount = 0;
        $warningAlertCount = 0;
        foreach ($alerts as $alert) {
            if ($alert['severity'] === 'critical') {
                $criticalAlertCount++;
            } elseif ($alert['severity'] === 'warning') {
                $warningAlertCount++;
            }
        }

        if ($criticalAlertCount > 0 || $databaseStatus !== 'connected') {
            $overallStatus = 'degraded';
        } elseif ($warningAlertCount > 0) {
            $overallStatus = 'attention';
        } else {
            $overallStatus = 'healthy_partial';
        }

        return new SystemOverviewSnapshot(
            checkedAtUtc: $checkedAtUtc,
            environment: $environment,
            isProduction: $this->isProduction,
            httpsActive: $httpsActive,
            phpVersion: $phpVersion,
            databaseEngine: $databaseEngine,
            databaseLatencyMs: $databaseLatencyMs,
            schemaVersion: $schemaVersion,
            installedAtUtc: $installedAtUtc,
            databaseStatus: $databaseStatus,
            overallStatus: $overallStatus,
            verifiedChecksPassing: $verifiedChecksPassing,
            verifiedChecksTotal: $verifiedChecksTotal,
            unmonitoredServicesCount: $unmonitoredServicesCount,
            services: $services,
            identity: $identity,
            auditAvailable: $auditAvailable,
            recentActivity: $recentActivity,
            alerts: $alerts,
            criticalAlertCount: $criticalAlertCount,
            warningAlertCount: $warningAlertCount,
        );
    }

    /** Formats a PDO server version string without exposing host OS/build suffixes. */
    public static function formatDatabaseEngine(?string $raw): ?string
    {
        if ($raw === null) {
            return null;
        }
        $trimmed = trim($raw);
        if ($trimmed === '') {
            return null;
        }
        if (stripos($trimmed, 'mariadb') !== false) {
            if (preg_match('/(\d+\.\d+(?:\.\d+)?)-MariaDB/i', $trimmed, $match) === 1
                || preg_match('/(\d+\.\d+(?:\.\d+)?)/', $trimmed, $match) === 1) {
                return 'MariaDB ' . $match[1];
            }
            return 'MariaDB';
        }
        if (preg_match('/^(\d+\.\d+(?:\.\d+)?)/', $trimmed, $match) === 1) {
            return 'MySQL ' . $match[1];
        }
        return null;
    }

    /** @return list<string> */
    public static function allowlistedEventTypes(): array
    {
        return array_keys(self::EVENT_LABELS);
    }

    private function readDatabaseEngine(): ?string
    {
        try {
            $raw = $this->pdo->getAttribute(PDO::ATTR_SERVER_VERSION);
            return is_string($raw) ? self::formatDatabaseEngine($raw) : null;
        } catch (Throwable) {
            return null;
        }
    }

    /** @return array{0:?string,1:?string} */
    private function readInstallationState(): array
    {
        try {
            $statement = $this->pdo->query('SELECT schema_version, installed_at FROM installation_state WHERE id = 1 LIMIT 1');
            $row = $statement->fetch(PDO::FETCH_ASSOC);
            if (!is_array($row)) {
                return [null, null];
            }
            $version = is_string($row['schema_version'] ?? null) ? trim($row['schema_version']) : '';
            $safeVersion = ($version !== '' && preg_match('/^[A-Za-z0-9._-]{1,32}$/D', $version) === 1) ? $version : null;
            $installedAt = self::formatTimestamp(
                is_string($row['installed_at'] ?? null) ? $row['installed_at'] : null,
                true,
                true,
            );
            return [$safeVersion, $installedAt];
        } catch (Throwable) {
            return [null, null];
        }
    }

    /** @return ?array{total:int,active:int,disabled:int,locked:int} */
    private function readAccountCounts(): ?array
    {
        try {
            $counts = ['total' => 0, 'active' => 0, 'disabled' => 0, 'locked' => 0];
            $statement = $this->pdo->query('SELECT status, COUNT(*) AS total FROM users GROUP BY status');
            foreach ($statement->fetchAll(PDO::FETCH_ASSOC) as $row) {
                $status = (string)($row['status'] ?? '');
                $count = max(0, (int)($row['total'] ?? 0));
                if (array_key_exists($status, $counts) && $status !== 'total') {
                    $counts[$status] = $count;
                    $counts['total'] += $count;
                }
            }
            return $counts;
        } catch (Throwable) {
            return null;
        }
    }

    private function readLastLoginUtc(): ?string
    {
        try {
            $value = $this->pdo->query('SELECT MAX(last_login_at) FROM users')->fetchColumn();
            return is_string($value) ? self::formatTimestamp($value, true, true) : null;
        } catch (Throwable) {
            return null;
        }
    }

    private function readActiveSuperAdminCount(): ?int
    {
        return $this->readScalarInt(
            "SELECT COUNT(DISTINCT u.id)
               FROM users u
              INNER JOIN user_roles ur ON ur.user_id = u.id
              INNER JOIN roles r ON r.id = ur.role_id
              WHERE r.name = 'super_admin' AND u.status = 'active'"
        );
    }

    /** @return array{0:?int,1:?int} */
    private function readCasbinCounts(): array
    {
        try {
            $policies = 0;
            $assignments = 0;
            $statement = $this->pdo->query("SELECT ptype, COUNT(*) AS total FROM casbin_rule WHERE ptype IN ('p', 'g') GROUP BY ptype");
            foreach ($statement->fetchAll(PDO::FETCH_ASSOC) as $row) {
                $ptype = (string)($row['ptype'] ?? '');
                $count = max(0, (int)($row['total'] ?? 0));
                if ($ptype === 'p') {
                    $policies = $count;
                } elseif ($ptype === 'g') {
                    $assignments = $count;
                }
            }
            return [$policies, $assignments];
        } catch (Throwable) {
            return [null, null];
        }
    }

    private function readScalarInt(string $sql): ?int
    {
        try {
            $value = $this->pdo->query($sql)->fetchColumn();
            if ($value === false || $value === null) {
                return null;
            }
            return max(0, (int)$value);
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * @return ?list<array{
     *     id:int,
     *     occurred_at:string,
     *     event_type:string,
     *     label:string,
     *     outcome:string,
     *     actor_label:string,
     *     target_label:string,
     *     reference:string
     * }>
     */
    private function readRecentActivity(): ?array
    {
        try {
            $types = array_keys(self::EVENT_LABELS);
            $placeholders = implode(', ', array_fill(0, count($types), '?'));
            $sql = 'SELECT id, occurred_at, actor_user_id, event_type, subject_type, subject_id, outcome, request_id
                      FROM security_audit_events
                     WHERE event_type IN (' . $placeholders . ')
                     ORDER BY occurred_at DESC, id DESC
                     LIMIT ' . self::RECENT_ACTIVITY_LIMIT;
            $statement = $this->pdo->prepare($sql);
            $statement->execute($types);

            $events = [];
            foreach ($statement->fetchAll(PDO::FETCH_ASSOC) as $row) {
                $eventType = (string)($row['event_type'] ?? '');
                if (!isset(self::EVENT_LABELS[$eventType])) {
                    continue;
                }
                $outcome = (string)($row['outcome'] ?? '');
                if (!in_array($outcome, ['success', 'denied', 'failure'], true)) {
                    $outcome = 'failure';
                }
                $actorId = $row['actor_user_id'] ?? null;
                $actorLabel = is_numeric($actorId) && (int)$actorId > 0
                    ? 'Account #' . (int)$actorId
                    : 'Anonymous / system';
                $targetLabel = self::formatTargetLabel(
                    is_string($row['subject_type'] ?? null) ? $row['subject_type'] : null,
                    is_string($row['subject_id'] ?? null) ? $row['subject_id'] : null,
                );
                $rawRef = is_string($row['request_id'] ?? null) ? $row['request_id'] : '';
                $cleanRef = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $rawRef) ?? '');
                $reference = $cleanRef !== '' ? substr($cleanRef, 0, 8) : '—';
                $occurredAt = self::formatTimestamp(
                    is_string($row['occurred_at'] ?? null) ? $row['occurred_at'] : null,
                    false,
                    false,
                ) ?? '—';

                $events[] = [
                    'id' => (int)($row['id'] ?? 0),
                    'occurred_at' => $occurredAt,
                    'event_type' => $eventType,
                    'label' => self::EVENT_LABELS[$eventType],
                    'outcome' => $outcome,
                    'actor_label' => $actorLabel,
                    'target_label' => $targetLabel,
                    'reference' => $reference,
                ];
            }
            return $events;
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * @return list<array{
     *     key:string,
     *     group:string,
     *     label:string,
     *     detail:string,
     *     meta:string,
     *     status:string,
     *     status_label:string,
     *     icon:string
     * }>
     */
    private function buildServices(
        string $databaseStatus,
        ?int $databaseLatencyMs,
        ?string $databaseEngine,
        bool $sessionWritable,
        bool $casbinModelReadable,
        ?int $policies,
        ?int $assignments,
        bool $httpsActive,
    ): array {
        $dbMetaParts = [];
        if ($databaseLatencyMs !== null) {
            $dbMetaParts[] = $databaseLatencyMs . ' ms';
        }
        if ($databaseEngine !== null) {
            $dbMetaParts[] = $databaseEngine;
        }

        if (!$casbinModelReadable) {
            $authzStatus = 'unavailable';
            $authzLabel = 'Model missing';
            $authzMeta = 'Model file unreadable';
        } elseif ($policies === null || $assignments === null) {
            $authzStatus = 'unavailable';
            $authzLabel = 'Unavailable';
            $authzMeta = 'Policy store unreadable';
        } else {
            $authzStatus = 'operational';
            $authzLabel = 'Active';
            $authzMeta = number_format($policies) . ' ' . ($policies === 1 ? 'policy' : 'policies')
                . ' · ' . number_format($assignments) . ' ' . ($assignments === 1 ? 'assignment' : 'assignments');
        }

        if ($httpsActive) {
            $transportStatus = 'operational';
            $transportLabel = 'HTTPS active';
            $transportMeta = 'Strict headers enabled';
        } elseif ($this->isProduction) {
            $transportStatus = 'degraded';
            $transportLabel = 'Not detected';
            $transportMeta = 'Required in production';
        } else {
            $transportStatus = 'unverified';
            $transportLabel = 'HTTP (non-prod)';
            $transportMeta = 'Non-production mode';
        }

        return [
            [
                'key' => 'database',
                'group' => 'verified',
                'label' => 'Identity database',
                'detail' => 'Primary MariaDB/MySQL reachability check',
                'meta' => $databaseStatus === 'connected' ? implode(' · ', $dbMetaParts) : 'Probe failed',
                'status' => $databaseStatus === 'connected' ? 'operational' : 'unavailable',
                'status_label' => $databaseStatus === 'connected' ? 'Reachable' : 'Unavailable',
                'icon' => 'database',
            ],
            [
                'key' => 'sessions',
                'group' => 'verified',
                'label' => 'Session storage',
                'detail' => 'Private server-side session directory',
                'meta' => $sessionWritable ? '30m idle · 8h max' : 'Directory not writable',
                'status' => $sessionWritable ? 'operational' : 'unavailable',
                'status_label' => $sessionWritable ? 'Writable' : 'Unavailable',
                'icon' => 'key',
            ],
            [
                'key' => 'authorization',
                'group' => 'verified',
                'label' => 'Authorization engine',
                'detail' => 'Casbin default-deny policy evaluator',
                'meta' => $authzMeta,
                'status' => $authzStatus,
                'status_label' => $authzLabel,
                'icon' => 'shield',
            ],
            [
                'key' => 'transport',
                'group' => 'verified',
                'label' => 'Transport security',
                'detail' => 'TLS detection on incoming PHP request',
                'meta' => $transportMeta,
                'status' => $transportStatus,
                'status_label' => $transportLabel,
                'icon' => 'check-circle',
            ],
            [
                'key' => 'jobs',
                'group' => 'unmonitored',
                'label' => 'Background jobs',
                'detail' => 'Queue worker and failure instrumentation',
                'meta' => 'Instrumentation pending',
                'status' => 'unverified',
                'status_label' => 'Not monitored',
                'icon' => 'activity',
            ],
            [
                'key' => 'scheduler',
                'group' => 'unmonitored',
                'label' => 'Scheduled tasks',
                'detail' => 'Cron and recurring task heartbeat',
                'meta' => 'Instrumentation pending',
                'status' => 'unverified',
                'status_label' => 'Not monitored',
                'icon' => 'calendar',
            ],
            [
                'key' => 'integrations',
                'group' => 'unmonitored',
                'label' => 'Integrations & APIs',
                'detail' => 'SSMS, email, and webhook adapters',
                'meta' => 'No active probes wired',
                'status' => 'unverified',
                'status_label' => 'Not monitored',
                'icon' => 'link',
            ],
            [
                'key' => 'backups',
                'group' => 'unmonitored',
                'label' => 'Storage & backups',
                'detail' => 'Quota usage and encrypted backup recency',
                'meta' => 'Verification pending',
                'status' => 'unverified',
                'status_label' => 'Not monitored',
                'icon' => 'folder',
            ],
        ];
    }

    /**
     * @param array<string,mixed> $identity
     * @return list<array{code:string,severity:string,title:string,detail:string}>
     */
    private function buildAlerts(
        string $databaseStatus,
        bool $sessionWritable,
        bool $casbinModelReadable,
        bool $httpsActive,
        string $environment,
        array $identity,
        bool $auditAvailable,
    ): array {
        $alerts = [];

        if ($databaseStatus !== 'connected') {
            $alerts[] = [
                'code' => 'DB_UNAVAILABLE',
                'severity' => 'critical',
                'title' => 'Identity database unreachable',
                'detail' => 'The connection probe failed for this request. Account counts and security audit events cannot be verified.',
            ];
        }
        if (!$sessionWritable) {
            $alerts[] = [
                'code' => 'SESSION_STORE_UNAVAILABLE',
                'severity' => 'critical',
                'title' => 'Session storage is not writable',
                'detail' => 'The private session directory failed the writability check. New sign-ins may fail closed.',
            ];
        }
        if (!$casbinModelReadable) {
            $alerts[] = [
                'code' => 'CASBIN_MODEL_MISSING',
                'severity' => 'critical',
                'title' => 'Authorization model file unavailable',
                'detail' => 'The Casbin model configuration could not be read from disk.',
            ];
        }
        if ($this->isProduction && !$httpsActive) {
            $alerts[] = [
                'code' => 'HTTPS_NOT_DETECTED',
                'severity' => 'critical',
                'title' => 'HTTPS not detected in production',
                'detail' => 'PHP did not detect a secure HTTPS request flag. Verify the web server TLS configuration.',
            ];
        }
        if ($this->installKeyConfigured) {
            $alerts[] = [
                'code' => 'INSTALL_KEY_ACTIVE',
                'severity' => 'warning',
                'title' => 'Installation key is still configured',
                'detail' => 'Clear QIDUS_INSTALL_KEY in private server configuration now that initial setup is complete.',
            ];
        }
        if ($databaseStatus === 'connected' && !$auditAvailable) {
            $alerts[] = [
                'code' => 'AUDIT_UNAVAILABLE',
                'severity' => 'warning',
                'title' => 'Security audit feed unavailable',
                'detail' => 'Recent technical events could not be loaded from security_audit_events.',
            ];
        }
        $locked = is_int($identity['locked']) ? $identity['locked'] : 0;
        if ($locked > 0) {
            $alerts[] = [
                'code' => 'ACCOUNTS_LOCKED',
                'severity' => 'warning',
                'title' => number_format($locked) . ($locked === 1 ? ' account is locked' : ' accounts are locked'),
                'detail' => 'Review account security status in User accounts before restoring access.',
            ];
        }
        $activeThrottles = is_int($identity['active_throttles']) ? $identity['active_throttles'] : 0;
        if ($activeThrottles > 0) {
            $alerts[] = [
                'code' => 'ACTIVE_LOGIN_THROTTLES',
                'severity' => 'warning',
                'title' => number_format($activeThrottles) . ' active sign-in rate-limit ' . ($activeThrottles === 1 ? 'block' : 'blocks'),
                'detail' => 'One or more accounts or source buckets are currently throttled after repeated attempts.',
            ];
        }
        $failed24h = is_int($identity['failed_logins_24h']) ? $identity['failed_logins_24h'] : 0;
        if ($failed24h > 0) {
            $isWarning = $failed24h >= self::FAILED_LOGIN_WARNING_THRESHOLD;
            $alerts[] = [
                'code' => 'FAILED_LOGINS_24H',
                'severity' => $isWarning ? 'warning' : 'info',
                'title' => number_format($failed24h) . ' denied sign-in ' . ($failed24h === 1 ? 'attempt' : 'attempts') . ' in 24h',
                'detail' => $isWarning
                    ? 'Elevated denied sign-in volume detected across the identity store in the last 24 hours.'
                    : 'Aggregate count from security_audit_events over the last 24 hours.',
            ];
        }
        $superAdmins = is_int($identity['super_admins_active']) ? $identity['super_admins_active'] : null;
        if ($superAdmins === 1) {
            $alerts[] = [
                'code' => 'SINGLE_SUPER_ADMIN',
                'severity' => 'info',
                'title' => 'Only one active Super Administrator',
                'detail' => 'Maintain an owner-approved, tested recovery procedure in case the sole administrator loses access.',
            ];
        }
        if (!$this->isProduction) {
            $alerts[] = [
                'code' => 'NON_PRODUCTION_ENV',
                'severity' => 'info',
                'title' => 'Non-production environment (' . $environment . ')',
                'detail' => 'APP_ENV is not set to production. Do not treat this instance as a live production environment.',
            ];
        }

        $rank = ['critical' => 0, 'warning' => 1, 'info' => 2];
        usort($alerts, static fn(array $a, array $b): int => ($rank[$a['severity']] ?? 3) <=> ($rank[$b['severity']] ?? 3));
        return $alerts;
    }

    private static function formatTargetLabel(?string $subjectType, ?string $subjectId): string
    {
        if ($subjectType === 'user') {
            if ($subjectId !== null && ctype_digit($subjectId) && (int)$subjectId > 0) {
                return 'Account #' . (int)$subjectId;
            }
            return 'Account';
        }
        if ($subjectType === 'role') {
            if ($subjectId !== null && preg_match('/^[a-z][a-z0-9_]{1,79}$/D', $subjectId) === 1) {
                return 'Role: ' . $subjectId;
            }
            return 'Role';
        }
        if ($subjectType === 'login_identifier') {
            return 'Redacted identifier';
        }
        return 'Platform';
    }

    private static function formatTimestamp(?string $raw, bool $appendUtc, bool $omitSeconds): ?string
    {
        if ($raw === null) {
            return null;
        }
        if (preg_match('/^(\d{4}-\d{2}-\d{2})[ T](\d{2}:\d{2})(?::(\d{2}))?/', trim($raw), $match) !== 1) {
            return null;
        }
        $formatted = $omitSeconds
            ? $match[1] . ' ' . $match[2]
            : $match[1] . ' ' . $match[2] . ':' . ($match[3] ?? '00');
        return $appendUtc ? $formatted . ' UTC' : $formatted;
    }

    private static function sanitizeEnvironment(string $raw): string
    {
        $clean = strtolower(trim($raw));
        $clean = preg_replace('/[^a-z0-9._-]/', '', $clean) ?? '';
        if ($clean === '') {
            return 'production';
        }
        return substr($clean, 0, 32);
    }
}
