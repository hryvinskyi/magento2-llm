<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Test\Unit\Model\Money;

use Hryvinskyi\Llm\Api\Exception\InvalidRequestException;
use Hryvinskyi\Llm\Model\Clock\UtcCalendar;
use Hryvinskyi\Llm\Model\Money\MonthCalendar;
use Hryvinskyi\Llm\Model\Money\MonthlyBudget;
use Hryvinskyi\Llm\Test\Unit\AssertsRefusal;
use Hryvinskyi\Llm\Test\Unit\Fake\CallLimits;
use Hryvinskyi\Llm\Test\Unit\Fake\Clock;
use Hryvinskyi\Llm\Test\Unit\Fake\SpendStore;
use PHPUnit\Framework\TestCase;

/**
 * The month's money budget reserves before a call, settles with the actual cost after, and lets an expired
 * reservation go
 */
class MonthlyBudgetTest extends TestCase
{
    use AssertsRefusal;

    /**
     * 2026-11-14 12:00:00 UTC
     */
    private const NOW = 1794657600;
    private const MONTH = '2026-11';
    private const TIMEOUT = 20;

    /**
     * @var SpendStore
     */
    private SpendStore $store;

    /**
     * @var Clock
     */
    private Clock $clock;

    protected function setUp(): void
    {
        $this->store = new SpendStore();
        $this->clock = new Clock(self::NOW);
    }

    public function testAReservationExpiresAfterTwoTwentySecondTimeoutsAndThirtySeconds(): void
    {
        self::assertNotNull($this->budget()->reserve(self::MONTH, 100, 1000));

        self::assertSame(
            [
                'month' => self::MONTH,
                'amount' => 100,
                'budget' => 1000,
                'now' => '2026-11-14 12:00:00',
                'expiresAt' => '2026-11-14 12:01:10',
            ],
            $this->store->reserveCalls[0]
        );
    }

    public function testAReservationThatFitsExactlyIsTakenAndOneCentMoreIsRefused(): void
    {
        $this->store->spent[self::MONTH] = 600;
        $budget = $this->budget();
        self::assertNotNull($budget->reserve(self::MONTH, 300, 1000));

        self::assertNull($budget->reserve(self::MONTH, 101, 1000));
        self::assertNotNull($budget->reserve(self::MONTH, 100, 1000));
        self::assertSame(400, $budget->reservedThisMonth());
    }

    public function testAnExpiredReservationNoLongerCounts(): void
    {
        $budget = $this->budget();
        self::assertNotNull($budget->reserve(self::MONTH, 1000, 1000));
        self::assertNull($budget->reserve(self::MONTH, 1, 1000));

        $this->clock->now = self::NOW + 70;

        self::assertSame(0, $budget->reservedThisMonth());
        self::assertNotNull($budget->reserve(self::MONTH, 1000, 1000));
    }

    public function testSettlingReplacesTheReservationWithTheActualCost(): void
    {
        $budget = $this->budget();
        $reservation = $budget->reserve(self::MONTH, 500, 1000);

        self::assertSame(120, $budget->settle($reservation, self::MONTH, 120));
        self::assertSame(0, $budget->reservedThisMonth());
        self::assertSame(120, $budget->spentThisMonth());
    }

    public function testAnActualCostAboveItsReservationMayPassTheBudget(): void
    {
        $budget = $this->budget();
        $reservation = $budget->reserve(self::MONTH, 1000, 1000);

        self::assertSame(1300, $budget->settle($reservation, self::MONTH, 1300));
        self::assertNull($budget->reserve(self::MONTH, 0, 1000));
    }

    public function testACallThatReservedNothingIsAddedAllTheSame(): void
    {
        self::assertSame(42, $this->budget()->settle(null, self::MONTH, 42));
        self::assertSame([['id' => null, 'month' => self::MONTH, 'cost' => 42]], $this->store->settleCalls);
    }

    public function testAReleasedReservationIsGoneAndAddsNothing(): void
    {
        $budget = $this->budget();
        $reservation = $budget->reserve(self::MONTH, 700, 1000);
        self::assertNotNull($reservation);

        $budget->release($reservation);

        self::assertSame(0, $budget->reservedThisMonth());
        self::assertSame(0, $budget->spentThisMonth());
    }

    public function testTheMonthIsTheClocksUtcMonth(): void
    {
        $this->store->spent['2026-12'] = 9;
        $this->clock->now = 1796083200;

        self::assertSame(9, $this->budget()->spentThisMonth());
    }

    public function testANegativeAmountIsRefused(): void
    {
        $budget = $this->budget();

        self::assertRequestRefused(
            InvalidRequestException::REASON_AMOUNT,
            static fn () => $budget->reserve(self::MONTH, -1, 1000)
        );
        self::assertRequestRefused(
            InvalidRequestException::REASON_AMOUNT,
            static fn () => $budget->reserve(self::MONTH, 1, -1)
        );
        self::assertRequestRefused(
            InvalidRequestException::REASON_AMOUNT,
            static fn () => $budget->settle(null, self::MONTH, -1)
        );
        self::assertSame([], $this->store->reserveCalls);
    }

    public function testAMonthOutsideTheGrammarIsRefused(): void
    {
        $budget = $this->budget();

        self::assertRequestRefused(
            InvalidRequestException::REASON_MONTH,
            static fn () => $budget->reserve('2026-13', 1, 1000)
        );
        self::assertRequestRefused(
            InvalidRequestException::REASON_MONTH,
            static fn () => $budget->settle(null, 'November', 1)
        );
    }

    private function budget(): MonthlyBudget
    {
        return new MonthlyBudget(
            $this->store,
            $this->clock,
            new UtcCalendar(),
            new MonthCalendar($this->clock),
            new CallLimits(self::TIMEOUT)
        );
    }
}
