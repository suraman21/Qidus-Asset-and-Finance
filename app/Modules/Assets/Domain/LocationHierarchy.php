<?php

declare(strict_types=1);

namespace App\Modules\Assets\Domain;

/**
 * Pure, cycle-safe domain rules and tree utilities for shared hierarchical
 * locations (PRD §5.5: organization/site -> building -> floor/area -> room -> store).
 *
 * Hierarchy depth is 0-indexed (0 = top-level root, 5 = deepest allowed leaf,
 * matching MAX_DEPTH = 6 levels total). Indentation uses static CSS classes
 * (`ap-loc-d0`..`ap-loc-d5`) so views remain compliant with strict CSP (`style-src 'self'`).
 */
final class LocationHierarchy
{
    public const int MAX_DEPTH = 6;

    /**
     * Indexes location rows by integer `id` and normalizes `parent_id` and `is_active`.
     *
     * @param list<array<string, mixed>> $rows
     * @return array<int, array<string, mixed>>
     */
    public static function indexById(array $rows): array
    {
        $byId = [];
        foreach ($rows as $row) {
            $id = (int) ($row['id'] ?? 0);
            if ($id < 1) {
                continue;
            }
            $row['id'] = $id;
            $row['parent_id'] = self::normParent($row['parent_id'] ?? null);
            $row['is_active'] = array_key_exists('is_active', $row) ? (bool) $row['is_active'] : true;
            $byId[$id] = $row;
        }
        return $byId;
    }

    /**
     * Returns ancestors ordered from top-level root down to the direct parent (excludes self).
     *
     * @param array<int, array<string, mixed>> $byId
     * @return list<array{id:int, code:string, name:string, is_active:bool}>
     */
    public static function ancestors(array $byId, int $locationId): array
    {
        if (!isset($byId[$locationId])) {
            return [];
        }
        $chain = [];
        $visited = [$locationId => true];
        $cursor = self::normParent($byId[$locationId]['parent_id'] ?? null);
        while ($cursor !== null && isset($byId[$cursor]) && !isset($visited[$cursor])) {
            $visited[$cursor] = true;
            $node = $byId[$cursor];
            $chain[] = [
                'id' => (int) $node['id'],
                'code' => (string) ($node['code'] ?? ''),
                'name' => (string) ($node['name'] ?? ''),
                'is_active' => (bool) ($node['is_active'] ?? true),
            ];
            $cursor = self::normParent($node['parent_id'] ?? null);
        }
        return array_reverse($chain);
    }

    /**
     * Formats the full path from root to `$locationId` (e.g. "Main Campus / Block A / Room 101").
     *
     * @param array<int, array<string, mixed>> $byId
     */
    public static function pathOf(array $byId, int $locationId, string $separator = ' / '): string
    {
        if (!isset($byId[$locationId])) {
            return '';
        }
        $parts = [];
        foreach (self::ancestors($byId, $locationId) as $anc) {
            $parts[] = $anc['name'];
        }
        $parts[] = (string) ($byId[$locationId]['name'] ?? '');
        return implode($separator, $parts);
    }

    /**
     * Returns all descendant IDs (cycle-safe), optionally including `$locationId` itself.
     *
     * @param array<int, array<string, mixed>> $byId
     * @return list<int>
     */
    public static function descendantIds(array $byId, int $locationId, bool $includeSelf = true): array
    {
        if (!isset($byId[$locationId])) {
            return [];
        }
        $childrenMap = self::childrenMap($byId);
        $visited = [$locationId => true];
        $out = $includeSelf ? [$locationId] : [];
        $queue = $childrenMap[$locationId] ?? [];
        while ($queue !== []) {
            $curr = array_shift($queue);
            if ($curr === null || isset($visited[$curr])) {
                continue;
            }
            $visited[$curr] = true;
            $out[] = $curr;
            foreach ($childrenMap[$curr] ?? [] as $childId) {
                if (!isset($visited[$childId])) {
                    $queue[] = $childId;
                }
            }
        }
        return $out;
    }

    /**
     * Returns the maximum number of edges downward from `$locationId` (0 for null or leaf).
     *
     * @param array<int, array<string, mixed>> $byId
     */
    public static function maxSubtreeHeight(array $byId, ?int $locationId): int
    {
        if ($locationId === null || !isset($byId[$locationId])) {
            return 0;
        }
        $childrenMap = self::childrenMap($byId);
        $visited = [];
        return self::subtreeHeightDfs($childrenMap, $locationId, $visited);
    }

