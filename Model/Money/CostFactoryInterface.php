<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Money;

use Hryvinskyi\Llm\Api\Data\PriceSource;
use Hryvinskyi\Llm\Api\Exception\InvalidRequestException;

/**
 * Creates the cost of a call
 */
interface CostFactoryInterface
{
    /**
     * The cost of a call that had a price
     *
     * @param int $nano billionths of a US dollar, 0 or more
     * @param PriceSource $source
     * @param bool $estimated
     * @return CostInterface
     * @throws InvalidRequestException when the amount is negative
     */
    public function priced(int $nano, PriceSource $source, bool $estimated = false): CostInterface;

    /**
     * The cost of a call that had no price: unknown
     *
     * @return CostInterface
     */
    public function unpriced(): CostInterface;
}
