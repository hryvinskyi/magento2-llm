<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Journal;

use Magento\Framework\Exception\LocalizedException;

/**
 * Takes kept texts and old lines out of the journal, a bounded number of rows at a time
 */
interface CallRetentionInterface
{
    /**
     * Empty both texts of at most a number of lines written before a moment that still hold one; how many
     *
     * @param string $before UTC date and time, `YYYY-MM-DD HH:MM:SS`
     * @param int $limit 1 or more
     * @return int
     * @throws LocalizedException when the table cannot be reached
     */
    public function clearTextsBefore(string $before, int $limit): int;

    /**
     * Delete at most a number of lines written before a moment; how many
     *
     * @param string $before UTC date and time, `YYYY-MM-DD HH:MM:SS`
     * @param int $limit 1 or more
     * @return int
     * @throws LocalizedException when the table cannot be reached
     */
    public function deleteBefore(string $before, int $limit): int;
}
