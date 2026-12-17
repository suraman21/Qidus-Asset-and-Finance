<?php

declare(strict_types=1);

namespace App\Tests\Unit\Modules\Assets;

use App\Modules\Assets\Application\DTOs\AssetDashboardSnapshot;
use App\Modules\Assets\Presentation\Web\AssetDashboardController;
use PHPUnit\Framework\TestCase;

final class AssetDashboardViewTest extends TestCase
{
    public function testRendersHonestEmptyStateWithStrictCspAndDepartmentIsolation(): void
    {
        $snapshot = new AssetDashboardSnapshot(
            schemaReady: true,
            period: AssetDashboardSnapshot::PERIOD_MONTH,
            fiscalYearLabel: '2019 E.C.',
            generatedEc: '08/04/2019 E.C. · 10:42',
            totalAssets: 0,
            inServiceCount: 0,
            underRepairCount: 0,
            retiredCount: 0,
            fullyDepreciatedCount: 0,
            totalCostCents: 0,
            totalDepreciationCents: 0,
            totalNbvCents: 0,
            awaitingCount: 0,
            urgentAwaitingCount: 0,
            pendingDisposalCount: 0,
            pendingPurchaseCount: 0,
            awaitingSummary: null,
            registerOpenedLabel: null,
            lastIssuedLabel: null,
            nextAssetNumber: 'AST-000001',
            activeCategoryCount: 0,
            categories: [],
            recentEvents: [],
            awaitingRequests: [],
            pipelineAdditions: [],
            attentionItems: [],
        );

        $html = AssetDashboardController::renderHtml(
            $snapshot,
            'Yonas <script>alert(1)</script>',
            str_repeat('c', 64),
            dirname(__DIR__, 4) . '/public',
        );

        self::assertStringContainsString('Asset Dashboard', $html);
        self::assertStringContainsString('QIDUS', $html);
        self::assertStringContainsString('Asset &amp; Inventory', $html);
        self::assertStringContainsString('Yonas &lt;script&gt;alert(1)&lt;/script&gt;', $html);
        self::assertStringContainsString('AST-000001', $html);
        self::assertStringContainsString('0.00 ETB', $html);
        self::assertStringContainsString('No asset categories recorded yet', $html);
        self::assertStringContainsString('No requests waiting', $html);
        self::assertStringContainsString('No pending additions', $html);
        self::assertStringContainsString('/assets/css/asset-dashboard.css?v=', $html);

        // Strict CSP & XSS invariants.
        self::assertStringNotContainsString('<script', $html);
        self::assertDoesNotMatchRegularExpression('/\sstyle\s*=|\son[a-z]+\s*=/i', $html);

        // Strict department separation: no Finance or Super Admin navigation, no mockup SSMS or fabricated counts.
        self::assertStringNotContainsString('/admin/overview', $html);
        self::assertStringNotContainsString('/admin/users', $html);
        self::assertStringNotContainsString('/finance', $html);
        self::assertStringNotContainsString('SSMS', $html);
        self::assertStringNotContainsString('School Director', $html);
        self::assertStringNotContainsString('1,620,000', $html);
        $withoutHashes = (string)preg_replace('/\?v=[0-9a-f]{64}/', '', $html);
        self::assertStringNotContainsString('2026', $withoutHashes);
    }

