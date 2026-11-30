<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Price;

use Hryvinskyi\Llm\Api\Data\ModelPriceInterface;
use Hryvinskyi\Llm\Api\Data\PriceQuoteInterface;
use Hryvinskyi\Llm\Api\Data\PriceSource;
use Hryvinskyi\Llm\Api\Exception\InvalidDeclarationException;

/**
 * Creates price quotes
 */
interface PriceQuoteFactoryInterface
{
    /**
     * A price and where it comes from
     *
     * @param ModelPriceInterface $price
     * @param PriceSource $source
     * @param string $asOf the catalogue's date, `YYYY-MM-DD`; empty for a manual price
     * @return PriceQuoteInterface
     * @throws InvalidDeclarationException when the date is neither empty nor `YYYY-MM-DD`
     */
    public function create(ModelPriceInterface $price, PriceSource $source, string $asOf = ''): PriceQuoteInterface;
}
