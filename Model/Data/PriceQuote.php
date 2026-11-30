<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Data;

use Hryvinskyi\Llm\Api\Data\ModelPriceInterface;
use Hryvinskyi\Llm\Api\Data\PriceQuoteInterface;
use Hryvinskyi\Llm\Api\Data\PriceSource;
use Hryvinskyi\Llm\Api\Exception\InvalidDeclarationException;

/**
 * A price and where it comes from, valid by construction; built through PriceQuoteFactoryInterface
 */
class PriceQuote implements PriceQuoteInterface
{
    /**
     * Grammar of the date: empty, or `YYYY-MM-DD`
     */
    private const AS_OF_PATTERN = '/^(?:[0-9]{4}-[0-9]{2}-[0-9]{2})?$/D';

    /**
     * @param ModelPriceInterface $price
     * @param PriceSource $source
     * @param string $asOf
     * @throws InvalidDeclarationException
     */
    public function __construct(
        private readonly ModelPriceInterface $price,
        private readonly PriceSource $source,
        private readonly string $asOf = ''
    ) {
        if (preg_match(self::AS_OF_PATTERN, $asOf) !== 1) {
            throw new InvalidDeclarationException(
                InvalidDeclarationException::REASON_DATE,
                'A price\'s date is empty or YYYY-MM-DD.'
            );
        }
    }

    /**
     * @inheritDoc
     */
    public function getPrice(): ModelPriceInterface
    {
        return $this->price;
    }

    /**
     * @inheritDoc
     */
    public function getSource(): PriceSource
    {
        return $this->source;
    }

    /**
     * @inheritDoc
     */
    public function getAsOf(): string
    {
        return $this->asOf;
    }
}
