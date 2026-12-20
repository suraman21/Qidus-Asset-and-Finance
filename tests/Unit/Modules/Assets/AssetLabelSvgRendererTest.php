<?php

declare(strict_types=1);

namespace App\Tests\Unit\Modules\Assets;

use App\Modules\Assets\Domain\AssetLabelTemplateDefinition;
use App\Modules\Assets\Domain\AssetValidationException;
use App\Modules\Assets\Infrastructure\Rendering\AssetLabelSvgRenderer;
use PHPUnit\Framework\TestCase;

final class AssetLabelSvgRendererTest extends TestCase
{
    /** @return array<string,mixed> */
    private function compactTemplate(): array
    {
        return ['definition' => AssetLabelTemplateDefinition::compactQr()];
    }

    /** @return array<string,mixed> */
    private function asset(): array
    {
        return [
            'asset_number' => 'AST-000001', 'name' => 'Laptop', 'description' => 'Lab equipment',
            'category_name' => 'IT', 'location_name' => 'Lab 1', 'brand' => 'Qidus',
            'model' => 'Q1', 'serial_number' => 'SER-1', 'condition_label' => 'Good',
            'acquisition_date_ec' => '01/01/2019', 'custodian_name' => 'Must not render',
            'acquisition_cost_cents' => 990000,
        ];
    }

    public function testRendersRequestedCompactCopiesAtExactSheetSizeAndConfiguredGridPositions(): void
    {
        $stock = [
            'status' => 'active', 'profile_name' => 'Compact sheet', 'media_type' => 'sheet',
            'label_width_mm' => '50.00', 'label_height_mm' => '30.00', 'orientation' => 'landscape',
            'sheet_width_mm' => '110.00', 'sheet_height_mm' => '70.00', 'sheet_rows' => 2, 'sheet_columns' => 2,
            'sheet_margin_top_mm' => '2.00', 'sheet_margin_bottom_mm' => '2.00',
            'sheet_margin_left_mm' => '2.00', 'sheet_margin_right_mm' => '2.00',
            'sheet_gap_x_mm' => '2.00', 'sheet_gap_y_mm' => '2.00',
        ];
        $asset = $this->asset();
        $asset['name'] = "A\x01<&";
        $svg = (new AssetLabelSvgRenderer())->render(
            $this->compactTemplate(), $stock, $asset,
            ['organization_name' => 'Qidus School', 'department' => 'Assets'], 4,
        );

        self::assertStringStartsWith('<svg xmlns="http://www.w3.org/2000/svg" width="110.00mm" height="70.00mm"', $svg);
        self::assertSame(5, substr_count($svg, '<svg ')); // document root plus one vector QR symbol per requested copy
        self::assertStringContainsString('<svg x="2.00" y="6.00" width="20.00" height="20.00"', $svg);
        self::assertStringContainsString('AST-000001', $svg);
        self::assertStringContainsString('Qidus School', $svg);
        self::assertStringContainsString('A&lt;&amp;', $svg);
        self::assertStringNotContainsString("\x01", $svg);
        self::assertStringNotContainsString('Must not render', $svg);
        self::assertStringNotContainsString('990000', $svg);

        try {
            (new AssetLabelSvgRenderer())->render(
                $this->compactTemplate(), $stock, $asset, ['organization_name' => 'Qidus School'], 5,
            );
            self::fail('Copies must not exceed physical sheet positions.');
        } catch (AssetValidationException $e) {
            self::assertArrayHasKey('copies', $e->errors());
        }
    }

    public function testRendersConsecutiveRollCopiesAtPhysicalFeedDimensions(): void
    {
        $stock = [
            'status' => 'active', 'profile_name' => 'Compact roll', 'media_type' => 'roll',
            'label_width_mm' => '50.00', 'label_height_mm' => '30.00', 'orientation' => 'portrait',
            'roll_width_mm' => '32.00', 'roll_feed_direction' => 'height_first', 'roll_gap_mm' => '2.00',
            'roll_continuous_media' => false, 'roll_margin_left_mm' => '1.00', 'roll_margin_right_mm' => '1.00',
        ];
        $svg = (new AssetLabelSvgRenderer())->render($this->compactTemplate(), $stock, $this->asset(), [], 2);
        self::assertStringStartsWith('<svg xmlns="http://www.w3.org/2000/svg" width="32.00mm" height="102.00mm"', $svg);
        self::assertSame(
            ['width_mm' => 32.0, 'height_mm' => 102.0],
            AssetLabelSvgRenderer::physicalPageSizeMm($svg),
        );
        self::assertSame(2, substr_count($svg, 'rotate(90)'));
        self::assertStringContainsString('translate(31.00 52.00) rotate(90)', $svg);
    }

