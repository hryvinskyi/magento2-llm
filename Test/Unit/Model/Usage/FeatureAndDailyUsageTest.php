<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Test\Unit\Model\Usage;

use Hryvinskyi\Llm\Model\Clock\UtcCalendar;
use Hryvinskyi\Llm\Model\Feature\Feature;
use Hryvinskyi\Llm\Model\Feature\FeatureRegistry;
use Hryvinskyi\Llm\Model\Money\MonthCalendar;
use Hryvinskyi\Llm\Model\Usage\DailyUsage;
use Hryvinskyi\Llm\Model\Usage\DayFigures;
use Hryvinskyi\Llm\Model\Usage\FeatureFigures;
use Hryvinskyi\Llm\Model\Usage\FeatureUsage;
use Hryvinskyi\Llm\Test\Unit\Fake\Clock;
use Hryvinskyi\Llm\Test\Unit\Fake\UsageDays;
use Hryvinskyi\Llm\Test\Unit\Fake\UsageFigures;
use PHPUnit\Framework\TestCase;

/**
 * A month by feature and by day, from the daily usage. The clock reads 3 November 2026, 10:00 UTC.
 */
class FeatureAndDailyUsageTest extends TestCase
{
    private const NOW = 1793700000;

    /**
     * @var UsageDays
     */
    private UsageDays $usage;

    protected function setUp(): void
    {
        $this->usage = new UsageDays();
        $this->usage->add('2026-11-01', 'test_feature', false, 300, 50, 400, false);
        $this->usage->add('2026-11-01', 'test_feature', true, 200, 0, 100, true);
        $this->usage->add('2026-11-03', 'test_feature', false, 10, 5, null, false);
        $this->usage->add('2026-11-03', 'test_removed', false, 1, 1, 7, false);
        $this->usage->add('2026-10-31', 'test_quiet', false, 1, 1, 1, false);
    }

    public function testEveryRegisteredFeatureIsListedInItsOrderAQuietOneWithZeros(): void
    {
        $lines = $this->featureUsage()->forMonth('2026-11');

        self::assertSame(['test_feature', 'test_quiet'], array_map(
            static fn (FeatureFigures $line): string => $line->getFeatureKey(),
            $lines
        ));
        self::assertSame('Test feature', $lines[0]->getLabel());
        self::assertSame(3, $lines[0]->getCalls());
        self::assertSame(1, $lines[0]->getFailed());
        self::assertSame(510, $lines[0]->getInputTokens());
        self::assertSame(55, $lines[0]->getOutputTokens());
        self::assertSame(500, $lines[0]->getCostNano());
        self::assertSame(1, $lines[0]->getUnpriced());
        self::assertSame(
            [0, 0, 0, 0, 0, 0],
            [
                $lines[1]->getCalls(),
                $lines[1]->getFailed(),
                $lines[1]->getInputTokens(),
                $lines[1]->getOutputTokens(),
                $lines[1]->getCostNano(),
                $lines[1]->getUnpriced(),
            ],
            'A call of October does not count in November.'
        );
    }

    public function testEveryDayUpToTodayIsListedADayWithoutCallsWithZeros(): void
    {
        $days = $this->dailyUsage()->forMonth('2026-11');

        self::assertSame(
            [['2026-11-01', 2, 500], ['2026-11-02', 0, 0], ['2026-11-03', 2, 7]],
            array_map(
                static fn (DayFigures $day): array => [$day->getDay(), $day->getCalls(), $day->getCostNano()],
                $days
            )
        );
    }

    public function testAMonthThatIsOverListsEveryDayAndOneNotStartedNone(): void
    {
        $october = $this->dailyUsage()->forMonth('2026-10');

        self::assertCount(31, $october);
        self::assertSame('2026-10-31', $october[30]->getDay());
        self::assertSame(1, $october[30]->getCalls());
        self::assertSame([], $this->dailyUsage()->forMonth('2026-12'));
    }

    private function featureUsage(): FeatureUsage
    {
        $registry = new FeatureRegistry([
            'test_feature' => new Feature('test_feature', 'Test feature', 'writing', 'Test_Module', 'A text.'),
            'test_quiet' => new Feature('test_quiet', 'Test quiet', 'decision', 'Test_Module', 'A text.'),
        ]);

        return new FeatureUsage(
            $registry,
            $this->usage,
            new MonthCalendar(new Clock(self::NOW)),
            new UtcCalendar(),
            new UsageFigures()
        );
    }

    private function dailyUsage(): DailyUsage
    {
        $clock = new Clock(self::NOW);

        return new DailyUsage($this->usage, new MonthCalendar($clock), new UtcCalendar(), $clock, new UsageFigures());
    }
}
