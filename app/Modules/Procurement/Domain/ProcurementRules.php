<?php

declare(strict_types=1);

namespace App\Modules\Procurement\Domain;

/**
 * Canonical Procurement domain enumerations and lifecycle constants (PRD §5.4, OD-15 PO required).
 */
final class ProcurementRules
{
    public const string MODULE = 'procurement';

    public const int MAX_LINES_PER_REQUEST = 50;

    /** @var list<string> */
    public const array PRIORITIES = ['low', 'medium', 'high', 'urgent'];

    /** @var list<string> */
    public const array ITEM_KINDS = ['asset', 'inventory', 'service'];

    /** @var list<string> */
    public const array REQUEST_STATUSES = [
        'draft',
        'submitted',
        'returned',
        'approved',
        'rejected',
        'ordered',
        'partially_received',
        'received',
        'closed',
        'cancelled',
    ];

    /** @var list<string> */
    public const array EDITABLE_REQUEST_STATUSES = ['draft', 'returned'];

    /** @var list<string> */
    public const array QUOTATION_REQUEST_STATUSES = ['draft', 'returned', 'submitted', 'approved'];

    /** @var list<string> */
    public const array ORDERABLE_REQUEST_STATUSES = ['approved', 'ordered'];

    /** @var list<string> */
    public const array REQUEST_DECISIONS = ['approve', 'reject', 'return', 'cancel'];

    /** @var list<string> */
    public const array ORDER_STATUSES = ['issued', 'partially_received', 'received', 'closed', 'cancelled'];

    /** @var list<string> */
    public const array RECEIVABLE_ORDER_STATUSES = ['issued', 'partially_received'];

    /** @var list<string> */
    public const array PAYMENT_STATUSES = ['unlinked', 'pending_payment', 'partially_paid', 'paid'];

    /** @var list<string> */
    public const array RECEIPT_CONDITIONS = ['New', 'Good', 'Fair', 'Damaged'];

    /** @var list<string> */
    public const array POSTING_STATUSES = ['pending', 'posted', 'not_applicable'];

    public static function statusTone(string $status): string
    {
        return match ($status) {
            'approved', 'received', 'posted', 'paid' => 'ok',
            'submitted', 'returned', 'partially_received', 'pending', 'pending_payment', 'partially_paid', 'high' => 'warn',
            'rejected', 'urgent' => 'danger',
            'ordered', 'issued', 'medium' => 'info',
            default => 'muted',
        };
    }

    public static function cleanOptional(string $raw, int $maxLen): ?string
    {
        $clean = trim($raw);
        if ($clean === '') {
            return null;
        }
        return mb_substr($clean, 0, $maxLen, 'UTF-8');
    }
}
