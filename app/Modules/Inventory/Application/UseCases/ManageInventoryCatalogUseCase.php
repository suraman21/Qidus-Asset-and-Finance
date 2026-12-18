<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Application\UseCases;

use App\Modules\Inventory\Domain\InventoryRules;
use App\Modules\Inventory\Domain\InventoryValidationException;
use App\Modules\Inventory\Infrastructure\Repositories\InventoryCatalogRepository;
use App\Platform\Audit\BusinessAuditWriter;
use App\Platform\Numbering\SequenceNumberGenerator;
use App\Platform\Units\UnitCatalog;
use InvalidArgumentException;
use PDO;
use Throwable;

/**
 * Manages Inventory categories, item catalogue records (INV-01), and
 * item-specific unit conversion rules. Never mutates stock quantities directly.
 */
final class ManageInventoryCatalogUseCase
{
    public function __construct(
        private readonly PDO $pdo,
        private readonly InventoryCatalogRepository $catalog,
        private readonly SequenceNumberGenerator $sequences,
        private readonly BusinessAuditWriter $audit,
    ) {
    }

    /**
     * @param array<string, mixed> $input
     * @return array{id:int, code:string, name:string}
     */
    public function createCategory(array $input, int $actorUserId, string $actorName): array
    {
        $name = trim((string) ($input['name'] ?? ''));
        $rawCode = strtoupper(trim((string) ($input['code'] ?? '')));
        $desc = trim((string) ($input['description'] ?? ''));
        $errors = [];

        if ($name === '' || mb_strlen($name, 'UTF-8') > 140) {
            $errors['name'] = 'Enter a category name (up to 140 characters).';
        }
        if ($rawCode === '' && $name !== '') {
            $slug = strtoupper((string) preg_replace('/[^A-Za-z0-9]+/', '', $name));
            $rawCode = substr($slug !== '' ? $slug : 'CAT', 0, 8);
        }
        if ($rawCode === '' || !preg_match('/^[A-Z0-9_-]{2,32}$/', $rawCode)) {
            $errors['code'] = 'Category code must be 2–32 letters, digits, hyphens, or underscores.';
        } elseif ($this->catalog->categoryCodeExists($rawCode)) {
            $errors['code'] = 'A category with this code already exists.';
        }
        if (mb_strlen($desc, 'UTF-8') > 255) {
            $errors['description'] = 'Description may not exceed 255 characters.';
        }
        if ($errors !== []) {
            throw new InventoryValidationException($errors);
        }

        $id = $this->catalog->insertCategory($rawCode, $name, $desc !== '' ? $desc : null);
        $this->audit->record(
            InventoryRules::MODULE,
            $actorUserId,
            $actorName,
            'inventory.category.created',
            'inventory_category',
            $id,
            $rawCode,
            'Created inventory category ' . $name,
            null,
            ['code' => $rawCode, 'name' => $name],
        );
        return ['id' => $id, 'code' => $rawCode, 'name' => $name];
    }

