<?php

declare(strict_types=1);

namespace App\Platform\Units;

use Brick\Math\BigDecimal;
use Brick\Math\Exception\MathException;
use Brick\Math\RoundingMode;
use InvalidArgumentException;

/**
 * Shared Unit & Quantity platform service (Architecture Baseline §6.3).
 *
 * Uses Brick\Math\BigDecimal exclusively for exact base-10 arithmetic (never
 * binary floating-point) and prevents invalid conversions across unrelated
 * physical dimensions. Packaging units (box, pack, carton, etc.) have no
 * implicit ratio and require an explicit item-specific conversion rule.
 */
final class UnitCatalog
{
    public const int SCALE = 3;
    public const string MAX_QTY = '99999999999.999';

    public const string DIM_COUNT = 'count';
    public const string DIM_PACKAGE = 'package';
    public const string DIM_MASS = 'mass';
    public const string DIM_LENGTH = 'length';
    public const string DIM_AREA = 'area';
    public const string DIM_VOLUME = 'volume';

    /**
     * Canonical supported units.
     * `to_dim_base` is null for packaging units (only convertible via item rules).
     *
     * @var array<string, array{symbol:string, dimension:string, label_key:string, to_dim_base:?string}>
     */
    public const array UNITS = [
        'pcs'    => ['symbol' => 'pcs',    'dimension' => self::DIM_COUNT,   'label_key' => 'inventory.unit_pcs',    'to_dim_base' => '1'],
        'pair'   => ['symbol' => 'pair',   'dimension' => self::DIM_COUNT,   'label_key' => 'inventory.unit_pair',   'to_dim_base' => '2'],
        'dozen'  => ['symbol' => 'doz',    'dimension' => self::DIM_COUNT,   'label_key' => 'inventory.unit_dozen',  'to_dim_base' => '12'],

        'box'    => ['symbol' => 'box',    'dimension' => self::DIM_PACKAGE, 'label_key' => 'inventory.unit_box',    'to_dim_base' => null],
        'pack'   => ['symbol' => 'pack',   'dimension' => self::DIM_PACKAGE, 'label_key' => 'inventory.unit_pack',   'to_dim_base' => null],
        'carton' => ['symbol' => 'ctn',    'dimension' => self::DIM_PACKAGE, 'label_key' => 'inventory.unit_carton', 'to_dim_base' => null],
        'ream'   => ['symbol' => 'ream',   'dimension' => self::DIM_PACKAGE, 'label_key' => 'inventory.unit_ream',   'to_dim_base' => null],
        'roll'   => ['symbol' => 'roll',   'dimension' => self::DIM_PACKAGE, 'label_key' => 'inventory.unit_roll',   'to_dim_base' => null],
        'bottle' => ['symbol' => 'btl',    'dimension' => self::DIM_PACKAGE, 'label_key' => 'inventory.unit_bottle', 'to_dim_base' => null],
        'set'    => ['symbol' => 'set',    'dimension' => self::DIM_PACKAGE, 'label_key' => 'inventory.unit_set',    'to_dim_base' => null],

        'g'      => ['symbol' => 'g',      'dimension' => self::DIM_MASS,    'label_key' => 'inventory.unit_g',      'to_dim_base' => '1'],
        'kg'     => ['symbol' => 'kg',     'dimension' => self::DIM_MASS,    'label_key' => 'inventory.unit_kg',     'to_dim_base' => '1000'],

        'cm'     => ['symbol' => 'cm',     'dimension' => self::DIM_LENGTH,  'label_key' => 'inventory.unit_cm',     'to_dim_base' => '0.01'],
        'm'      => ['symbol' => 'm',      'dimension' => self::DIM_LENGTH,  'label_key' => 'inventory.unit_m',      'to_dim_base' => '1'],
        'km'     => ['symbol' => 'km',     'dimension' => self::DIM_LENGTH,  'label_key' => 'inventory.unit_km',     'to_dim_base' => '1000'],

        'm2'     => ['symbol' => 'm²',     'dimension' => self::DIM_AREA,    'label_key' => 'inventory.unit_m2',     'to_dim_base' => '1'],

        'ml'     => ['symbol' => 'mL',     'dimension' => self::DIM_VOLUME,  'label_key' => 'inventory.unit_ml',     'to_dim_base' => '0.001'],
        'l'      => ['symbol' => 'L',      'dimension' => self::DIM_VOLUME,  'label_key' => 'inventory.unit_l',      'to_dim_base' => '1'],
    ];

    /** @return list<string> */
    public static function codes(): array
    {
        return array_keys(self::UNITS);
    }

    public static function isValidUnit(string $code): bool
    {
        return isset(self::UNITS[$code]);
    }

    public static function dimension(string $code): string
    {
        if (!isset(self::UNITS[$code])) {
            throw new InvalidArgumentException('Unsupported unit: ' . $code);
        }
        return self::UNITS[$code]['dimension'];
    }

    public static function symbol(string $code): string
    {
        return self::UNITS[$code]['symbol'] ?? $code;
    }

    public static function labelKey(string $code): string
    {
        return self::UNITS[$code]['label_key'] ?? $code;
    }

