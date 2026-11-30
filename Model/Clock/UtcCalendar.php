<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Clock;

/**
 * Writes a moment of the module's clock the way the module's tables store it, always in UTC.
 *
 * The UTC functions are used on purpose: neither PHP's configured time zone nor the database server's decides
 * which day a moment belongs to.
 */
class UtcCalendar
{
    public const SECONDS_PER_DAY = 86400;

    /**
     * The UTC date of a moment, `YYYY-MM-DD`
     *
     * @param int $moment seconds since the Unix epoch
     * @return string
     */
    public function day(int $moment): string
    {
        return gmdate('Y-m-d', $moment);
    }

    /**
     * The UTC date and time of a moment, `YYYY-MM-DD HH:MM:SS`
     *
     * @param int $moment seconds since the Unix epoch
     * @return string
     */
    public function dateTime(int $moment): string
    {
        return gmdate('Y-m-d H:i:s', $moment);
    }

    /**
     * The moment a number of whole days before another
     *
     * @param int $moment seconds since the Unix epoch
     * @param int $days
     * @return int
     */
    public function daysBefore(int $moment, int $days): int
    {
        return $moment - $days * self::SECONDS_PER_DAY;
    }

    /**
     * The first instant of the UTC day after the one a moment falls in: the next midnight, UTC
     *
     * @param int $moment seconds since the Unix epoch
     * @return int
     */
    public function nextDayStarts(int $moment): int
    {
        return (intdiv($moment, self::SECONDS_PER_DAY) + ($moment % self::SECONDS_PER_DAY < 0 ? 0 : 1))
            * self::SECONDS_PER_DAY;
    }
}
