<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Api\Data;

/**
 * The price a call to a model is counted at, and where it comes from.
 *
 * Valid by construction: the date is empty or `YYYY-MM-DD`. A catalogue price carries the date the declaring
 * module read the provider's price list; a manual price carries none. Either is an estimate: the provider's
 * invoice is what counts.
 *
 * @api
 */
interface PriceQuoteInterface
{
    /**
     * What the model's tokens cost, in billionths of a US dollar per token
     *
     * @return ModelPriceInterface
     */
    public function getPrice(): ModelPriceInterface;

    /**
     * Where the price comes from
     *
     * @return PriceSource
     */
    public function getSource(): PriceSource;

    /**
     * The date the provider's price list was read, `YYYY-MM-DD`; empty for a manual price
     *
     * @return string
     */
    public function getAsOf(): string;
}
