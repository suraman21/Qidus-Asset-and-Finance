<?php

declare(strict_types=1);

namespace App\Platform\Documents\Domain;

/**
 * Canonical definitions for polymorphic document target types, categories,
 * parent-entity RBAC mappings (AC-19), URL helpers, and safe formatting.
 */
final class DocumentCatalog
{
    public const string TYPE_GENERAL = 'general';
    public const string TYPE_ASSET = 'asset';
    public const string TYPE_MAINTENANCE = 'maintenance';
    public const string TYPE_DISPOSAL = 'disposal';
    public const string TYPE_INVENTORY_ITEM = 'inventory_item';
    public const string TYPE_PURCHASE_REQUEST = 'purchase_request';
    public const string TYPE_PURCHASE_ORDER = 'purchase_order';
    public const string TYPE_GOODS_RECEIPT = 'goods_receipt';
    public const string TYPE_LOCATION = 'location';

    /**
     * Supported polymorphic entity types and their parent-module permission rules.
     * - view:  [resource, action] required in addition to documents:files:view (null for general)
     * - write: list of [resource, action] (any one grants write) in addition to documents:files:upload/delete
     *
     * @var array<string, array{
     *     module: string,
     *     requires_id: bool,
     *     view: ?array{0:string, 1:string},
     *     write: list<array{0:string, 1:string}>,
     *     default_category: string
     * }>
     */
    public const array ENTITY_TYPES = [
        self::TYPE_ASSET => [
            'module' => 'assets',
            'requires_id' => true,
            'view' => ['assets:register', 'view'],
            'write' => [['assets:register', 'edit'], ['assets:register', 'create']],
            'default_category' => 'photo',
        ],
        self::TYPE_MAINTENANCE => [
            'module' => 'assets',
            'requires_id' => true,
            'view' => ['assets:maintenance', 'view'],
            'write' => [['assets:maintenance', 'update'], ['assets:maintenance', 'create']],
            'default_category' => 'maintenance_report',
        ],
        self::TYPE_DISPOSAL => [
            'module' => 'assets',
            'requires_id' => true,
            'view' => ['assets:approvals', 'view'],
            'write' => [['assets:register', 'dispose_request'], ['assets:approvals', 'approve']],
            'default_category' => 'disposal_evidence',
        ],
        self::TYPE_LOCATION => [
            'module' => 'assets',
            'requires_id' => true,
            'view' => ['assets:locations', 'view'],
            'write' => [['assets:locations', 'edit'], ['assets:locations', 'create']],
            'default_category' => 'other',
        ],
        self::TYPE_INVENTORY_ITEM => [
            'module' => 'inventory',
            'requires_id' => true,
            'view' => ['inventory:items', 'view'],
            'write' => [['inventory:items', 'edit'], ['inventory:items', 'create']],
            'default_category' => 'photo',
        ],
        self::TYPE_PURCHASE_REQUEST => [
            'module' => 'procurement',
            'requires_id' => true,
            'view' => ['procurement:requests', 'view'],
            'write' => [['procurement:requests', 'edit'], ['procurement:requests', 'create']],
            'default_category' => 'quotation',
        ],
        self::TYPE_PURCHASE_ORDER => [
            'module' => 'procurement',
            'requires_id' => true,
            'view' => ['procurement:orders', 'view'],
            'write' => [['procurement:orders', 'edit'], ['procurement:orders', 'create']],
            'default_category' => 'purchase_order',
        ],
        self::TYPE_GOODS_RECEIPT => [
            'module' => 'procurement',
            'requires_id' => true,
            'view' => ['procurement:receipts', 'view'],
            'write' => [['procurement:receipts', 'create']],
            'default_category' => 'delivery_note',
        ],
        self::TYPE_GENERAL => [
            'module' => 'general',
            'requires_id' => false,
            'view' => null,
            'write' => [],
            'default_category' => 'other',
        ],
    ];

    /** @var list<string> */
    public const array CATEGORIES = [
        'photo',
        'invoice',
        'receipt',
        'warranty',
        'quotation',
        'purchase_order',
        'delivery_note',
        'maintenance_report',
        'disposal_evidence',
        'handover',
        'manual',
        'other',
    ];

