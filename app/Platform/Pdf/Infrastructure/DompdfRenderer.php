<?php

declare(strict_types=1);

namespace App\Platform\Pdf\Infrastructure;

use App\Platform\Pdf\Domain\PdfRendererInterface;
use Dompdf\Dompdf;
use Dompdf\Options;
use RuntimeException;

final class DompdfRenderer implements PdfRendererInterface
{
    public function __construct(private readonly string $projectRoot)
    {
    }

    public function render(string $html): string
    {
        if (strlen($html) > 5_000_000) {
            throw new RuntimeException('PDF source exceeds the 5 MiB rendering limit.');
        }
        $root = realpath($this->projectRoot);
        $font = $this->projectRoot . '/resources/fonts/NotoSansEthiopic-Regular.ttf';
        if ($root === false || !is_file($font) || !is_readable($font)) {
            throw new RuntimeException('The required Ethiopic PDF font is unavailable.');
        }

        $fontCache = $this->projectRoot . '/storage/cache/dompdf';
        $tempDir = $this->projectRoot . '/storage/tmp/dompdf';
        foreach ([$fontCache, $tempDir] as $directory) {
            if (!is_dir($directory) && !@mkdir($directory, 0700, true) && !is_dir($directory)) {
                throw new RuntimeException('PDF private working storage is unavailable.');
            }
            if (!is_writable($directory)) {
                throw new RuntimeException('PDF private working storage is not writable.');
            }
        }

        $fontUrl = 'file://' . str_replace(DIRECTORY_SEPARATOR, '/', $font);
        $fontUrl = htmlspecialchars($fontUrl, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $style = '<style>@font-face{font-family:"NotoEthiopic";font-style:normal;font-weight:400;src:url("' . $fontUrl . '") format("truetype");}body{font-family:"NotoEthiopic",sans-serif;}</style>';
        if (stripos($html, '</head>') !== false) {
            $html = preg_replace('/<\/head>/i', $style . '</head>', $html, 1) ?? $html;
        } else {
            $html = $style . $html;
        }

        $options = new Options();
        $options->set('isRemoteEnabled', false);
        $options->set('isPhpEnabled', false);
        $options->set('isJavascriptEnabled', false);
        $options->set('isHtml5ParserEnabled', true);
        $options->set('isFontSubsettingEnabled', true);
        $options->set('defaultFont', 'NotoEthiopic');
        $options->set('chroot', [$root]);
        $options->set('fontDir', $fontCache);
        $options->set('fontCache', $fontCache);
        $options->set('tempDir', $tempDir);

        $dompdf = new Dompdf($options);
        $dompdf->setPaper('A4', 'landscape');
        $dompdf->loadHtml($html, 'UTF-8');
        $dompdf->render();
        $bytes = $dompdf->output();
        if (!str_starts_with($bytes, '%PDF-')) {
            throw new RuntimeException('PDF rendering did not produce a valid PDF document.');
        }
        return $bytes;
    }
}
