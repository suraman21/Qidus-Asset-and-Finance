<?php

declare(strict_types=1);

namespace App\Tests\Unit\Platform\Identification;

use App\Platform\Identification\Code128SvgRenderer;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class Code128SvgRendererTest extends TestCase
{
    public function testEncodesCodeSetBWithStartChecksumAndStop(): void
    {
        $encoded = Code128SvgRenderer::encode('123456');
        self::assertSame([104, 17, 18, 19, 20, 21, 22, 16, 106], $encoded['symbols']);
        self::assertSame(101, $encoded['module_count']);
        self::assertTrue($encoded['runs'][0]['bar']);
        self::assertFalse($encoded['runs'][1]['bar']);
        self::assertSame(24.19, Code128SvgRenderer::minimumWidthMm('123456'));
    }

    public function testRendersOnlyVectorBarsAndRejectsTooNarrowOutput(): void
    {
        $minimumWidth = Code128SvgRenderer::minimumWidthMm('AST-000001');
        $minimumSvg = Code128SvgRenderer::renderSvg('AST-000001', 0, 0, $minimumWidth, 8);
        self::assertStringContainsString('<g aria-label="Code 128 barcode">', $minimumSvg);

        $svg = Code128SvgRenderer::renderSvg('AST-000001', 4, 3, 50, 8);
        self::assertStringContainsString('<g aria-label="Code 128 barcode">', $svg);
        self::assertStringContainsString('<rect', $svg);
        self::assertStringNotContainsString('<image', $svg);

        $minimum = Code128SvgRenderer::minimumWidthMm('AST-000001');
        try {
            Code128SvgRenderer::renderSvg('AST-000001', 0, 0, $minimum - 0.1, 8);
            self::fail('A barcode below the minimum module width must be rejected.');
        } catch (InvalidArgumentException $e) {
            self::assertStringContainsString('needs at least', $e->getMessage());
        }
    }

    public function testRejectsInvalidAssetPayload(): void
    {
        $this->expectException(InvalidArgumentException::class);
        Code128SvgRenderer::encode('AST / 0001');
    }
}
