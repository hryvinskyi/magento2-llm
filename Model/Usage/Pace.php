<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Usage;

/**
 * Where a month's spending is heading at the pace so far: pure arithmetic on moments, no clock and no store.
 *
 * The pace is the spend divided by the time the month has run. The projected total is that pace over the whole
 * month; the run-out moment is when that pace reaches the budget. Floats carry the arithmetic, since a spend in
 * billionths of a dollar times a month in seconds passes the range of an integer.
 */
class Pace
{
    /**
     * What the month will have cost at the pace so far
     *
     * The spend itself once the month is over, and before it starts.
     *
     * @param int $spentNano 0 or more
     * @param int $monthStart the month's first instant, seconds since the Unix epoch
     * @param int $monthEnd the next month's first instant
     * @param int $now
     * @return int
     */
    public function projectedNano(int $spentNano, int $monthStart, int $monthEnd, int $now): int
    {
        $elapsed = $now - $monthStart;
        if ($now >= $monthEnd || $elapsed <= 0) {
            return $spentNano;
        }

        return (int) round($spentNano / $elapsed * ($monthEnd - $monthStart));
    }

    /**
     * The moment the budget runs out at the pace so far; null when it does not within the month
     *
     * Null too without a budget, when nothing was spent, and when the month is not running. A budget already used
     * up ran out now.
     *
     * @param int $spentNano 0 or more
     * @param int|null $budgetNano
     * @param int $monthStart
     * @param int $monthEnd
     * @param int $now
     * @return int|null seconds since the Unix epoch
     */
    public function runsOutAt(int $spentNano, ?int $budgetNano, int $monthStart, int $monthEnd, int $now): ?int
    {
        $elapsed = $now - $monthStart;
        if ($budgetNano === null || $spentNano <= 0 || $now >= $monthEnd || $elapsed <= 0) {
            return null;
        }
        if ($spentNano >= $budgetNano) {
            return $now;
        }
        $at = $monthStart + (int) ceil($elapsed / $spentNano * $budgetNano);

        return $at < $monthEnd ? $at : null;
    }
}