    /**
     * Validates assigning `$parentId` as the parent of `$locationId` (null when creating).
     * Returns null if valid, or a canonical English validation message.
     *
     * @param array<int, array<string, mixed>> $byId
     */
    public static function validateParentAssignment(array $byId, ?int $locationId, ?int $parentId): ?string
    {
        if ($parentId === null) {
            return null;
        }
        if ($locationId !== null && $parentId === $locationId) {
            return 'A location cannot be its own parent.';
        }
        if (!isset($byId[$parentId])) {
            return 'Selected parent location was not found.';
        }

        $parentActive = (bool) ($byId[$parentId]['is_active'] ?? true);
        $existing = ($locationId !== null && isset($byId[$locationId])) ? $byId[$locationId] : null;
        $keepInactiveParent = $existing !== null
            && !((bool) ($existing['is_active'] ?? true))
            && self::normParent($existing['parent_id'] ?? null) === $parentId;
        if (!$parentActive && !$keepInactiveParent) {
            return 'Selected parent location is inactive. Choose an active parent or leave it as a top-level location.';
        }

        if ($locationId !== null) {
            $visited = [];
            $cursor = $parentId;
            while ($cursor !== null && !isset($visited[$cursor])) {
                if ($cursor === $locationId) {
                    return 'Cannot set a descendant location as parent (this would create a cycle).';
                }
                $visited[$cursor] = true;
                $cursor = isset($byId[$cursor]) ? self::normParent($byId[$cursor]['parent_id'] ?? null) : null;
            }
        }

        $parentDepth = count(self::ancestors($byId, $parentId));
        $newDepth = $parentDepth + 1;
        $subtreeHeight = self::maxSubtreeHeight($byId, $locationId);
        if (($newDepth + $subtreeHeight + 1) > self::MAX_DEPTH) {
            return sprintf('Location hierarchy cannot exceed %d levels deep.', self::MAX_DEPTH);
        }

        return null;
    }

    /**
     * Builds DFS-ordered rows enriched with hierarchy metadata, ancestor lists,
     * static CSP indent classes, and exact subtree rollups (including exact distinct
     * inventory SKU counts when `$stockItemIdsByLocation` is provided).
     *
     * @param list<array<string, mixed>> $rows
     * @param array<int, list<int>> $stockItemIdsByLocation Map of location_id => list of distinct item_ids with stock/issued > 0
     * @return list<array<string, mixed>>
     */
    public static function buildTreeRows(array $rows, string $sort = 'name_asc', array $stockItemIdsByLocation = []): array
    {
        $byId = self::indexById($rows);
        if ($byId === []) {
            return [];
        }

        $childrenMap = self::childrenMap($byId);
        $roots = [];
        foreach ($byId as $id => $node) {
            $pid = self::normParent($node['parent_id'] ?? null);
            if ($pid === null || !isset($byId[$pid])) {
                $roots[] = $id;
            }
        }

        // Compute bottom-up rollups first (so sorting siblings by NBV or assets can use rollup values).
        $rollups = [];
        $visiting = [];
        foreach (array_keys($byId) as $id) {
            self::computeRollup($id, $byId, $childrenMap, $stockItemIdsByLocation, $rollups, $visiting);
        }

        $out = [];
        $emitted = [];
        self::emitDfs($roots, 0, [], $byId, $childrenMap, $rollups, $sort, $out, $emitted);

        // Safety net: if corrupt DB data created a disconnected cycle with no root, emit remaining nodes at depth 0.
        $remaining = [];
        foreach (array_keys($byId) as $id) {
            if (!isset($emitted[$id])) {
                $remaining[] = $id;
            }
        }
        if ($remaining !== []) {
            self::emitDfs($remaining, 0, [], $byId, $childrenMap, $rollups, $sort, $out, $emitted);
        }

        return $out;
    }

