<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Money;

use Hryvinskyi\Llm\Api\Data\PriceSource;

/**
 * What one call cost, at the price it had when it was made.
 *
 * Valid by construction: the amount is null exactly when the source is null (the call was not priced), an amount is
 * 0 or more billionths of a US dollar, and only an amount that is known can be an estimate. It is an estimate of the
 * provider's invoice, which is what counts.
 */
interface CostInterface
{
    /**
     * The cost in billionths of a US dollar; null when the call was not priced
     *
     * @return int|null
     */
    public function getNano(): ?int;

    /**
     * Whether the amount was estimated from what was sent rather than counted from what the provider reported
     *
     * @return bool
     */
    public function isEstimated(): bool;

    /**
     * Where the price came from; null when the call was not priced
     *
     * @return PriceSource|null
     */
    public function getSource(): ?PriceSource;
}
