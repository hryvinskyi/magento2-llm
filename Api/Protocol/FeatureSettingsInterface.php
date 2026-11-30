<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Api\Protocol;

use Hryvinskyi\Llm\Api\Exception\UnknownFeatureException;

/**
 * Reads how one feature is served in this store.
 *
 * Read by the core's decision maker and text writer, not by a consumer: what it returns carries the connection
 * and with it the credential. A consumer asks FeatureAvailabilityInterface instead.
 *
 * @api
 */
interface FeatureSettingsInterface
{
    /**
     * The settings of one registered feature
     *
     * @param string $featureKey
     * @return ResolvedSettingsInterface
     * @throws UnknownFeatureException when no feature is registered under the key
     */
    public function forFeature(string $featureKey): ResolvedSettingsInterface;
}
