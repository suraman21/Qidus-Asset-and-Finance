<?php

declare(strict_types=1);

namespace App\Platform\Search\Domain;

/**
 * Canonical registry of globally searchable entity types, their modules,
 * required Casbin permissions, icons, list URLs, and safe URL validation.
 */
final class SearchCatalog
{
    public const string MODULE_ASSETS = 'assets';
    public const string MODULE_INVENTORY = 'inventory';
    public const string MODULE_PROCUREMENT = 'procurement';
    public const string MODULE_DOCUMENTS = 'documents';

    public const string TYPE_ASSET = 'asset';
    public const string TYPE_LOCATION = 'location';
    public const string TYPE_CATEGORY = 'category';
    public const string TYPE_CUSTODY = 'custody';
    public const string TYPE_MAINTENANCE = 'maintenance';
    public const string TYPE_INVENTORY_ITEM = 'inventory_item';
    public const string TYPE_INVENTORY_MOVEMENT = 'inventory_movement';
    public const string TYPE_SUPPLIER = 'supplier';
    public const string TYPE_PURCHASE_REQUEST = 'purchase_request';
    public const string TYPE_PURCHASE_ORDER = 'purchase_order';
    public const string TYPE_GOODS_RECEIPT = 'goods_receipt';
    public const string TYPE_DOCUMENT = 'document';

    /** @var list<string> */
    public const array MODULES = [
        self::MODULE_ASSETS,
        self::MODULE_INVENTORY,
        self::MODULE_PROCUREMENT,
        self::MODULE_DOCUMENTS,
    ];

    /**
     * Ordered searchable entity definitions.
     *
     * @var array<string, array{
     *     module: string,
     *     resource: string,
     *     action: string,
     *     icon: string,
     *     list_url: string,
     *     label_key: string,
     *     plural_key: string,
     *     nav_key: string
     * }>
     */
    public const array TYPES = [
        self::TYPE_ASSET => [
            'module' => self::MODULE_ASSETS,
            'resource' => 'assets:register',
            'action' => 'view',
            'icon' => 'box',
            'list_url' => '/asset/register',
            'label_key' => 'search.type_asset',
            'plural_key' => 'search.type_asset_plural',
            'nav_key' => 'register',
        ],
        self::TYPE_LOCATION => [
            'module' => self::MODULE_ASSETS,
            'resource' => 'assets:locations',
            'action' => 'view',
            'icon' => 'map-pin',
            'list_url' => '/asset/locations',
            'label_key' => 'search.type_location',
            'plural_key' => 'search.type_location_plural',
            'nav_key' => 'locations',
        ],
        self::TYPE_CATEGORY => [
            'module' => self::MODULE_ASSETS,
            'resource' => 'assets:categories',
            'action' => 'view',
            'icon' => 'tag',
            'list_url' => '/asset/categories',
            'label_key' => 'search.type_category',
            'plural_key' => 'search.type_category_plural',
            'nav_key' => 'categories',
        ],
        self::TYPE_CUSTODY => [
            'module' => self::MODULE_ASSETS,
            'resource' => 'assets:custody',
            'action' => 'view',
            'icon' => 'users',
            'list_url' => '/asset/custody',
            'label_key' => 'search.type_custody',
            'plural_key' => 'search.type_custody_plural',
            'nav_key' => 'custody',
        ],
        self::TYPE_MAINTENANCE => [
            'module' => self::MODULE_ASSETS,
            'resource' => 'assets:maintenance',
            'action' => 'view',
            'icon' => 'wrench',
            'list_url' => '/asset/maintenance',
            'label_key' => 'search.type_maintenance',
            'plural_key' => 'search.type_maintenance_plural',
            'nav_key' => 'maintenance',
        ],
        self::TYPE_INVENTORY_ITEM => [
            'module' => self::MODULE_INVENTORY,
            'resource' => 'inventory:items',
            'action' => 'view',
            'icon' => 'layers',
            'list_url' => '/asset/inventory',
            'label_key' => 'search.type_inventory_item',
            'plural_key' => 'search.type_inventory_item_plural',
            'nav_key' => 'inventory_items',
        ],
        self::TYPE_INVENTORY_MOVEMENT => [
            'module' => self::MODULE_INVENTORY,
            'resource' => 'inventory:movements',
            'action' => 'view',
            'icon' => 'truck',
            'list_url' => '/asset/inventory/movements',
            'label_key' => 'search.type_inventory_movement',
            'plural_key' => 'search.type_inventory_movement_plural',
            'nav_key' => 'inventory_movements',
        ],
        self::TYPE_SUPPLIER => [
            'module' => self::MODULE_PROCUREMENT,
            'resource' => 'procurement:suppliers',
            'action' => 'view',
            'icon' => 'user-check',
            'list_url' => '/asset/procurement/suppliers',
            'label_key' => 'search.type_supplier',
            'plural_key' => 'search.type_supplier_plural',
            'nav_key' => 'procurement_suppliers',
        ],
        self::TYPE_PURCHASE_REQUEST => [
            'module' => self::MODULE_PROCUREMENT,
            'resource' => 'procurement:requests',
            'action' => 'view',
            'icon' => 'file-text',
            'list_url' => '/asset/procurement',
            'label_key' => 'search.type_purchase_request',
            'plural_key' => 'search.type_purchase_request_plural',
            'nav_key' => 'procurement_requests',
        ],
        self::TYPE_PURCHASE_ORDER => [
            'module' => self::MODULE_PROCUREMENT,
            'resource' => 'procurement:orders',
            'action' => 'view',
            'icon' => 'shopping-cart',
            'list_url' => '/asset/procurement/orders',
            'label_key' => 'search.type_purchase_order',
            'plural_key' => 'search.type_purchase_order_plural',
            'nav_key' => 'procurement_orders',
        ],
        self::TYPE_GOODS_RECEIPT => [
            'module' => self::MODULE_PROCUREMENT,
            'resource' => 'procurement:receipts',
            'action' => 'view',
            'icon' => 'receipt',
            'list_url' => '/asset/procurement/receipts',
            'label_key' => 'search.type_goods_receipt',
            'plural_key' => 'search.type_goods_receipt_plural',
            'nav_key' => 'procurement_receipts',
        ],
        self::TYPE_DOCUMENT => [
            'module' => self::MODULE_DOCUMENTS,
            'resource' => 'documents:files',
            'action' => 'view',
            'icon' => 'folder',
            'list_url' => '/asset/documents',
            'label_key' => 'search.type_document',
            'plural_key' => 'search.type_document_plural',
            'nav_key' => 'documents',
        ],
    ];

