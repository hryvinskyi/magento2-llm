<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Data;

use Hryvinskyi\Llm\Api\Data\ModelPriceInterface;
use Hryvinskyi\Llm\Api\Exception\InvalidDeclarationException;

/**
 * A model's price in billionths of a US dollar per token, valid by construction; built through
 * ModelPriceFactoryInterface
 */
class ModelPrice implements ModelPriceInterface
{
    /**
     * @param int $inputNanoPerToken
     * @param int $outputNanoPerToken
     * @throws InvalidDeclarationException
     */
    public function __construct(
        private readonly int $inputNanoPerToken,
        private readonly int $outputNanoPerToken
    ) {
        if ($inputNanoPerToken < 0 || $outputNanoPerToken < 0) {
            throw new InvalidDeclarationException(
                InvalidDeclarationException::REASON_PRICE,
                'A price is 0 or more.'
            );
        }
    }

    /**
     * @inheritDoc
     */
    public function getInputNanoPerToken(): int
    {
        return $this->inputNanoPerToken;
    }

    /**
     * @inheritDoc
     */
    public function getOutputNanoPerToken(): int
    {
        return $this->outputNanoPerToken;
    }
}
