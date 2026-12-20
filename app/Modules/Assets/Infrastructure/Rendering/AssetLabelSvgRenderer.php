<?php

declare(strict_types=1);

namespace App\Modules\Assets\Infrastructure\Rendering;

use App\Modules\Assets\Domain\AssetLabelTemplateDefinition;
use App\Modules\Assets\Domain\AssetStockProfilePrintEligibility;
use App\Modules\Assets\Domain\AssetValidationException;
use App\Platform\Identification\Code128SvgRenderer;
use App\Platform\Identification\QrCodeRenderer;

/** Creates a physical-size SVG sheet/roll page from a validated template and stock profile. */
final class AssetLabelSvgRenderer
{
    /**
     * @param array<string,mixed> $template
     * @param array<string,mixed> $stock
     * @param array<string,mixed> $asset
     * @param array{organization_name?:string,department?:string,organization_logo?:string} $organization
     */
    public function render(array $template, array $stock, array $asset, array $organization = [], int $copies = 1): string
    {
        if ($copies < 1 || $copies > 100) {
            throw new AssetValidationException(['copies' => 'Choose between 1 and 100 copies per print output.']);
        }
        $stockResult = AssetStockProfilePrintEligibility::evaluate($stock);
        if (!$stockResult['printable']) {
            throw new AssetValidationException($stockResult['errors']);
        }
        $templateDefinition = $template['definition'] ?? $template;
        if (!is_array($templateDefinition)) {
            throw new AssetValidationException(['template' => 'The selected label template is invalid.']);
        }
        $templateResult = AssetLabelTemplateDefinition::normalize($templateDefinition);
        if ($templateResult['errors'] !== []) {
            throw new AssetValidationException($templateResult['errors']);
        }
        $definition = $templateResult['definition'];
        $width = (float) $definition['width_mm'];
        $height = (float) $definition['height_mm'];
        if (abs((float) $stockResult['profile']['label_width_mm'] - $width) > 0.01
            || abs((float) $stockResult['profile']['label_height_mm'] - $height) > 0.01) {
            throw new AssetValidationException(['stock_profile' => 'Selected stock label-face size must exactly match this template; scaling is not applied.']);
        }

        $values = self::allowlistedAssetValues($asset, $organization);
        // Components are identical for every requested copy; build QR/barcode vectors once.
        $labelComponents = $this->renderComponents($definition, $values);
        $mode = $stockResult['profile']['media_type'];
        if ($mode === 'sheet') {
            $pageWidth = (float) $stockResult['profile']['sheet_width_mm'];
            $pageHeight = (float) $stockResult['profile']['sheet_height_mm'];
        } else {
            $pageWidth = (float) $stockResult['profile']['roll_width_mm'];
            $across = $stockResult['profile']['roll_feed_direction'] === 'height_first' ? $height : $width;
            $feed = $stockResult['profile']['roll_feed_direction'] === 'height_first' ? $width : $height;
            $rollGap = (float) ($stockResult['profile']['roll_gap_mm'] ?? 0);
            $pageHeight = $copies * $feed;
            if (!$stockResult['profile']['roll_continuous_media']) {
                $pageHeight += max(0, $copies - 1) * $rollGap;
            }
            $availableAcross = $pageWidth
                - (float) $stockResult['profile']['roll_margin_left_mm']
                - (float) $stockResult['profile']['roll_margin_right_mm'];
            if (abs($availableAcross - $across) > 0.01) {
                throw new AssetValidationException(['roll_width_mm' => 'The selected feed orientation does not fit the configured roll width and side margins.']);
            }
        }
        if ($pageWidth > 5000 || $pageHeight > 5000) {
            throw new AssetValidationException(['copies' => 'The requested output exceeds the maximum 5,000 mm page size. Reduce the copy count or choose smaller stock.']);
        }

        $parts = [
            sprintf(
                '<svg xmlns="http://www.w3.org/2000/svg" width="%.2fmm" height="%.2fmm" viewBox="0 0 %.2f %.2f" role="img" aria-label="Asset labels at physical size">',
                $pageWidth, $pageHeight, $pageWidth, $pageHeight,
            ),
            '<rect x="0" y="0" width="100%" height="100%" fill="#FFFFFF"/>',
        ];

        if ($mode === 'sheet') {
            $rows = (int) $stockResult['profile']['sheet_rows'];
            $columns = (int) $stockResult['profile']['sheet_columns'];
            $marginLeft = (float) $stockResult['profile']['sheet_margin_left_mm'];
            $marginTop = (float) $stockResult['profile']['sheet_margin_top_mm'];
            $gapX = (float) $stockResult['profile']['sheet_gap_x_mm'];
            $gapY = (float) $stockResult['profile']['sheet_gap_y_mm'];
            if ($copies > $rows * $columns) {
                throw new AssetValidationException(['copies' => sprintf('This sheet profile has only %d label positions.', $rows * $columns)]);
            }
            for ($copy = 0; $copy < $copies; $copy++) {
                $row = intdiv($copy, $columns);
                $column = $copy % $columns;
                $x = $marginLeft + $column * ($width + $gapX);
                $y = $marginTop + $row * ($height + $gapY);
                $parts[] = sprintf('<g transform="translate(%.2f %.2f)">', $x, $y);
                array_push($parts, ...$labelComponents);
                $parts[] = '</g>';
            }
        } else {
            $marginLeft = (float) $stockResult['profile']['roll_margin_left_mm'];
            $gap = $stockResult['profile']['roll_continuous_media'] ? 0.0 : (float) $stockResult['profile']['roll_gap_mm'];
            $feedStep = ($stockResult['profile']['roll_feed_direction'] === 'height_first' ? $width : $height) + $gap;
            for ($copy = 0; $copy < $copies; $copy++) {
                $feedOffset = $copy * $feedStep;
                if ($stockResult['profile']['roll_feed_direction'] === 'height_first') {
                    $parts[] = sprintf('<g transform="translate(%.2f %.2f) rotate(90)">', $marginLeft + $height, $feedOffset);
                } else {
                    $parts[] = sprintf('<g transform="translate(%.2f %.2f)">', $marginLeft, $feedOffset);
                }
                array_push($parts, ...$labelComponents);
                $parts[] = '</g>';
            }
        }
        $parts[] = '</svg>';
        return implode('', $parts);
    }

