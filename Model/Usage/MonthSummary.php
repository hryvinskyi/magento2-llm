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
use Hryvinskyi\Llm\Model\Money\BudgetSettingsInterface;
use Hryvinskyi\Llm\Model\Money\MonthCalendar;
use Hryvinskyi\Llm\Model\Money\SpendStoreInterface;

/**
 * A month's figures from two stores, by the module's clock in UTC:
 * - the counts (calls, failed, tokens, calls without a price) from the daily usage, which outlives the journal's
 *   lines whatever their retention;
 * - the spend from the month's money, the figure the budget itself is decided on;
 * - the budget and its policy from the settings as they are now;
 * - the pace from Pace: the projected total, and the date the budget runs out at that pace.
 * A budget of 0 reads as used up.
 */
class MonthSummary implements MonthSummaryInterface
{
    /**
     * @param UsageDayReaderInterface $usage
     * @param SpendStoreInterface $spend
     * @param BudgetSettingsInterface $budget
     * @param MonthCalendar $months
     * @param UtcCalendar $calendar
     * @param ClockInterface $clock
     * @param Pace $pace
     * @param UsageFiguresFactoryInterface $figures
     */
    public function __construct(
        private readonly UsageDayReaderInterface $usage,
        private readonly SpendStoreInterface $spend,
        private readonly BudgetSettingsInterface $budget,
        private readonly MonthCalendar $months,
        private readonly UtcCalendar $calendar,
        private readonly ClockInterface $clock,
        private readonly Pace $pace,
        private readonly UsageFiguresFactoryInterface $figures
    ) {
    }

    /**
     * @inheritDoc
     */
    public function forMonth(string $month): MonthFigures
    {
        $start = $this->months->firstInstantOf($month);
        $end = $this->months->firstInstantAfter($month);
        $totals = $this->usage->totals($this->calendar->day($start), $this->calendar->day($end - 1));
        $spent = $this->spend->spent($month);
        $budget = $this->budget->budgetNano();
        $now = $this->clock->now();
        $runsOutAt = $this->pace->runsOutAt($spent, $budget, $start, $end, $now);

        return $this->figures->monthFigures(
            $month,
            $totals['calls'],
            $totals['failed'],
            $totals['input_tokens'],
            $totals['output_tokens'],
            $totals['unpriced'],
            $spent,
            $this->budget->atLimit(),
            $this->calendar->dateTime($end),
            $this->pace->projectedNano($spent, $start, $end, $now),
            $budget,
            $this->shareUsed($spent, $budget),
            $runsOutAt === null ? null : $this->calendar->day($runsOutAt)
        );
    }

    /**
     * How much of the budget is spent; null without a budget, all of it for a budget of 0
     *
     * @param int $spent
     * @param int|null $budget
     * @return float|null
     */
    private function shareUsed(int $spent, ?int $budget): ?float
    {
        if ($budget === null) {
            return null;
        }

        return $budget > 0 ? $spent / $budget : 1.0;
    }
}
