<?php

declare(strict_types=1);

namespace App\Modules\Assets\Application\DTOs;

/**
 * Immutable read-only projection for the Asset Dashboard (A-01).
 * All monetary figures are integer ETB cents (minor units).
 */
final class AssetDashboardSnapshot
{
    public const PERIOD_MONTH = 'month';
    public const PERIOD_YEAR = 'year';
    public const PERIOD_ALL = 'all';

    /**
     * @param list<array{
     *     id:int,
     *     code:string,
     *     name:string,
     *     color_index:int,
     *     asset_count:int,
     *     cost_cents:int,
     *     depreciation_cents:int,
     *     nbv_cents:int,
     *     share_percent:float
     * }> $categories
     * @param list<array{
     *     id:int,
     *     event_type:string,
     *     title:string,
     *     asset_number:?string,
     *     reference_code:?string,
     *     actor_name:?string,
     *     amount_cents:?int,
     *     occurred_ec:string
     * }> $recentEvents
     * @param list<array{
     *     id:int,
     *     request_type:string,
     *     reference_code:string,
     *     title:string,
     *     stage_label:?string,
     *     amount_cents:?int,
     *     is_urgent:bool,
     *     submitted_ec:string,
     *     age_label:string
     * }> $awaitingRequests
     * @param list<array{
     *     id:int,
     *     request_type:string,
     *     reference_code:string,
     *     title:string,
     *     summary:?string,
     *     status:string,
     *     amount_cents:?int,
     *     submitted_ec:string
     * }> $pipelineAdditions
     * @param list<array{
     *     tone:string,
     *     icon:string,
     *     title:string,
     *     detail:string
     * }> $attentionItems
     */
    public function __construct(
        public readonly bool $schemaReady,
        public readonly string $period,
        public readonly string $fiscalYearLabel,
        public readonly string $generatedEc,
        public readonly int $totalAssets,
        public readonly int $inServiceCount,
        public readonly int $underRepairCount,
        public readonly int $retiredCount,
        public readonly int $fullyDepreciatedCount,
        public readonly int $totalCostCents,
        public readonly int $totalDepreciationCents,
        public readonly int $totalNbvCents,
        public readonly int $awaitingCount,
        public readonly int $urgentAwaitingCount,
        public readonly int $pendingDisposalCount,
        public readonly int $pendingPurchaseCount,
        public readonly ?string $awaitingSummary,
        public readonly ?string $registerOpenedLabel,
        public readonly ?string $lastIssuedLabel,
        public readonly string $nextAssetNumber,
        public readonly int $activeCategoryCount,
        public readonly array $categories,
        public readonly array $recentEvents,
        public readonly array $awaitingRequests,
        public readonly array $pipelineAdditions,
        public readonly array $attentionItems,
        public readonly int $pendingInventoryCount = 0,
        public readonly int $lowStockCount = 0,
        public readonly int $outOfStockCount = 0,
    ) {
    }

    public static function normalizePeriod(?string $raw): string
    {
        return match ($raw) {
            self::PERIOD_YEAR => self::PERIOD_YEAR,
            self::PERIOD_ALL => self::PERIOD_ALL,
            default => self::PERIOD_MONTH,
        };
    }

    public static function formatMoney(int $cents): string
    {
        $negative = $cents < 0;
        $abs = abs($cents);
        $whole = intdiv($abs, 100);
        $frac = $abs % 100;
        return ($negative ? '−' : '') . number_format($whole) . '.' . str_pad((string)$frac, 2, '0', STR_PAD_LEFT);
    }

    public static function formatWholeOrMoney(int $cents): string
    {
        if ($cents % 100 === 0) {
            $negative = $cents < 0;
            return ($negative ? '−' : '') . number_format(intdiv(abs($cents), 100));
        }
        return self::formatMoney($cents);
    }

    public static function formatPercent(float $value): string
    {
        return number_format($value, 1) . '%';
    }

    public static function percent(int $part, int $whole): float
    {
        if ($whole <= 0 || $part <= 0) {
            return 0.0;
        }
        return min(100.0, round(($part / $whole) * 100.0, 1));
    }

    /** Returns a CSS utility class (ad-w-0 .. ad-w-100) so strict CSP needs no inline styles. */
    public static function widthClass(int $part, int $whole): string
    {
        if ($whole <= 0 || $part <= 0) {
            return 'ad-w-0';
        }
        $pct = (int)round(($part / $whole) * 100.0);
        if ($pct < 1) {
            $pct = 1;
        }
        if ($pct > 100) {
            $pct = 100;
        }
        return 'ad-w-' . $pct;
    }

    /** Returns one of the six exact A-01 category palette classes (ad-c-0 .. ad-c-5). */
    public static function colorClass(int $index): string
    {
        $normalized = $index % 6;
        if ($normalized < 0) {
            $normalized += 6;
        }
        return 'ad-c-' . $normalized;
    }

    /**
     * Exact Gregorian-to-Ethiopian calendar conversion via Julian Day Number.
     *
     * @return array{year:int,month:int,day:int}
     */
    public static function gregorianToEthiopian(int $year, int $month, int $day): array
    {
        $a = intdiv(14 - $month, 12);
        $yy = $year + 4800 - $a;
        $mm = $month + 12 * $a - 3;
        $jdn = $day + intdiv(153 * $mm + 2, 5) + 365 * $yy + intdiv($yy, 4) - intdiv($yy, 100) + intdiv($yy, 400) - 32045;
        $r = ($jdn - 1723856) % 1461;
        if ($r < 0) {
            $r += 1461;
        }
        $n = ($r % 365) + 365 * intdiv($r, 1460);
        $ecYear = 4 * intdiv($jdn - 1723856, 1461) + intdiv($r, 365) - intdiv($r, 1460);
        $ecMonth = intdiv($n, 30) + 1;
        $ecDay = ($n % 30) + 1;
        return ['year' => $ecYear, 'month' => $ecMonth, 'day' => $ecDay];
    }

    public static function formatEthiopianDateTime(?string $utcTimestamp, bool $includeYear = false): string
    {
        if ($utcTimestamp === null || preg_match('/^(\d{4})-(\d{2})-(\d{2})(?:[ T](\d{2}:\d{2}))?/', trim($utcTimestamp), $m) !== 1) {
            return '—';
        }
        $ec = self::gregorianToEthiopian((int)$m[1], (int)$m[2], (int)$m[3]);
        $date = sprintf('%02d/%02d', $ec['day'], $ec['month']);
        if ($includeYear) {
            $date .= sprintf('/%04d E.C.', $ec['year']);
        }
        $time = $m[4] ?? '';
        return $time !== '' ? $date . ' · ' . $time : $date;
    }

    public static function formatEthiopianYear(?string $utcTimestamp): ?string
    {
        if ($utcTimestamp === null || preg_match('/^(\d{4})-(\d{2})-(\d{2})/', trim($utcTimestamp), $m) !== 1) {
            return null;
        }
        $ec = self::gregorianToEthiopian((int)$m[1], (int)$m[2], (int)$m[3]);
        return $ec['year'] . ' E.C.';
    }
}
