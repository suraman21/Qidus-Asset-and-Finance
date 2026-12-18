<?php

declare(strict_types=1);

namespace App\Platform\Reports\Domain;

use App\Platform\Calendar\EthiopianCalendar;
use App\Platform\Calendar\EthiopianDate;
use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;

/**
 * Canonical catalog of Asset Department reports & exports (PRD §14.1–§14.2).
 *
 * Reuses existing granular Casbin module permissions so every report preview,
 * print sheet, and CSV export strictly enforces record-level data permissions
 * (PRD §12.2, §14.1) and blocks technical/Super Admin accounts.
 */
final class ReportCatalog
{
    public const string GROUP_ASSETS = 'assets';
    public const string GROUP_INVENTORY = 'inventory';
    public const string GROUP_PROCUREMENT = 'procurement';

    /** @var list<string> */
    public const array GROUPS = [
        self::GROUP_ASSETS,
        self::GROUP_INVENTORY,
        self::GROUP_PROCUREMENT,
    ];

    /** @var array<string, array{
     *   slug:string,
     *   code:string,
     *   group:string,
     *   module:string,
     *   icon:string,
     *   title_key:string,
     *   desc_key:string,
     *   supports_date_range:bool,
     *   date_label_key:?string,
     *   view_all:list<array{0:string, 1:string}>,
     *   export_all:list<array{0:string, 1:string}>,
     *   filters:list<string>,
     *   status_options?:list<string>,
     *   status_prefix?:string,
     *   priority_options?:list<string>
     * }>
     */
    public const array REPORTS = [
        'asset-register' => [
            'slug' => 'asset-register',
            'code' => 'RPT-AST-01',
            'group' => self::GROUP_ASSETS,
            'module' => 'assets',
            'icon' => 'list',
            'title_key' => 'reports.r_asset_register_title',
            'desc_key' => 'reports.r_asset_register_desc',
            'supports_date_range' => true,
            'date_label_key' => 'reports.date_acquisition',
            'view_all' => [['assets:register', 'view']],
            'export_all' => [['assets:register', 'export']],
            'filters' => ['q', 'category_id', 'location_id', 'status', 'date_range'],
            'status_options' => ['in_service', 'under_repair', 'missing', 'retired', 'disposed'],
            'status_prefix' => 'reports.st_asset_',
        ],
        'asset-depreciation' => [
            'slug' => 'asset-depreciation',
            'code' => 'RPT-AST-02',
            'group' => self::GROUP_ASSETS,
            'module' => 'assets',
            'icon' => 'chart',
            'title_key' => 'reports.r_asset_depreciation_title',
            'desc_key' => 'reports.r_asset_depreciation_desc',
            'supports_date_range' => true,
            'date_label_key' => 'reports.date_acquisition',
            'view_all' => [['assets:register', 'view'], ['assets:categories', 'view']],
            'export_all' => [['assets:register', 'export']],
            'filters' => ['location_id', 'status', 'date_range'],
            'status_options' => ['in_service', 'under_repair', 'missing', 'retired', 'disposed'],
            'status_prefix' => 'reports.st_asset_',
        ],
        'asset-custody' => [
            'slug' => 'asset-custody',
            'code' => 'RPT-AST-03',
            'group' => self::GROUP_ASSETS,
            'module' => 'assets',
            'icon' => 'user-check',
            'title_key' => 'reports.r_asset_custody_title',
            'desc_key' => 'reports.r_asset_custody_desc',
            'supports_date_range' => true,
            'date_label_key' => 'reports.date_handover',
            'view_all' => [['assets:custody', 'view'], ['assets:register', 'view']],
            'export_all' => [['assets:register', 'export']],
            'filters' => ['q', 'location_id', 'action_type', 'current_only', 'date_range'],
        ],
        'asset-maintenance' => [
            'slug' => 'asset-maintenance',
            'code' => 'RPT-AST-04',
            'group' => self::GROUP_ASSETS,
            'module' => 'assets',
            'icon' => 'wrench',
            'title_key' => 'reports.r_asset_maintenance_title',
            'desc_key' => 'reports.r_asset_maintenance_desc',
            'supports_date_range' => true,
            'date_label_key' => 'reports.date_reported',
            'view_all' => [['assets:maintenance', 'view'], ['assets:register', 'view']],
            'export_all' => [['assets:register', 'export']],
            'filters' => ['q', 'status', 'priority', 'date_range'],
            'status_options' => ['reported', 'approved', 'in_progress', 'waiting_for_parts', 'completed', 'cancelled'],
            'status_prefix' => 'reports.st_maint_',
            'priority_options' => ['low', 'medium', 'high', 'critical'],
        ],
        'asset-approvals' => [
            'slug' => 'asset-approvals',
            'code' => 'RPT-AST-05',
            'group' => self::GROUP_ASSETS,
            'module' => 'assets',
            'icon' => 'check-square',
            'title_key' => 'reports.r_asset_approvals_title',
            'desc_key' => 'reports.r_asset_approvals_desc',
            'supports_date_range' => true,
            'date_label_key' => 'reports.date_submitted',
            'view_all' => [['assets:approvals', 'view']],
            'export_all' => [['assets:register', 'export']],
            'filters' => ['q', 'request_type', 'status', 'date_range'],
            'status_options' => ['pending', 'approved', 'rejected', 'cancelled'],
            'status_prefix' => 'reports.st_req_',
        ],
        'locations-summary' => [
            'slug' => 'locations-summary',
            'code' => 'RPT-LOC-01',
            'group' => self::GROUP_ASSETS,
            'module' => 'assets',
            'icon' => 'map-pin',
            'title_key' => 'reports.r_locations_summary_title',
            'desc_key' => 'reports.r_locations_summary_desc',
            'supports_date_range' => false,
            'date_label_key' => null,
            'view_all' => [['assets:locations', 'view']],
            'export_all' => [['assets:register', 'export']],
            'filters' => ['q', 'active_only'],
        ],
        'inventory-stock' => [
            'slug' => 'inventory-stock',
            'code' => 'RPT-INV-01',
            'group' => self::GROUP_INVENTORY,
            'module' => 'inventory',
            'icon' => 'box',
            'title_key' => 'reports.r_inventory_stock_title',
            'desc_key' => 'reports.r_inventory_stock_desc',
            'supports_date_range' => false,
            'date_label_key' => null,
            'view_all' => [['inventory:items', 'view']],
            'export_all' => [['inventory:items', 'export']],
            'filters' => ['q', 'inv_category_id', 'location_id', 'item_type', 'stock_status'],
        ],
        'inventory-movements' => [
            'slug' => 'inventory-movements',
            'code' => 'RPT-INV-02',
            'group' => self::GROUP_INVENTORY,
            'module' => 'inventory',
            'icon' => 'activity',
            'title_key' => 'reports.r_inventory_movements_title',
            'desc_key' => 'reports.r_inventory_movements_desc',
            'supports_date_range' => true,
            'date_label_key' => 'reports.date_movement',
            'view_all' => [['inventory:movements', 'view'], ['inventory:items', 'view']],
            'export_all' => [['inventory:items', 'export']],
            'filters' => ['q', 'location_id', 'movement_type', 'date_range'],
        ],
        'procurement-requests' => [
            'slug' => 'procurement-requests',
            'code' => 'RPT-PRC-01',
            'group' => self::GROUP_PROCUREMENT,
            'module' => 'procurement',
            'icon' => 'file-text',
            'title_key' => 'reports.r_procurement_requests_title',
            'desc_key' => 'reports.r_procurement_requests_desc',
            'supports_date_range' => true,
            'date_label_key' => 'reports.date_request',
            'view_all' => [['procurement:requests', 'view']],
            'export_all' => [['procurement:requests', 'export']],
            'filters' => ['q', 'status', 'priority', 'location_id', 'date_range'],
            'status_options' => ['draft', 'submitted', 'returned', 'approved', 'rejected', 'ordered', 'partially_received', 'received', 'closed', 'cancelled'],
            'status_prefix' => 'reports.st_pr_',
            'priority_options' => ['low', 'medium', 'high', 'urgent'],
        ],
        'procurement-orders' => [
            'slug' => 'procurement-orders',
            'code' => 'RPT-PRC-02',
            'group' => self::GROUP_PROCUREMENT,
            'module' => 'procurement',
            'icon' => 'shopping-cart',
            'title_key' => 'reports.r_procurement_orders_title',
            'desc_key' => 'reports.r_procurement_orders_desc',
            'supports_date_range' => true,
            'date_label_key' => 'reports.date_order',
            'view_all' => [['procurement:orders', 'view']],
            'export_all' => [['procurement:requests', 'export']],
            'filters' => ['q', 'status', 'payment_status', 'supplier_id', 'location_id', 'date_range'],
            'status_options' => ['issued', 'partially_received', 'received', 'closed', 'cancelled'],
            'status_prefix' => 'reports.st_po_',
        ],
        'procurement-receipts' => [
            'slug' => 'procurement-receipts',
            'code' => 'RPT-PRC-03',
            'group' => self::GROUP_PROCUREMENT,
            'module' => 'procurement',
            'icon' => 'truck',
            'title_key' => 'reports.r_procurement_receipts_title',
            'desc_key' => 'reports.r_procurement_receipts_desc',
            'supports_date_range' => true,
            'date_label_key' => 'reports.date_received',
            'view_all' => [['procurement:receipts', 'view']],
            'export_all' => [['procurement:requests', 'export']],
            'filters' => ['q', 'location_id', 'posting_status', 'date_range'],
        ],
    ];

