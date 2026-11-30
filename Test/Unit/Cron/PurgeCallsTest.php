<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Test\Unit\Cron;

use Hryvinskyi\Llm\Cron\PurgeCalls;
use Hryvinskyi\Llm\Model\Clock\UtcCalendar;
use Hryvinskyi\Llm\Model\Journal\Purger;
use Hryvinskyi\Llm\Model\Money\MonthCalendar;
use Hryvinskyi\Llm\Test\Unit\Fake\BudgetStore;
use Hryvinskyi\Llm\Test\Unit\Fake\CallRetention;
use Hryvinskyi\Llm\Test\Unit\Fake\Clock;
use Hryvinskyi\Llm\Test\Unit\Fake\JournalSettings;
use Hryvinskyi\Llm\Test\Unit\Fake\Logger;
use Hryvinskyi\Llm\Test\Unit\Fake\SpendStore;
use Hryvinskyi\Llm\Test\Unit\Fake\UsageDays;
use PHPUnit\Framework\TestCase;

/**
 * The daily job runs the purge and says what it did only when it did something
 */
class PurgeCallsTest extends TestCase
{
    public function testWhatThePurgeTouchedIsLogged(): void
    {
        $logger = new Logger();

        (new PurgeCalls($this->purger(new CallRetention(4, 2)), $logger))->execute();

        self::assertCount(1, $logger->lines);
        self::assertStringContainsString(
            '4 texts emptied, 2 lines, 0 daily counts, 0 expired money reservations, 0 months of spend and 0 rows'
            . ' of daily usage deleted',
            $logger->lines[0]
        );
    }

    public function testARunThatTouchedNothingIsSilent(): void
    {
        $logger = new Logger();

        (new PurgeCalls($this->purger(new CallRetention()), $logger))->execute();

        self::assertSame([], $logger->lines);
    }

    private function purger(CallRetention $calls): Purger
    {
        $clock = new Clock();

        return new Purger(
            $calls,
            new BudgetStore(),
            new JournalSettings(),
            $clock,
            new UtcCalendar(),
            new SpendStore(),
            new MonthCalendar($clock),
            new UsageDays()
        );
    }
}
