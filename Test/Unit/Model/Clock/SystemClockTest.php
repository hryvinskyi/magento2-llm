<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Test\Unit\Model\Clock;

use Hryvinskyi\Llm\Model\Clock\SystemClock;
use PHPUnit\Framework\TestCase;

/**
 * The machine's clock: the moment in seconds, and a monotonic reading in milliseconds
 */
class SystemClockTest extends TestCase
{
    public function testTheMomentIsTheSystemTime(): void
    {
        $before = time();
        $now = (new SystemClock())->now();

        self::assertGreaterThanOrEqual($before, $now);
        self::assertLessThanOrEqual(time(), $now);
    }

    public function testTheMonotonicReadingNeverGoesBackAndCountsMilliseconds(): void
    {
        $clock = new SystemClock();

        $first = $clock->monotonicMs();
        usleep(20000);
        $second = $clock->monotonicMs();

        self::assertGreaterThanOrEqual(20, $second - $first);
        self::assertLessThan(5000, $second - $first);
    }
}
