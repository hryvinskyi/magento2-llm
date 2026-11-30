<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Test\Unit\Model\Money;

use Hryvinskyi\Llm\Api\Exception\InvalidRequestException;
use Hryvinskyi\Llm\Model\Money\MonthCalendar;
use Hryvinskyi\Llm\Test\Unit\AssertsRefusal;
use Hryvinskyi\Llm\Test\Unit\Fake\Clock;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The money budget's months are UTC calendar months of the module's clock
 */
class MonthCalendarTest extends TestCase
{
    use AssertsRefusal;

    /**
     * 2026-11-30 23:59:59 UTC and the next second, 2026-12-01 00:00:00 UTC
     */
    private const LAST_SECOND_OF_NOVEMBER = 1796083199;
    private const FIRST_SECOND_OF_DECEMBER = 1796083200;

    /**
     * 2026-11-14 12:00:00 UTC
     */
    private const MID_NOVEMBER = 1794657600;

    /**
     * 2026-12-31 23:59:59 UTC and 2027-01-01 00:00:00 UTC
     */
    private const LAST_SECOND_OF_2026 = 1798761599;
    private const FIRST_SECOND_OF_2027 = 1798761600;

    public function testTheLastSecondOfAMonthAndTheFirstOfTheNextFallInDifferentMonths(): void
    {
        $calendar = new MonthCalendar(new Clock());

        self::assertSame('2026-11', $calendar->monthOf(self::LAST_SECOND_OF_NOVEMBER));
        self::assertSame('2026-12', $calendar->monthOf(self::FIRST_SECOND_OF_DECEMBER));
    }

    public function testTheCurrentMonthIsTheClocks(): void
    {
        self::assertSame('2026-11', (new MonthCalendar(new Clock(self::LAST_SECOND_OF_NOVEMBER)))->currentMonth());
        self::assertSame('2026-12', (new MonthCalendar(new Clock(self::FIRST_SECOND_OF_DECEMBER)))->currentMonth());
    }

    public function testTheBudgetStartsAgainAtMidnightUtcOnTheFirstOfTheNextMonth(): void
    {
        self::assertSame(
            self::FIRST_SECOND_OF_DECEMBER,
            (new MonthCalendar(new Clock(self::MID_NOVEMBER)))->nextMonthStarts()
        );
        self::assertSame(
            self::FIRST_SECOND_OF_DECEMBER,
            (new MonthCalendar(new Clock(self::LAST_SECOND_OF_NOVEMBER)))->nextMonthStarts()
        );
        self::assertSame(
            self::FIRST_SECOND_OF_2027,
            (new MonthCalendar(new Clock(self::LAST_SECOND_OF_2026)))->nextMonthStarts()
        );
    }

    public function testTheFirstDayAfterAMonthCrossesTheYear(): void
    {
        $calendar = new MonthCalendar(new Clock());

        self::assertSame('2026-12-01', $calendar->firstDayAfter('2026-11'));
        self::assertSame('2027-01-01', $calendar->firstDayAfter('2026-12'));
    }

    public function testMonthsBeforeAMonthCrossTheYear(): void
    {
        $calendar = new MonthCalendar(new Clock());

        self::assertSame('2025-10', $calendar->monthsBefore('2026-11', 13));
        self::assertSame('2026-11', $calendar->monthsBefore('2026-11', 0));
        self::assertSame('2025-12', $calendar->monthsBefore('2026-01', 1));
    }

    #[DataProvider('notMonths')]
    public function testATextThatIsNotAMonthIsRefused(string $month): void
    {
        self::assertRequestRefused(
            InvalidRequestException::REASON_MONTH,
            static fn () => (new MonthCalendar(new Clock()))->firstDayAfter($month)
        );
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function notMonths(): array
    {
        return [
            'empty' => [''],
            'a thirteenth month' => ['2026-13'],
            'month zero' => ['2026-00'],
            'one digit of month' => ['2026-1'],
            'two digits of year' => ['26-11'],
            'a day' => ['2026-11-01'],
            'a trailing line break' => ["2026-11\n"],
        ];
    }
}
