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
 * Removes the counts of days that no longer matter
 */
interface BudgetRetentionInterface
{
    /**
     * Delete at most a number of rows of days before a day; how many were deleted
     *
     * @param string $day UTC date, `YYYY-MM-DD`; rows of this day stay
     * @param int $limit 1 or more
     * @return int
     * @throws LocalizedException when the table cannot be reached
     */
    public function deleteDaysBefore(string $day, int $limit): int;
}
