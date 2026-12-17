<?php

declare(strict_types=1);

namespace App\Platform\Money;

use Brick\Math\Exception\MathException;
use Brick\Math\RoundingMode;
use Brick\Money\Exception\MoneyException;
use Brick\Money\Money;
use InvalidArgumentException;

/**
 * Exact ETB monetary value wrapper backed by brick/money and brick/math.
 * Never uses binary floating-point arithmetic; persists integer minor units (santim).
 */
final class EtbMoney
{
    public const string CURRENCY = 'ETB';
    public const int MAX_MINOR_UNITS = 999_999_999_999_99; // 999 billion ETB

    private function __construct(private readonly Money $money)
    {
    }

    public static function zero(): self
    {
        return new self(Money::zero(self::CURRENCY));
    }

    public static function ofMinor(int $minorUnits): self
    {
        return new self(Money::ofMinor($minorUnits, self::CURRENCY));
    }

    /**
     * Parses a user-entered ETB amount (e.g. "125000", "125,000.50", "ETB 125,000.50").
     * Rejects more than 2 decimal places so rounding is never silently applied on input.
     */
    public static function parse(string $raw, bool $allowNegative = false): self
    {
        $clean = trim($raw);
        $clean = preg_replace('/^ETB\s*/i', '', $clean) ?? $clean;
        $clean = str_replace([',', ' ', '_'], '', $clean);
        if ($clean === '' || preg_match('/^-?\d+(?:\.\d{1,2})?$/', $clean) !== 1) {
            throw new InvalidArgumentException('Enter a valid ETB amount with up to two decimal places.');
        }

        try {
            $money = Money::of($clean, self::CURRENCY);
            $minor = $money->getMinorAmount()->toInt();
        } catch (MathException|MoneyException $e) {
            throw new InvalidArgumentException('Amount is out of range or has too many decimal places.', 0, $e);
        }

        if (!$allowNegative && $minor < 0) {
            throw new InvalidArgumentException('Amount cannot be negative.');
        }
        if (abs($minor) > self::MAX_MINOR_UNITS) {
            throw new InvalidArgumentException('Amount exceeds the supported maximum.');
        }

        return new self($money);
    }

    public function minorUnits(): int
    {
        return $this->money->getMinorAmount()->toInt();
    }

    public function plus(self $other): self
    {
        return new self($this->money->plus($other->money));
    }

    public function minus(self $other): self
    {
        return new self($this->money->minus($other->money));
    }

    public function multipliedBy(int $factor): self
    {
        return new self($this->money->multipliedBy($factor));
    }

    /** Formats as "1,620,000.00" (with leading minus for negative values). */
    public function format(bool $withDecimals = true, bool $withCurrency = false): string
    {
        $minor = $this->minorUnits();
        $sign = $minor < 0 ? '-' : '';
        $abs = abs($minor);
        $whole = intdiv($abs, 100);
        $cents = $abs % 100;
        $formatted = number_format($whole, 0, '.', ',');
        if ($withDecimals) {
            $formatted .= sprintf('.%02d', $cents);
        }
        return $sign . $formatted . ($withCurrency ? ' ' . self::CURRENCY : '');
    }

    /** Formats without decimals when cents are zero, otherwise 2 decimals. */
    public function formatCompact(bool $withCurrency = false): string
    {
        $hasCents = (abs($this->minorUnits()) % 100) !== 0;
        return $this->format($hasCents, $withCurrency);
    }

    /** Formats plain input value without thousands separators (e.g. "125000.50"). */
    public function formatInput(): string
    {
        return $this->money->getAmount()->__toString();
    }

    /**
     * Computes exact straight-line depreciation amounts using HalfUp rounding.
     *
     * @return array{
     *     depreciable_cents: int,
     *     annual_cents: int,
     *     monthly_cents: int,
     *     remaining_cents: int,
     *     nbv_cents: int,
     *     depreciated_percent: int
     * }
     */
    public static function straightLineMetrics(
        int $costCents,
        int $residualCents,
        int $accumulatedCents,
        ?int $usefulLifeMonths,
    ): array {
        $cost = max(0, $costCents);
        $residual = max(0, min($residualCents, $cost));
        $accumulated = max(0, min($accumulatedCents, $cost));
        $depreciable = max(0, $cost - $residual);
        $nbv = max(0, $cost - $accumulated);
        $remaining = max(0, $depreciable - min($accumulated, $depreciable));

        $monthly = 0;
        $annual = 0;
        if ($usefulLifeMonths !== null && $usefulLifeMonths > 0 && $depreciable > 0) {
            $depMoney = Money::ofMinor($depreciable, self::CURRENCY);
            $monthly = $depMoney->dividedBy($usefulLifeMonths, RoundingMode::HalfUp)->getMinorAmount()->toInt();
            $annual = $usefulLifeMonths >= 12
                ? $depMoney->multipliedBy(12)->dividedBy($usefulLifeMonths, RoundingMode::HalfUp)->getMinorAmount()->toInt()
                : $depreciable;
        }

        $pct = $depreciable > 0
            ? (int) min(100, max(0, (int) round((min($accumulated, $depreciable) * 100) / $depreciable)))
            : ($cost > 0 && $accumulated >= $cost ? 100 : 0);

        return [
            'depreciable_cents' => $depreciable,
            'annual_cents' => $annual,
            'monthly_cents' => $monthly,
            'remaining_cents' => $remaining,
            'nbv_cents' => $nbv,
            'depreciated_percent' => $pct,
        ];
    }
}