    /** @return array{width_mm:float,height_mm:float} */
    public static function physicalPageSizeMm(string $svg): array
    {
        if (preg_match('/\A<svg\b[^>]*\bwidth="([0-9]+(?:\.[0-9]+)?)mm"[^>]*\bheight="([0-9]+(?:\.[0-9]+)?)mm"/s', $svg, $matches) !== 1) {
            throw new \InvalidArgumentException('Generated label SVG has no valid physical page dimensions.');
        }
        $width = (float) $matches[1];
        $height = (float) $matches[2];
        if (!is_finite($width) || !is_finite($height) || $width < 1 || $height < 1 || $width > 5000 || $height > 5000) {
            throw new \InvalidArgumentException('Generated label SVG page dimensions are outside the supported physical range.');
        }
        return ['width_mm' => $width, 'height_mm' => $height];
    }

    /** @param array<string,mixed> $asset @param array<string,string> $organization @return array<string,string> */
    private static function allowlistedAssetValues(array $asset, array $organization): array
    {
        return [
            'organization_name' => (string) ($organization['organization_name'] ?? ''),
            'department' => (string) ($organization['department'] ?? ''),
            'organization_logo' => (string) ($organization['organization_logo'] ?? ''),
            'asset_number' => (string) ($asset['asset_number'] ?? ''),
            'asset_name' => (string) ($asset['name'] ?? ''),
            'description' => (string) ($asset['description'] ?? ''),
            'category' => (string) ($asset['category_name'] ?? ''),
            'location' => (string) ($asset['location_name'] ?? ''),
            'brand' => (string) ($asset['brand'] ?? ''),
            'model' => (string) ($asset['model'] ?? ''),
            'serial_number' => (string) ($asset['serial_number'] ?? ''),
            'condition' => (string) ($asset['condition_label'] ?? ''),
            'acquisition_date' => (string) ($asset['acquisition_date_ec'] ?? ''),
        ];
    }

