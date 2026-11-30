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
 * Which of the month's budget notices were sent: each is claimed once per month, by one process.
 *
 * A claim is one conditional update that marks the month's row only when it is not marked yet, so of two processes
 * claiming at once exactly one is told it won. The month's row is made sure to exist first.
 */
interface SpendNoticeStoreInterface
{
    /**
     * Mark the month as warned at 80 % of its budget; whether this call marked it
     *
     * @param string $month `YYYY-MM`
     * @param string $at UTC `YYYY-MM-DD HH:MM:SS`
     * @return bool
     * @throws LocalizedException when the table cannot be reached
     */
    public function claimWarning(string $month, string $at): bool;

    /**
     * Mark the month as having used up its budget; whether this call marked it
     *
     * @param string $month `YYYY-MM`
     * @param string $at UTC `YYYY-MM-DD HH:MM:SS`
     * @return bool
     * @throws LocalizedException when the table cannot be reached
     */
    public function claimReached(string $month, string $at): bool;
}
