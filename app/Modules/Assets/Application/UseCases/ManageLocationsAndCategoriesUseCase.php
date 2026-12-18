<?php

declare(strict_types=1);

namespace App\Modules\Assets\Application\UseCases;

use App\Modules\Assets\Domain\AssetValidationException;
use App\Modules\Assets\Domain\LocationHierarchy;
use App\Modules\Assets\Infrastructure\Repositories\AssetCategoryRepository;
use App\Modules\Assets\Infrastructure\Repositories\AssetLocationRepository;
use App\Platform\Audit\BusinessAuditWriter;

final class ManageLocationsAndCategoriesUseCase
{
    public function __construct(
        private readonly AssetLocationRepository $locations,
        private readonly AssetCategoryRepository $categories,
        private readonly BusinessAuditWriter $audit,
    ) {
    }

    /** @param array<string, mixed> $input */
    public function saveLocation(?int $id, array $input, int $actorUserId, string $actorName): int
    {
        $errors = [];
        $code = strtoupper(trim((string) ($input['code'] ?? '')));
        if (preg_match('/^[A-Z0-9][A-Z0-9\-_]{1,23}$/', $code) !== 1) {
            $errors['code'] = 'Code must be 2–24 letters, numbers, dashes, or underscores (e.g. LAB-01).';
        }
        $name = trim((string) ($input['name'] ?? ''));
        if ($name === '' || mb_strlen($name, 'UTF-8') > 140) {
            $errors['name'] = 'Location name is required (max 140 characters).';
        }
        $type = trim((string) ($input['location_type'] ?? ''));
        if ($type !== '' && !in_array($type, AssetLocationRepository::LOCATION_TYPES, true)) {
            $errors['location_type'] = 'Select a valid location type.';
        }

        $rawParent = $input['parent_id'] ?? null;
        $parentId = null;
        if ($rawParent !== null && trim((string) $rawParent) !== '') {
            if (preg_match('/^\d+$/', trim((string) $rawParent)) !== 1) {
                $errors['parent_id'] = 'Select a valid parent location.';
            } else {
                $parsed = (int) trim((string) $rawParent);
                $parentId = $parsed > 0 ? $parsed : null;
            }
        }

        $leadName = self::cleanOptional((string) ($input['lead_name'] ?? ''), 160);
        $description = self::cleanOptional((string) ($input['description'] ?? ''), 255);

        if ($errors !== []) {
            throw new AssetValidationException($errors);
        }

        return $this->locations->withHierarchyLock(function (array $nodes) use (
            $id,
            $code,
            $name,
            $type,
            $parentId,
            $leadName,
            $description,
            $actorUserId,
            $actorName,
        ): int {
            $existing = null;
            if ($id !== null) {
                $existing = $this->locations->find($id);
                if ($existing === null) {
                    throw new AssetValidationException(['location' => 'Location was not found.']);
                }
            }

            $parentError = LocationHierarchy::validateParentAssignment($nodes, $id, $parentId);
            if ($parentError !== null) {
                throw new AssetValidationException(['parent_id' => $parentError]);
            }

            if ($this->locations->codeExists($code, $id)) {
                throw new AssetValidationException(['code' => 'A location with that code already exists.']);
            }
            if ($this->locations->siblingNameExists($parentId, $name, $id)) {
                throw new AssetValidationException(['name' => 'Another location under the same parent already uses that name.']);
            }

            $typeOrNull = $type !== '' ? $type : null;
            $after = [
                'parent_id' => $parentId,
                'code' => $code,
                'name' => $name,
                'location_type' => $typeOrNull,
                'lead_name' => $leadName,
                'description' => $description,
            ];

            if ($id === null) {
                $newId = $this->locations->create($code, $name, $typeOrNull, $leadName, $description, $parentId);
                $after['is_active'] = true;
                $this->audit->record(
                    'assets',
                    $actorUserId,
                    $actorName,
                    'location.created',
                    'location',
                    $newId,
                    $code,
                    sprintf('Created location %s (%s)', $name, $code),
                    null,
                    $after,
                );
                return $newId;
            }

            $before = [
                'parent_id' => $existing['parent_id'],
                'code' => (string) $existing['code'],
                'name' => (string) $existing['name'],
                'location_type' => $existing['location_type'],
                'lead_name' => $existing['raw_lead_name'] ?? $existing['lead_name'],
                'description' => $existing['description'],
                'is_active' => (bool) $existing['is_active'],
            ];
            $after['is_active'] = (bool) $existing['is_active'];

            $this->locations->update($id, $code, $name, $typeOrNull, $leadName, $description, $parentId);
            $this->audit->record(
                'assets',
                $actorUserId,
                $actorName,
                'location.updated',
                'location',
                $id,
                $code,
                sprintf('Updated location %s (%s)', $name, $code),
                $before,
                $after,
            );
            return $id;
        });
    }