    /** @param array<string,mixed> $definition @param array<string,string> $values @return list<string> */
    private function renderComponents(array $definition, array $values): array
    {
        $components = [];
        $occupied = [];
        foreach ($definition['components'] as $index => $component) {
            if (!$component['visible'] || !self::conditionMatches($component['when'], $values)) {
                continue;
            }
            if ($component['type'] === 'image') {
                throw new AssetValidationException(['organization_logo' => 'No organization-logo asset is configured yet; hide the logo component or configure a local logo first.']);
            }
            $x = (float) $component['x_mm'];
            $y = (float) $component['y_mm'];
            $w = (float) $component['width_mm'];
            $h = (float) $component['height_mm'];
            foreach ($occupied as $other) {
                if (min($x + $w, $other['x'] + $other['w']) - max($x, $other['x']) > 0.1
                    && min($y + $h, $other['y'] + $other['h']) - max($y, $other['y']) > 0.1) {
                    throw new AssetValidationException(['components' => sprintf('Visible components %s and %s overlap.', $other['id'], $component['id'])]);
                }
            }
            $occupied[] = ['id' => $component['id'], 'x' => $x, 'y' => $y, 'w' => $w, 'h' => $h];

            if ($component['type'] === 'text' || $component['type'] === 'static_text') {
                $text = $component['type'] === 'static_text'
                    ? (string) $component['content']
                    : (string) ($values[$component['data_token']] ?? '');
                if ($text === '') {
                    continue;
                }
                $fontPt = (float) $component['style']['font_size_pt'];
                $fontMm = $fontPt * (25.4 / 72);
                // Use one full em per code point to avoid clipping for wide glyphs in system fonts.
                $estimatedWidth = mb_strlen($text, 'UTF-8') * $fontMm;
                if ($estimatedWidth > $w - 1 || $fontMm > $h) {
                    throw new AssetValidationException([
                        'components.' . $index => sprintf('Text for %s may overflow its %.2f × %.2f mm component; increase its box or reduce content.', $component['id'], $w, $h),
                    ]);
                }
                $style = $component['style'];
                $parts = [];
                if ($style['background'] !== null) {
                    $parts[] = sprintf('<rect x="%.2f" y="%.2f" width="%.2f" height="%.2f" fill="%s"/>', $x, $y, $w, $h, $style['background']);
                }
                $anchor = match ($style['text_align']) {
                    'center' => 'middle',
                    'right' => 'end',
                    default => 'start',
                };
                $textX = match ($style['text_align']) {
                    'center' => $x + $w / 2,
                    'right' => $x + $w - 0.5,
                    default => $x + 0.5,
                };
                $baseline = $y + ($h + $fontMm * 0.7) / 2;
                $parts[] = sprintf(
                    '<text x="%.2f" y="%.2f" text-anchor="%s" font-family="%s" font-size="%.3fmm" font-weight="%s" font-style="%s" fill="%s">%s</text>',
                    $textX,
                    $baseline,
                    $anchor,
                    match ($style['font_family']) { 'serif' => 'serif', 'monospace' => 'monospace', default => 'sans-serif' },
                    $fontMm,
                    $style['font_weight'] === 'bold' ? '700' : '400',
                    $style['font_style'],
                    $style['color'],
                    self::xml($text),
                );
                $components[] = '<g>' . implode('', $parts) . '</g>';
            } elseif ($component['type'] === 'qr') {
                $payload = QrCodeRenderer::assetPayload($values['asset_number']);
                $qr = QrCodeRenderer::renderSvg($payload, false, $component['style']['foreground'], $component['style']['background']);
                if (preg_match('/<svg\b([^>]*)>(.*)<\/svg>\s*\z/s', $qr, $matches) !== 1
                    || preg_match('/viewBox="([^"]+)"/', $matches[1], $viewBox) !== 1) {
                    throw new AssetValidationException(['qr' => 'Could not prepare the QR vector for printing.']);
                }
                $components[] = sprintf(
                    '<svg x="%.2f" y="%.2f" width="%.2f" height="%.2f" viewBox="%s" preserveAspectRatio="xMidYMid meet">%s</svg>',
                    $x, $y, $w, $h, self::xml($viewBox[1]), $matches[2],
                );
            } elseif ($component['type'] === 'barcode') {
                try {
                    $components[] = Code128SvgRenderer::renderSvg(
                        $values['asset_number'], $x, $y, $w, $h,
                        $component['style']['foreground'], $component['style']['background'],
                    );
                } catch (\InvalidArgumentException $e) {
                    throw new AssetValidationException(['components.' . $index => $e->getMessage()]);
                }
            }
        }
        return $components;
    }

    /** @param ?array<string,mixed> $condition @param array<string,string> $values */
    private static function conditionMatches(?array $condition, array $values): bool
    {
        if ($condition === null) {
            return true;
        }
        $value = (string) ($values[$condition['token']] ?? '');
        return match ($condition['operator']) {
            'not_empty' => trim($value) !== '',
            'is_empty' => trim($value) === '',
            'equals' => $value === (string) ($condition['value'] ?? ''),
            default => false,
        };
    }

    private static function xml(string $value): string
    {
        // XML 1.0 forbids most ASCII control characters even when they came from valid DB text.
        $value = preg_replace('/[\\x00-\\x08\\x0B\\x0C\\x0E-\\x1F]/', '', $value) ?? '';
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE | ENT_XML1, 'UTF-8');
    }
}
