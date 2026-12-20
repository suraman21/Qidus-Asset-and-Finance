<?php

declare(strict_types=1);

namespace App\Tests\Unit\Platform\Monitoring;

use App\Platform\Monitoring\Application\SystemOverviewReadModel;
use App\Platform\Monitoring\Application\SystemOverviewSnapshot;
use App\Platform\Monitoring\Presentation\Web\SystemOverviewController;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class SystemOverviewSnapshotTest extends TestCase
{
    #[DataProvider('databaseEngineSamples')]
    public function testFormatsDatabaseEngineWithoutHostSuffixes(?string $raw, ?string $expected): void
    {
        self::assertSame($expected, SystemOverviewReadModel::formatDatabaseEngine($raw));
    }

    /** @return iterable<string,array{0:?string,1:?string}> */
    public static function databaseEngineSamples(): iterable
    {
        yield 'mariadb standard' => ['11.4.4-MariaDB-ubu2404', 'MariaDB 11.4.4'];
        yield 'mariadb mysql compat prefix' => ['5.5.5-10.11.8-MariaDB-0ubuntu0.24.04.1', 'MariaDB 10.11.8'];
        yield 'mysql standard' => ['8.0.39-0ubuntu0.22.04.1', 'MySQL 8.0.39'];
        yield 'null' => [null, null];
        yield 'empty' => ['   ', null];
        yield 'unrecognized' => ['custom-build-string', null];
    }

    public function testSafeArrayContainsOnlyAllowlistedNonBusinessKeys(): void
    {
        $snapshot = $this->sampleSnapshot();
        $array = $snapshot->toSafeArray();

        $expectedTopKeys = [
            'checked_at_utc',
            'environment',
            'is_production',
            'https_active',
            'php_version',
            'database_engine',
            'database_latency_ms',
            'schema_version',
            'installed_at_utc',
            'database_status',
            'overall_status',
            'verified_checks_passing',
            'verified_checks_total',
            'unmonitored_services_count',
            'services',
            'identity',
            'audit_available',
            'recent_activity',
            'alerts',
            'critical_alert_count',
            'warning_alert_count',
        ];
        self::assertSame($expectedTopKeys, array_keys($array));

        $prohibited = [
            'income', 'expense', 'receipt', 'balance', 'budget', 'voucher',
            'asset', 'valuation', 'inventory', 'stock', 'procurement', 'supplier',
            'approval', 'department', 'password', 'secret', 'token', 'source_ip',
            'metadata', 'email', 'salary', 'invoice', 'payment',
        ];
        $allKeys = $this->collectKeys($array);
        foreach ($allKeys as $key) {
            $lower = strtolower($key);
            foreach ($prohibited as $forbidden) {
                self::assertStringNotContainsString($forbidden, $lower, "Prohibited key segment '{$forbidden}' found in '{$key}'.");
            }
        }
    }

    public function testRenderedHtmlEnforcesStrictCspEscapesActorAndRespectsAccountLinkPermission(): void
    {
        $snapshot = $this->sampleSnapshot();
        $publicRoot = dirname(__DIR__, 4) . '/public';
        $csrf = str_repeat('a', 64);

        $htmlWithLink = SystemOverviewController::renderHtml(
            $snapshot,
            'Admin <script>alert(1)</script>',
            $csrf,
            true,
            $publicRoot,
            false,
            true,
        );
        self::assertStringNotContainsString('<script>alert(1)</script>', $htmlWithLink);
        self::assertStringContainsString('Admin &lt;script&gt;alert(1)&lt;/script&gt;', $htmlWithLink);
        self::assertStringContainsString('href="/admin/users"', $htmlWithLink);
        self::assertStringContainsString('href="/admin/settings"', $htmlWithLink);
        self::assertStringContainsString('Manage access', $htmlWithLink);
        self::assertStringContainsString('System overview', $htmlWithLink);
        self::assertStringContainsString('Business records', $htmlWithLink);
        self::assertStringContainsString('Not configured', $htmlWithLink);
        self::assertStringContainsString('Verified checks OK', $htmlWithLink);
        self::assertStringContainsString('No active alerts', $htmlWithLink);
        self::assertDoesNotMatchRegularExpression('/<script\b/i', $htmlWithLink);
        self::assertDoesNotMatchRegularExpression('/\sstyle\s*=/i', $htmlWithLink);
        self::assertDoesNotMatchRegularExpression('/\son[a-z]+\s*=/i', $htmlWithLink);

        $htmlWithoutLink = SystemOverviewController::renderHtml(
            $snapshot,
            'Viewer',
            $csrf,
            false,
            $publicRoot,
        );
        self::assertStringNotContainsString('href="/admin/users"', $htmlWithoutLink);
        self::assertStringNotContainsString('href="/admin/settings"', $htmlWithoutLink);
        self::assertStringContainsString('Restricted', $htmlWithoutLink);
    }

    public function testRenderedHtmlHandlesDegradedAndUnavailableStates(): void
    {
        $degraded = new SystemOverviewSnapshot(
            checkedAtUtc: '2026-12-17 11:00:00 UTC',
            environment: 'production',
            isProduction: true,
            httpsActive: true,
            phpVersion: '8.5.0',
            databaseEngine: null,
            databaseLatencyMs: null,
            schemaVersion: null,
            installedAtUtc: null,
            databaseStatus: 'unavailable',
            overallStatus: 'degraded',
            verifiedChecksPassing: 2,
            verifiedChecksTotal: 4,
            unmonitoredServicesCount: 4,
            services: [
                [
                    'key' => 'database',
                    'group' => 'verified',
                    'label' => 'Identity database',
                    'detail' => 'Primary MariaDB/MySQL reachability check',
                    'meta' => 'Probe failed',
                    'status' => 'unavailable',
                    'status_label' => 'Unavailable',
                    'icon' => 'database',
                ],
            ],
            identity: [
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
            ],
            auditAvailable: false,
            recentActivity: [],
            alerts: [
                [
                    'code' => 'DB_UNAVAILABLE',
                    'severity' => 'critical',
                    'title' => 'Identity database unreachable',
                    'detail' => 'The connection probe failed for this request.',
                ],
            ],
            criticalAlertCount: 1,
            warningAlertCount: 0,
        );

        $html = SystemOverviewController::renderHtml(
            $degraded,
            'Administrator',
            str_repeat('b', 64),
            true,
            dirname(__DIR__, 4) . '/public',
        );
        self::assertStringContainsString('Action required', $html);
        self::assertStringContainsString('Degraded', $html);
        self::assertStringContainsString('Audit feed unavailable', $html);
        self::assertStringContainsString('Identity database unreachable', $html);
        self::assertStringContainsString('1 critical', $html);
    }

    private function sampleSnapshot(): SystemOverviewSnapshot
    {
        return new SystemOverviewSnapshot(
            checkedAtUtc: '2026-12-17 11:00:00 UTC',
            environment: 'production',
            isProduction: true,
            httpsActive: true,
            phpVersion: '8.5.0',
            databaseEngine: 'MariaDB 11.4.4',
            databaseLatencyMs: 2,
            schemaVersion: '1.0.0',
            installedAtUtc: '2026-12-17 09:00 UTC',
            databaseStatus: 'connected',
            overallStatus: 'healthy_partial',
            verifiedChecksPassing: 4,
            verifiedChecksTotal: 4,
            unmonitoredServicesCount: 4,
            services: [
                [
                    'key' => 'database',
                    'group' => 'verified',
                    'label' => 'Identity database',
                    'detail' => 'Primary MariaDB/MySQL reachability check',
                    'meta' => '2 ms · MariaDB 11.4.4',
                    'status' => 'operational',
                    'status_label' => 'Reachable',
                    'icon' => 'database',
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
            ],
            identity: [
                'total' => 2,
                'active' => 2,
                'disabled' => 0,
                'locked' => 0,
                'super_admins_active' => 2,
                'roles' => 1,
                'policies' => 9,
                'assignments' => 2,
                'active_throttles' => 0,
                'failed_logins_24h' => 0,
                'last_login_at_utc' => '2026-12-17 10:55 UTC',
                'mfa_status' => 'not_configured',
            ],
            auditAvailable: true,
            recentActivity: [
                [
                    'id' => 1,
                    'occurred_at' => '2026-12-17 10:55:00',
                    'event_type' => 'identity.login.succeeded',
                    'label' => 'Account sign-in succeeded',
                    'outcome' => 'success',
                    'actor_label' => 'Account #1',
                    'target_label' => 'Account #1',
                    'reference' => 'A1B2C3D4',
                ],
            ],
            alerts: [],
            criticalAlertCount: 0,
            warningAlertCount: 0,
        );
    }

    /**
     * @param array<mixed> $data
     * @return list<string>
     */
    private function collectKeys(array $data): array
    {
        $keys = [];
        foreach ($data as $key => $value) {
            if (is_string($key)) {
                $keys[] = $key;
            }
            if (is_array($value)) {
                $keys = array_merge($keys, $this->collectKeys($value));
            }
        }
        return $keys;
    }
}
