<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Test\Unit\Model\Budget;

use Hryvinskyi\Llm\Api\Exception\InvalidRequestException;
use Hryvinskyi\Llm\Model\Budget\Budget;
use Hryvinskyi\Llm\Model\Clock\UtcCalendar;
use Hryvinskyi\Llm\Test\Unit\AssertsRefusal;
use Hryvinskyi\Llm\Test\Unit\Fake\BudgetStore;
use Hryvinskyi\Llm\Test\Unit\Fake\Clock;
use PHPUnit\Framework\TestCase;

/**
 * The daily limit is counted per feature and UTC day, reserved through the store's conditional update
 */
class BudgetTest extends TestCase
{
    use AssertsRefusal;

    /**
     * 2026-01-01 00:00:00 UTC
     */
    private const MIDNIGHT = 1767225600;

    /**
     * @var BudgetStore
     */
    private BudgetStore $store;
    /**
     * @var Clock
     */
    private Clock $clock;

    protected function setUp(): void
    {
        $this->store = new BudgetStore();
        $this->clock = new Clock(self::MIDNIGHT);
    }

    public function testTheDayIsTheUtcDateWhateverPhpsTimeZone(): void
    {
        $zone = date_default_timezone_get();
        date_default_timezone_set('Pacific/Kiritimati');
        try {
            $this->clock->now = self::MIDNIGHT - 1;
            $this->budget()->reserve('test_feature', 5);
            $this->clock->now = self::MIDNIGHT;
            $this->budget()->reserve('test_feature', 5);
        } finally {
            date_default_timezone_set($zone);
        }

        self::assertSame(['2025-12-31' => 1, '2026-01-01' => 1], $this->store->rows['test_feature']);
    }

    public function testANewDayStartsANewCountAndLeavesTheOldOne(): void
    {
        $this->clock->now = self::MIDNIGHT - 60;
        $this->budget()->reserve('test_feature', 1);
        self::assertFalse($this->budget()->reserve('test_feature', 1));

        $this->clock->now = self::MIDNIGHT + 60;

        self::assertTrue($this->budget()->reserve('test_feature', 1));
        self::assertSame(1, $this->store->rows['test_feature']['2025-12-31']);
        self::assertSame(1, $this->budget()->usedToday('test_feature'));
    }

    public function testAReserveOpensTheDayAndThenAsksForOneConditionalCount(): void
    {
        $this->budget()->reserve('test_feature', 3);

        self::assertSame(
            ['openDay test_feature 2026-01-01', 'takeOne test_feature 2026-01-01 3'],
            $this->store->calls
        );
    }

    public function testALimitOfThreeGivesThreeAttempts(): void
    {
        $budget = $this->budget();

        $answers = array_map(static fn (): bool => $budget->reserve('test_feature', 3), range(1, 5));

        self::assertSame([true, true, true, false, false], $answers);
        self::assertSame(3, $budget->usedToday('test_feature'));
    }

    public function testALimitOfZeroAlwaysReservesAndStillCounts(): void
    {
        $budget = $this->budget();

        $answers = array_map(static fn (): bool => $budget->reserve('test_feature', 0), range(1, 4));

        self::assertSame([true, true, true, true], $answers);
        self::assertSame(4, $budget->usedToday('test_feature'));
    }

    public function testAddNeverRefusesAndTheNextReserveSeesIt(): void
    {
        $budget = $this->budget();
        $budget->reserve('test_feature', 3);

        $budget->add('test_feature', 4);

        self::assertSame(5, $budget->usedToday('test_feature'));
        self::assertFalse($budget->reserve('test_feature', 3));
    }

    public function testAddOnANewDayOpensIt(): void
    {
        $this->budget()->add('test_feature', 2);

        self::assertSame(2, $this->budget()->usedToday('test_feature'));
    }

    public function testAddingNothingWritesNothing(): void
    {
        $this->budget()->add('test_feature', 0);
        $this->budget()->add('test_feature', -2);

        self::assertSame([], $this->store->calls);
    }

    public function testFeaturesAreCountedApart(): void
    {
        $budget = $this->budget();
        $budget->reserve('test_feature', 1);

        self::assertTrue($budget->reserve('test_other', 1));
        self::assertSame(0, $budget->usedToday('test_unused'));
    }

    public function testANegativeLimitIsAProgrammingError(): void
    {
        self::assertRequestRefused(
            InvalidRequestException::REASON_DAILY_LIMIT,
            fn () => $this->budget()->reserve('test_feature', -1)
        );
        self::assertSame([], $this->store->calls);
    }

    private function budget(): Budget
    {
        return new Budget($this->store, $this->clock, new UtcCalendar());
    }
}
