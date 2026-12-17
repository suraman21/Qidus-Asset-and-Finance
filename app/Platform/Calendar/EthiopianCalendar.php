<?php

declare(strict_types=1);

namespace App\Platform\Calendar;

use App\Platform\I18n\Locale;
use App\Platform\I18n\Translator;
use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use InvalidArgumentException;
use Kenat\Constants;
use Kenat\Conversions;
use Kenat\MonthGrid;
use Kenat\Utils;
use Throwable;

/**
 * Platform Ethiopian calendar service backed by melakudemeke/kenat-php.
 * Business modules interact with this adapter instead of importing Kenat directly.
 */
final class EthiopianCalendar
{
    public const string DEFAULT_TIMEZONE = 'Africa/Addis_Ababa';

    /** Formal institutional Amharic names for Ethiopian months 1..13 (0-indexed). */
    public const array MONTH_NAMES_AM = [
        'መስከረም',
        'ጥቅምት',
        'ኅዳር',
        'ታኅሣሥ',
        'ጥር',
        'የካቲት',
        'መጋቢት',
        'ሚያዝያ',
        'ግንቦት',
        'ሰኔ',
        'ሐምሌ',
        'ነሐሴ',
        'ጳጉሜን',
    ];

    /** Concise weekday headers (0=Sunday .. 6=Saturday) matching Ethiopian usage. */
    public const array WEEKDAYS_SHORT_EN = ['Su', 'Mo', 'Tu', 'We', 'Th', 'Fr', 'Sa'];
    public const array WEEKDAYS_SHORT_AM = ['እሑ', 'ሰኞ', 'ማክ', 'ረቡ', 'ሐሙ', 'ዓር', 'ቅዳ'];

    public static function fromGregorian(int $year, int $month, int $day): EthiopianDate
    {
        $ec = Conversions::toEC($year, $month, $day);
        return new EthiopianDate($ec->year, $ec->month, $ec->day);
    }

    public static function fromDateTime(DateTimeInterface $instant, string $timezone = self::DEFAULT_TIMEZONE): EthiopianDate
    {
        $local = DateTimeImmutable::createFromInterface($instant)->setTimezone(new DateTimeZone($timezone));
        return self::fromGregorian((int) $local->format('Y'), (int) $local->format('n'), (int) $local->format('j'));
    }

    public static function today(string $timezone = self::DEFAULT_TIMEZONE): EthiopianDate
    {
        return self::fromDateTime(new DateTimeImmutable('now', new DateTimeZone('UTC')), $timezone);
    }

    public static function toGregorianUtc(EthiopianDate $date): DateTimeImmutable
    {
        return Conversions::toGCDate($date->year, $date->month, $date->day);
    }

    public static function isLeapYear(int $ethYear): bool
    {
        return EthiopianDate::isLeapYear($ethYear);
    }

    public static function daysInMonth(int $ethYear, int $ethMonth): int
    {
        return Utils::getEthiopianDaysInMonth($ethYear, $ethMonth);
    }

    /** Returns weekday index 0=Sunday .. 6=Saturday using Kenat's exact JDN anchor. */
    public static function weekday(EthiopianDate $date): int
    {
        return Utils::getWeekday(['year' => $date->year, 'month' => $date->month, 'day' => $date->day]);
    }

    public static function eraLabel(?string $locale = null): string
    {
        return Locale::isAmharic($locale) ? 'ዓ.ም.' : 'E.C.';
    }

    public static function localizeEra(string $text, ?string $locale = null): string
    {
        if (!Locale::isAmharic($locale)) {
            return $text;
        }
        return str_replace(' E.C.', ' ዓ.ም.', $text);
    }

    public static function formatFiscalYear(int $ethYear, ?string $locale = null): string
    {
        return $ethYear . ' ' . self::eraLabel($locale);
    }