    /**
     * Filters a DFS-ordered tree to matching nodes plus their ancestors (preserving tree structure).
     * Ancestors included only for context are tagged `is_filter_match = false`.
     *
     * @param list<array<string, mixed>> $treeRows
     * @param list<int> $matchingIds
     * @return list<array<string, mixed>>
     */
    public static function filterTree(array $treeRows, array $matchingIds): array
    {
        if ($matchingIds === []) {
            return [];
        }
        $matchSet = [];
        foreach ($matchingIds as $mid) {
            $matchSet[(int) $mid] = true;
        }
        $keepSet = $matchSet;
        foreach ($treeRows as $row) {
            $id = (int) ($row['id'] ?? 0);
            if (!isset($matchSet[$id])) {
                continue;
            }
            $ancestors = is_array($row['ancestors'] ?? null) ? $row['ancestors'] : [];
            foreach ($ancestors as $anc) {
                $keepSet[(int) ($anc['id'] ?? 0)] = true;
            }
        }
        $filtered = [];
        foreach ($treeRows as $row) {
            $id = (int) ($row['id'] ?? 0);
            if (!isset($keepSet[$id])) {
                continue;
            }
            $row['is_filter_match'] = isset($matchSet[$id]);
            $filtered[] = $row;
        }
        return $filtered;
    }

    /**
     * Returns DFS-ordered parent options safe for creating or editing `$excludeId`.
     * Excludes `$excludeId`, all its descendants, and any node whose depth would push
     * `$excludeId`'s subtree beyond MAX_DEPTH.
     *
     * @param array<int, array<string, mixed>> $byId
     * @return list<array{id:int, code:string, name:string, depth:int, path:string, indented_label:string, is_active:bool}>
     */
    public static function eligibleParents(array $byId, ?int $excludeId = null): array
    {
        $excluded = $excludeId !== null ? array_flip(self::descendantIds($byId, $excludeId, true)) : [];
        $currentParentId = ($excludeId !== null && isset($byId[$excludeId]))
            ? self::normParent($byId[$excludeId]['parent_id'] ?? null)
            : null;
        $subtreeHeight = self::maxSubtreeHeight($byId, $excludeId);
        $tree = self::buildTreeRows(array_values($byId), 'name_asc');

        $options = [];
        foreach ($tree as $node) {
            $id = (int) $node['id'];
            if (isset($excluded[$id])) {
                continue;
            }
            $isActive = (bool) $node['is_active'];
            if (!$isActive && $id !== $currentParentId) {
                continue;
            }
            $depth = (int) $node['depth'];
            if (($depth + 1 + $subtreeHeight + 1) > self::MAX_DEPTH) {
                continue;
            }
            $options[] = [
                'id' => $id,
                'code' => (string) ($node['code'] ?? ''),
                'name' => (string) ($node['name'] ?? ''),
                'depth' => $depth,
                'path' => (string) ($node['path'] ?? ''),
                'indented_label' => (string) ($node['indented_label'] ?? ''),
                'is_active' => $isActive,
            ];
        }
        return $options;
    }

    /**
     * Attaches `depth`, `path`, `parent_path`, and `indented_label` to an array of
     * location rows (e.g. for dropdowns) while preserving each row's existing keys.
     *
     * @param list<array<string, mixed>> $rows
     * @return list<array<string, mixed>>
     */
    public static function enrichWithPaths(array $rows): array
    {
        $byId = self::indexById($rows);
        $out = [];
        foreach ($rows as $row) {
            $id = (int) ($row['id'] ?? 0);
            $ancestors = self::ancestors($byId, $id);
            $depth = count($ancestors);
            $ancNames = array_map(static fn (array $a): string => $a['name'], $ancestors);
            $parentPath = implode(' / ', $ancNames);
            $name = (string) ($row['name'] ?? '');
            $row['parent_id'] = self::normParent($row['parent_id'] ?? null);
            $row['depth'] = $depth;
            $row['parent_path'] = $parentPath;
            $row['path'] = $parentPath !== '' ? $parentPath . ' / ' . $name : $name;
            $row['indented_label'] = ($depth > 0 ? str_repeat('— ', $depth) : '') . $name;
            $out[] = $row;
        }
        return $out;
    }

    public static function indentClass(int $depth): string
    {
        $clamped = max(0, min(self::MAX_DEPTH - 1, $depth));
        return 'ap-loc-d' . $clamped;
    }

    public static function normParent(mixed $raw): ?int
    {
        if ($raw === null || $raw === '' || $raw === 0 || $raw === '0') {
            return null;
        }
        $val = (int) $raw;
        return $val > 0 ? $val : null;
    }