    /** @var list<string> */
    public const array ACTION_TYPES = ['assign', 'transfer', 'return'];
    /** @var list<string> */
    public const array REQUEST_TYPES = ['disposal', 'purchase', 'custody', 'maintenance'];
    /** @var list<string> */
    public const array ITEM_TYPES = ['consumable', 'reusable'];
    /** @var list<string> */
    public const array STOCK_STATUSES = ['out_of_stock', 'low_stock', 'ok'];
    /** @var list<string> */
    public const array MOVEMENT_TYPES = ['receive', 'issue', 'return', 'adjustment_in', 'adjustment_out'];
    /** @var list<string> */
    public const array PAYMENT_STATUSES = ['unlinked', 'pending_payment', 'partially_paid', 'paid'];
    /** @var list<string> */
    public const array POSTING_STATUSES = ['pending', 'posted', 'not_applicable'];

    /** @return ?array<string, mixed> */
    public static function get(string $slug): ?array
    {
        return self::REPORTS[$slug] ?? null;
    }

    public static function isValidGroup(string $group): bool
    {
        return in_array($group, self::GROUPS, true);
    }

    /** @param callable(string, string): bool $allows */
    public static function canView(string $slug, callable $allows): bool
    {
        $def = self::REPORTS[$slug] ?? null;
        if ($def === null) {
            return false;
        }
        foreach ($def['view_all'] as [$resource, $action]) {
            if (!$allows($resource, $action)) {
                return false;
            }
        }
        return true;
    }

