<?php

declare(strict_types=1);

namespace App\Tests\Unit\Modules\Assets;

use App\Modules\Assets\Domain\AssetLabelTemplateDefinition;
use PHPUnit\Framework\TestCase;

final class AssetLabelTemplateDefinitionTest extends TestCase
{
    public function testBuiltInTemplatesAreStructuredAndUseApprovedPhysicalSizes(): void
    {
        $standard = AssetLabelTemplateDefinition::normalize(AssetLabelTemplateDefinition::standardDualCode());
        self::assertSame([], $standard['errors']);
        self::assertSame('standard_dual', $standard['definition']['mode']);
        self::assertSame(100.0, $standard['definition']['width_mm']);
        self::assertSame(50.0, $standard['definition']['height_mm']);

        $components = $standard['definition']['components'];
        $codes = array_column($components, null, 'type');
        self::assertSame('asset_number', $codes['qr']['data_token']);
        self::assertSame('asset_number', $codes['barcode']['data_token']);
        self::assertSame('code128', $codes['barcode']['symbology']);
        self::assertTrue($codes['barcode']['visible']);
        self::assertSame([], AssetLabelTemplateDefinition::normalize($standard['definition'])['errors']);

        $compact = AssetLabelTemplateDefinition::normalize(AssetLabelTemplateDefinition::compactQr());
        self::assertSame([], $compact['errors']);
        self::assertSame('compact_qr', $compact['definition']['mode']);
        self::assertSame(50.0, $compact['definition']['width_mm']);
        self::assertSame(30.0, $compact['definition']['height_mm']);
        self::assertSame(['text', 'qr', 'text', 'text'], array_column($compact['definition']['components'], 'type'));
    }

    public function testStandardCannotSilentlyLoseCode128AndEveryModeShowsAssetNumber(): void
    {
        $standard = AssetLabelTemplateDefinition::standardDualCode();
        $standard['components'] = array_values(array_filter(
            $standard['components'],
            static fn (array $component): bool => $component['type'] !== 'barcode',
        ));
        $result = AssetLabelTemplateDefinition::normalize($standard);
        self::assertArrayHasKey('components.barcode', $result['errors']);

        $compact = AssetLabelTemplateDefinition::compactQr();
        $compact['components'] = array_values(array_filter(
            $compact['components'],
            static fn (array $component): bool => !($component['type'] === 'text' && $component['data_token'] === 'asset_number'),
        ));
        $result = AssetLabelTemplateDefinition::normalize($compact);
        self::assertArrayHasKey('components.asset_number', $result['errors']);
    }

    public function testRejectsUnapprovedDataAndExecutableOrExternalProperties(): void
    {
        $definition = AssetLabelTemplateDefinition::standardDualCode();
        $definition['script'] = 'alert(1)';
        $definition['components'][0]['data_token'] = 'custodian_name';
        $definition['components'][1]['style']['color'] = 'url(https://example.test/x.svg)';
        $result = AssetLabelTemplateDefinition::normalize($definition);

        self::assertArrayHasKey('definition.script', $result['errors']);
        self::assertArrayHasKey('components.0.data_token', $result['errors']);
        self::assertArrayHasKey('components.1.style.color', $result['errors']);
    }

    public function testRejectsCanvasOverflowSmallCodesAndDimensionChanges(): void
    {
        $definition = AssetLabelTemplateDefinition::standardDualCode();
        $definition['width_mm'] = 101;
        $definition['components'][2]['width_mm'] = 16;
        $definition['components'][2]['height_mm'] = 16;
        $definition['components'][3]['x_mm'] = 99;
        $result = AssetLabelTemplateDefinition::normalize($definition);

        self::assertArrayHasKey('width_mm', $result['errors']);
        self::assertArrayHasKey('components.2.size', $result['errors']);
        self::assertArrayHasKey('components.3.width_mm', $result['errors']);
    }

    public function testSupportsValidatedCustomTextVisibilityAndFormatting(): void
    {
        $definition = AssetLabelTemplateDefinition::standardDualCode();
        $definition['components'][0]['when'] = [
            'token' => 'organization_name',
            'operator' => 'not_empty',
        ];
        $definition['components'][] = [
            'id' => 'department_note',
            'type' => 'static_text',
            'x_mm' => 4,
            'y_mm' => 8,
            'width_mm' => 20,
            'height_mm' => 4,
            'visible' => true,
            'content' => 'Property of the school',
            'style' => [
                'font_family' => 'sans',
                'font_size_pt' => 6,
                'font_weight' => 'bold',
                'font_style' => 'normal',
                'color' => '#111827',
                'background' => '#FFFFFF',
                'text_align' => 'center',
            ],
            'when' => ['token' => 'department', 'operator' => 'not_empty'],
        ];
        $result = AssetLabelTemplateDefinition::normalize($definition);

        self::assertSame([], $result['errors']);
        self::assertSame('Property of the school', $result['definition']['components'][7]['content']);
        self::assertSame('center', $result['definition']['components'][7]['style']['text_align']);

        $definition['components'][7]['when']['operator'] = 'arbitrary_php';
        $result = AssetLabelTemplateDefinition::normalize($definition);
        self::assertArrayHasKey('components.7.when.operator', $result['errors']);
    }

    public function testAllowsOnlyTheOrganizationLogoAsAnImageSource(): void
    {
        $definition = AssetLabelTemplateDefinition::compactQr();
        $definition['components'][] = [
            'id' => 'school_logo',
            'type' => 'image',
            'x_mm' => 42,
            'y_mm' => 1,
            'width_mm' => 6,
            'height_mm' => 4,
            'visible' => true,
            'data_token' => 'organization_logo',
            'style' => ['fit' => 'contain'],
            'when' => null,
        ];
        $result = AssetLabelTemplateDefinition::normalize($definition);
        self::assertSame([], $result['errors']);
        self::assertSame('organization_logo', $result['definition']['components'][4]['data_token']);

        $definition['components'][4]['data_token'] = 'https://example.test/logo.png';
        $result = AssetLabelTemplateDefinition::normalize($definition);
        self::assertArrayHasKey('components.4.data_token', $result['errors']);
    }
}
