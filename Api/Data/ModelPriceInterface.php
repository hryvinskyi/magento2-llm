<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Api\Data;

/**
 * What a model's tokens cost, in billionths of a US dollar per token.
 *
 * Providers price in US dollars per million tokens; a billionth of a dollar per token is a thousandth of a dollar
 * per million tokens, so a declared `"1.25"` (dollars per million) is 1250 here and every cost computed from it is
 * integer arithmetic. Both amounts are 0 or more. A catalogue price is the declaring module's copy of the
 * provider's public price list: an estimate, and the provider's invoice is what counts.
 *
 * @api
 */
interface ModelPriceInterface
{
    /**
     * What one input token costs, in billionths of a US dollar
     *
     * @return int
     */
    public function getInputNanoPerToken(): int;

    /**
     * What one output token costs, in billionths of a US dollar
     *
     * @return int
     */
    public function getOutputNanoPerToken(): int;
}
