<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Api;

use Hryvinskyi\Llm\Api\Data\Outcome;
use Hryvinskyi\Llm\Api\Exception\UnknownFeatureException;
use Magento\Framework\Exception\LocalizedException;

/**
 * What a consumer asks before it offers an action backed by a model, or to explain why nothing happens.
 *
 * This is the whole of what a consumer may learn about how a feature is served: no port for consumers returns a
 * provider code, a connection or a credential.
 *
 * @api
 */
interface FeatureAvailabilityInterface
{
    /**
     * Why a call for the feature would not be sent now
     *
     * Null when it would be sent; otherwise the outcome it would end with: Off, NotConfigured or OverBudget.
     *
     * @param string $featureKey
     * @return Outcome|null
     * @throws UnknownFeatureException when no feature is registered under the key
     * @throws LocalizedException when today's count of attempts or the month's money cannot be read
     */
    public function refusalFor(string $featureKey): ?Outcome;
}
