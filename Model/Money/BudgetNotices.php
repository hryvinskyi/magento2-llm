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
use Hryvinskyi\Llm\Model\Clock\UtcCalendar;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Notification\NotifierInterface;
use Magento\Framework\Phrase;

/**
 * Tells the admin about the month's money budget through the admin notifications, each notice at most once a month:
 * - at 80 % of the budget, when the warning is switched on;
 * - when the budget is used up, always: under pause the features are paused until the first day of the next month
 *   (UTC), under warn requests continue.
 * A month that passes 80 % and its whole budget at once gets only the second notice, and the first is not sent later
 * that month. Each notice is claimed on the month's row before it is sent, by one conditional update, so of two
 * processes that reach the same mark only one sends it. The notices are major, so they show in the admin's message
 * bar as well as in the inbox.
 */
class BudgetNotices
{
    /**
     * @param SpendNoticeStoreInterface $store
     * @param NotifierInterface $notifier
     * @param MonthCalendar $months
     * @param ClockInterface $clock
     * @param UtcCalendar $calendar
     */
    public function __construct(
        private readonly SpendNoticeStoreInterface $store,
        private readonly NotifierInterface $notifier,
        private readonly MonthCalendar $months,
        private readonly ClockInterface $clock,
        private readonly UtcCalendar $calendar
    ) {
    }

    /**
     * Send the notice the month's spend calls for, if it was not sent yet this month
     *
     * @param string $month `YYYY-MM`
     * @param int $spentNano the month's spend after a call
     * @param int $budgetNano the month's budget
     * @param AtLimitPolicy $policy
     * @param bool $warnsAt80
     * @return void
     * @throws InvalidRequestException when the month is not one
     * @throws LocalizedException when the stored money cannot be reached or the notice cannot be written
     */
    public function afterSpend(
        string $month,
        int $spentNano,
        int $budgetNano,
        AtLimitPolicy $policy,
        bool $warnsAt80
    ): void {
        if ($spentNano >= $budgetNano) {
            $this->budgetUsedUp($month, $policy);

            return;
        }
        if ($warnsAt80 && $this->reachesEightyPercent($spentNano, $budgetNano)) {
            $this->warn($month);
        }
    }

    /**
     * Send the notice that the month's budget is used up, if it was not sent yet this month
     *
     * Under pause this is also what a refused reservation calls: a refused call is the moment the features pause,
     * although the spend itself stays below the budget.
     *
     * @param string $month `YYYY-MM`
     * @param AtLimitPolicy $policy
     * @return void
     * @throws InvalidRequestException when the month is not one
     * @throws LocalizedException when the stored money cannot be reached or the notice cannot be written
     */
    public function budgetUsedUp(string $month, AtLimitPolicy $policy): void
    {
        $restarts = $this->months->firstDayAfter($month);
        $at = $this->now();
        $this->store->claimWarning($month, $at);
        if (!$this->store->claimReached($month, $at)) {
            return;
        }
        $this->notifier->addMajor(
            (string) __("This month's AI budget is used up"),
            (string) $this->usedUpSentences($restarts)[$policy->value]
        );
    }

    /**
     * Send the 80 % notice, if it was not sent yet this month
     *
     * @param string $month
     * @return void
     * @throws InvalidRequestException
     * @throws LocalizedException
     */
    private function warn(string $month): void
    {
        $restarts = $this->months->firstDayAfter($month);
        if (!$this->store->claimWarning($month, $this->now())) {
            return;
        }
        $this->notifier->addMajor(
            (string) __("80% of this month's AI budget is used"),
            (string) __('The budget starts again on %1 (UTC).', $restarts)
        );
    }

    /**
     * Whether a spend is at least 80 % of a budget, in integers that cannot overflow: budget − ⌊budget / 5⌋ is
     * ⌈4 × budget / 5⌉
     *
     * @param int $spentNano
     * @param int $budgetNano
     * @return bool
     */
    private function reachesEightyPercent(int $spentNano, int $budgetNano): bool
    {
        return $spentNano >= $budgetNano - intdiv($budgetNano, 5);
    }

    /**
     * What the used-up notice says, by policy
     *
     * @param string $restarts `YYYY-MM-DD`
     * @return array<string, Phrase>
     */
    private function usedUpSentences(string $restarts): array
    {
        return [
            AtLimitPolicy::Pause->value => __('AI features are paused until %1 (UTC).', $restarts),
            AtLimitPolicy::Warn->value => __("This month's AI budget is used up; requests continue."),
        ];
    }

    /**
     * The clock's moment as the store keeps it
     *
     * @return string
     */
    private function now(): string
    {
        return $this->calendar->dateTime($this->clock->now());
    }
}
