<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Data\Factory;

use Hryvinskyi\Llm\Api\Data\ModelPriceInterface;
use Hryvinskyi\Llm\Api\Data\PriceQuoteInterface;
use Hryvinskyi\Llm\Api\Data\PriceQuoteInterfaceFactory;
use Hryvinskyi\Llm\Api\Data\PriceSource;
use Hryvinskyi\Llm\Model\Price\PriceQuoteFactoryInterface;

/**
 * Creates price quotes through the factory Magento generates for PriceQuoteInterface
 */
class PriceQuoteFactoryAdapter implements PriceQuoteFactoryInterface
{
    /**
     * @param PriceQuoteInterfaceFactory $quoteFactory
     */
    public function __construct(
        private readonly PriceQuoteInterfaceFactory $quoteFactory
    ) {
    }

    /**
     * @inheritDoc
     */
    public function create(ModelPriceInterface $price, PriceSource $source, string $asOf = ''): PriceQuoteInterface
    {
        return $this->quoteFactory->create(['price' => $price, 'source' => $source, 'asOf' => $asOf]);
    }
}