    /** @param callable(string, string): bool $allows */
    public static function canExport(string $slug, callable $allows): bool
    {
        if (!self::canView($slug, $allows)) {
            return false;
        }
        $def = self::REPORTS[$slug];
        foreach ($def['export_all'] as [$resource, $action]) {
            if (!$allows($resource, $action)) {
                return false;
            }
        }
        return true;
    }

    /** @param callable(string, string): bool $allows */
    public static function canAccessAny(callable $allows, ?string $group = null): bool
    {
        foreach (self::REPORTS as $slug => $def) {
            if ($group !== null && $def['group'] !== $group) {
                continue;
            }
            if (self::canView($slug, $allows)) {
                return true;
            }
        }
        return false;
    }

    /**
     * @param callable(string, string): bool $allows
     * @return list<array<string, mixed>>
     */
    public static function availableReports(callable $allows, ?string $group = null): array
    {
        $out = [];
        foreach (self::REPORTS as $slug => $def) {
            if ($group !== null && $def['group'] !== $group) {
                continue;
            }
            if (!self::canView($slug, $allows)) {
                continue;
            }
            $def['can_export'] = self::canExport($slug, $allows);
            $out[] = $def;
        }
        return $out;
    }

    /** @param callable(string, string): bool $allows @return array<string, int> */
    public static function groupCounts(callable $allows): array
    {
        $counts = ['all' => 0, self::GROUP_ASSETS => 0, self::GROUP_INVENTORY => 0, self::GROUP_PROCUREMENT => 0];
        foreach (self::REPORTS as $slug => $def) {
            if (self::canView($slug, $allows)) {
                $counts['all']++;
                $counts[$def['group']]++;
            }
        }
        return $counts;
    }

