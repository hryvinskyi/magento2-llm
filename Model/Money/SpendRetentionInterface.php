<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Money;

use Magento\Framework\Exception\LocalizedException;

/**
 * Removes stored money that no longer matters
 */
interface SpendRetentionInterface
{
    /**
     * Delete at most a number of reservations that expired at or before a moment; how many were deleted
     *
     * An expired reservation no longer counts against any budget: it is what a process left that ended between
     * reserving and settling.
     *
     * @param string $at UTC `YYYY-MM-DD HH:MM:SS`
     * @param int $limit 1 or more
     * @return int
     * @throws LocalizedException when the table cannot be reached
     */
    public function deleteReservationsExpiredBy(string $at, int $limit): int;

    /**
     * Delete at most a number of months' spend before a month; how many were deleted
     *
     * @param string $month `YYYY-MM`; this month's row stays
     * @param int $limit 1 or more
     * @return int
     * @throws LocalizedException when the table cannot be reached
     */
    public function deleteMonthsBefore(string $month, int $limit): int;
}
