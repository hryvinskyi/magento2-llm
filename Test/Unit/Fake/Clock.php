<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Test\Unit\Fake;

use Hryvinskyi\Llm\Model\Clock\ClockInterface;

/**
 * A clock that shows the moment the test sets, and a monotonic reading that moves by a set step each time it is
 * read
 */
class Clock implements ClockInterface
{
    /**
     * @param int $now seconds since the Unix epoch
     * @param int $monotonicMs the next monotonic reading
     * @param int $stepMs how far the monotonic reading moves after each read
     */
    public function __construct(
        public int $now = 1767225600,
        public int $monotonicMs = 0,
        public int $stepMs = 0
    ) {
    }

    public function now(): int
    {
        return $this->now;
    }

    public function monotonicMs(): int
    {
        $reading = $this->monotonicMs;
        $this->monotonicMs += $this->stepMs;

        return $reading;
    }
}
