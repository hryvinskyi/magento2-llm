<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Money;

use Hryvinskyi\Llm\Api\Exception\InvalidRequestException;
use Hryvinskyi\Llm\Model\Clock\ClockInterface;

/**
 * The months the money budget is counted in: UTC calendar months of the module's clock, as the daily limit counts
 * UTC days.
 *
 * A month is written `YYYY-MM`. A month starts at 00:00:00 UTC on its first day, so "the budget starts again on
 * 1 December" means 1 December 00:00 UTC, whatever the time zone of PHP, the database or the store. The UTC
 * functions are used on purpose for that reason.
 */
class MonthCalendar
{
    /**
     * Grammar of a month: four digits of the year, a hyphen, two digits of the month from 01 to 12
     */
    public const MONTH_PATTERN = '/^[0-9]{4}-(0[1-9]|1[0-2])$/D';

    /**
     * @param ClockInterface $clock
     */
    public function __construct(
        private readonly ClockInterface $clock
    ) {
    }

    /**
     * The month the clock is in now, `YYYY-MM`
     *
     * @return string
     */
    public function currentMonth(): string
    {
        return $this->monthOf($this->clock->now());
    }

    /**
     * The month a moment falls in, `YYYY-MM`
     *
     * @param int $moment seconds since the Unix epoch
     * @return string
     */
    public function monthOf(int $moment): string
    {
        return gmdate('Y-m', $moment);
    }

    /**
     * The first instant of the month after the one the clock is in now: when the budget starts again
     *
     * @return int seconds since the Unix epoch
     * @throws \UnexpectedValueException when the platform cannot tell the moment of a date
     */
    public function nextMonthStarts(): int
    {
        return $this->firstInstantAfter($this->currentMonth());
    }

    /**
     * The first instant of a month, 00:00:00 UTC on its first day
     *
     * @param string $month `YYYY-MM`
     * @return int seconds since the Unix epoch
     * @throws InvalidRequestException when the month is not one
     * @throws \UnexpectedValueException when the platform cannot tell the moment of a date
     */
    public function firstInstantOf(string $month): int
    {
        [$year, $number] = $this->parts($month);
        $moment = gmmktime(0, 0, 0, $number, 1, $year);
        if ($moment === false) {
            throw new \UnexpectedValueException(
                sprintf('The first instant of %04d-%02d cannot be told.', $year, $number)
            );
        }

        return $moment;
    }

    /**
     * The first instant of the month after a month: when that month's budget starts again
     *
     * @param string $month `YYYY-MM`
     * @return int seconds since the Unix epoch
     * @throws InvalidRequestException when the month is not one
     * @throws \UnexpectedValueException when the platform cannot tell the moment of a date
     */
    public function firstInstantAfter(string $month): int
    {
        return $this->firstInstantOf($this->monthsAfter($month, 1));
    }

    /**
     * The first day of the month after a month, `YYYY-MM-DD`: the day its budget starts again
     *
     * @param string $month `YYYY-MM`
     * @return string
     * @throws InvalidRequestException when the month is not one
     */
    public function firstDayAfter(string $month): string
    {
        return $this->monthsAfter($month, 1) . '-01';
    }

    /**
     * The month a number of months before a month, `YYYY-MM`
     *
     * @param string $month `YYYY-MM`
     * @param int $months 0 or more
     * @return string
     * @throws InvalidRequestException when the month is not one
     */
    public function monthsBefore(string $month, int $months): string
    {
        return $this->monthsAfter($month, -max(0, $months));
    }

    /**
     * Refuse a text that is not a month
     *
     * @param string $month
     * @return void
     * @throws InvalidRequestException
     */
    public function assertMonth(string $month): void
    {
        if (preg_match(self::MONTH_PATTERN, $month) !== 1) {
            throw new InvalidRequestException(
                InvalidRequestException::REASON_MONTH,
                sprintf('A month is written YYYY-MM, matching %s.', self::MONTH_PATTERN)
            );
        }
    }

    /**
     * The month a number of months after a month (before it, when the number is negative), `YYYY-MM`
     *
     * Counted on the months since year 0, so a year is crossed without a date function.
     *
     * @param string $month
     * @param int $months
     * @return string
     * @throws InvalidRequestException
     */
    private function monthsAfter(string $month, int $months): string
    {
        [$year, $number] = $this->parts($month);
        $index = $year * 12 + $number - 1 + $months;

        return sprintf('%04d-%02d', intdiv($index, 12), $index % 12 + 1);
    }

    /**
     * The year and the month number of a month
     *
     * @param string $month
     * @return array{0: int, 1: int}
     * @throws InvalidRequestException
     */
    private function parts(string $month): array
    {
        $this->assertMonth($month);

        return [(int) substr($month, 0, 4), (int) substr($month, 5, 2)];
    }
}
