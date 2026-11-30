<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Test\Unit\Model\Money;

use Hryvinskyi\Llm\Model\Clock\UtcCalendar;
use Hryvinskyi\Llm\Model\Money\AtLimitPolicy;
use Hryvinskyi\Llm\Model\Money\BudgetNotices;
use Hryvinskyi\Llm\Model\Money\MonthCalendar;
use Hryvinskyi\Llm\Test\Unit\Fake\Clock;
use Hryvinskyi\Llm\Test\Unit\Fake\Notifier;
use Hryvinskyi\Llm\Test\Unit\Fake\SpendStore;
use Magento\Framework\Notification\MessageInterface;
use PHPUnit\Framework\TestCase;

/**
 * The admin is told at 80 % of the month's budget when asked to be, and when the budget is used up, each once a
 * month
 */
class BudgetNoticesTest extends TestCase
{
    private const MONTH = '2026-11';
    private const BUDGET = 1000;

    /**
     * @var SpendStore
     */
    private SpendStore $store;

    /**
     * @var Notifier
     */
    private Notifier $notifier;

    protected function setUp(): void
    {
        $this->store = new SpendStore();
        $this->notifier = new Notifier();
    }

    public function testSeventyNinePercentSendsNothing(): void
    {
        $this->notices()->afterSpend(self::MONTH, 799, self::BUDGET, AtLimitPolicy::Pause, true);

        self::assertSame([], $this->notifier->notices);
    }

    public function testEightyPercentSendsTheWarningOnceAndEightyFivePercentNothingMore(): void
    {
        $notices = $this->notices();
        $notices->afterSpend(self::MONTH, 800, self::BUDGET, AtLimitPolicy::Pause, true);
        $notices->afterSpend(self::MONTH, 850, self::BUDGET, AtLimitPolicy::Pause, true);

        self::assertCount(1, $this->notifier->notices);
        self::assertSame(MessageInterface::SEVERITY_MAJOR, $this->notifier->notices[0]['severity']);
        self::assertSame("80% of this month's AI budget is used", $this->notifier->notices[0]['title']);
        self::assertSame('The budget starts again on 2026-12-01 (UTC).', $this->notifier->notices[0]['description']);
    }

    public function testEightyPercentOfABudgetThatDoesNotDivideIsRoundedUp(): void
    {
        $notices = $this->notices();
        $notices->afterSpend(self::MONTH, 5, 7, AtLimitPolicy::Pause, true);
        self::assertSame([], $this->notifier->notices);

        $notices->afterSpend(self::MONTH, 6, 7, AtLimitPolicy::Pause, true);
        self::assertCount(1, $this->notifier->notices);
    }

    public function testTheWholeBudgetUnderPauseSaysTheFeaturesArePausedUntilTheNextMonthOnce(): void
    {
        $notices = $this->notices();
        $notices->afterSpend(self::MONTH, 1000, self::BUDGET, AtLimitPolicy::Pause, true);
        $notices->afterSpend(self::MONTH, 1200, self::BUDGET, AtLimitPolicy::Pause, true);
        $notices->budgetUsedUp(self::MONTH, AtLimitPolicy::Pause);

        self::assertCount(1, $this->notifier->notices);
        self::assertSame("This month's AI budget is used up", $this->notifier->notices[0]['title']);
        self::assertSame(
            'AI features are paused until 2026-12-01 (UTC).',
            $this->notifier->notices[0]['description']
        );
    }

    public function testTheWholeBudgetUnderWarnSaysRequestsContinue(): void
    {
        $this->notices()->afterSpend('2026-12', 1000, self::BUDGET, AtLimitPolicy::Warn, true);

        self::assertCount(1, $this->notifier->notices);
        self::assertSame(
            "This month's AI budget is used up; requests continue.",
            $this->notifier->notices[0]['description']
        );
    }

    public function testPassingEightyPercentAndTheWholeBudgetAtOnceSendsOnlyTheSecondAndNotTheFirstLater(): void
    {
        $notices = $this->notices();
        $notices->afterSpend(self::MONTH, 1000, self::BUDGET, AtLimitPolicy::Pause, true);
        $notices->afterSpend(self::MONTH, 850, 2000, AtLimitPolicy::Pause, true);
        $notices->afterSpend(self::MONTH, 1700, 2000, AtLimitPolicy::Pause, true);

        self::assertCount(1, $this->notifier->notices);
        self::assertSame("This month's AI budget is used up", $this->notifier->notices[0]['title']);
    }

    public function testWithTheWarningOffEightyPercentSendsNothingButTheWholeBudgetStillDoes(): void
    {
        $notices = $this->notices();
        $notices->afterSpend(self::MONTH, 900, self::BUDGET, AtLimitPolicy::Pause, false);
        self::assertSame([], $this->notifier->notices);

        $notices->afterSpend(self::MONTH, 1000, self::BUDGET, AtLimitPolicy::Pause, false);
        self::assertSame(["This month's AI budget is used up"], $this->titles());
    }

    public function testARefusedReservationBelowTheBudgetSendsThePausedNotice(): void
    {
        $this->notices()->budgetUsedUp(self::MONTH, AtLimitPolicy::Pause);

        self::assertCount(1, $this->notifier->notices);
        self::assertSame('2026-11-14 12:00:00', $this->store->reached[self::MONTH]);
    }

    public function testEachMonthHasItsOwnNotices(): void
    {
        $notices = $this->notices();
        $notices->afterSpend('2026-11', 800, self::BUDGET, AtLimitPolicy::Pause, true);
        $notices->afterSpend('2026-12', 800, self::BUDGET, AtLimitPolicy::Pause, true);

        self::assertCount(2, $this->notifier->notices);
        self::assertSame('The budget starts again on 2027-01-01 (UTC).', $this->notifier->notices[1]['description']);
    }

    /**
     * @return list<string>
     */
    private function titles(): array
    {
        return array_column($this->notifier->notices, 'title');
    }

    private function notices(): BudgetNotices
    {
        $clock = new Clock(1794657600);

        return new BudgetNotices($this->store, $this->notifier, new MonthCalendar($clock), $clock, new UtcCalendar());
    }
}
