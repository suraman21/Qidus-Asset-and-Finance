<?php

declare(strict_types=1);

namespace App\Platform\Pdf\Domain;

interface PdfRendererInterface
{
    /** Render trusted application HTML to PDF bytes; remote resources and PHP execution stay disabled. */
    public function render(string $html): string;
}
