<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Data\Factory;

use Hryvinskyi\Llm\Api\Data\ModelPriceFactoryInterface;
use Hryvinskyi\Llm\Api\Data\ModelPriceInterface;
use Hryvinskyi\Llm\Api\Data\ModelPriceInterfaceFactory;

/**
 * Creates model prices through the factory Magento generates for ModelPriceInterface
 */
class ModelPriceFactoryAdapter implements ModelPriceFactoryInterface
{
    /**
     * @param ModelPriceInterfaceFactory $priceFactory
     */
    public function __construct(
        private readonly ModelPriceInterfaceFactory $priceFactory
    ) {
    }

    /**
     * @inheritDoc
     */
    public function create(int $inputNanoPerToken, int $outputNanoPerToken): ModelPriceInterface
    {
        return $this->priceFactory->create([
            'inputNanoPerToken' => $inputNanoPerToken,
            'outputNanoPerToken' => $outputNanoPerToken,
        ]);
    }
}