    public function testRendersPopulatedSnapshotWithCspWidthClassesAndSchemaWarning(): void
    {
        $snapshot = new AssetDashboardSnapshot(
            schemaReady: false,
            period: AssetDashboardSnapshot::PERIOD_YEAR,
            fiscalYearLabel: '2019 E.C.',
            generatedEc: '08/04/2019 E.C. · 11:00',
            totalAssets: 3,
            inServiceCount: 2,
            underRepairCount: 1,
            retiredCount: 0,
            fullyDepreciatedCount: 0,
            totalCostCents: 10000000,
            totalDepreciationCents: 2500000,
            totalNbvCents: 7500000,
            awaitingCount: 1,
            urgentAwaitingCount: 1,
            pendingDisposalCount: 0,
            pendingPurchaseCount: 1,
            awaitingSummary: 'PR-000001 purchase · 15,000.00 ETB',
            registerOpenedLabel: 'AST-000001 · 2019 E.C.',
            lastIssuedLabel: 'AST-000003 · 08/04 · 10:00',
            nextAssetNumber: 'AST-000004',
            activeCategoryCount: 1,
            categories: [[
                'id' => 1,
                'code' => 'VEH',
                'name' => 'Vehicles',
                'color_index' => 0,
                'asset_count' => 3,
                'cost_cents' => 10000000,
                'depreciation_cents' => 2500000,
                'nbv_cents' => 7500000,
                'share_percent' => 100.0,
            ]],
            recentEvents: [[
                'id' => 1,
                'event_type' => 'register',
                'title' => 'Registered service van',
                'asset_number' => 'AST-000003',
                'reference_code' => null,
                'actor_name' => 'Yonas Bekele',
                'amount_cents' => 5000000,
                'occurred_ec' => '08/04 · 10:00',
            ]],
            awaitingRequests: [[
                'id' => 1,
                'request_type' => 'purchase',
                'reference_code' => 'PR-000001',
                'title' => 'Lab microscope',
                'stage_label' => 'Approver',
                'amount_cents' => 1500000,
                'is_urgent' => true,
                'submitted_ec' => '07/04 · 09:00',
                'age_label' => '1 d',
            ]],
            pipelineAdditions: [[
                'id' => 1,
                'request_type' => 'purchase',
                'reference_code' => 'PR-000001',
                'title' => 'Lab microscope',
                'summary' => 'Awaiting approval',
                'status' => 'approved',
                'amount_cents' => 1500000,
                'submitted_ec' => '07/04 · 09:00',
            ]],
            attentionItems: [[
                'tone' => 'info',
                'icon' => 'wrench',
                'title' => '1 asset under repair',
                'detail' => 'Under maintenance.',
            ]],
        );

        $html = AssetDashboardController::renderHtml(
            $snapshot,
            'Yonas Bekele',
            str_repeat('d', 64),
            dirname(__DIR__, 4) . '/public',
        );

        self::assertStringContainsString('Asset register base schema is not ready yet.', $html);
        self::assertStringContainsString('75,000', $html);
        self::assertStringContainsString('100,000.00', $html);
        self::assertStringContainsString('25,000.00', $html);
        self::assertStringContainsString('ad-c-0 ad-w-100', $html);
        self::assertStringContainsString('Registered service van', $html);
        self::assertStringContainsString('Lab microscope', $html);
        self::assertStringContainsString('Approved', $html);
        self::assertStringContainsString('1 asset under repair', $html);
        self::assertDoesNotMatchRegularExpression('/\sstyle\s*=|\son[a-z]+\s*=/i', $html);
    }

    public function testEthiopianCalendarAndFormattingHelpers(): void
    {
        self::assertSame(['year' => 2019, 'month' => 1, 'day' => 1], AssetDashboardSnapshot::gregorianToEthiopian(2026, 9, 11));
        self::assertSame(['year' => 2019, 'month' => 4, 'day' => 8], AssetDashboardSnapshot::gregorianToEthiopian(2026, 12, 17));
        self::assertSame(['year' => 2019, 'month' => 13, 'day' => 6], AssetDashboardSnapshot::gregorianToEthiopian(2027, 9, 11));
        self::assertSame(['year' => 2020, 'month' => 1, 'day' => 1], AssetDashboardSnapshot::gregorianToEthiopian(2027, 9, 12));
        self::assertSame('0.00', AssetDashboardSnapshot::formatMoney(0));
        self::assertSame('11,259.99', AssetDashboardSnapshot::formatMoney(1125999));
        self::assertSame('1,620,000', AssetDashboardSnapshot::formatWholeOrMoney(162000000));
        self::assertSame('1,620.50', AssetDashboardSnapshot::formatWholeOrMoney(162050));
        self::assertSame('ad-w-0', AssetDashboardSnapshot::widthClass(0, 100));
        self::assertSame('ad-w-1', AssetDashboardSnapshot::widthClass(1, 1000));
        self::assertSame('ad-w-100', AssetDashboardSnapshot::widthClass(100, 100));
    }
}
