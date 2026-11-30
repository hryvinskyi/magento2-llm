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
 * What a UTC month counted and spent, against its budget, for the admin's usage page
 */
interface MonthSummaryInterface
{
    /**
     * The month's figures
     *
     * @param string $month `YYYY-MM`
     * @return MonthFigures
     * @throws InvalidRequestException when the month is not one
     * @throws LocalizedException when the stored figures cannot be reached
     */
    public function forMonth(string $month): MonthFigures;
}