    /**
     * Returns the exact BigDecimal conversion factor from `$fromUnit` to `$toUnit`
     * when both share the same physical (non-package) dimension, or null otherwise.
     */
    public static function implicitFactor(string $fromUnit, string $toUnit): ?BigDecimal
    {
        if (!isset(self::UNITS[$fromUnit], self::UNITS[$toUnit])) {
            return null;
        }
        if ($fromUnit === $toUnit) {
            return BigDecimal::one();
        }
        $from = self::UNITS[$fromUnit];
        $to = self::UNITS[$toUnit];
        if ($from['dimension'] !== $to['dimension']) {
            return null;
        }
        if ($from['to_dim_base'] === null || $to['to_dim_base'] === null) {
            return null;
        }
        return BigDecimal::of($from['to_dim_base'])
            ->dividedBy(BigDecimal::of($to['to_dim_base']), 9, RoundingMode::HalfUp)
            ->strippedOfTrailingZeros();
    }

    /**
     * Validates whether an item-specific conversion rule `1 $fromUnit = N $baseUnit`
     * is permitted. Returns null if valid, or a clear English error message otherwise.
     */
    public static function validateItemConversionRule(string $fromUnit, string $baseUnit): ?string
    {
        if (!isset(self::UNITS[$fromUnit]) || !isset(self::UNITS[$baseUnit])) {
            return 'Choose a valid unit of measure.';
        }
        if ($fromUnit === $baseUnit) {
            return 'Conversion unit must differ from the item base unit.';
        }
        $fromDim = self::UNITS[$fromUnit]['dimension'];
        $baseDim = self::UNITS[$baseUnit]['dimension'];

        // Exact physical intra-dimension ratios are automatic and cannot be overridden.
        if ($fromDim === $baseDim && $fromDim !== self::DIM_PACKAGE) {
            $factor = self::implicitFactor($fromUnit, $baseUnit);
            return sprintf(
                '%s to %s uses the fixed ratio (1 %s = %s %s) and needs no custom rule.',
                self::symbol($fromUnit),
                self::symbol($baseUnit),
                self::symbol($fromUnit),
                $factor !== null ? self::format((string) $factor) : '?',
                self::symbol($baseUnit),
            );
        }

        // Unrelated physical dimensions may never be converted (e.g. kg -> L, m -> pcs).
        if ($fromDim !== self::DIM_PACKAGE && $baseDim !== self::DIM_PACKAGE && $fromDim !== $baseDim) {
            return sprintf(
                'Cannot convert %s (%s) to %s (%s) across unrelated dimensions.',
                self::symbol($fromUnit),
                $fromDim,
                self::symbol($baseUnit),
                $baseDim,
            );
        }

        return null;
    }

    /**
     * Parses a user-entered quantity into a normalized fixed-scale string (`DECIMAL(14,3)`).
     *
     * @throws InvalidArgumentException when invalid, out of range, or has > 3 decimals.
     */
    public static function parseQuantity(string $raw, bool $allowZero = false, bool $allowNegative = false): string
    {
        $clean = str_replace([',', ' ', "\u{00A0}"], '', trim($raw));
        if ($clean === '' || !preg_match('/^[+-]?\d+(?:\.\d+)?$/', $clean)) {
            throw new InvalidArgumentException('Enter a valid numeric quantity.');
        }

        $dotPos = strpos($clean, '.');
        if ($dotPos !== false && (strlen($clean) - $dotPos - 1) > self::SCALE) {
            throw new InvalidArgumentException('Quantity may have at most 3 decimal places.');
        }

        try {
            $dec = BigDecimal::of($clean)->toScale(self::SCALE, RoundingMode::Unnecessary);
        } catch (MathException) {
            throw new InvalidArgumentException('Enter a valid numeric quantity.');
        }

        if (!$allowNegative && $dec->isNegative()) {
            throw new InvalidArgumentException('Quantity cannot be negative.');
        }
        if (!$allowZero && $dec->isZero()) {
            throw new InvalidArgumentException('Quantity must be greater than zero.');
        }
        if ($dec->abs()->isGreaterThan(BigDecimal::of(self::MAX_QTY))) {
            throw new InvalidArgumentException('Quantity exceeds the maximum supported value.');
        }

        return (string) $dec;
    }