    public function toggleLocation(int $id, bool $active, int $actorUserId, string $actorName): void
    {
        $this->locations->withHierarchyLock(function (array $nodes) use ($id, $active, $actorUserId, $actorName): void {
            $existing = $this->locations->find($id);
            if ($existing === null) {
                throw new AssetValidationException(['location' => 'Location was not found.']);
            }
            $locName = (string) $existing['name'];

            if (!$active) {
                $held = $this->locations->countActiveAssets($id);
                if ($held > 0) {
                    throw new AssetValidationException([
                        'location' => sprintf('Cannot deactivate "%s" while %d non-disposed asset(s) are still assigned here. Move those assets first.', $locName, $held),
                    ]);
                }
                $activeChildren = $this->locations->countActiveChildren($id);
                if ($activeChildren > 0) {
                    throw new AssetValidationException([
                        'location' => sprintf('Cannot deactivate "%s" while %d active sub-location(s) are nested under it. Deactivate or move those sub-locations first.', $locName, $activeChildren),
                    ]);
                }
                $stockedItems = $this->locations->countStockedInventoryItems($id);
                if ($stockedItems > 0) {
                    throw new AssetValidationException([
                        'location' => sprintf('Cannot deactivate "%s" while %d inventory item(s) still have on-hand or issued balances here. Clear or adjust those balances first.', $locName, $stockedItems),
                    ]);
                }
            } else {
                $parentId = LocationHierarchy::normParent($existing['parent_id'] ?? null);
                if ($parentId !== null && isset($nodes[$parentId]) && !$nodes[$parentId]['is_active']) {
                    throw new AssetValidationException([
                        'location' => sprintf('Cannot reactivate "%s" while its parent location is inactive. Reactivate the parent first or move this location.', $locName),
                    ]);
                }
            }

            $this->locations->setActive($id, $active);
            $this->audit->record(
                'assets',
                $actorUserId,
                $actorName,
                $active ? 'location.reactivated' : 'location.deactivated',
                'location',
                $id,
                (string) $existing['code'],
                sprintf('%s location %s', $active ? 'Reactivated' : 'Deactivated', $locName),
                ['is_active' => (bool) $existing['is_active']],
                ['is_active' => $active],
            );
        });
    }

    /** @param array<string, mixed> $input */
    public function saveCategory(?int $id, array $input, int $actorUserId, string $actorName): int
    {
        $errors = [];
        $code = strtoupper(trim((string) ($input['code'] ?? '')));
        if (preg_match('/^[A-Z0-9][A-Z0-9\-_]{1,23}$/', $code) !== 1) {
            $errors['code'] = 'Code must be 2–24 letters, numbers, dashes, or underscores (e.g. IT-EQ).';
        }
        $name = trim((string) ($input['name'] ?? ''));
        if ($name === '' || mb_strlen($name, 'UTF-8') > 120) {
            $errors['name'] = 'Category name is required (max 120 characters).';
        }
        $colorIndex = max(0, min(5, (int) ($input['color_index'] ?? 0)));
        $lifeRaw = trim((string) ($input['default_useful_life_months'] ?? ''));
        $lifeMonths = null;
        if ($lifeRaw !== '') {
            if (preg_match('/^\d+$/', $lifeRaw) !== 1 || (int) $lifeRaw < 1 || (int) $lifeRaw > 1200) {
                $errors['default_useful_life_months'] = 'Default useful life must be between 1 and 1,200 months.';
            } else {
                $lifeMonths = (int) $lifeRaw;
            }
        }
        $description = self::cleanOptional((string) ($input['description'] ?? ''), 255);

        if ($errors !== []) {
            throw new AssetValidationException($errors);
        }

        if ($id === null) {
            $newId = $this->categories->create($code, $name, $description, $colorIndex, $lifeMonths);
            $this->audit->record('assets', $actorUserId, $actorName, 'category.created', 'category', $newId, $code, sprintf('Created category %s (%s)', $name, $code));
            return $newId;
        }

        $existing = $this->categories->find($id);
        if ($existing === null) {
            throw new AssetValidationException(['category' => 'Category was not found.']);
        }
        $this->categories->update($id, $code, $name, $description, $colorIndex, $lifeMonths);
        $this->audit->record('assets', $actorUserId, $actorName, 'category.updated', 'category', $id, $code, sprintf('Updated category %s (%s)', $name, $code));
        return $id;
    }

    public function toggleCategory(int $id, bool $active, int $actorUserId, string $actorName): void
    {
        $existing = $this->categories->find($id);
        if ($existing === null) {
            throw new AssetValidationException(['category' => 'Category was not found.']);
        }
        $this->categories->setActive($id, $active);
        $this->audit->record(
            'assets',
            $actorUserId,
            $actorName,
            $active ? 'category.reactivated' : 'category.deactivated',
            'category',
            $id,
            (string) $existing['code'],
            sprintf('%s category %s', $active ? 'Reactivated' : 'Deactivated', (string) $existing['name']),
        );
    }

    private static function cleanOptional(string $raw, int $maxLen): ?string
    {
        $trimmed = trim($raw);
        return $trimmed === '' ? null : mb_substr($trimmed, 0, $maxLen, 'UTF-8');
    }
}
