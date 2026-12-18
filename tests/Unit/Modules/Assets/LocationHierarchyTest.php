<?php

declare(strict_types=1);

namespace App\Tests\Unit\Modules\Assets;

use App\Modules\Assets\Domain\LocationHierarchy;
use PHPUnit\Framework\TestCase;

final class LocationHierarchyTest extends TestCase
{
    /** @return list<array<string, mixed>> */
    private function sampleRows(): array
    {
        return [
            ['id' => 1, 'parent_id' => null, 'code' => 'CMP', 'name' => 'Main Campus', 'is_active' => true, 'asset_count' => 0, 'total_nbv_cents' => 0, 'total_cost_cents' => 0, 'in_service_count' => 0, 'under_repair_count' => 0, 'missing_count' => 0, 'retired_count' => 0],
            ['id' => 2, 'parent_id' => 1, 'code' => 'BLD-A', 'name' => 'Block A', 'is_active' => true, 'asset_count' => 1, 'total_nbv_cents' => 1000, 'total_cost_cents' => 1200, 'in_service_count' => 1, 'under_repair_count' => 0, 'missing_count' => 0, 'retired_count' => 0],
            ['id' => 3, 'parent_id' => 1, 'code' => 'BLD-B', 'name' => 'Block B', 'is_active' => true, 'asset_count' => 0, 'total_nbv_cents' => 0, 'total_cost_cents' => 0, 'in_service_count' => 0, 'under_repair_count' => 0, 'missing_count' => 0, 'retired_count' => 0],
            ['id' => 4, 'parent_id' => 2, 'code' => 'RM-101', 'name' => 'Room 101', 'is_active' => true, 'asset_count' => 3, 'total_nbv_cents' => 5000, 'total_cost_cents' => 6000, 'in_service_count' => 2, 'under_repair_count' => 1, 'missing_count' => 0, 'retired_count' => 0],
            ['id' => 5, 'parent_id' => 2, 'code' => 'STR-A', 'name' => 'Store A', 'is_active' => false, 'asset_count' => 0, 'total_nbv_cents' => 0, 'total_cost_cents' => 0, 'in_service_count' => 0, 'under_repair_count' => 0, 'missing_count' => 0, 'retired_count' => 0],
        ];
    }

    public function testBuildsDfsTreeWithPathsRollupsAndDistinctStockCounts(): void
    {
        // Item 10 is stocked in both Room 101 and Block B; CMP distinct count must be 2 (not 3).
        $stock = [
            4 => [10, 11],
            3 => [10],
        ];
        $tree = LocationHierarchy::buildTreeRows($this->sampleRows(), 'name_asc', $stock);
        $codes = array_column($tree, 'code');
        // Active siblings sorted alphabetically; inactive Store A sorts after active Room 101.
        self::assertSame(['CMP', 'BLD-A', 'RM-101', 'STR-A', 'BLD-B'], $codes);

        $byCode = array_column($tree, null, 'code');
        self::assertSame(0, $byCode['CMP']['depth']);
        self::assertSame('ap-loc-d0', $byCode['CMP']['indent_class']);
        self::assertSame('Main Campus', $byCode['CMP']['path']);
        self::assertSame(2, $byCode['CMP']['child_count']);
        self::assertSame(4, $byCode['CMP']['descendant_count']);
        self::assertSame(4, $byCode['CMP']['rollup_asset_count']);
        self::assertSame(6000, $byCode['CMP']['rollup_nbv_cents']);
        self::assertSame(7200, $byCode['CMP']['rollup_cost_cents']);
        self::assertSame(1, $byCode['CMP']['rollup_under_repair_count']);
        self::assertSame(0, $byCode['CMP']['stock_item_count']);
        self::assertSame(2, $byCode['CMP']['rollup_stock_item_count']);

        self::assertSame(2, $byCode['RM-101']['depth']);
        self::assertSame('ap-loc-d2', $byCode['RM-101']['indent_class']);
        self::assertSame('Main Campus / Block A', $byCode['RM-101']['parent_path']);
        self::assertSame('Main Campus / Block A / Room 101', $byCode['RM-101']['path']);
        self::assertSame([1, 2], array_column($byCode['RM-101']['ancestors'], 'id'));
        self::assertSame(2, $byCode['BLD-A']['child_count']);
        self::assertSame(1, $byCode['BLD-A']['active_child_count']);
    }

    public function testSortsSiblingsByRollupNbv(): void
    {
        $rows = $this->sampleRows();
        $rows[2]['asset_count'] = 1;
        $rows[2]['total_nbv_cents'] = 9000; // Block B (9000) beats Block A rollup (6000)
        $tree = LocationHierarchy::buildTreeRows($rows, 'nbv_desc');
        self::assertSame(['CMP', 'BLD-B', 'BLD-A', 'RM-101', 'STR-A'], array_column($tree, 'code'));
    }

