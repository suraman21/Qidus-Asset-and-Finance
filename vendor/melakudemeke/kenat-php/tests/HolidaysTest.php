<?php

declare(strict_types=1);

namespace Kenat\Tests;

use Kenat\BahireHasab;
use Kenat\Conversions;
use Kenat\Exceptions\InvalidInputTypeException;
use Kenat\Exceptions\UnknownHolidayException;
use Kenat\Holiday;
use Kenat\Holidays;
use PHPUnit\Framework\TestCase;

/**
 * Fixtures ported from kenat/tests/holidays.test.ts.
 */
final class HolidaysTest extends TestCase
{
    public function testGetHolidaysInMonthReturnsFixedAndMovable(): void
    {
        // Meskerem 2016 has Enkutatash (day 1) and Meskel (day 17).
        $holidays = Holidays::getHolidaysInMonth(2016, 1);
        $keys = array_map(static fn (Holiday $h) => $h->key, $holidays);

        $this->assertContains('enkutatash', $keys);
        $this->assertContains('meskel', $keys);
    }

    public function testGetHolidaysInMonthIncludesMovableChristianHolidays(): void
    {
        // In 2016 E.C., Fasika is on Miazia 27 and Siklet is on Miazia 25.
        $holidays = Holidays::getHolidaysInMonth(2016, 8);
        $byKey = [];
        foreach ($holidays as $h) {
            $byKey[$h->key] = $h;
        }

        $this->assertArrayHasKey('fasika', $byKey);
        $this->assertSame(27, $byKey['fasika']->ethiopian->day);
        $this->assertArrayHasKey('siklet', $byKey);
        $this->assertSame(25, $byKey['siklet']->ethiopian->day);
    }

    /**
     * @dataProvider fasikaSikletProvider
     */
    public function testGetMovableHolidayFasikaAndSiklet(int $year, array $fasika, array $siklet): void
    {
        $this->assertSame($fasika, BahireHasab::getMovableHoliday('TINSAYE', $year)->toArray());
        $this->assertSame($siklet, BahireHasab::getMovableHoliday('SIKLET', $year)->toArray());
    }

    public static function fasikaSikletProvider(): array
    {
        return [
            2012 => [2012, ['year' => 2012, 'month' => 8, 'day' => 11], ['year' => 2012, 'month' => 8, 'day' => 9]],
            2016 => [2016, ['year' => 2016, 'month' => 8, 'day' => 27], ['year' => 2016, 'month' => 8, 'day' => 25]],
        ];
    }

    public function testGetHolidaysInMonthThrowsForOutOfRangeMonth(): void
    {
        $this->expectException(InvalidInputTypeException::class);
        Holidays::getHolidaysInMonth(2016, 0);
    }

    public function testGetHolidaysInMonthThrowsForMonth14(): void
    {
        $this->expectException(InvalidInputTypeException::class);
        Holidays::getHolidaysInMonth(2016, 14);
    }

    public function testGetMovableHolidayThrowsForUnknownKey(): void
    {
        $this->expectException(UnknownHolidayException::class);
        BahireHasab::getMovableHoliday('UNKNOWN_HOLIDAY', 2016);
    }

    public function testGetHolidaysForYearFiltersByTag(): void
    {
        $publicHolidays = Holidays::getHolidaysForYear(2016, ['filter' => \Kenat\HolidayTags::PUBLIC]);
        $this->assertNotEmpty($publicHolidays);
        foreach ($publicHolidays as $h) {
            $this->assertContains(\Kenat\HolidayTags::PUBLIC, $h->tags);
        }
    }

    /**
     * Islamic holiday dates are approximate (tabular calendar, not ICU's
     * lunar-observation-informed one - see Conversions class docblock), so
     * we only assert that a plausible date within the Ethiopian year is found,
     * not an exact day.
     */
    public function testMoulidIsFoundWithinTheYear(): void
    {
        $holiday = Holidays::getHoliday('moulid', 2016);
        $this->assertNotNull($holiday);
        $this->assertSame(2016, $holiday->ethiopian->year);
        $this->assertTrue($holiday->movable);
    }

    public function testEidFitrIsFoundWithinTheYear(): void
    {
        $holiday = Holidays::getHoliday('eidFitr', 2016);
        $this->assertNotNull($holiday);
        $this->assertSame(2016, $holiday->ethiopian->year);
    }

    public function testUnknownHolidayKeyReturnsNull(): void
    {
        $this->assertNull(Holidays::getHoliday('not_a_real_holiday', 2016));
    }

    public function testGennaIsOnTahsas29InMostYears(): void
    {
        $genna = Holidays::getHoliday('gena', 2015);
        $this->assertSame(['year' => 2015, 'month' => 4, 'day' => 29], $genna->ethiopian->toArray());
        $this->assertSame(['year' => 2023, 'month' => 1, 'day' => 7], Conversions::toGC(2015, 4, 29)->toArray());
    }

    public function testGennaIsOnTahsas28InTheYearAfterALeapYear(): void
    {
        // 2015 E.C. has Pagume 6, so 2016 starts on September 12 and
        // Tahsas 29, 2016 is January 8, 2024. Genna was on January 7, 2024.
        $genna = Holidays::getHoliday('gena', 2016);
        $this->assertSame(['year' => 2016, 'month' => 4, 'day' => 28], $genna->ethiopian->toArray());
        $this->assertSame(['year' => 2024, 'month' => 1, 'day' => 7], Conversions::toGC(2016, 4, 28)->toArray());
    }

    public function testGennaAlwaysFallsOnJanuary7(): void
    {
        for ($year = 1893; $year <= 2091; $year++) {
            $e = Holidays::getHoliday('gena', $year)->ethiopian;
            $this->assertSame(
                ['year' => $year + 8, 'month' => 1, 'day' => 7],
                Conversions::toGC($year, $e->month, $e->day)->toArray(),
                "Genna $year"
            );
        }
    }

    public function testGetHolidaysInMonthListsGennaOnTahsas28In2016(): void
    {
        $genna = null;
        foreach (Holidays::getHolidaysInMonth(2016, 4) as $h) {
            if ($h->key === 'gena') {
                $genna = $h;
            }
        }
        $this->assertNotNull($genna);
        $this->assertSame(28, $genna->ethiopian->day);
    }
}
