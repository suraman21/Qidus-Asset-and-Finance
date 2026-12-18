<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Domain;

/**
 * Canonical Inventory domain enumerations and lifecycle constants (PRD §5.3).
 */
final class InventoryRules
{
    public const string MODULE = 'inventory';

    /** @var list<string> */
    public const array ITEM_TYPES = ['consumable', 'reusable'];

    /** @var list<string> */
    public const array MOVEMENT_TYPES = ['receive', 'issue', 'return', 'adjustment_in', 'adjustment_out'];

    /** @var list<string> */
    public const array CONDITIONS = ['New', 'Good', 'Fair', 'Damaged', 'Lost'];

    /** @var list<string> */
    public const array RETURN_OUTCOMES = ['returned_ok', 'returned_damaged', 'lost'];

    /** @var list<string> */
    public const array ADJUSTMENT_DIRECTIONS = ['increase', 'decrease'];

    /** @var list<string> */
    public const array ADJUSTMENT_REASONS = ['loss', 'damage', 'expiry', 'count_correction', 'other'];

    /** @var list<string> */
    public const array ADJUSTMENT_STATUSES = ['pending', 'approved', 'rejected', 'cancelled'];

    /** @var list<string> */
    public const array ADJUSTMENT_DECISIONS = ['approve', 'reject', 'cancel'];

    /** @var list<string> */
    public const array STOCKTAKE_STATUSES = ['open', 'submitted', 'posted', 'cancelled'];

    /** @var list<string> */
    public const array STOCKTAKE_SCOPES = ['location', 'all'];
}
