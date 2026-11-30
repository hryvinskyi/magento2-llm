<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Usage;

use Hryvinskyi\Llm\Api\Exception\InvalidRequestException;
use Magento\Framework\Exception\LocalizedException;

/**
 * What each UTC day of a month counted, for the admin's cost-per-day chart
 */
interface DailyUsageInterface
{
    /**
     * One line per day from the month's first up to today, a day without calls with zeros
     *
     * Every day of a month that is over; none of a month that has not started.
     *
     * @param string $month `YYYY-MM`
     * @return list<DayFigures>
     * @throws InvalidRequestException when the month is not one
     * @throws LocalizedException when the stored figures cannot be reached
     */
    public function forMonth(string $month): array;
}
