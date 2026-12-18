<?php

declare(strict_types=1);

namespace App\Tests\Unit\Platform\Units;

use App\Platform\Units\UnitCatalog;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class UnitCatalogTest extends TestCase
{
    public function testImplicitMetricAndCountConversionsAreExact(): void
    {
        self::assertSame('2500.000', UnitCatalog::toBaseQuantity('2.5', 'kg', 'g'));
        self::assertSame('0.500', UnitCatalog::toBaseQuantity('500', 'ml', 'l'));
        self::assertSame('1.250', UnitCatalog::toBaseQuantity('125', 'cm', 'm'));
        self::assertSame('6.000', UnitCatalog::toBaseQuantity('3', 'pair', 'pcs'));
        self::assertSame('24.000', UnitCatalog::toBaseQuantity('2', 'dozen', 'pcs'));
        self::assertSame('10.000', UnitCatalog::toBaseQuantity('10', 'm2', 'm2'));
    }

    public function testItemSpecificPackagingConversionsUseBigDecimal(): void
    {
        $rules = ['box' => '12.000', 'carton' => '144.000'];
        self::assertSame('30.000', UnitCatalog::toBaseQuantity('2.5', 'box', 'pcs', $rules));
        self::assertSame('144.000', UnitCatalog::toBaseQuantity('1', 'carton', 'pcs', $rules));

        // 0.1 + 0.2 must be exact 0.300 (never IEEE-754 drift).
        self::assertSame('0.300', UnitCatalog::add('0.100', '0.200'));
        self::assertSame('12.5', UnitCatalog::format('12.500'));
        self::assertSame('1,000', UnitCatalog::format('1000.000'));
        self::assertSame('0', UnitCatalog::format('-0.000'));
        self::assertSame(12550, UnitCatalog::totalCostMinor('2.500', 5020));
    }

    public function testRejectsCrossDimensionConversionsAndRules(): void
    {
        $err = UnitCatalog::validateItemConversionRule('kg', 'l');
        self::assertNotNull($err);
        self::assertStringContainsString('unrelated dimensions', $err);

        $err2 = UnitCatalog::validateItemConversionRule('m', 'pcs');
        self::assertNotNull($err2);
        self::assertStringContainsString('unrelated dimensions', $err2);

        $err3 = UnitCatalog::validateItemConversionRule('kg', 'g');
        self::assertNotNull($err3);
        self::assertStringContainsString('fixed ratio', $err3);

        self::assertNull(UnitCatalog::validateItemConversionRule('box', 'pcs'));
        self::assertNull(UnitCatalog::validateItemConversionRule('pack', 'g'));
        self::assertNull(UnitCatalog::validateItemConversionRule('bottle', 'l'));

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('unrelated dimensions');
        UnitCatalog::toBaseQuantity('5', 'kg', 'l');
    }

    public function testRejectsMissingPackagingRuleAndInvalidQuantities(): void
    {
        try {
            UnitCatalog::toBaseQuantity('1', 'box', 'pcs', []);
            self::fail('Expected exception for missing packaging conversion rule.');
        } catch (InvalidArgumentException $e) {
            self::assertStringContainsString('No conversion rule', $e->getMessage());
        }

        self::assertSame('0.000', UnitCatalog::parseQuantity('0', true));
        self::assertSame('1234.500', UnitCatalog::parseQuantity('1,234.5'));

        $this->expectException(InvalidArgumentException::class);
        UnitCatalog::parseQuantity('1.2345');
    }

    public function testAllowedUnitsIncludesImplicitAndConfiguredRules(): void
    {
        $allowed = UnitCatalog::allowedUnitsForItem('pcs', ['box' => '12.000']);
        self::assertContains('pcs', $allowed);
        self::assertContains('pair', $allowed);
        self::assertContains('dozen', $allowed);
        self::assertContains('box', $allowed);
        self::assertNotContains('kg', $allowed);
        self::assertNotContains('l', $allowed);
    }
}
