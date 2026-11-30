<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Journal;

use Hryvinskyi\Llm\Model\Budget\BudgetRetentionInterface;
use Hryvinskyi\Llm\Model\Clock\ClockInterface;
use Hryvinskyi\Llm\Model\Clock\UtcCalendar;
use Hryvinskyi\Llm\Model\Money\MonthCalendar;
use Hryvinskyi\Llm\Model\Money\SpendRetentionInterface;
use Hryvinskyi\Llm\Model\Usage\UsageDayRetentionInterface;
use Magento\Framework\Exception\LocalizedException;

/**
 * Keeps the journal, the daily counts and the month's money within their retention, by the module's clock in UTC:
 * - empties both texts of journal lines older than the text days;
 * - deletes journal lines older than the retention days;
 * - deletes daily counts of days more than BUDGET_DAYS before today;
 * - deletes money reservations that have expired: a process that ended between reserving and settling left them,
 *   and they no longer count against any budget;
 * - deletes the spend of months more than SPEND_MONTHS before this month, so a year's spend and the same month a
 *   year ago stay to compare;
 * - deletes the daily usage of days more than USAGE_DAYS before today, so a year's figures and the same month a
 *   year ago stay to compare whatever the journal's retention.
 *
 * Each step works in batches of a bounded size, and stops after a bounded number of batches, so that a first run
 * on a large table never holds its locks for long; what is left waits for the next run. A batch that comes back
 * smaller than its size ends its step early.
 */
class Purger
{
    public const BUDGET_DAYS = 35;
    public const SPEND_MONTHS = 13;
    public const USAGE_DAYS = 400;

    /**
     * @param CallRetentionInterface $calls
     * @param BudgetRetentionInterface $budget
     * @param JournalSettingsInterface $settings
     * @param ClockInterface $clock
     * @param UtcCalendar $calendar
     * @param SpendRetentionInterface $spend
     * @param MonthCalendar $months
     * @param UsageDayRetentionInterface $usageDays
     * @param int $batchSize rows per statement
     * @param int $maxBatches statements per step and run
     */
    public function __construct(
        private readonly CallRetentionInterface $calls,
        private readonly BudgetRetentionInterface $budget,
        private readonly JournalSettingsInterface $settings,
        private readonly ClockInterface $clock,
        private readonly UtcCalendar $calendar,
        private readonly SpendRetentionInterface $spend,
        private readonly MonthCalendar $months,
        private readonly UsageDayRetentionInterface $usageDays,
        private readonly int $batchSize = 1000,
        private readonly int $maxBatches = 20
    ) {
    }

    /**
     * Run every step once; the rows each step touched, by step
     *
     * @return array{texts: int, calls: int, budget: int, reservations: int, spend: int, usage_days: int}
     * @throws LocalizedException when a table cannot be reached
     */
    public function purge(): array
    {
        $now = $this->clock->now();
        $textsBefore = $this->calendar->dateTime($this->calendar->daysBefore($now, $this->settings->textDays()));
        $callsBefore = $this->calendar->dateTime(
            $this->calendar->daysBefore($now, $this->settings->retentionDays())
        );
        $budgetBefore = $this->calendar->day($this->calendar->daysBefore($now, self::BUDGET_DAYS));
        $expiredBy = $this->calendar->dateTime($now);
        $spendBefore = $this->months->monthsBefore($this->months->monthOf($now), self::SPEND_MONTHS);
        $usageBefore = $this->calendar->day($this->calendar->daysBefore($now, self::USAGE_DAYS));

        return [
            'texts' => $this->inBatches(
                fn (int $limit): int => $this->calls->clearTextsBefore($textsBefore, $limit)
            ),
            'calls' => $this->inBatches(
                fn (int $limit): int => $this->calls->deleteBefore($callsBefore, $limit)
            ),
            'budget' => $this->inBatches(
                fn (int $limit): int => $this->budget->deleteDaysBefore($budgetBefore, $limit)
            ),
            'reservations' => $this->inBatches(
                fn (int $limit): int => $this->spend->deleteReservationsExpiredBy($expiredBy, $limit)
            ),
            'spend' => $this->inBatches(
                fn (int $limit): int => $this->spend->deleteMonthsBefore($spendBefore, $limit)
            ),
            'usage_days' => $this->inBatches(
                fn (int $limit): int => $this->usageDays->deleteDaysBefore($usageBefore, $limit)
            ),
        ];
    }

    /**
     * Run a batch until one comes back short or the bound is reached; the rows all batches touched
     *
     * @param callable $batch takes the most rows to touch, returns the rows touched
     * @phpstan-param callable(int): int $batch
     * @return int
     */
    private function inBatches(callable $batch): int
    {
        $size = max(1, $this->batchSize);
        $bound = max(1, $this->maxBatches);
        $total = 0;
        for ($run = 0; $run < $bound; $run++) {
            $touched = $batch($size);
            $total += $touched;
            if ($touched < $size) {
                break;
            }
        }

        return $total;
    }
}
