<?php

declare(strict_types=1);

namespace App\Platform\Monitoring\Application;

/**
 * Immutable, allowlisted technical-only snapshot for the Super Administrator
 * System Overview. Must never hold secrets, credentials, raw IP addresses,
 * raw audit metadata, or business/organizational module records.
 */
final readonly class SystemOverviewSnapshot
{
    /**
     * @param list<array{
     *     key:string,
     *     group:string,
     *     label:string,
     *     detail:string,
     *     meta:string,
     *     status:string,
     *     status_label:string,
     *     icon:string
     * }> $services
     * @param array{
     *     total:?int,
     *     active:?int,
     *     disabled:?int,
     *     locked:?int,
     *     super_admins_active:?int,
     *     roles:?int,
     *     policies:?int,
     *     assignments:?int,
     *     active_throttles:?int,
     *     failed_logins_24h:?int,
     *     last_login_at_utc:?string,
     *     mfa_status:string
     * } $identity
     * @param list<array{
     *     id:int,
     *     occurred_at:string,
     *     event_type:string,
     *     label:string,
     *     outcome:string,
     *     actor_label:string,
     *     target_label:string,
     *     reference:string
     * }> $recentActivity
     * @param list<array{
     *     code:string,
     *     severity:string,
     *     title:string,
     *     detail:string
     * }> $alerts
     */
    public function __construct(
        public string $checkedAtUtc,
        public string $environment,
        public bool $isProduction,
        public bool $httpsActive,
        public string $phpVersion,
        public ?string $databaseEngine,
        public ?int $databaseLatencyMs,
        public ?string $schemaVersion,
        public ?string $installedAtUtc,
        public string $databaseStatus,
        public string $overallStatus,
        public int $verifiedChecksPassing,
        public int $verifiedChecksTotal,
        public int $unmonitoredServicesCount,
        public array $services,
        public array $identity,
        public bool $auditAvailable,
        public array $recentActivity,
        public array $alerts,
        public int $criticalAlertCount,
        public int $warningAlertCount,
    ) {
    }

    /** @return array<string,mixed> */
    public function toSafeArray(): array
    {
        return [
            'checked_at_utc' => $this->checkedAtUtc,
            'environment' => $this->environment,
            'is_production' => $this->isProduction,
            'https_active' => $this->httpsActive,
            'php_version' => $this->phpVersion,
            'database_engine' => $this->databaseEngine,
            'database_latency_ms' => $this->databaseLatencyMs,
            'schema_version' => $this->schemaVersion,
            'installed_at_utc' => $this->installedAtUtc,
            'database_status' => $this->databaseStatus,
            'overall_status' => $this->overallStatus,
            'verified_checks_passing' => $this->verifiedChecksPassing,
            'verified_checks_total' => $this->verifiedChecksTotal,
            'unmonitored_services_count' => $this->unmonitoredServicesCount,
            'services' => $this->services,
            'identity' => $this->identity,
            'audit_available' => $this->auditAvailable,
            'recent_activity' => $this->recentActivity,
            'alerts' => $this->alerts,
            'critical_alert_count' => $this->criticalAlertCount,
            'warning_alert_count' => $this->warningAlertCount,
        ];
    }
}
