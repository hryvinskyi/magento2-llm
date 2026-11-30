<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Api\Data;

use Hryvinskyi\Llm\Api\Exception\InvalidDeclarationException;

/**
 * Creates model prices
 *
 * @api
 */
interface ModelPriceFactoryInterface
{
    /**
     * A price, in billionths of a US dollar per token
     *
     * @param int $inputNanoPerToken
     * @param int $outputNanoPerToken
     * @return ModelPriceInterface
     * @throws InvalidDeclarationException when an amount is below 0
     */
    public function create(int $inputNanoPerToken, int $outputNanoPerToken): ModelPriceInterface;
}
