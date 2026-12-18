<?php

declare(strict_types=1);

namespace App\Platform\Audit\Domain;

use App\Platform\Calendar\EthiopianCalendar;
use App\Platform\Calendar\EthiopianDate;
use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;

/**
 * Shared business audit & activity catalog (PRD §5.6, §12.2–§12.3).
 *
 * Maps business modules, entity types, outcomes, and activity timeline event types,
 * and enforces module-level RBAC scoping so search and export results never expose
 * records from modules the caller cannot access (PRD §12.2).
 */
final class AuditCatalog
{
    public const string TAB_AUDIT = 'audit';
    public const string TAB_ACTIVITY = 'activity';

    /** @var list<string> */
    public const array MODULES = ['assets', 'inventory', 'procurement', 'documents'];

    /**
     * Casbin view permissions granting visibility into each business_audit_events.module
     * (OR-any semantics, in addition to holding assets:audit:view).
     *
     * @var array<string, list<array{0:string, 1:string}>>
     */
    public const array MODULE_VIEW_PERMISSIONS = [
        'assets' => [
            ['assets:register', 'view'],
            ['assets:locations', 'view'],
            ['assets:categories', 'view'],
            ['assets:custody', 'view'],
            ['assets:maintenance', 'view'],
            ['assets:approvals', 'view'],
            ['assets:settings', 'view'],
            ['assets:numbering', 'view'],
        ],
        'inventory' => [
            ['inventory:items', 'view'],
            ['inventory:movements', 'view'],
            ['inventory:adjustments', 'view'],
            ['inventory:stocktakes', 'view'],
        ],
        'procurement' => [
            ['procurement:requests', 'view'],
            ['procurement:orders', 'view'],
            ['procurement:receipts', 'view'],
            ['procurement:suppliers', 'view'],
        ],
        'documents' => [
            ['documents:files', 'view'],
        ],
    ];

    /** @var list<string> */
    public const array OUTCOMES = ['success', 'rejected', 'failure'];

    /** @var list<string> */
    public const array SOURCES = ['web', 'api', 'mobile', 'cli', 'system'];

    /** @var list<string> */
    public const array ENTITY_TYPES = [
        'asset',
        'asset_request',
        'category',
        'location',
        'inventory_category',
        'inventory_item',
        'inventory_stocktake',
        'procurement_request',
        'procurement_order',
        'procurement_receipt',
        'procurement_supplier',
        'document',
        'audit_log',
        'report',
        'setting',
        'numbering_series',
    ];

    /** @var list<string> */
    public const array ACTIVITY_EVENT_TYPES = [
        'register',
        'custody',
        'service',
        'repair',
        'disposal',
        'retire',
        'import',
        'update',
    ];

    /**
     * Returns the list of business audit modules visible to a caller holding assets:audit:view.
     *
     * @param callable(string, string): bool $allows
     * @return list<string>
     */
    public static function allowedModules(callable $allows): array
    {
        $allowed = [];
        foreach (self::MODULES as $module) {
            if (self::canViewModule($module, $allows)) {
                $allowed[] = $module;
            }
        }
        return $allowed;
    }

    /** @param callable(string, string): bool $allows */
    public static function canViewModule(string $module, callable $allows): bool
    {
        $checks = self::MODULE_VIEW_PERMISSIONS[$module] ?? null;
        if ($checks === null) {
            return false;
        }
        foreach ($checks as [$resource, $action]) {
            if ($allows($resource, $action)) {
                return true;
            }
        }
        return false;
    }

    /** @param callable(string, string): bool $allows */
    public static function canViewActivity(callable $allows): bool
    {
        return $allows('assets:register', 'view');
    }

    public static function isValidModule(string $module): bool
    {
        return in_array($module, self::MODULES, true);
    }

    public static function isValidOutcome(string $outcome): bool
    {
        return in_array($outcome, self::OUTCOMES, true);
    }

    public static function isValidSource(string $source): bool
    {
        return in_array($source, self::SOURCES, true);
    }

