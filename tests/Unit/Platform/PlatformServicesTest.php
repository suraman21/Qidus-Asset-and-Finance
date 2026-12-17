<?php

declare(strict_types=1);

namespace App\Tests\Unit\Platform;

use App\Modules\Assets\Domain\AssetStatusWorkflow;
use App\Platform\Calendar\EthiopianCalendar;
use App\Platform\Calendar\EthiopianDate;
use App\Platform\Export\CsvExporter;
use App\Platform\Identification\QrCodeRenderer;
use App\Platform\Money\EtbMoney;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Symfony\Component\Workflow\Validator\StateMachineValidator;

final class PlatformServicesTest extends TestCase
{
    public function testEthiopianCalendarRoundTripAndPagumeLeapYears(): void
    {
        // 2026-09-11 Gregorian = 01/01/2019 E.C. (Meskerem 1, 2019).
        $ec = EthiopianCalendar::fromGregorian(2026, 9, 11);
        self::assertSame(2019, $ec->year);
        self::assertSame(1, $ec->month);
        self::assertSame(1, $ec->day);
        self::assertSame('01/01/2019', $ec->formatStorage());
        self::assertSame('01/01/2019 E.C.', $ec->formatDisplay());

        $gc = EthiopianCalendar::toGregorianUtc($ec);
        self::assertSame('2026-09-11', $gc->format('Y-m-d'));

        // Ethiopian leap year 2019 (2019 % 4 === 3) allows Pagume 6; 2018 does not.
        self::assertTrue(EthiopianCalendar::isLeapYear(2019));
        self::assertFalse(EthiopianCalendar::isLeapYear(2018));
        $pagume6 = EthiopianDate::parse('06/13/2019 E.C.');
        self::assertSame(13, $pagume6->month);
        self::assertSame(6, $pagume6->day);

        // Month arithmetic across year boundary (12-month standard business cycle).
        $later = EthiopianDate::parse('15/11/2018')->addMonths(3);
        self::assertSame('15/02/2019', $later->formatStorage());
    }

    public function testEthiopianDateRejectsInvalidPagumeAndFormat(): void
    {
        $this->expectException(InvalidArgumentException::class);
        EthiopianDate::parse('06/13/2018');
    }

    public function testEthiopianDateRejectsGarbageString(): void
    {
        $this->expectException(InvalidArgumentException::class);
        EthiopianDate::parse('not-a-date');
    }

    public function testEtbMoneyExactParsingFormattingAndDepreciation(): void
    {
        $amount = EtbMoney::parse('ETB 125,000.50');
        self::assertSame(12500050, $amount->minorUnits());
        self::assertSame('125,000.50', $amount->format());
        self::assertSame('125,000.50 ETB', $amount->format(true, true));
        self::assertSame('125000.50', $amount->formatInput());

        // Classic float drift case: 0.1 + 0.2 === 0.30 exactly.
        $sum = EtbMoney::parse('0.10')->plus(EtbMoney::parse('0.20'));
        self::assertSame(30, $sum->minorUnits());
        self::assertSame('0.30', $sum->format());

        // Straight-line with HalfUp rounding: (10,000 - 1,000) = 9,000 over 36 mo = 250/mo, 3,000/yr.
        $metrics = EtbMoney::straightLineMetrics(1000000, 100000, 300000, 36);
        self::assertSame(900000, $metrics['depreciable_cents']);
        self::assertSame(25000, $metrics['monthly_cents']);
        self::assertSame(300000, $metrics['annual_cents']);
        self::assertSame(600000, $metrics['remaining_cents']);
        self::assertSame(700000, $metrics['nbv_cents']);
        self::assertSame(33, $metrics['depreciated_percent']);

        // Non-divisible HalfUp check: 100.00 ETB (10000 cents) / 6 mo = 1666.666... -> 1667 cents.
        $rounded = EtbMoney::straightLineMetrics(10000, 0, 0, 6);
        self::assertSame(1667, $rounded['monthly_cents']);
    }