    /** @var list<string> */
    public const array MODULES = ['assets', 'inventory', 'procurement', 'general'];

    public static function isValidEntityType(string $type): bool
    {
        return isset(self::ENTITY_TYPES[$type]);
    }

    public static function isValidCategory(string $category): bool
    {
        return in_array($category, self::CATEGORIES, true);
    }

    public static function moduleForType(string $type): string
    {
        return self::ENTITY_TYPES[$type]['module'] ?? 'general';
    }

    public static function defaultCategoryForType(string $type): string
    {
        return self::ENTITY_TYPES[$type]['default_category'] ?? 'other';
    }

    /** @param callable(string, string): bool $allows */
    public static function canViewEntityType(string $type, callable $allows): bool
    {
        $def = self::ENTITY_TYPES[$type] ?? null;
        if ($def === null) {
            return false;
        }
        if ($def['view'] === null) {
            return true;
        }
        return $allows($def['view'][0], $def['view'][1]);
    }

    /** @param callable(string, string): bool $allows */
    public static function canWriteEntityType(string $type, callable $allows): bool
    {
        $def = self::ENTITY_TYPES[$type] ?? null;
        if ($def === null) {
            return false;
        }
        if ($def['write'] === []) {
            return true;
        }
        foreach ($def['write'] as [$resource, $action]) {
            if ($allows($resource, $action)) {
                return true;
            }
        }
        return false;
    }

    /**
     * @param callable(string, string): bool $allows
     * @return list<string>
     */
    public static function allowedViewTypes(callable $allows): array
    {
        $out = [];
        foreach (array_keys(self::ENTITY_TYPES) as $type) {
            if (self::canViewEntityType($type, $allows)) {
                $out[] = $type;
            }
        }
        return $out;
    }

    /**
     * @param callable(string, string): bool $allows
     * @return list<string>
     */
    public static function allowedWriteTypes(callable $allows): array
    {
        $out = [];
        foreach (array_keys(self::ENTITY_TYPES) as $type) {
            if (self::canWriteEntityType($type, $allows)) {
                $out[] = $type;
            }
        }
        return $out;
    }

    public static function entityUrl(string $entityType, ?int $entityId): ?string
    {
        if ($entityId === null || $entityId < 1) {
            return null;
        }
        return match ($entityType) {
            self::TYPE_ASSET => '/asset/items/' . $entityId . '?tab=documents',
            self::TYPE_MAINTENANCE => '/asset/maintenance?panel=manage&id=' . $entityId,
            self::TYPE_DISPOSAL => '/asset/approvals?id=' . $entityId,
            self::TYPE_LOCATION => '/asset/locations/' . $entityId,
            self::TYPE_INVENTORY_ITEM => '/asset/inventory/items/' . $entityId,
            self::TYPE_PURCHASE_REQUEST => '/asset/procurement/requests/' . $entityId,
            self::TYPE_PURCHASE_ORDER => '/asset/procurement/orders/' . $entityId,
            self::TYPE_GOODS_RECEIPT => '/asset/procurement/receipts/' . $entityId,
            default => null,
        };
    }

    public static function safeReturnPath(mixed $raw, string $fallback = '/asset/documents'): string
    {
        if (!is_string($raw)) {
            return $fallback;
        }
        $trimmed = trim($raw);
        if ($trimmed === '' || str_contains($trimmed, "\r") || str_contains($trimmed, "\n") || str_contains($trimmed, '\\')) {
            return $fallback;
        }
        if (str_starts_with($trimmed, '//')) {
            return $fallback;
        }
        if (preg_match('/\A\/asset(?:\/[a-z0-9_-]+)*(?:\?[a-zA-Z0-9_=&%-]*)?\z/D', $trimmed) !== 1) {
            return $fallback;
        }
        return $trimmed;
    }

    public static function formatBytes(int $bytes): string
    {
        $bytes = max(0, $bytes);
        if ($bytes < 1024) {
            return $bytes . ' B';
        }
        if ($bytes < 1048576) {
            return number_format($bytes / 1024, 1) . ' KB';
        }
        return number_format($bytes / 1048576, 2) . ' MB';
    }
}