    /**
     * @param array<int, array<string, mixed>> $byId
     * @return array<int, list<int>>
     */
    private static function childrenMap(array $byId): array
    {
        $map = [];
        foreach ($byId as $id => $node) {
            $pid = self::normParent($node['parent_id'] ?? null);
            if ($pid !== null && isset($byId[$pid]) && $pid !== $id) {
                $map[$pid][] = $id;
            }
        }
        return $map;
    }

    /**
     * @param array<int, list<int>> $childrenMap
     * @param array<int, bool> $visited
     */
    private static function subtreeHeightDfs(array $childrenMap, int $id, array &$visited): int
    {
        if (isset($visited[$id])) {
            return 0;
        }
        $visited[$id] = true;
        $max = 0;
        foreach ($childrenMap[$id] ?? [] as $childId) {
            $h = 1 + self::subtreeHeightDfs($childrenMap, $childId, $visited);
            if ($h > $max) {
                $max = $h;
            }
        }
        return $max;
    }

    /**
     * @param array<int, array<string, mixed>> $byId
     * @param array<int, list<int>> $childrenMap
     * @param array<int, list<int>> $stockItemIdsByLocation
     * @param array<int, array<string, mixed>> $rollups
     * @param array<int, bool> $visiting
     * @return array<string, mixed>
     */
    private static function computeRollup(
        int $id,
        array $byId,
        array $childrenMap,
        array $stockItemIdsByLocation,
        array &$rollups,
        array &$visiting,
    ): array {
        if (isset($rollups[$id])) {
            return $rollups[$id];
        }
        $node = $byId[$id];
        $ownItems = [];
        foreach ($stockItemIdsByLocation[$id] ?? [] as $itemId) {
            $ownItems[(int) $itemId] = true;
        }
        $state = [
            'child_count' => 0,
            'active_child_count' => 0,
            'descendant_count' => 0,
            'asset_count' => (int) ($node['asset_count'] ?? 0),
            'in_service_count' => (int) ($node['in_service_count'] ?? 0),
            'under_repair_count' => (int) ($node['under_repair_count'] ?? 0),
            'missing_count' => (int) ($node['missing_count'] ?? 0),
            'retired_count' => (int) ($node['retired_count'] ?? 0),
            'total_cost_cents' => (int) ($node['total_cost_cents'] ?? 0),
            'total_nbv_cents' => (int) ($node['total_nbv_cents'] ?? 0),
            'own_stock_item_count' => count($ownItems),
            'stock_item_set' => $ownItems,
        ];
        if (isset($visiting[$id])) {
            return $state;
        }
        $visiting[$id] = true;
        foreach ($childrenMap[$id] ?? [] as $childId) {
            if (isset($visiting[$childId])) {
                continue;
            }
            $state['child_count']++;
            if ((bool) ($byId[$childId]['is_active'] ?? true)) {
                $state['active_child_count']++;
            }
            $child = self::computeRollup($childId, $byId, $childrenMap, $stockItemIdsByLocation, $rollups, $visiting);
            $state['descendant_count'] += 1 + $child['descendant_count'];
            $state['asset_count'] += $child['asset_count'];
            $state['in_service_count'] += $child['in_service_count'];
            $state['under_repair_count'] += $child['under_repair_count'];
            $state['missing_count'] += $child['missing_count'];
            $state['retired_count'] += $child['retired_count'];
            $state['total_cost_cents'] += $child['total_cost_cents'];
            $state['total_nbv_cents'] += $child['total_nbv_cents'];
            foreach ($child['stock_item_set'] as $itemId => $_) {
                $state['stock_item_set'][$itemId] = true;
            }
        }
        unset($visiting[$id]);
        $rollups[$id] = $state;
        return $state;
    }

