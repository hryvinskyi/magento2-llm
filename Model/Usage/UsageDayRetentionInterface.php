<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Usage;

use Magento\Framework\Exception\LocalizedException;

/**
 * Takes old days out of the daily usage, a bounded number of rows at a time
 */
interface UsageDayRetentionInterface
{
    /**
     * Delete at most a number of rows of days before a day; how many
     *
     * @param string $day UTC date, `YYYY-MM-DD`
     * @param int $limit 1 or more
     * @return int
     * @throws LocalizedException when the table cannot be reached
     */
    public function deleteDaysBefore(string $day, int $limit): int;
}