    /** @return list<string> 13 month names indexed 0..12. */
    public static function monthNames(?string $locale = null): array
    {
        if (Locale::isAmharic($locale)) {
            return self::MONTH_NAMES_AM;
        }
        return array_values(Constants::monthNames()['english']);
    }

    /** @return list<string> 7 weekday names indexed 0=Sunday .. 6=Saturday from Kenat. */
    public static function weekdayNames(?string $locale = null): array
    {
        $key = Locale::isAmharic($locale) ? 'amharic' : 'english';
        return array_values(Constants::daysOfWeek()[$key]);
    }

    /** @return list<string> 7 concise weekday labels indexed 0=Sunday .. 6=Saturday. */
    public static function weekdayShortNames(?string $locale = null): array
    {
        return Locale::isAmharic($locale) ? self::WEEKDAYS_SHORT_AM : self::WEEKDAYS_SHORT_EN;
    }

    /** Formats a UTC SQL DATETIME string (e.g. from MariaDB) as DD/MM/YYYY E.C./ዓ.ም. · HH:MM in Addis Ababa time. */
    public static function formatUtcTimestamp(?string $utcSql, bool $withTime = true, ?string $locale = null): string
    {
        if ($utcSql === null || trim($utcSql) === '') {
            return '—';
        }
        try {
            $dt = new DateTimeImmutable($utcSql, new DateTimeZone('UTC'));
            $local = $dt->setTimezone(new DateTimeZone(self::DEFAULT_TIMEZONE));
            $ec = self::fromDateTime($dt);
            $era = self::eraLabel($locale);
            return $withTime
                ? $ec->formatStorage() . ' ' . $era . ' · ' . $local->format('H:i')
                : $ec->formatStorage() . ' ' . $era;
        } catch (Throwable) {
            return '—';
        }
    }

    /** Normalizes an optional stored acquisition_date_ec value into DD/MM/YYYY E.C. (or ዓ.ም.). */
    public static function formatStoredDate(?string $stored, ?string $locale = null): string
    {
        if ($stored === null || trim($stored) === '') {
            return '—';
        }
        try {
            $date = EthiopianDate::parse($stored);
            return $date->formatStorage() . ' ' . self::eraLabel($locale);
        } catch (InvalidArgumentException) {
            return trim($stored);
        }
    }

    /** Formats a human-readable Ethiopian date (never includes Gregorian equivalents). */
    public static function formatLongDate(EthiopianDate $date, ?string $locale = null): string
    {
        $months = self::monthNames($locale);
        $weekdays = self::weekdayNames($locale);
        $monthName = $months[$date->month - 1] ?? (string) $date->month;
        $weekdayName = $weekdays[self::weekday($date)] ?? '';

        if (Locale::isAmharic($locale)) {
            return sprintf('%s፣ %s %d ቀን %04d ዓ.ም.', $weekdayName, $monthName, $date->day, $date->year);
        }
        return sprintf('%s, %s %d, %04d E.C.', $weekdayName, $monthName, $date->day, $date->year);
    }

    /** Returns formatted long Ethiopian date for an optional DD/MM/YYYY input string, or empty string if blank/invalid. */
    public static function formatLongDateFromStored(?string $stored, ?string $locale = null): string
    {
        if ($stored === null || trim($stored) === '') {
            return '';
        }
        try {
            return self::formatLongDate(EthiopianDate::parse($stored), $locale);
        } catch (InvalidArgumentException) {
            return '';
        }
    }

