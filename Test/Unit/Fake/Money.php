<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Test\Unit\Fake;

use Hryvinskyi\Llm\Model\Clock\ClockInterface;
use Hryvinskyi\Llm\Model\Clock\UtcCalendar;
use Hryvinskyi\Llm\Model\Money\BudgetNotices;
use Hryvinskyi\Llm\Model\Money\CallCost;
use Hryvinskyi\Llm\Model\Money\CallSpending;
use Hryvinskyi\Llm\Model\Money\MonthCalendar;
use Hryvinskyi\Llm\Model\Money\MonthlyBudget;
use Hryvinskyi\Llm\Model\Money\TokenEstimate;
use Hryvinskyi\Llm\Model\Settings\CallLimitsInterface;

/**
 * The real money step over fakes of its ports: the prices, the budget's settings, the stored money and the admin
 * notifier. Nothing is priced and no budget is set unless the test says so.
 */
class Money
{
    /**
     * @var ModelPrices
     */
    public ModelPrices $prices;

    /**
     * @var BudgetSettings
     */
    public BudgetSettings $settings;

    /**
     * @var SpendStore
     */
    public SpendStore $store;

    /**
     * @var Notifier
     */
    public Notifier $notifier;

    /**
     * @param ClockInterface $clock
     * @param CallLimitsInterface $limits
     */
    public function __construct(
        private readonly ClockInterface $clock,
        private readonly CallLimitsInterface $limits
    ) {
        $this->prices = new ModelPrices();
        $this->settings = new BudgetSettings();
        $this->store = new SpendStore();
        $this->notifier = new Notifier();
    }

    /**
     * The money step over the fakes
     *
     * @return CallSpending
     */
    public function spending(): CallSpending
    {
        $months = new MonthCalendar($this->clock);

        return new CallSpending(
            $this->prices,
            $this->settings,
            new MonthlyBudget($this->store, $this->clock, new UtcCalendar(), $months, $this->limits),
            $months,
            new TokenEstimate(),
            new CallCost(new CostFactory()),
            new BudgetNotices($this->store, $this->notifier, $months, $this->clock, new UtcCalendar()),
            new SpendTicketFactory()
        );
    }
}
