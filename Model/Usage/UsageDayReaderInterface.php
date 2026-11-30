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
 * Sums of the daily usage over a range of UTC days, both ends included
 *
 * @phpstan-type UsageTotals array{
 *     calls: int,
 *     failed: int,
 *     input_tokens: int,
 *     output_tokens: int,
 *     cost_nano: int,
 *     unpriced: int,
 *     estimated: int
 * }
 */
interface UsageDayReaderInterface
{
    /**
     * Everything counted in the range, for one feature or all of them; zeros when nothing was
     *
     * @param string $fromDay UTC date, `YYYY-MM-DD`
     * @param string $toDay UTC date, `YYYY-MM-DD`
     * @param string $featureKey empty for every feature
     * @return UsageTotals
     * @throws LocalizedException when the table cannot be reached
     */
    public function totals(string $fromDay, string $toDay, string $featureKey = ''): array;

    /**
     * What each feature counted in the range, by feature key; a feature with nothing counted is left out
     *
     * @param string $fromDay
     * @param string $toDay
     * @return array<string, UsageTotals>
     * @throws LocalizedException when the table cannot be reached
     */
    public function byFeature(string $fromDay, string $toDay): array;

    /**
     * What each day counted in the range, every feature together, by UTC date; a day with nothing is left out
     *
     * @param string $fromDay
     * @param string $toDay
     * @return array<string, UsageTotals>
     * @throws LocalizedException when the table cannot be reached
     */
    public function byDay(string $fromDay, string $toDay): array;
}
