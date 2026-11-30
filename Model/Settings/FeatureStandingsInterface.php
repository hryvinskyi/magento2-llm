<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Settings;

use Hryvinskyi\Llm\Api\Exception\UnknownFeatureException;

/**
 * How a feature stands now, read by the call flow and the feature state reader alike, so a call and a state are
 * decided by one reading of the settings.
 *
 * Module side only: a standing carries the connection, and with it the credential.
 */
interface FeatureStandingsInterface
{
    /**
     * The standing of one registered feature
     *
     * @param string $featureKey
     * @return FeatureStanding
     * @throws UnknownFeatureException when no feature is registered under the key
     */
    public function standing(string $featureKey): FeatureStanding;
}