    /**
     * Builds an Ethiopian-only month grid backed by Kenat\MonthGrid, stripping Gregorian fields
     * in accordance with PRD §13.2.
     *
     * @return array{
     *     year: int,
     *     month: int,
     *     month_name: string,
     *     days_in_month: int,
     *     is_leap_year: bool,
     *     week_start: int,
     *     headers: list<string>,
     *     cells: list<?array{year:int, month:int, day:int, weekday:int, weekday_name:string, is_today:bool}>
     * }
     */
    public static function monthGrid(int $year, int $month, ?string $locale = null, int $weekStart = 1): array
    {
        if ($year < EthiopianDate::MIN_YEAR || $year > EthiopianDate::MAX_YEAR || $month < 1 || $month > 13) {
            throw new InvalidArgumentException('Requested Ethiopian month is out of supported range.');
        }
        $safeWeekStart = $weekStart >= 0 && $weekStart <= 6 ? $weekStart : 1;
        $isAm = Locale::isAmharic($locale);
        $raw = MonthGrid::create([
            'year' => $year,
            'month' => $month,
            'weekStart' => $safeWeekStart,
            'weekdayLang' => $isAm ? 'amharic' : 'english',
            'useGeez' => false,
        ]);

        $today = self::today();
        $cells = [];
        foreach ($raw['days'] as $cell) {
            if ($cell === null) {
                $cells[] = null;
                continue;
            }
            $eth = $cell['ethiopian'];
            $cells[] = [
                'year' => (int) $eth['year'],
                'month' => (int) $eth['month'],
                'day' => (int) $eth['day'],
                'weekday' => (int) $cell['weekday'],
                'weekday_name' => (string) $cell['weekdayName'],
                'is_today' => (int) $eth['year'] === $today->year
                    && (int) $eth['month'] === $today->month
                    && (int) $eth['day'] === $today->day,
            ];
        }

        $months = self::monthNames($locale);
        return [
            'year' => $year,
            'month' => $month,
            'month_name' => $months[$month - 1] ?? (string) $raw['monthName'],
            'days_in_month' => self::daysInMonth($year, $month),
            'is_leap_year' => self::isLeapYear($year),
            'week_start' => $safeWeekStart,
            'headers' => array_values($raw['headers']),
            'cells' => $cells,
        ];
    }

    /**
     * Localized, Ethiopian-only metadata consumed by public/assets/js/ethiopian-datepicker.js.
     * Anchors "today" to server-side Addis Ababa time so client clock skew cannot shift dates.
     *
     * @return array<string, mixed>
     */
    public static function pickerConfig(?string $locale = null): array
    {
        $resolved = $locale !== null ? Locale::normalize($locale) : Locale::current();
        $today = self::today();
        return [
            'locale' => $resolved,
            'today' => $today->formatStorage(),
            'minYear' => EthiopianDate::MIN_YEAR,
            'maxYear' => EthiopianDate::MAX_YEAR,
            'weekStart' => 1, // Monday-first, matching Kenat\MonthGrid default and Ethiopian workweek
            'era' => self::eraLabel($resolved),
            'months' => self::monthNames($resolved),
            'weekdays' => self::weekdayNames($resolved),
            'weekdaysShort' => self::weekdayShortNames($resolved),
            'labels' => [
                'eyebrow' => Translator::text('calendar.eyebrow', [], $resolved),
                'selectDate' => Translator::text('calendar.select_date', [], $resolved),
                'dialogLabel' => Translator::text('calendar.dialog_label', [], $resolved),
                'prevMonth' => Translator::text('calendar.prev_month', [], $resolved),
                'nextMonth' => Translator::text('calendar.next_month', [], $resolved),
                'monthLabel' => Translator::text('calendar.month_label', [], $resolved),
                'yearLabel' => Translator::text('calendar.year_label', [], $resolved),
                'today' => Translator::text('calendar.today', [], $resolved),
                'clear' => Translator::text('calendar.clear', [], $resolved),
                'close' => Translator::text('calendar.close', [], $resolved),
                'pagumeCommon' => Translator::text('calendar.pagume_common', [], $resolved),
                'pagumeLeap' => Translator::text('calendar.pagume_leap', [], $resolved),
                'invalidHint' => Translator::text('calendar.invalid_hint', [], $resolved),
                'todayTag' => Translator::text('calendar.today_tag', [], $resolved),
            ],
        ];
    }
}
