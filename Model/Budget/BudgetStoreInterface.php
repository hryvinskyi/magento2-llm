<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Budget;

use Magento\Framework\Exception\LocalizedException;

/**
 * The stored count of attempts, one row per feature and UTC day.
 *
 * Every method is one statement that runs as it is called: nothing reads a count to decide what to write.
 */
interface BudgetStoreInterface
{
    /**
     * Make sure the day's row exists, with no attempt when it is new; a row that exists is left as it is
     *
     * Two processes opening the same new day at once both succeed: the key of the row admits one, and the other
     * finds it there.
     *
     * @param string $featureKey
     * @param string $day UTC date, `YYYY-MM-DD`
     * @return void
     * @throws LocalizedException when the table cannot be reached
     */
    public function openDay(string $featureKey, string $day): void;

    /**
     * Count one attempt on the day's row when fewer than the limit are counted; whether it was counted
     *
     * The check and the count are one conditional update, so the database decides which of two processes takes
     * the last attempt. The day must be open.
     *
     * @param string $featureKey
     * @param string $day UTC date, `YYYY-MM-DD`
     * @param int $dailyLimit 1 or more
     * @return bool
     * @throws LocalizedException when the table cannot be reached
     */
    public function takeOne(string $featureKey, string $day, int $dailyLimit): bool;

    /**
     * Count attempts on the day's row whatever the limit. The day must be open
     *
     * @param string $featureKey
     * @param string $day UTC date, `YYYY-MM-DD`
     * @param int $attempts 1 or more
     * @return void
     * @throws LocalizedException when the table cannot be reached
     */
    public function count(string $featureKey, string $day, int $attempts): void;

    /**
     * Attempts counted on the day; 0 when the day has no row
     *
     * @param string $featureKey
     * @param string $day UTC date, `YYYY-MM-DD`
     * @return int
     * @throws LocalizedException when the table cannot be reached
     */
    public function attempts(string $featureKey, string $day): int;
}
