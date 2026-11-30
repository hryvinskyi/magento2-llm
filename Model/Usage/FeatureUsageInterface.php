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
 * What each registered feature counted in a UTC month, for the admin's usage page
 */
interface FeatureUsageInterface
{
    /**
     * One line per registered feature, in the order they are registered; a feature without calls has zeros
     *
     * @param string $month `YYYY-MM`
     * @return list<FeatureFigures>
     * @throws InvalidRequestException when the month is not one
     * @throws LocalizedException when the stored figures cannot be reached
     */
    public function forMonth(string $month): array;
}
