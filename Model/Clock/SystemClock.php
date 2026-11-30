<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Clock;

/**
 * The clock of the machine PHP runs on
 */
class SystemClock implements ClockInterface
{
    /**
     * @inheritDoc
     */
    public function now(): int
    {
        return time();
    }

    /**
     * @inheritDoc
     *
     * The system's high-resolution timer. Where PHP cannot hand it over as an integer (a 32-bit build answers
     * with a float), the float is used.
     */
    public function monotonicMs(): int
    {
        $nanoseconds = hrtime(true);

        return is_int($nanoseconds) ? intdiv($nanoseconds, 1000000) : (int) floor($nanoseconds / 1000000);
    }
}