    /**
     * Parses inclusive Ethiopian calendar date bounds (DD/MM/YYYY) into both packed
     * integer sort keys (`YYYYMMDD` for canonical `(year, month, day)` columns) and
     * half-open UTC SQL DATETIME(6) bounds `[from_utc, to_utc)` in Africa/Addis_Ababa.
     *
     * @return array{from_ec:string, to_ec:string, from_key:?int, to_key:?int, from_utc:?string, to_utc:?string, errors:array<string, string>}
     */
    public static function parseEcDateRange(?string $fromRaw, ?string $toRaw): array
    {
        $fromTrim = is_string($fromRaw) ? trim($fromRaw) : '';
        $toTrim = is_string($toRaw) ? trim($toRaw) : '';
        $errors = [];
        $fromDate = null;
        $toDate = null;
        $tz = new DateTimeZone(EthiopianCalendar::DEFAULT_TIMEZONE);
        $utc = new DateTimeZone('UTC');

        if ($fromTrim !== '') {
            try {
                $fromDate = EthiopianDate::parse($fromTrim);
                $fromTrim = $fromDate->formatStorage();
            } catch (InvalidArgumentException) {
                $errors['from_ec'] = 'Enter a valid Ethiopian start date (DD/MM/YYYY).';
            }
        }

        if ($toTrim !== '') {
            try {
                $toDate = EthiopianDate::parse($toTrim);
                $toTrim = $toDate->formatStorage();
            } catch (InvalidArgumentException) {
                $errors['to_ec'] = 'Enter a valid Ethiopian end date (DD/MM/YYYY).';
            }
        }

        $fromKey = $fromDate?->sortKey();
        $toKey = $toDate?->sortKey();
        if ($fromKey !== null && $toKey !== null && $fromKey > $toKey) {
            $errors['to_ec'] = 'Start date must be on or before end date.';
        }

        $fromUtc = null;
        $toUtc = null;
        if ($errors === []) {
            if ($fromDate !== null) {
                $gc = EthiopianCalendar::toGregorianUtc($fromDate);
                $fromUtc = (new DateTimeImmutable($gc->format('Y-m-d') . ' 00:00:00', $tz))
                    ->setTimezone($utc)
                    ->format('Y-m-d H:i:s.u');
            }
            if ($toDate !== null) {
                $gc = EthiopianCalendar::toGregorianUtc($toDate);
                $toUtc = (new DateTimeImmutable($gc->format('Y-m-d') . ' 00:00:00', $tz))
                    ->modify('+1 day')
                    ->setTimezone($utc)
                    ->format('Y-m-d H:i:s.u');
            }
        } else {
            $fromKey = null;
            $toKey = null;
        }

        return [
            'from_ec' => $fromTrim,
            'to_ec' => $toTrim,
            'from_key' => $fromKey,
            'to_key' => $toKey,
            'from_utc' => $fromUtc,
            'to_utc' => $toUtc,
            'errors' => $errors,
        ];
    }

    public static function pillTone(string $value): string
    {
        return match ($value) {
            'in_service', 'approved', 'completed', 'ok', 'receive', 'return', 'adjustment_in', 'received', 'closed', 'paid', 'posted', 'assign' => 'ok',
            'under_repair', 'reported', 'waiting_for_parts', 'pending', 'low_stock', 'returned', 'partially_received', 'partially_paid', 'pending_payment', 'high', 'urgent', 'critical', 'transfer' => 'warn',
            'missing', 'disposed', 'rejected', 'cancelled', 'out_of_stock', 'issue', 'adjustment_out' => 'danger',
            'in_progress', 'submitted', 'ordered', 'issued', 'custody', 'medium', 'consumable' => 'info',
            default => 'muted',
        };
    }
}