    /** @return list<string> */
    public static function allTypes(): array
    {
        return array_keys(self::TYPES);
    }

    public static function isValidType(string $type): bool
    {
        return isset(self::TYPES[$type]);
    }

    public static function isValidModule(string $module): bool
    {
        return in_array($module, self::MODULES, true);
    }

    /**
     * Returns all searchable entity types the caller is permitted to view.
     *
     * @param callable(string, string): bool $allows
     * @return list<string>
     */
    public static function authorizedTypes(callable $allows): array
    {
        $out = [];
        foreach (self::TYPES as $type => $meta) {
            if ($allows($meta['resource'], $meta['action'])) {
                $out[] = $type;
            }
        }
        return $out;
    }

    /**
     * Returns modules containing at least one authorized searchable entity type.
     *
     * @param list<string> $authorizedTypes
     * @return list<string>
     */
    public static function authorizedModules(array $authorizedTypes): array
    {
        $seen = [];
        $out = [];
        foreach ($authorizedTypes as $type) {
            $mod = self::TYPES[$type]['module'] ?? null;
            if ($mod !== null && !isset($seen[$mod])) {
                $seen[$mod] = true;
                $out[] = $mod;
            }
        }
        return $out;
    }

    /** Ensures every indexed link remains strictly inside the Asset workspace (never open-redirect or cross-workspace). */
    public static function safeUrlPath(string $url, string $fallback = '/asset/search'): string
    {
        $trimmed = trim($url);
        if (
            $trimmed !== ''
            && str_starts_with($trimmed, '/asset/')
            && !str_starts_with($trimmed, '//')
            && !str_contains($trimmed, '\\')
            && preg_match('/[\r\n\x00]/', $trimmed) !== 1
        ) {
            return $trimmed;
        }
        return $fallback;
    }
}