    public function testSingleRollCopyUsesOneLabelFeedLengthAndIgnoresSheetPageDimensions(): void
    {
        $stock = [
            'status' => 'active', 'profile_name' => 'Compact roll', 'media_type' => 'roll',
            'label_width_mm' => '50.00', 'label_height_mm' => '30.00', 'orientation' => 'landscape',
            'sheet_width_mm' => '50.00', 'sheet_height_mm' => '393.00',
            'roll_width_mm' => '50.00', 'roll_feed_direction' => 'width_first', 'roll_gap_mm' => '3.00',
            'roll_continuous_media' => false, 'roll_margin_left_mm' => '0.00', 'roll_margin_right_mm' => '0.00',
        ];

        $renderer = new AssetLabelSvgRenderer();
        $oneCopy = $renderer->render($this->compactTemplate(), $stock, $this->asset(), [], 1);
        self::assertStringStartsWith(
            '<svg xmlns="http://www.w3.org/2000/svg" width="50.00mm" height="30.00mm"',
            $oneCopy,
        );
        self::assertSame(
            ['width_mm' => 50.0, 'height_mm' => 30.0],
            AssetLabelSvgRenderer::physicalPageSizeMm($oneCopy),
        );

        $twoCopies = $renderer->render($this->compactTemplate(), $stock, $this->asset(), [], 2);
        self::assertSame(
            ['width_mm' => 50.0, 'height_mm' => 63.0],
            AssetLabelSvgRenderer::physicalPageSizeMm($twoCopies),
        );
    }

    public function testRejectsStockTemplateSizeMismatchAndUnsafeLogoFallback(): void
    {
        $stock = [
            'status' => 'active', 'profile_name' => 'Wrong size', 'media_type' => 'roll',
            'label_width_mm' => '60.00', 'label_height_mm' => '30.00', 'orientation' => 'landscape',
            'roll_width_mm' => '60.00', 'roll_feed_direction' => 'width_first', 'roll_gap_mm' => '0.00',
            'roll_continuous_media' => true, 'roll_margin_left_mm' => '0.00', 'roll_margin_right_mm' => '0.00',
        ];
        try {
            (new AssetLabelSvgRenderer())->render($this->compactTemplate(), $stock, $this->asset());
            self::fail('A mismatch must never be scaled silently.');
        } catch (AssetValidationException $e) {
            self::assertArrayHasKey('stock_profile', $e->errors());
        }

        $definition = AssetLabelTemplateDefinition::compactQr();
        $definition['components'][] = [
            'id' => 'logo', 'type' => 'image', 'x_mm' => 42, 'y_mm' => 1, 'width_mm' => 6, 'height_mm' => 4,
            'visible' => true, 'data_token' => 'organization_logo', 'style' => ['fit' => 'contain'], 'when' => null,
        ];
        $template = ['definition' => AssetLabelTemplateDefinition::normalize($definition)['definition']];
        $stock['label_width_mm'] = '50.00';
        $stock['roll_width_mm'] = '50.00';
        try {
            (new AssetLabelSvgRenderer())->render($template, $stock, $this->asset());
            self::fail('An unconfigured visible logo must not disappear silently.');
        } catch (AssetValidationException $e) {
            self::assertArrayHasKey('organization_logo', $e->errors());
        }
    }

    public function testRendersStandardDualCodeAndBlocksLongValuesThatWouldMakeBarcodeUnscannable(): void
    {
        $stock = [
            'status' => 'active', 'profile_name' => 'Standard sheet', 'media_type' => 'sheet',
            'label_width_mm' => '100.00', 'label_height_mm' => '50.00', 'orientation' => 'landscape',
            'sheet_width_mm' => '105.00', 'sheet_height_mm' => '55.00', 'sheet_rows' => 1, 'sheet_columns' => 1,
            'sheet_margin_top_mm' => '2.00', 'sheet_margin_bottom_mm' => '2.00',
            'sheet_margin_left_mm' => '2.00', 'sheet_margin_right_mm' => '2.00',
            'sheet_gap_x_mm' => '0.00', 'sheet_gap_y_mm' => '0.00',
        ];
        $standard = ['definition' => AssetLabelTemplateDefinition::standardDualCode()];
        $svg = (new AssetLabelSvgRenderer())->render($standard, $stock, $this->asset());
        self::assertStringContainsString('Code 128 barcode', $svg);

        $longAsset = $this->asset();
        $longAsset['asset_number'] = 'AST-12345678901234567890123456789012345';
        $longTemplate = $standard;
        $longTemplate['definition']['components'][1]['style']['font_size_pt'] = 4;
        try {
            (new AssetLabelSvgRenderer())->render($longTemplate, $stock, $longAsset);
            self::fail('A barcode below its minimum module width must be blocked.');
        } catch (AssetValidationException $e) {
            self::assertStringContainsString('needs at least', implode(' ', $e->errors()));
        }
    }
}
