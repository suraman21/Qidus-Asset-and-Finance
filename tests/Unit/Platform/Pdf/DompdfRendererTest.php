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

    public function testRejectsOversizedHtmlBeforeRendering(): void
    {
        $renderer = new DompdfRenderer(dirname(__DIR__, 4));
        $this->expectException(\RuntimeException::class);
        $renderer->render(str_repeat('x', 5_000_001));
    }
}