    /**
     * Converts a normalized or raw positive quantity from `$fromUnit` to `$baseUnit`
     * using exact implicit physical ratios or item-specific rules (`unit => factor`).
     *
     * @param array<string, string> $itemConversions Map of `from_unit => to_base_factor`
     * @throws InvalidArgumentException when conversion is missing or cross-dimension.
     */
    public static function toBaseQuantity(
        string $quantity,
        string $fromUnit,
        string $baseUnit,
        array $itemConversions = [],
        bool $requirePositiveResult = true,
    ): string {
        if (!isset(self::UNITS[$fromUnit]) || !isset(self::UNITS[$baseUnit])) {
            throw new InvalidArgumentException('Unsupported unit of measure.');
        }
        $qty = BigDecimal::of($quantity);
        if ($fromUnit === $baseUnit) {
            return (string) $qty->toScale(self::SCALE, RoundingMode::HalfUp);
        }

        $factor = self::implicitFactor($fromUnit, $baseUnit);
        if ($factor === null && isset($itemConversions[$fromUnit])) {
            $factor = BigDecimal::of($itemConversions[$fromUnit]);
        }

        if ($factor === null) {
            $fromDim = self::UNITS[$fromUnit]['dimension'];
            $baseDim = self::UNITS[$baseUnit]['dimension'];
            if ($fromDim !== self::DIM_PACKAGE && $baseDim !== self::DIM_PACKAGE && $fromDim !== $baseDim) {
                throw new InvalidArgumentException(sprintf(
                    'Cannot convert %s (%s) to %s (%s) across unrelated dimensions.',
                    self::symbol($fromUnit),
                    $fromDim,
                    self::symbol($baseUnit),
                    $baseDim,
                ));
            }
            throw new InvalidArgumentException(sprintf(
                'No conversion rule links %s to this item base unit (%s). Add one on the item page first.',
                self::symbol($fromUnit),
                self::symbol($baseUnit),
            ));
        }

        $result = $qty->multipliedBy($factor)->toScale(self::SCALE, RoundingMode::HalfUp);
        if ($result->abs()->isGreaterThan(BigDecimal::of(self::MAX_QTY))) {
            throw new InvalidArgumentException('Converted quantity exceeds the maximum supported value.');
        }
        if ($requirePositiveResult && $qty->isPositive() && $result->isZero()) {
            throw new InvalidArgumentException('Converted quantity rounds to zero in the base unit.');
        }

        return (string) $result;
    }

    /**
     * Returns all unit codes usable for transactions on an item with the given
     * base unit and item-specific conversion rules.
     *
     * @param array<string, string> $itemConversions
     * @return list<string>
     */
    public static function allowedUnitsForItem(string $baseUnit, array $itemConversions = []): array
    {
        if (!isset(self::UNITS[$baseUnit])) {
            return [];
        }
        $allowed = [$baseUnit];
        foreach (array_keys(self::UNITS) as $code) {
            if ($code === $baseUnit) {
                continue;
            }
            if (self::implicitFactor($code, $baseUnit) !== null || isset($itemConversions[$code])) {
                $allowed[] = $code;
            }
        }
        return $allowed;
    }

    public static function add(string $a, string $b): string
    {
        return (string) BigDecimal::of($a)->plus(BigDecimal::of($b))->toScale(self::SCALE, RoundingMode::HalfUp);
    }

    public static function sub(string $a, string $b): string
    {
        return (string) BigDecimal::of($a)->minus(BigDecimal::of($b))->toScale(self::SCALE, RoundingMode::HalfUp);
    }

    public static function negate(string $a): string
    {
        return (string) BigDecimal::of($a)->negated()->toScale(self::SCALE, RoundingMode::HalfUp);
    }

    /** Returns -1, 0, or 1 comparing `$a` against `$b`. */
    public static function compare(string $a, string $b): int
    {
        return BigDecimal::of($a)->compareTo(BigDecimal::of($b));
    }

    /** Returns true when a quantity has no fractional part (e.g. '3.000'). */
    public static function isWholeNumber(string $qty): bool
    {
        return BigDecimal::of($qty)->strippedOfTrailingZeros()->getScale() <= 0;
    }

    /** Multiplies a positive unit cost in ETB minor units (santim) by a decimal quantity. */
    public static function totalCostMinor(string $quantity, int $unitCostMinor): int
    {
        $raw = BigDecimal::of($quantity)
            ->multipliedBy(BigDecimal::of($unitCostMinor))
            ->toScale(0, RoundingMode::HalfUp);
        return $raw->toInt();
    }

    /** Formats a decimal quantity without redundant trailing zeros (e.g. '12.500' -> '12.5', '10.000' -> '10'). */
    public static function format(?string $qty): string
    {
        if ($qty === null || $qty === '') {
            return '0';
        }
        try {
            $stripped = (string) BigDecimal::of($qty)->strippedOfTrailingZeros();
        } catch (MathException) {
            return $qty;
        }
        if ($stripped === '-0') {
            return '0';
        }
        $negative = str_starts_with($stripped, '-');
        if ($negative) {
            $stripped = substr($stripped, 1);
        }
        $parts = explode('.', $stripped, 2);
        $intPart = preg_replace('/\B(?=(\d{3})+(?!\d))/', ',', $parts[0]) ?? $parts[0];
        $formatted = isset($parts[1]) ? $intPart . '.' . $parts[1] : $intPart;
        return ($negative ? '-' : '') . $formatted;
    }

    /** Formats a decimal quantity for plain <input value="..."> without thousand separators. */
    public static function formatInput(?string $qty): string
    {
        if ($qty === null || $qty === '') {
            return '';
        }
        try {
            $stripped = (string) BigDecimal::of($qty)->strippedOfTrailingZeros();
            return $stripped === '-0' ? '0' : $stripped;
        } catch (MathException) {
            return $qty;
        }
    }
}
