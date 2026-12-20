<?php

declare(strict_types=1);

namespace App\Tests\Unit\Modules\Assets;

use App\Modules\Assets\Domain\AssetStockProfileGeometry;
use PHPUnit\Framework\TestCase;

final class AssetStockProfileGeometryTest extends TestCase
{
    public function testAllowsUnconfiguredNamedDraftWithLabelDimensions(): void
    {
        $result = AssetStockProfileGeometry::normalize([
            'profile_name' => 'Custom stock',
            'label_width_mm' => '100',
            'label_height_mm' => '50',
        ]);

        self::assertSame([], $result['errors']);
        self::assertSame('draft', $result['profile']['status']);
        self::assertNull($result['profile']['media_type']);
        self::assertNull($result['profile']['sheet_width_mm']);
        self::assertNull($result['profile']['roll_width_mm']);
    }

    public function testValidatesSheetFitIncludingMarginsAndGaps(): void
    {
        $valid = AssetStockProfileGeometry::normalize([
            'profile_name' => 'Sheet', 'media_type' => 'sheet',
            'label_width_mm' => '50', 'label_height_mm' => '25',
            'orientation' => 'landscape', 'sheet_width_mm' => '105', 'sheet_height_mm' => '60',
            'sheet_rows' => '2', 'sheet_columns' => '2',
            'sheet_margin_left_mm' => '1', 'sheet_margin_right_mm' => '1',
            'sheet_margin_top_mm' => '2', 'sheet_margin_bottom_mm' => '2',
            'sheet_gap_x_mm' => '2', 'sheet_gap_y_mm' => '2',
        ], true);
        self::assertSame([], $valid['errors']);

        $invalid = AssetStockProfileGeometry::normalize([
            'profile_name' => 'Too large', 'media_type' => 'sheet',
            'label_width_mm' => '50', 'label_height_mm' => '25',
            'orientation' => 'landscape', 'sheet_width_mm' => '102', 'sheet_height_mm' => '60',
            'sheet_rows' => '2', 'sheet_columns' => '2',
            'sheet_margin_left_mm' => '1', 'sheet_margin_right_mm' => '1',
            'sheet_margin_top_mm' => '2', 'sheet_margin_bottom_mm' => '2',
            'sheet_gap_x_mm' => '2', 'sheet_gap_y_mm' => '2',
        ], true);
        self::assertArrayHasKey('sheet_width_mm', $invalid['errors']);
    }

    public function testValidatesRollWidthFeedAndContinuousMedia(): void
    {
        $valid = AssetStockProfileGeometry::normalize([
            'profile_name' => 'Roll', 'media_type' => 'roll',
            'label_width_mm' => '30', 'label_height_mm' => '50',
            'orientation' => 'portrait', 'roll_width_mm' => '33',
            'roll_feed_direction' => 'width_first', 'roll_gap_mm' => '1',
            'roll_margin_left_mm' => '2', 'roll_margin_right_mm' => '2',
            'roll_continuous_media' => '1',
        ], true);
        self::assertArrayHasKey('roll_width_mm', $valid['errors']);
        self::assertArrayHasKey('roll_gap_mm', $valid['errors']);

        $fit = AssetStockProfileGeometry::normalize([
            'profile_name' => 'Roll fit', 'media_type' => 'roll',
            'label_width_mm' => '30', 'label_height_mm' => '50',
            'orientation' => 'portrait', 'roll_width_mm' => '34',
            'roll_feed_direction' => 'width_first', 'roll_gap_mm' => '1',
            'roll_margin_left_mm' => '1', 'roll_margin_right_mm' => '1',
        ], true);
        self::assertSame([], $fit['errors']);
    }

    public function testRejectsMalformedAndMediaSpecificValuesRatherThanCoercing(): void
    {
        $result = AssetStockProfileGeometry::normalize([
            'profile_name' => 'Invalid', 'media_type' => 'sheet',
            'label_width_mm' => 'NaN', 'label_height_mm' => '30',
            'orientation' => 'portrait', 'sheet_gap_x_mm' => '-2',
        ]);

        self::assertArrayHasKey('label_width_mm', $result['errors']);
        self::assertArrayHasKey('sheet_gap_x_mm', $result['errors']);
    }
}
