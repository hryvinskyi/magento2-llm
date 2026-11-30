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
 * What one call cost, valid by construction; built through CostFactoryInterface.
 *
 * Every parameter has a default, so the cost of an unpriced call is built with none.
 */
class Cost implements CostInterface
{
    /**
     * @param int|null $nano
     * @param bool $estimated
     * @param PriceSource|null $source
     * @throws InvalidRequestException
     */
    public function __construct(
        private readonly ?int $nano = null,
        private readonly bool $estimated = false,
        private readonly ?PriceSource $source = null
    ) {
        if (($nano === null) !== ($source === null)) {
            throw new InvalidRequestException(
                InvalidRequestException::REASON_COST,
                'A cost has an amount exactly when it has the source of its price.'
            );
        }
        if ($nano !== null && $nano < 0) {
            throw new InvalidRequestException(InvalidRequestException::REASON_COST, 'A cost is 0 or more.');
        }
        if ($estimated && $nano === null) {
            throw new InvalidRequestException(
                InvalidRequestException::REASON_COST,
                'Only a cost with an amount can be an estimate.'
            );
        }
    }

    /**
     * @inheritDoc
     */
    public function getNano(): ?int
    {
        return $this->nano;
    }

    /**
     * @inheritDoc
     */
    public function isEstimated(): bool
    {
        return $this->estimated;
    }

    /**
     * @inheritDoc
     */
    public function getSource(): ?PriceSource
    {
        return $this->source;
    }
}
