<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Api;

use Hryvinskyi\Llm\Api\Data\FeatureStateInterface;
use Hryvinskyi\Llm\Api\Exception\UnknownFeatureException;
use Magento\Framework\Exception\LocalizedException;

/**
 * What a consumer asks to tell a person why a button backed by a model cannot run: not set up, not available,
 * paused until a date, try again tomorrow.
 *
 * The state is decided by the same checks a call runs, in the same order: the module, the feature, the connection
 * (a provider that refused the stored key included), the month's money, the daily limit. It only looks: it
 * reserves no attempt and no money, so a call that follows can still find either spent by another process.
 * FeatureAvailabilityInterface gives the same answer as an outcome.
 *
 * @api
 */
interface FeatureStateReaderInterface
{
    /**
     * The state of a registered feature now
     *
     * @param string $featureKey
     * @return FeatureStateInterface
     * @throws UnknownFeatureException when no feature is registered under the key
     * @throws LocalizedException when today's count of attempts, the month's money or the providers' health cannot
     *     be read
     */
    public function of(string $featureKey): FeatureStateInterface;
}
