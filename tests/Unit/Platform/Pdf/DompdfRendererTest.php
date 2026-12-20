<?php

declare(strict_types=1);

namespace App\Tests\Unit\Platform\Pdf;

use App\Platform\Pdf\Infrastructure\DompdfRenderer;
use PHPUnit\Framework\TestCase;

final class DompdfRendererTest extends TestCase
{
    public function testRendersValidPdfWithNotoEthiopicFontEmbedded(): void
    {
        $root = dirname(__DIR__, 4);
        $renderer = new DompdfRenderer($root);
        $html = '<!doctype html><html lang="am"><head><meta charset="utf-8"><title>PDF test</title></head>'
            . '<body><h1>የንብረት ሪፖርት</h1><p>የግዕዝ ፊደል ፈተና ፡ ፩ ፪ ፫</p></body></html>';
        $pdf = $renderer->render($html);

        self::assertStringStartsWith('%PDF-', $pdf);
        self::assertGreaterThan(1000, strlen($pdf));
        self::assertStringContainsString('/FontFile2', $pdf, 'The Ethiopic TTF should be embedded in the PDF.');
    }

    public function testRendersLabelsOnAnExactMillimetrePage(): void
    {
        $renderer = new DompdfRenderer(dirname(__DIR__, 4));
        $html = '<!doctype html><html><head><meta charset="utf-8"></head><body><svg xmlns="http://www.w3.org/2000/svg" width="100mm" height="50mm" viewBox="0 0 100 50"><rect width="100" height="50" fill="#fff"/><text x="2" y="10">AST-000001</text></svg></body></html>';
        $pdf = $renderer->renderAtPhysicalSize($html, 100, 50);

        self::assertStringStartsWith('%PDF-', $pdf);
        self::assertSame(1, preg_match('/\\/MediaBox\\s*\\[\\s*0\\s+0\\s+([0-9.]+)\\s+([0-9.]+)\\s*\\]/', $pdf, $matches));
        self::assertEqualsWithDelta(100 * 72 / 25.4, (float) $matches[1], 0.2);
        self::assertEqualsWithDelta(50 * 72 / 25.4, (float) $matches[2], 0.2);
    }

    public function testRejectsOversizedHtmlBeforeRendering(): void
    {
        $renderer = new DompdfRenderer(dirname(__DIR__, 4));
        $this->expectException(\RuntimeException::class);
        $renderer->render(str_repeat('x', 5_000_001));
    }
}