    /**
     * @param list<int> $ids
     * @param list<array{id:int, code:string, name:string, is_active:bool}> $ancestors
     * @param array<int, array<string, mixed>> $byId
     * @param array<int, list<int>> $childrenMap
     * @param array<int, array<string, mixed>> $rollups
     * @param list<array<string, mixed>> $out
     * @param array<int, bool> $emitted
     */
    private static function emitDfs(
        array $ids,
        int $depth,
        array $ancestors,
        array $byId,
        array $childrenMap,
        array $rollups,
        string $sort,
        array &$out,
        array &$emitted,
    ): void {
        $sorted = self::sortSiblingIds($ids, $byId, $rollups, $sort);
        $count = count($sorted);
        foreach ($sorted as $idx => $id) {
            if (isset($emitted[$id])) {
                continue;
            }
            $emitted[$id] = true;
            $node = $byId[$id];
            $r = $rollups[$id];
            $name = (string) ($node['name'] ?? '');
            $ancNames = array_map(static fn (array $a): string => $a['name'], $ancestors);
            $parentPath = implode(' / ', $ancNames);

            $node['depth'] = $depth;
            $node['ancestors'] = $ancestors;
            $node['parent_path'] = $parentPath;
            $node['path'] = $parentPath !== '' ? $parentPath . ' / ' . $name : $name;
            $node['indented_label'] = ($depth > 0 ? str_repeat('— ', $depth) : '') . $name;
            $node['indent_class'] = self::indentClass($depth);
            $node['is_last_sibling'] = ($idx === $count - 1);
            $node['is_filter_match'] = true;
            $node['child_count'] = $r['child_count'];
            $node['active_child_count'] = $r['active_child_count'];
            $node['descendant_count'] = $r['descendant_count'];
            $node['rollup_asset_count'] = $r['asset_count'];
            $node['rollup_in_service_count'] = $r['in_service_count'];
            $node['rollup_under_repair_count'] = $r['under_repair_count'];
            $node['rollup_missing_count'] = $r['missing_count'];
            $node['rollup_retired_count'] = $r['retired_count'];
            $node['rollup_cost_cents'] = $r['total_cost_cents'];
            $node['rollup_nbv_cents'] = $r['total_nbv_cents'];
            $node['stock_item_count'] = $r['own_stock_item_count'];
            $node['rollup_stock_item_count'] = count($r['stock_item_set']);
            $out[] = $node;

            $children = $childrenMap[$id] ?? [];
            if ($children !== []) {
                $nextAnc = [...$ancestors, [
                    'id' => $id,
                    'code' => (string) ($node['code'] ?? ''),
                    'name' => $name,
                    'is_active' => (bool) ($node['is_active'] ?? true),
                ]];
                self::emitDfs($children, $depth + 1, $nextAnc, $byId, $childrenMap, $rollups, $sort, $out, $emitted);
            }
        }
    }

    /**
     * @param list<int> $ids
     * @param array<int, array<string, mixed>> $byId
     * @param array<int, array<string, mixed>> $rollups
     * @return list<int>
     */
    private static function sortSiblingIds(array $ids, array $byId, array $rollups, string $sort): array
    {
        usort($ids, static function (int $a, int $b) use ($byId, $rollups, $sort): int {
            $na = $byId[$a];
            $nb = $byId[$b];
            $actCmp = ((int) (bool) ($nb['is_active'] ?? true)) <=> ((int) (bool) ($na['is_active'] ?? true));
            if ($actCmp !== 0) {
                return $actCmp;
            }
            $nameA = mb_strtolower((string) ($na['name'] ?? ''), 'UTF-8');
            $nameB = mb_strtolower((string) ($nb['name'] ?? ''), 'UTF-8');
            $codeA = mb_strtolower((string) ($na['code'] ?? ''), 'UTF-8');
            $codeB = mb_strtolower((string) ($nb['code'] ?? ''), 'UTF-8');
            return match ($sort) {
                'name_desc' => ($nameB <=> $nameA) ?: ($a <=> $b),
                'code_asc' => ($codeA <=> $codeB) ?: ($nameA <=> $nameB) ?: ($a <=> $b),
                'assets_desc' => ($rollups[$b]['asset_count'] <=> $rollups[$a]['asset_count']) ?: ($nameA <=> $nameB) ?: ($a <=> $b),
                'nbv_desc' => ($rollups[$b]['total_nbv_cents'] <=> $rollups[$a]['total_nbv_cents'])
                    ?: ($rollups[$b]['asset_count'] <=> $rollups[$a]['asset_count'])
                    ?: ($nameA <=> $nameB)
                    ?: ($a <=> $b),
                default => ($nameA <=> $nameB) ?: ($a <=> $b),
            };
        });
        return $ids;
    }
}
