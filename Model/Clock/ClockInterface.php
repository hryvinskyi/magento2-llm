<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Clock;

/**
 * The time this module counts days and ages by.
 *
 * Every day the module counts (a feature's daily limit) and every age it compares (how long journal lines and kept
 * texts stay) is derived from this moment in UTC, never from the time zone of PHP or of the database server.
 *
 * How long something took (a call to a model) is measured with the monotonic reading instead: it never jumps
 * when the system time is set, so two readings always differ by the time that passed between them.
 */
interface ClockInterface
{
    /**
     * Seconds since the Unix epoch
     *
     * @return int
     */
    public function now(): int;

    /**
     * Milliseconds since an arbitrary fixed point, never going back
     *
     * Only the difference of two readings means anything.
     *
     * @return int
     */
    public function monotonicMs(): int;
}
