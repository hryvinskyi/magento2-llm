<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Usage;

use Hryvinskyi\Llm\Model\Clock\ClockInterface;
use Hryvinskyi\Llm\Model\Clock\UtcCalendar;
use Hryvinskyi\Llm\Model\Money\MonthCalendar;

/**
 * Each UTC day of a month from the daily usage, by the module's clock: up to today in the month that is running,
 * every day of a month that is over, none of a month that has not started
 */
class DailyUsage implements DailyUsageInterface
{
    /**
     * @param UsageDayReaderInterface $usage
     * @param MonthCalendar $months
     * @param UtcCalendar $calendar
     * @param ClockInterface $clock
     * @param UsageFiguresFactoryInterface $figures
     */
    public function __construct(
        private readonly UsageDayReaderInterface $usage,
        private readonly MonthCalendar $months,
        private readonly UtcCalendar $calendar,
        private readonly ClockInterface $clock,
        private readonly UsageFiguresFactoryInterface $figures
    ) {
    }

    /**
     * @inheritDoc
     */
    public function forMonth(string $month): array
    {
        $start = $this->months->firstInstantOf($month);
        $last = min($this->months->firstInstantAfter($month) - 1, $this->clock->now());
        if ($last < $start) {
            return [];
        }
        $counted = $this->usage->byDay($this->calendar->day($start), $this->calendar->day($last));
        $days = [];
        for ($moment = $start; $moment <= $last; $moment += UtcCalendar::SECONDS_PER_DAY) {
            $day = $this->calendar->day($moment);
            $totals = $counted[$day] ?? null;
            $days[] = $this->figures->dayFigures($day, $totals['calls'] ?? 0, $totals['cost_nano'] ?? 0);
        }

        return $days;
    }
}