    public static function isValidEntityType(string $entityType): bool
    {
        return in_array($entityType, self::ENTITY_TYPES, true);
    }

    public static function isValidActivityEventType(string $eventType): bool
    {
        return in_array($eventType, self::ACTIVITY_EVENT_TYPES, true);
    }

    /**
     * Resolves an in-app detail link for an audited record only when the caller
     * holds the corresponding detail view permission.
     *
     * @param callable(string, string): bool $allows
     */
    public static function entityUrl(string $entityType, ?int $entityId, callable $allows): ?string
    {
        if ($entityId === null || $entityId < 1) {
            return null;
        }
        return match ($entityType) {
            'asset' => $allows('assets:register', 'view') ? '/asset/items/' . $entityId : null,
            'asset_request' => $allows('assets:approvals', 'view') ? '/asset/approvals?id=' . $entityId : null,
            'location' => $allows('assets:locations', 'view') ? '/asset/locations/' . $entityId : null,
            'category' => $allows('assets:categories', 'view') ? '/asset/categories' : null,
            'inventory_item' => $allows('inventory:items', 'view') ? '/asset/inventory/items/' . $entityId : null,
            'inventory_category' => $allows('inventory:items', 'view') ? '/asset/inventory' : null,
            'inventory_stocktake' => $allows('inventory:stocktakes', 'view') ? '/asset/inventory/stocktakes' : null,
            'procurement_request' => $allows('procurement:requests', 'view') ? '/asset/procurement/requests/' . $entityId : null,
            'procurement_order' => $allows('procurement:orders', 'view') ? '/asset/procurement/orders/' . $entityId : null,
            'procurement_receipt' => $allows('procurement:receipts', 'view') ? '/asset/procurement/receipts/' . $entityId : null,
            'procurement_supplier' => $allows('procurement:suppliers', 'view') ? '/asset/procurement/suppliers' : null,
            'document' => $allows('documents:files', 'view') ? '/asset/documents' : null,
            default => null,
        };
    }

    /**
     * Parses optional inclusive Ethiopian-calendar start/end dates (DD/MM/YYYY) in
     * Africa/Addis_Ababa time and converts them to half-open UTC SQL DATETIME(6) bounds
     * `[from_utc, to_utc)` suitable for querying `occurred_at`.
     *
     * @return array{from_ec:string, to_ec:string, from_utc:?string, to_utc:?string, errors:array<string, string>}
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

        $fromUtc = null;
        $toUtc = null;
        if ($fromDate !== null) {
            $gc = EthiopianCalendar::toGregorianUtc($fromDate);
            $localStart = new DateTimeImmutable($gc->format('Y-m-d') . ' 00:00:00', $tz);
            $fromUtc = $localStart->setTimezone($utc)->format('Y-m-d H:i:s.u');
        }
        if ($toDate !== null) {
            $gc = EthiopianCalendar::toGregorianUtc($toDate);
            $localNext = (new DateTimeImmutable($gc->format('Y-m-d') . ' 00:00:00', $tz))->modify('+1 day');
            $toUtc = $localNext->setTimezone($utc)->format('Y-m-d H:i:s.u');
        }

        if ($fromDate !== null && $toDate !== null && $fromUtc !== null && $toUtc !== null && $fromUtc >= $toUtc) {
            $errors['to_ec'] = 'Start date must be on or before end date.';
        }

        return [
            'from_ec' => $fromTrim,
            'to_ec' => $toTrim,
            'from_utc' => $errors === [] ? $fromUtc : null,
            'to_utc' => $errors === [] ? $toUtc : null,
            'errors' => $errors,
        ];
    }

    public static function outcomeTone(string $outcome): string
    {
        return match ($outcome) {
            'success' => 'ok',
            'rejected' => 'warn',
            'failure' => 'danger',
            default => 'muted',
        };
    }

    public static function eventTypeTone(string $eventType): string
    {
        return match ($eventType) {
            'register', 'import' => 'ok',
            'custody', 'update' => 'info',
            'service', 'repair' => 'warn',
            'disposal', 'retire' => 'danger',
            default => 'muted',
        };
    }
}
