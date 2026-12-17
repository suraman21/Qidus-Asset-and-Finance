<?php

declare(strict_types=1);

namespace App\Platform\Calendar;

use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use InvalidArgumentException;
use Kenat\Conversions;
use Throwable;

/**
 * Platform Ethiopian calendar service backed by melakudemeke/kenat-php.
 * Business modules interact with this adapter instead of importing Kenat directly.
 */
final class EthiopianCalendar
{
    public const string DEFAULT_TIMEZONE = 'Africa/Addis_Ababa';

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

    /** Formats a UTC SQL DATETIME string (e.g. from MariaDB) as DD/MM/YYYY E.C. HH:MM in Addis Ababa time. */
    public static function formatUtcTimestamp(?string $utcSql, bool $withTime = true): string
    {
        if ($utcSql === null || trim($utcSql) === '') {
            return '—';
        }
        try {
            $dt = new DateTimeImmutable($utcSql, new DateTimeZone('UTC'));
            $local = $dt->setTimezone(new DateTimeZone(self::DEFAULT_TIMEZONE));
            $ec = self::fromDateTime($dt);
            return $withTime
                ? $ec->formatStorage() . ' E.C. · ' . $local->format('H:i')
                : $ec->formatDisplay();
        } catch (Throwable) {
            return '—';
        }
    }

    /** Normalizes an optional stored acquisition_date_ec value into DD/MM/YYYY E.C. */
    public static function formatStoredDate(?string $stored): string
    {
        if ($stored === null || trim($stored) === '') {
            return '—';
        }
        try {
            return EthiopianDate::parse($stored)->formatDisplay();
        } catch (InvalidArgumentException) {
            return trim($stored);
        }
    }
}
