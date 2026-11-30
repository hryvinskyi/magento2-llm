<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Test\Unit\Model\Usage;

use Hryvinskyi\Llm\Api\Exception\InvalidRequestException;
use Hryvinskyi\Llm\Model\Clock\UtcCalendar;
use Hryvinskyi\Llm\Model\Money\AtLimitPolicy;
use Hryvinskyi\Llm\Model\Money\MonthCalendar;
use Hryvinskyi\Llm\Model\Usage\MonthSummary;
use Hryvinskyi\Llm\Model\Usage\Pace;
use Hryvinskyi\Llm\Test\Unit\AssertsRefusal;
use Hryvinskyi\Llm\Test\Unit\Fake\BudgetSettings;
use Hryvinskyi\Llm\Test\Unit\Fake\Clock;
use Hryvinskyi\Llm\Test\Unit\Fake\SpendStore;
use Hryvinskyi\Llm\Test\Unit\Fake\UsageDays;
use Hryvinskyi\Llm\Test\Unit\Fake\UsageFigures;
use PHPUnit\Framework\TestCase;

/**
 * A month's figures: the counts from the daily usage, the spend from the month's money, the budget and the pace.
 * The clock reads 15 November 2026, 00:00 UTC: fourteen days of the month have run.
 */
class MonthSummaryTest extends TestCase
{
    use AssertsRefusal;

    private const NOW = 1794700800;
    private const DOLLAR = 1000000000;

    /**
     * @var UsageDays
     */
    private UsageDays $usage;
    /**
     * @var SpendStore
     */
    private SpendStore $spend;
    /**
     * @var BudgetSettings
     */
    private BudgetSettings $budget;

    protected function setUp(): void
    {
        $this->usage = new UsageDays();
        $this->spend = new SpendStore();
        $this->budget = new BudgetSettings(5 * self::DOLLAR, AtLimitPolicy::Pause);
    }

    public function testTheMonthCountsItsOwnDaysAndSpendsWhatTheBudgetCounts(): void
    {
        $this->usage->add('2026-10-31', 'test_feature', false, 1000, 1000, 5, false);
        $this->usage->add('2026-11-01', 'test_feature', false, 300, 50, 400, false);
        $this->usage->add('2026-11-14', 'test_other', true, 200, 0, 100, true);
        $this->usage->add('2026-11-30', 'test_feature', false, 10, 5, null, false);
        $this->usage->add('2026-12-01', 'test_feature', false, 1000, 1000, 5, false);
        $this->spend->spent['2026-11'] = 3 * self::DOLLAR;

        $figures = $this->summary()->forMonth('2026-11');

        self::assertSame('2026-11', $figures->getMonth());
        self::assertSame(3, $figures->getCalls());
        self::assertSame(1, $figures->getFailed());
        self::assertSame(510, $figures->getInputTokens());
        self::assertSame(55, $figures->getOutputTokens());
        self::assertSame(1, $figures->getUnpriced());
        self::assertSame(3 * self::DOLLAR, $figures->getSpentNano(), 'The spend is the budget\'s own figure.');
        self::assertSame(5 * self::DOLLAR, $figures->getBudgetNano());
        self::assertSame(AtLimitPolicy::Pause, $figures->getPolicy());
        self::assertSame(0.6, $figures->getShareUsed());
        self::assertSame('2026-12-01 00:00:00', $figures->getResetsAt());
        self::assertSame(6428571429, $figures->getProjectedNano());
        self::assertSame('2026-11-24', $figures->getRunsOutOn());
    }

    public function testWithoutABudgetThereIsNoShareAndNoRunOut(): void
    {
        $this->budget->budgetNano = null;
        $this->budget->policy = AtLimitPolicy::Warn;
        $this->spend->spent['2026-11'] = 3 * self::DOLLAR;

        $figures = $this->summary()->forMonth('2026-11');

        self::assertNull($figures->getBudgetNano());
        self::assertNull($figures->getShareUsed());
        self::assertNull($figures->getRunsOutOn());
        self::assertSame(AtLimitPolicy::Warn, $figures->getPolicy());
    }

    public function testNothingSpentProjectsNothingAndNeverRunsOut(): void
    {
        $figures = $this->summary()->forMonth('2026-11');

        self::assertSame(0, $figures->getCalls());
        self::assertSame(0, $figures->getSpentNano());
        self::assertSame(0.0, $figures->getShareUsed());
        self::assertSame(0, $figures->getProjectedNano());
        self::assertNull($figures->getRunsOutOn());
    }

    public function testABudgetUsedUpRanOutToday(): void
    {
        $this->spend->spent['2026-11'] = 6 * self::DOLLAR;

        $figures = $this->summary()->forMonth('2026-11');

        self::assertSame(1.2, $figures->getShareUsed());
        self::assertSame('2026-11-15', $figures->getRunsOutOn());
    }

    public function testABudgetOfNothingIsUsedUp(): void
    {
        $this->budget->budgetNano = 0;

        self::assertSame(1.0, $this->summary()->forMonth('2026-11')->getShareUsed());
    }

    public function testAMonthThatIsOverProjectsItsSpend(): void
    {
        $this->spend->spent['2026-10'] = 4 * self::DOLLAR;

        $figures = $this->summary()->forMonth('2026-10');

        self::assertSame(4 * self::DOLLAR, $figures->getProjectedNano());
        self::assertNull($figures->getRunsOutOn());
        self::assertSame('2026-11-01 00:00:00', $figures->getResetsAt());
    }

    public function testATextThatIsNoMonthIsRefused(): void
    {
        self::assertRequestRefused(
            InvalidRequestException::REASON_MONTH,
            fn () => $this->summary()->forMonth('2026-13')
        );
    }

    private function summary(): MonthSummary
    {
        $clock = new Clock(self::NOW);

        return new MonthSummary(
            $this->usage,
            $this->spend,
            $this->budget,
            new MonthCalendar($clock),
            new UtcCalendar(),
            $clock,
            new Pace(),
            new UsageFigures()
        );
    }
}
