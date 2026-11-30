<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Test\Unit\Model\Usage;

use Hryvinskyi\Llm\Model\Usage\Pace;
use PHPUnit\Framework\TestCase;

/**
 * Where a month's spending is heading: November 2026 has 30 days, from 1 November 00:00 UTC to 1 December
 */
class PaceTest extends TestCase
{
    private const NOV_1 = 1793491200;
    private const DEC_1 = 1796083200;
    private const DAY = 86400;
    private const DOLLAR = 1000000000;

    public function testFourteenDaysInThreeDollarsOfFiveRunOutOnThe24th(): void
    {
        $now = self::NOV_1 + 14 * self::DAY;
        $pace = new Pace();

        self::assertSame(6428571429, $pace->projectedNano(3 * self::DOLLAR, self::NOV_1, self::DEC_1, $now));
        $runsOut = $pace->runsOutAt(3 * self::DOLLAR, 5 * self::DOLLAR, self::NOV_1, self::DEC_1, $now);
        self::assertNotNull($runsOut);
        self::assertSame('2026-11-24 08:00:00', gmdate('Y-m-d H:i:s', $runsOut));
    }

    public function testNothingSpentProjectsNothingAndNeverRunsOut(): void
    {
        $now = self::NOV_1 + 14 * self::DAY;
        $pace = new Pace();

        self::assertSame(0, $pace->projectedNano(0, self::NOV_1, self::DEC_1, $now));
        self::assertNull($pace->runsOutAt(0, 5 * self::DOLLAR, self::NOV_1, self::DEC_1, $now));
    }

    public function testABudgetAlreadyUsedUpRanOutNow(): void
    {
        $now = self::NOV_1 + 14 * self::DAY + 3600;
        $pace = new Pace();

        self::assertSame($now, $pace->runsOutAt(6 * self::DOLLAR, 5 * self::DOLLAR, self::NOV_1, self::DEC_1, $now));
        self::assertSame($now, $pace->runsOutAt(5 * self::DOLLAR, 5 * self::DOLLAR, self::NOV_1, self::DEC_1, $now));
    }

    public function testAPaceThatStaysWithinTheBudgetNeverRunsOut(): void
    {
        $now = self::NOV_1 + 15 * self::DAY;
        $pace = new Pace();

        self::assertNull($pace->runsOutAt(2 * self::DOLLAR, 5 * self::DOLLAR, self::NOV_1, self::DEC_1, $now));
        self::assertNull($pace->runsOutAt(3 * self::DOLLAR, null, self::NOV_1, self::DEC_1, $now));
    }

    public function testAMonthThatIsOverProjectsItsSpendAndRunsOutNoMore(): void
    {
        $now = self::DEC_1 + 5 * self::DAY;
        $pace = new Pace();

        self::assertSame(7 * self::DOLLAR, $pace->projectedNano(7 * self::DOLLAR, self::NOV_1, self::DEC_1, $now));
        self::assertNull($pace->runsOutAt(7 * self::DOLLAR, 5 * self::DOLLAR, self::NOV_1, self::DEC_1, $now));
    }

    public function testAMonthNotStartedProjectsItsSpend(): void
    {
        $now = self::NOV_1 - self::DAY;

        self::assertSame(0, (new Pace())->projectedNano(0, self::NOV_1, self::DEC_1, $now));
        self::assertNull((new Pace())->runsOutAt(0, 5 * self::DOLLAR, self::NOV_1, self::DEC_1, $now));
    }

    public function testASpendOfThousandsOfDollarsDoesNotOverflow(): void
    {
        $now = self::NOV_1 + self::DAY;

        self::assertSame(
            300000 * self::DOLLAR,
            (new Pace())->projectedNano(10000 * self::DOLLAR, self::NOV_1, self::DEC_1, $now)
        );
    }
}
