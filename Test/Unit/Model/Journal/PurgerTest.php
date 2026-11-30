<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Test\Unit\Model\Journal;

use Hryvinskyi\Llm\Model\Clock\UtcCalendar;
use Hryvinskyi\Llm\Model\Journal\Purger;
use Hryvinskyi\Llm\Model\Money\MonthCalendar;
use Hryvinskyi\Llm\Test\Unit\Fake\BudgetStore;
use Hryvinskyi\Llm\Test\Unit\Fake\CallRetention;
use Hryvinskyi\Llm\Test\Unit\Fake\Clock;
use Hryvinskyi\Llm\Test\Unit\Fake\JournalSettings;
use Hryvinskyi\Llm\Test\Unit\Fake\SpendStore;
use Hryvinskyi\Llm\Test\Unit\Fake\UsageDays;
use PHPUnit\Framework\TestCase;

/**
 * The purge's cut-off moments come from the module's clock in UTC, and each step stops at its batch bound
 */
class PurgerTest extends TestCase
{
    /**
     * 2026-01-01 12:30:00 UTC
     */
    private const NOW = 1767270600;

    public function testEachStepCutsAtItsOwnAge(): void
    {
        $calls = new CallRetention();
        $budget = new BudgetStore();
        $spend = new SpendStore();
        $clock = new Clock(self::NOW);

        (new Purger(
            $calls,
            $budget,
            new JournalSettings(false, 3, 30),
            $clock,
            new UtcCalendar(),
            $spend,
            new MonthCalendar($clock),
            new UsageDays()
        ))->purge();

        self::assertSame(
            ['clearTextsBefore 2025-12-29 12:30:00 1000', 'deleteBefore 2025-12-02 12:30:00 1000'],
            $calls->calls
        );
        self::assertSame(['deleteDaysBefore 2025-11-27 1000'], $budget->calls);
        self::assertSame(
            ['deleteReservationsExpiredBy 2026-01-01 12:30:00 1000', 'deleteMonthsBefore 2024-12 1000'],
            $spend->retentionCalls
        );
    }

    public function testExpiredReservationsAndSpendOlderThanThirteenMonthsAreDeleted(): void
    {
        $spend = new SpendStore();
        $spend->reservations = [
            1 => ['month' => '2026-01', 'amount' => 10, 'expiresAt' => '2026-01-01 12:30:00'],
            2 => ['month' => '2026-01', 'amount' => 20, 'expiresAt' => '2026-01-01 12:30:01'],
        ];
        $spend->spent = ['2024-11' => 1, '2024-12' => 2, '2025-12' => 3, '2026-01' => 4];

        $touched = $this->purger(new CallRetention(), new BudgetStore(), 1000, 20, $spend)->purge();

        self::assertSame(1, $touched['reservations']);
        self::assertSame(1, $touched['spend']);
        self::assertSame([2], array_keys($spend->reservations));
        self::assertSame(['2024-12', '2025-12', '2026-01'], array_keys($spend->spent));
    }

    public function testAStepStopsAtItsBatchBoundAndLeavesTheRestForTheNextRun(): void
    {
        $calls = new CallRetention(25, 7);

        $touched = $this->purger($calls, new BudgetStore(), 5, 3)->purge();

        self::assertSame(
            ['texts' => 15, 'calls' => 7, 'budget' => 0, 'reservations' => 0, 'spend' => 0, 'usage_days' => 0],
            $touched
        );
        self::assertSame(10, $calls->linesWithTexts);
        self::assertCount(3 + 2, $calls->calls);
    }

    public function testAShortBatchEndsItsStep(): void
    {
        $calls = new CallRetention(5, 0);

        $this->purger($calls, new BudgetStore(), 5, 10)->purge();

        self::assertSame(
            [
                'clearTextsBefore 2025-12-25 12:30:00 5',
                'clearTextsBefore 2025-12-25 12:30:00 5',
                'deleteBefore 2025-10-03 12:30:00 5',
            ],
            $calls->calls
        );
    }

    public function testOldDailyCountsAreDeletedAndRecentOnesKept(): void
    {
        $budget = new BudgetStore();
        $budget->rows['test_feature'] = ['2025-11-26' => 4, '2025-11-27' => 2, '2026-01-01' => 1];

        $touched = $this->purger(new CallRetention(), $budget, 1000, 20)->purge();

        self::assertSame(1, $touched['budget']);
        self::assertSame(['2025-11-27' => 2, '2026-01-01' => 1], $budget->rows['test_feature']);
    }

    public function testDailyUsageOlderThanFourHundredDaysIsDeletedAndYoungerKept(): void
    {
        $usage = new UsageDays();
        $usage->add('2024-11-26', 'test_feature', false, 1, 1, 1, false);
        $usage->add('2024-11-26', 'test_other', false, 1, 1, 1, false);
        $usage->add('2024-11-27', 'test_feature', false, 1, 1, 1, false);
        $usage->add('2026-01-01', 'test_feature', false, 1, 1, 1, false);

        $touched = $this->purger(new CallRetention(), new BudgetStore(), 1000, 20, null, $usage)->purge();

        self::assertSame(2, $touched['usage_days']);
        self::assertSame(['2024-11-27', '2026-01-01'], array_keys($usage->days));
    }

    private function purger(
        CallRetention $calls,
        BudgetStore $budget,
        int $batchSize,
        int $maxBatches,
        ?SpendStore $spend = null,
        ?UsageDays $usage = null
    ): Purger {
        $clock = new Clock(self::NOW);

        return new Purger(
            $calls,
            $budget,
            new JournalSettings(),
            $clock,
            new UtcCalendar(),
            $spend ?? new SpendStore(),
            new MonthCalendar($clock),
            $usage ?? new UsageDays(),
            $batchSize,
            $maxBatches
        );
    }
}
