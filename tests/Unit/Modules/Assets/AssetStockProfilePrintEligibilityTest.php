<?php

declare(strict_types=1);

namespace App\Tests\Unit\Modules\Assets;

use App\Modules\Assets\Domain\AssetStockProfilePrintEligibility;
use PHPUnit\Framework\TestCase;

final class AssetStockProfilePrintEligibilityTest extends TestCase
{
    /** @return array<string, mixed> */
    private function validSheet(): array
    {
        return [
            'profile_name' => 'Valid sheet',
            'status' => 'active',
            'media_type' => 'sheet',
            'label_width_mm' => '50.00',
            'label_height_mm' => '25.00',
            'orientation' => 'landscape',
            'sheet_width_mm' => '105.00',
            'sheet_height_mm' => '60.00',
            'sheet_rows' => 2,
            'sheet_columns' => 2,
            'sheet_margin_top_mm' => '2.00',
            'sheet_margin_bottom_mm' => '2.00',
            'sheet_margin_left_mm' => '1.00',
            'sheet_margin_right_mm' => '1.00',
            'sheet_gap_x_mm' => '2.00',
            'sheet_gap_y_mm' => '2.00',
        ];
    }

    public function testOnlyActiveCompleteGeometryIsEligible(): void
    {
        $result = AssetStockProfilePrintEligibility::evaluate($this->validSheet());
        self::assertTrue($result['printable']);
        self::assertSame([], $result['errors']);

        $draft = $this->validSheet();
        $draft['status'] = 'draft';
        $result = AssetStockProfilePrintEligibility::evaluate($draft);
        self::assertFalse($result['printable']);
        self::assertArrayHasKey('status', $result['errors']);

        $invalid = $this->validSheet();
        $invalid['sheet_width_mm'] = '1.00';
        $result = AssetStockProfilePrintEligibility::evaluate($invalid);
        self::assertFalse($result['printable']);
        self::assertArrayHasKey('sheet_width_mm', $result['errors']);
    }
}