    /**
     * @param array<string, mixed> $input
     * @return array{id:int, item_code:string, name:string}
     */
    public function createItem(array $input, int $actorUserId, string $actorName): array
    {
        $clean = $this->validateItemInput($input, null, false, null, null);

        $startedTx = !$this->pdo->inTransaction();
        if ($startedTx) {
            $this->pdo->beginTransaction();
        }
        try {
            $code = $this->sequences->reserve('ITM', 1)[0];
            $clean['item_code'] = $code;
            $clean['created_by'] = $actorUserId > 0 ? $actorUserId : null;
            $id = $this->catalog->insertItem($clean);

            $this->audit->record(
                InventoryRules::MODULE,
                $actorUserId,
                $actorName,
                'inventory.item.created',
                'inventory_item',
                $id,
                $code,
                'Created inventory item ' . $clean['name'] . ' (' . $clean['item_type'] . ')',
                null,
                [
                    'item_code' => $code,
                    'sku' => $clean['sku'],
                    'name' => $clean['name'],
                    'item_type' => $clean['item_type'],
                    'base_unit' => $clean['base_unit'],
                    'min_stock_qty' => $clean['min_stock_qty'],
                    'default_location_id' => $clean['default_location_id'],
                ],
            );

            if ($startedTx) {
                $this->pdo->commit();
            }
            return ['id' => $id, 'item_code' => $code, 'name' => $clean['name']];
        } catch (Throwable $e) {
            if ($startedTx && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Updates item metadata only — never alters stock quantities. Locks `item_type`
     * and `base_unit` once any movement exists so ledger history stays exact.
     *
     * @param array<string, mixed> $input
     * @return array{id:int, item_code:string, name:string}
     */
    public function updateItem(int $itemId, array $input, int $actorUserId, string $actorName): array
    {
        $existing = $this->catalog->findItemById($itemId);
        if ($existing === null) {
            throw new InventoryValidationException(['item' => 'Inventory item was not found.']);
        }
        $hasMovements = (int) ($existing['movement_count'] ?? 0) > 0;
        $clean = $this->validateItemInput(
            $input,
            $itemId,
            $hasMovements,
            (string) $existing['item_type'],
            (string) $existing['base_unit'],
        );

        $this->catalog->updateItemMetadata($itemId, $clean);
        $this->audit->record(
            InventoryRules::MODULE,
            $actorUserId,
            $actorName,
            'inventory.item.updated',
            'inventory_item',
            $itemId,
            (string) $existing['item_code'],
            'Updated metadata for ' . $clean['name'],
            [
                'sku' => $existing['sku'],
                'name' => $existing['name'],
                'item_type' => $existing['item_type'],
                'base_unit' => $existing['base_unit'],
                'min_stock_qty' => $existing['min_stock_qty'],
                'default_location_id' => $existing['default_location_id'],
            ],
            [
                'sku' => $clean['sku'],
                'name' => $clean['name'],
                'item_type' => $clean['item_type'],
                'base_unit' => $clean['base_unit'],
                'min_stock_qty' => $clean['min_stock_qty'],
                'default_location_id' => $clean['default_location_id'],
            ],
        );

        return ['id' => $itemId, 'item_code' => (string) $existing['item_code'], 'name' => $clean['name']];
    }

    public function setItemActive(int $itemId, bool $active, int $actorUserId, string $actorName): void
    {
        $existing = $this->catalog->findItemById($itemId);
        if ($existing === null) {
            throw new InventoryValidationException(['item' => 'Inventory item was not found.']);
        }
        $wasActive = (bool) $existing['is_active'];
        if ($wasActive === $active) {
            return;
        }
        $this->catalog->setItemActive($itemId, $active);
        $this->audit->record(
            InventoryRules::MODULE,
            $actorUserId,
            $actorName,
            $active ? 'inventory.item.reactivated' : 'inventory.item.deactivated',
            'inventory_item',
            $itemId,
            (string) $existing['item_code'],
            ($active ? 'Reactivated ' : 'Deactivated ') . (string) $existing['name'],
            ['is_active' => $wasActive],
            ['is_active' => $active],
        );
    }

    /**
     * Adds an item-specific conversion rule: `1 $fromUnit = $factor $baseUnit`.
     * Blocks cross-dimension physical conversions via UnitCatalog (PRD INV-01).
     *
     * @return array{id:int, from_unit:string, to_base_factor:string}
     */
    public function addConversion(int $itemId, string $fromUnit, string $rawFactor, int $actorUserId, string $actorName): array
    {
        $item = $this->catalog->findItemById($itemId);
        if ($item === null) {
            throw new InventoryValidationException(['item' => 'Inventory item was not found.']);
        }
        $fromUnit = strtolower(trim($fromUnit));
        $baseUnit = (string) $item['base_unit'];
        $errors = [];

        $ruleErr = UnitCatalog::validateItemConversionRule($fromUnit, $baseUnit);
        if ($ruleErr !== null) {
            $errors['from_unit'] = $ruleErr;
        } elseif ($this->catalog->conversionExists($itemId, $fromUnit)) {
            $errors['from_unit'] = 'A conversion rule for this unit already exists on this item.';
        }

        $factor = '0.000';
        try {
            $factor = UnitCatalog::parseQuantity($rawFactor, false, false);
        } catch (InvalidArgumentException $e) {
            $errors['to_base_factor'] = $e->getMessage();
        }

        if ($errors !== []) {
            throw new InventoryValidationException($errors);
        }

        $id = $this->catalog->insertConversion($itemId, $fromUnit, $factor, $actorUserId);
        $this->audit->record(
            InventoryRules::MODULE,
            $actorUserId,
            $actorName,
            'inventory.conversion.created',
            'inventory_item',
            $itemId,
            (string) $item['item_code'],
            sprintf('Added conversion: 1 %s = %s %s', UnitCatalog::symbol($fromUnit), UnitCatalog::format($factor), UnitCatalog::symbol($baseUnit)),
            null,
            ['from_unit' => $fromUnit, 'to_base_factor' => $factor, 'base_unit' => $baseUnit],
        );
        return ['id' => $id, 'from_unit' => $fromUnit, 'to_base_factor' => $factor];
    }

    public function removeConversion(int $itemId, int $conversionId, int $actorUserId, string $actorName): void
    {
        $item = $this->catalog->findItemById($itemId);
        if ($item === null) {
            throw new InventoryValidationException(['item' => 'Inventory item was not found.']);
        }
        $conv = $this->catalog->findConversionById($conversionId, $itemId);
        if ($conv === null) {
            throw new InventoryValidationException(['conversion' => 'Conversion rule was not found.']);
        }
        $this->catalog->deleteConversion($conversionId, $itemId);
        $this->audit->record(
            InventoryRules::MODULE,
            $actorUserId,
            $actorName,
            'inventory.conversion.deleted',
            'inventory_item',
            $itemId,
            (string) $item['item_code'],
            sprintf('Removed conversion rule for %s', UnitCatalog::symbol((string) $conv['from_unit'])),
            ['from_unit' => $conv['from_unit'], 'to_base_factor' => $conv['to_base_factor']],
            null,
        );
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    private function validateItemInput(
        array $input,
        ?int $ignoreId,
        bool $hasMovements,
        ?string $existingType,
        ?string $existingUnit,
    ): array {
        $name = trim((string) ($input['name'] ?? ''));
        $skuRaw = strtoupper(trim((string) ($input['sku'] ?? '')));
        $desc = trim((string) ($input['description'] ?? ''));
        $catId = (int) ($input['category_id'] ?? 0);
        $type = strtolower(trim((string) ($input['item_type'] ?? ($existingType ?? 'consumable'))));
        $unit = strtolower(trim((string) ($input['base_unit'] ?? ($existingUnit ?? 'pcs'))));
        $minRaw = trim((string) ($input['min_stock_qty'] ?? '0'));
        if ($minRaw === '') {
            $minRaw = '0';
        }
        $locId = (int) ($input['default_location_id'] ?? 0);
        $errors = [];

        if ($name === '' || mb_strlen($name, 'UTF-8') > 180) {
            $errors['name'] = 'Enter an item name (up to 180 characters).';
        }
        $sku = $skuRaw !== '' ? $skuRaw : null;
        if ($sku !== null) {
            if (!preg_match('/^[A-Z0-9._-]{2,60}$/', $sku)) {
                $errors['sku'] = 'SKU must be 2–60 letters, digits, dots, hyphens, or underscores.';
            } elseif ($this->catalog->skuExists($sku, $ignoreId)) {
                $errors['sku'] = 'Another inventory item already uses this SKU.';
            }
        }
        if (mb_strlen($desc, 'UTF-8') > 500) {
            $errors['description'] = 'Description may not exceed 500 characters.';
        }
        if ($catId > 0 && $this->catalog->findCategoryById($catId) === null) {
            $errors['category_id'] = 'Selected category does not exist.';
        }
        if (!in_array($type, InventoryRules::ITEM_TYPES, true)) {
            $errors['item_type'] = 'Choose consumable or reusable tracking.';
        } elseif ($hasMovements && $existingType !== null && $type !== $existingType) {
            $errors['item_type'] = 'Tracking mode cannot change after stock movements exist.';
        }
        if (!UnitCatalog::isValidUnit($unit)) {
            $errors['base_unit'] = 'Choose a valid base unit of measure.';
        } elseif ($hasMovements && $existingUnit !== null && $unit !== $existingUnit) {
            $errors['base_unit'] = 'Base unit cannot change after stock movements exist.';
        }
        $minQty = '0.000';
        try {
            $minQty = UnitCatalog::parseQuantity($minRaw, true, false);
        } catch (InvalidArgumentException $e) {
            $errors['min_stock_qty'] = $e->getMessage();
        }
        if ($locId > 0 && !$this->catalog->locationExistsActive($locId)) {
            $errors['default_location_id'] = 'Selected default location must be an active location.';
        }

        if ($errors !== []) {
            throw new InventoryValidationException($errors);
        }

        return [
            'sku' => $sku,
            'name' => $name,
            'description' => $desc !== '' ? $desc : null,
            'category_id' => $catId > 0 ? $catId : null,
            'item_type' => $type,
            'base_unit' => $unit,
            'min_stock_qty' => $minQty,
            'default_location_id' => $locId > 0 ? $locId : null,
        ];
    }
}
