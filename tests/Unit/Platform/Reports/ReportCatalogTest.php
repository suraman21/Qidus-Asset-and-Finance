<?php

declare(strict_types=1);

namespace App\Tests\Unit\Platform\Reports;

use App\Platform\Access\PermissionCatalog;
use App\Platform\Reports\Domain\ReportCatalog;
use App\Platform\Reports\Domain\ReportResult;
use PHPUnit\Framework\TestCase;

final class ReportCatalogTest extends TestCase
{
    public function testCatalogDefinitionsAreConsistentAndReferenceValidPermissions(): void
    {
        self::assertCount(11, ReportCatalog::REPORTS);
        $codes = [];
        foreach (ReportCatalog::REPORTS as $slug => $def) {
            self::assertSame($slug, $def['slug']);
            self::assertMatchesRegularExpression('/^[a-z0-9-]+$/', $slug);
            self::assertMatchesRegularExpression('/^RPT-[A-Z]{3}-\d{2}$/', $def['code']);
            self::assertNotContains($def['code'], $codes, "Duplicate report code {$def['code']}");
            $codes[] = $def['code'];
            self::assertTrue(ReportCatalog::isValidGroup($def['group']));
            self::assertNotEmpty($def['view_all']);
            self::assertNotEmpty($def['export_all']);

            foreach (array_merge($def['view_all'], $def['export_all']) as [$res, $act]) {
                self::assertArrayHasKey($res, PermissionCatalog::RESOURCES, "Unknown resource {$res} in {$slug}");
                self::assertSame('business', PermissionCatalog::RESOURCES[$res]['domain'], "Non-business resource {$res} in {$slug}");
                self::assertContains($act, PermissionCatalog::RESOURCES[$res]['actions'], "Unknown action {$res}:{$act} in {$slug}");
            }

            if ($def['supports_date_range']) {
                self::assertContains('date_range', $def['filters'], "{$slug} missing date_range filter");
                self::assertNotNull($def['date_label_key'], "{$slug} missing date_label_key");
            }
        }
        self::assertNull(ReportCatalog::get('does-not-exist'));
        self::assertFalse(ReportCatalog::canView('does-not-exist', static fn (): bool => true));
        self::assertFalse(ReportCatalog::canExport('does-not-exist', static fn (): bool => true));
    }

    public function testEnforcesLeastPrivilegeAcrossBuiltInRoles(): void
    {
        $allowsForRole = static function (string $role): callable {
            $pairs = PermissionCatalog::DEFAULT_POLICIES[$role] ?? [];
            $isTech = PermissionCatalog::isTechnicalRole($role);
            return static function (string $res, string $act) use ($pairs, $isTech): bool {
                if ($isTech) {
                    return false;
                }
                return in_array([$res, $act], $pairs, true);
            };
        };

        $expected = [
            'super_admin' => [0, 0],
            'org_admin' => [0, 0],
            'finance_manager' => [0, 0],
            'finance_officer' => [0, 0],
            'cashier' => [0, 0],
            'finance_approver' => [0, 0],
            'asset_manager' => [11, 11],
            'auditor' => [11, 11],
            'management_viewer' => [11, 0],
            'inventory_manager' => [6, 2],
            'procurement_officer' => [5, 3],
            'storekeeper' => [9, 0],
            'department_head' => [9, 0],
            'department_staff' => [5, 0],
        ];

        foreach ($expected as $role => [$expView, $expExport]) {
            $allows = $allowsForRole($role);
            $avail = ReportCatalog::availableReports($allows);
            $exportable = array_values(array_filter($avail, static fn (array $r): bool => !empty($r['can_export'])));
            self::assertCount($expView, $avail, "Unexpected visible report count for {$role}");
            self::assertCount($expExport, $exportable, "Unexpected exportable report count for {$role}");
            self::assertSame($expView > 0, ReportCatalog::canAccessAny($allows), "canAccessAny mismatch for {$role}");
        }

        // Cross-module boundary spot checks.
        $inv = $allowsForRole('inventory_manager');
        self::assertFalse(ReportCatalog::canView('asset-register', $inv));
        self::assertTrue(ReportCatalog::canExport('inventory-stock', $inv));
        self::assertTrue(ReportCatalog::canView('procurement-orders', $inv));
        self::assertFalse(ReportCatalog::canExport('procurement-orders', $inv));

        $proc = $allowsForRole('procurement_officer');
        self::assertFalse(ReportCatalog::canView('asset-register', $proc));
        self::assertFalse(ReportCatalog::canExport('inventory-stock', $proc));
        self::assertTrue(ReportCatalog::canExport('procurement-orders', $proc));
        self::assertTrue(ReportCatalog::canExport('procurement-receipts', $proc));
    }

    public function testParsesEthiopianDateRangesIntoSortKeysAndUtcBounds(): void
    {
        $empty = ReportCatalog::parseEcDateRange(null, '');
        self::assertSame([], $empty['errors']);
        self::assertNull($empty['from_key']);
        self::assertNull($empty['to_key']);
        self::assertNull($empty['from_utc']);
        self::assertNull($empty['to_utc']);

        $day = ReportCatalog::parseEcDateRange('8/4/2019', '08/04/2019');
        self::assertSame([], $day['errors']);
        self::assertSame('08/04/2019', $day['from_ec']);
        self::assertSame(20190408, $day['from_key']);
        self::assertSame(20190408, $day['to_key']);
        self::assertSame('2026-12-16 21:00:00.000000', $day['from_utc']);
        self::assertSame('2026-12-17 21:00:00.000000', $day['to_utc']);

        $pagume = ReportCatalog::parseEcDateRange('06/13/2019', '06/13/2019');
        self::assertSame([], $pagume['errors']);
        self::assertSame(20191306, $pagume['from_key']);
        self::assertSame('2027-09-10 21:00:00.000000', $pagume['from_utc']);

        $badLeap = ReportCatalog::parseEcDateRange('06/13/2018', null);
        self::assertArrayHasKey('from_ec', $badLeap['errors']);
        self::assertNull($badLeap['from_key']);

        $reversed = ReportCatalog::parseEcDateRange('10/04/2019', '08/04/2019');
        self::assertSame(['to_ec' => 'Start date must be on or before end date.'], $reversed['errors']);
        self::assertNull($reversed['from_key']);
        self::assertNull($reversed['to_utc']);

        $res = new ReportResult([], [], [], [], [], ['from_ec' => 'First', 'to_ec' => 'Second'], 0, 1, 50, 1, false);
        self::assertSame('First', $res->firstError());
        $ok = new ReportResult([], [], [], [], [], [], 0, 1, 50, 1, false);
        self::assertNull($ok->firstError());
    }
}
