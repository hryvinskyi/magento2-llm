<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Test\Unit\Fake;

use Hryvinskyi\Llm\Api\Data\ModelInfoFactoryInterface;
use Hryvinskyi\Llm\Api\Data\ModelInfoInterface;
use Hryvinskyi\Llm\Api\Data\ModelPriceInterface;
use Hryvinskyi\Llm\Model\Data\ModelInfo;

/**
 * Builds real catalogue entries without the object manager
 */
class ModelInfoFactory implements ModelInfoFactoryInterface
{
    public function create(
        string $id,
        array $aliases = [],
        string $description = '',
        int $contextTokens = 0,
        bool $recommended = false,
        ?ModelPriceInterface $price = null
    ): ModelInfoInterface {
        return new ModelInfo($id, $aliases, $description, $contextTokens, $recommended, $price);
    }
}
