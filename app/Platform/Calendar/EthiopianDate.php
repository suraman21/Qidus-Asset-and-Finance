<?php

declare(strict_types=1);

namespace App\Platform\Calendar;

use InvalidArgumentException;
use Kenat\Conversions;
use Kenat\Exceptions\InvalidEthiopianDateException;
use Kenat\Utils;

/**
 * Immutable Ethiopian calendar date value object (year, month 1..13, day 1..30 or 1..5/6 in Pagume).
 */
final class EthiopianDate
{
    public const int MIN_YEAR = 1900;
    public const int MAX_YEAR = 2090;

    public const array MONTH_NAMES_EN = [
        1 => 'Meskerem',
        2 => 'Tikimt',
        3 => 'Hidar',
        4 => 'Tahsas',
        5 => 'Tir',
        6 => 'Yekatit',
        7 => 'Megabit',
        8 => 'Miazia',
        9 => 'Ginbot',
        10 => 'Sene',
        11 => 'Hamle',
        12 => 'Nehase',
        13 => 'Pagume',
    ];

    public function __construct(
        public readonly int $year,
        public readonly int $month,
        public readonly int $day,
    ) {
        if ($year < self::MIN_YEAR || $year > self::MAX_YEAR) {
            throw new InvalidArgumentException(sprintf('Ethiopian year must be between %d and %d.', self::MIN_YEAR, self::MAX_YEAR));
        }
        if ($month < 1 || $month > 13) {
            throw new InvalidArgumentException('Ethiopian month must be between 1 and 13.');
        }
        $maxDay = $month === 13 ? (self::isLeapYear($year) ? 6 : 5) : 30;
        if ($day < 1 || $day > $maxDay) {
            throw new InvalidArgumentException(sprintf('Invalid day %d for Ethiopian month %02d/%04d (max %d).', $day, $month, $year, $maxDay));
        }
        // Validate against Kenat so conversion parity is guaranteed.
        try {
            Conversions::toGC($year, $month, $day);
        } catch (InvalidEthiopianDateException $e) {
            throw new InvalidArgumentException($e->getMessage(), 0, $e);
        }
    }

    public static function isLeapYear(int $year): bool
    {
        return Utils::isEthiopianLeapYear($year);
    }

    /**
     * Parses DD/MM/YYYY, DD/MM/YYYY E.C., YYYY/MM/DD, or YYYY-MM-DD Ethiopian calendar strings.
     */
    public static function parse(string $raw): self
    {
        $clean = trim($raw);
        $clean = preg_replace('/\s*(?:E\.?\s*C\.?|ዓ\.?\s*ም\.?)$/iu', '', $clean) ?? $clean;
        $clean = trim($clean);

        if (preg_match('/^(\d{1,2})[\/\-](\d{1,2})[\/\-](\d{4})$/', $clean, $m) === 1) {
            return new self((int) $m[3], (int) $m[2], (int) $m[1]);
        }
        if (preg_match('/^(\d{4})[\/\-](\d{1,2})[\/\-](\d{1,2})$/', $clean, $m) === 1) {
            return new self((int) $m[1], (int) $m[2], (int) $m[3]);
        }

        throw new InvalidArgumentException('Enter an Ethiopian calendar date as DD/MM/YYYY (for example 15/06/2019).');
    }

    /** Stored compact form matching assets.acquisition_date_ec VARCHAR(16). */
    public function formatStorage(): string
    {
        return sprintf('%02d/%02d/%04d', $this->day, $this->month, $this->year);
    }

    /** User-facing display form (DD/MM/YYYY E.C. or DD/MM/YYYY ዓ.ም.). */
    public function formatDisplay(?string $locale = null): string
    {
        $era = class_exists(\App\Platform\I18n\Locale::class) && \App\Platform\I18n\Locale::isAmharic($locale)
            ? 'ዓ.ም.'
            : 'E.C.';
        return sprintf('%02d/%02d/%04d %s', $this->day, $this->month, $this->year, $era);
    }

    /** Short month/day display form (DD/MM). */
    public function formatShort(): string
    {
        return sprintf('%02d/%02d', $this->day, $this->month);
    }

    public function monthNameEnglish(): string
    {
        return self::MONTH_NAMES_EN[$this->month] ?? (string) $this->month;
    }

    /** Lexicographically sortable key (YYYYMMDD integer). */
    public function sortKey(): int
    {
        return ($this->year * 10000) + ($this->month * 100) + $this->day;
    }

    public function addMonths(int $months): self
    {
        // Standard 12-month business cycle (months 1..12; Pagume clamps to 12/30 before stepping).
        $baseMonth = min($this->month, 12);
        $baseDay = min($this->day, 30);
        $totalMonths = (($this->year * 12) + ($baseMonth - 1)) + $months;
        $targetYear = intdiv($totalMonths, 12);
        $targetMonth = ($totalMonths % 12) + 1;
        if ($targetMonth <= 0) {
            $targetYear--;
            $targetMonth += 12;
        }
        return new self($targetYear, $targetMonth, $baseDay);
    }
}