    public function testDescendantIdsAndFilterTreePreserveAncestors(): void
    {
        $byId = LocationHierarchy::indexById($this->sampleRows());
        self::assertSame([2, 4, 5], LocationHierarchy::descendantIds($byId, 2, true));
        self::assertSame([4, 5], LocationHierarchy::descendantIds($byId, 2, false));
        self::assertSame([], LocationHierarchy::descendantIds($byId, 999, true));

        $tree = LocationHierarchy::buildTreeRows($this->sampleRows());
        $filtered = LocationHierarchy::filterTree($tree, [4]);
        self::assertSame(['CMP', 'BLD-A', 'RM-101'], array_column($filtered, 'code'));
        self::assertFalse($filtered[0]['is_filter_match']);
        self::assertFalse($filtered[1]['is_filter_match']);
        self::assertTrue($filtered[2]['is_filter_match']);
    }

    public function testValidateParentAssignmentRejectsSelfMissingInactiveCycleAndExcessDepth(): void
    {
        $byId = LocationHierarchy::indexById($this->sampleRows());

        self::assertNull(LocationHierarchy::validateParentAssignment($byId, 2, null));
        self::assertNull(LocationHierarchy::validateParentAssignment($byId, 4, 3));
        self::assertStringContainsString('own parent', (string) LocationHierarchy::validateParentAssignment($byId, 2, 2));
        self::assertStringContainsString('not found', (string) LocationHierarchy::validateParentAssignment($byId, 2, 999));
        self::assertStringContainsString('inactive', (string) LocationHierarchy::validateParentAssignment($byId, 4, 5));
        self::assertStringContainsString('cycle', (string) LocationHierarchy::validateParentAssignment($byId, 1, 4));

        // Editing an inactive child without changing its inactive parent is permitted.
        $byId[6] = ['id' => 6, 'parent_id' => 5, 'code' => 'BIN-1', 'name' => 'Bin 1', 'is_active' => false];
        self::assertNull(LocationHierarchy::validateParentAssignment($byId, 6, 5));

        // Build chain of length 6 (levels 1..6: ids 10..15).
        $chain = [];
        for ($i = 0; $i < 6; $i++) {
            $chain[10 + $i] = [
                'id' => 10 + $i,
                'parent_id' => $i === 0 ? null : 9 + $i,
                'code' => 'L' . $i,
                'name' => 'Level ' . $i,
                'is_active' => true,
            ];
        }
        // Adding a 7th level under id 15 fails; adding under id 14 (depth 4 -> new depth 5, level 6) passes.
        self::assertNull(LocationHierarchy::validateParentAssignment($chain, null, 14));
        self::assertStringContainsString('6 levels', (string) LocationHierarchy::validateParentAssignment($chain, null, 15));

        // Moving a 2-node subtree (20 -> 21, height 1) under id 14 (level 5) would create level 7 -> rejected.
        $chain[20] = ['id' => 20, 'parent_id' => null, 'code' => 'S0', 'name' => 'Sub 0', 'is_active' => true];
        $chain[21] = ['id' => 21, 'parent_id' => 20, 'code' => 'S1', 'name' => 'Sub 1', 'is_active' => true];
        self::assertNull(LocationHierarchy::validateParentAssignment($chain, 20, 13));
        self::assertStringContainsString('6 levels', (string) LocationHierarchy::validateParentAssignment($chain, 20, 14));

        // eligibleParents excludes self, descendants, and depth-exceeding nodes.
        $eligible = array_column(LocationHierarchy::eligibleParents($chain, 20), 'id');
        self::assertSame([10, 11, 12, 13], $eligible);
    }

    public function testHandlesCorruptCycleAndOrphanSafely(): void
    {
        $rows = [
            ['id' => 1, 'parent_id' => 999, 'code' => 'ORPH', 'name' => 'Orphan', 'is_active' => true],
            ['id' => 2, 'parent_id' => 3, 'code' => 'CYC-A', 'name' => 'Cycle A', 'is_active' => true],
            ['id' => 3, 'parent_id' => 2, 'code' => 'CYC-B', 'name' => 'Cycle B', 'is_active' => true],
        ];
        $tree = LocationHierarchy::buildTreeRows($rows);
        self::assertCount(3, $tree);
        $codes = array_column($tree, 'code');
        sort($codes);
        self::assertSame(['CYC-A', 'CYC-B', 'ORPH'], $codes);
    }

    public function testEnrichWithPathsAndIndentClassClamping(): void
    {
        $enriched = LocationHierarchy::enrichWithPaths($this->sampleRows());
        $rm = array_column($enriched, null, 'code')['RM-101'];
        self::assertSame('Main Campus / Block A / Room 101', $rm['path']);
        self::assertSame('— — Room 101', $rm['indented_label']);
        self::assertSame('ap-loc-d0', LocationHierarchy::indentClass(-3));
        self::assertSame('ap-loc-d5', LocationHierarchy::indentClass(12));
    }
}
