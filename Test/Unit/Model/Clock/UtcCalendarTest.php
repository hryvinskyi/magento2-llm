<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Test\Unit\Model\Clock;

use Hryvinskyi\Llm\Model\Clock\SystemClock;
use Hryvinskyi\Llm\Model\Clock\UtcCalendar;
use PHPUnit\Framework\TestCase;

/**
 * Moments are written in UTC, whatever time zone PHP is set to
 */
class UtcCalendarTest extends TestCase
{
    public function testAMomentIsWrittenInUtcWhateverPhpsTimeZone(): void
    {
        $zone = date_default_timezone_get();
        date_default_timezone_set('America/Los_Angeles');
        try {
            $calendar = new UtcCalendar();

            self::assertSame('2026-01-01', $calendar->day(1767225600));
            self::assertSame('2025-12-31', $calendar->day(1767225599));
            self::assertSame('2025-12-31 23:59:59', $calendar->dateTime(1767225599));
        } finally {
            date_default_timezone_set($zone);
        }
    }

    public function testDaysBeforeAreWholeDays(): void
    {
        self::assertSame('2025-12-25 06:00:00', (new UtcCalendar())->dateTime(
            (new UtcCalendar())->daysBefore(1767247200, 7)
        ));
    }

    public function testTheSystemClockIsTheMachinesTime(): void
    {
        $before = time();
        $now = (new SystemClock())->now();

        self::assertGreaterThanOrEqual($before, $now);
        self::assertLessThanOrEqual(time(), $now);
    }

    public function testTheNextDayStartsAtTheNextMidnightUtc(): void
    {
        $calendar = new UtcCalendar();

        self::assertSame(1773619200, $calendar->nextDayStarts(1773582000));
        self::assertSame(1773619200, $calendar->nextDayStarts(1773532800));
        self::assertSame(1798761600, $calendar->nextDayStarts(1798761599));
        self::assertSame(0, $calendar->nextDayStarts(-1));
        self::assertSame(-86400, $calendar->nextDayStarts(-86401));
    }
}