    public function testEtbMoneyRejectsThirdDecimalPlace(): void
    {
        $this->expectException(InvalidArgumentException::class);
        EtbMoney::parse('10.123');
    }

    public function testEtbMoneyRejectsNegativeByDefault(): void
    {
        $this->expectException(InvalidArgumentException::class);
        EtbMoney::parse('-50');
    }

    public function testQrCodeRendererProducesStrictCspSafeSvgWithOpaquePayload(): void
    {
        $payload = QrCodeRenderer::assetPayload('ast-000042');
        self::assertSame('QIDUS:ASSET:AST-000042', $payload);

        $svg = QrCodeRenderer::renderSvg($payload, true);
        self::assertStringContainsString('<svg', $svg);
        self::assertStringContainsString('</svg>', $svg);
        self::assertStringContainsString('<path', $svg);
        self::assertStringNotContainsString('<script', strtolower($svg));
        self::assertStringNotContainsString('<style', strtolower($svg));
        self::assertDoesNotMatchRegularExpression('/\sstyle\s*=|\son[a-z]+\s*=/i', $svg);
    }

    public function testCsvExporterNeutralizesFormulaInjection(): void
    {
        self::assertSame("'=CMD|'/C calc'!A0", CsvExporter::sanitizeCell("=CMD|'/C calc'!A0"));
        self::assertSame("'+1+2", CsvExporter::sanitizeCell('+1+2'));
        self::assertSame("'-2+3", CsvExporter::sanitizeCell('-2+3'));
        self::assertSame("'@SUM(1,2)", CsvExporter::sanitizeCell('@SUM(1,2)'));
        self::assertSame("'\tcmd", CsvExporter::sanitizeCell("\tcmd"));
        self::assertSame('Normal Laptop', CsvExporter::sanitizeCell('Normal Laptop'));

        $csv = CsvExporter::encode(['Name', 'Cost'], [['=HYPERLINK("x")', '1000.00']], false);
        self::assertStringContainsString("\"'=HYPERLINK(\"\"x\"\")\",1000.00", $csv);
    }

    public function testAssetStatusWorkflowEnforcesTransitions(): void
    {
        (new StateMachineValidator())->validate(AssetStatusWorkflow::machine()->getDefinition(), 'fixed_asset_lifecycle');

        self::assertTrue(AssetStatusWorkflow::canTransition('in_service', 'mark_under_repair'));
        self::assertSame('under_repair', AssetStatusWorkflow::apply('in_service', 'mark_under_repair'));
        self::assertSame('in_service', AssetStatusWorkflow::apply('under_repair', 'return_to_service'));
        self::assertSame('missing', AssetStatusWorkflow::apply('in_service', 'report_missing'));
        self::assertSame('missing', AssetStatusWorkflow::apply('under_repair', 'report_missing'));
        self::assertSame('in_service', AssetStatusWorkflow::apply('missing', 'mark_found'));
        self::assertSame('retired', AssetStatusWorkflow::apply('in_service', 'retire'));
        self::assertSame('retired', AssetStatusWorkflow::apply('under_repair', 'retire'));
        self::assertSame('retired', AssetStatusWorkflow::apply('missing', 'retire'));
        self::assertSame('disposed', AssetStatusWorkflow::apply('retired', 'dispose'));

        $fromInService = array_column(AssetStatusWorkflow::allowedTransitions('in_service'), 'name');
        self::assertSame(['mark_under_repair', 'report_missing', 'retire'], $fromInService);

        // Cannot skip directly from in_service to disposed, or leave disposed.
        self::assertFalse(AssetStatusWorkflow::canTransition('in_service', 'dispose'));
        self::assertSame([], AssetStatusWorkflow::allowedTransitions('disposed'));

        $this->expectException(RuntimeException::class);
        AssetStatusWorkflow::apply('disposed', 'return_to_service');
    }
}
