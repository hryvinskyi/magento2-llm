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
 * Where the daily usage is counted: one row per UTC day and feature, kept apart from the journal so the month's
 * figures stay whole however briefly the journal keeps its lines
 */
interface UsageDayStoreInterface
{
    /**
     * Add one call to its day and feature, in one statement that creates the row or adds to it
     *
     * @param string $day UTC date, `YYYY-MM-DD`
     * @param string $featureKey
     * @param bool $failed the call was not answered
     * @param int $inputTokens
     * @param int $outputTokens
     * @param int|null $costNano billionths of a US dollar; null when the call was not priced
     * @param bool $costEstimated
     * @return void
     * @throws LocalizedException when the table cannot be reached
     */
    public function add(
        string $day,
        string $featureKey,
        bool $failed,
        int $inputTokens,
        int $outputTokens,
        ?int $costNano,
        bool $costEstimated
    ): void;
}
