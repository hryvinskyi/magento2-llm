<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Test\Unit\Fake;

use Hryvinskyi\Llm\Api\Data\ModelPriceFactoryInterface;
use Hryvinskyi\Llm\Api\Data\ModelPriceInterface;
use Hryvinskyi\Llm\Model\Data\ModelPrice;

/**
 * Builds real model prices without the object manager
 */
class ModelPriceFactory implements ModelPriceFactoryInterface
{
    public function create(int $inputNanoPerToken, int $outputNanoPerToken): ModelPriceInterface
    {
        return new ModelPrice($inputNanoPerToken, $outputNanoPerToken);
    }
}
