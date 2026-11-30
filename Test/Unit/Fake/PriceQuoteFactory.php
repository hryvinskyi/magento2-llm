<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Test\Unit\Fake;

use Hryvinskyi\Llm\Api\Data\ModelPriceInterface;
use Hryvinskyi\Llm\Api\Data\PriceQuoteInterface;
use Hryvinskyi\Llm\Api\Data\PriceSource;
use Hryvinskyi\Llm\Model\Data\PriceQuote;
use Hryvinskyi\Llm\Model\Price\PriceQuoteFactoryInterface;

/**
 * Builds real price quotes without the object manager
 */
class PriceQuoteFactory implements PriceQuoteFactoryInterface
{
    public function create(ModelPriceInterface $price, PriceSource $source, string $asOf = ''): PriceQuoteInterface
    {
        return new PriceQuote($price, $source, $asOf);
    }
}
