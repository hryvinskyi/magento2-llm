<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Settings;

use Hryvinskyi\Llm\Api\Data\FeatureState;
use Hryvinskyi\Llm\Api\Exception\InvalidRequestException;
use Hryvinskyi\Llm\Api\Protocol\ResolvedSettingsInterface;

/**
 * Creates the standings of features
 */
interface FeatureStandingFactoryInterface
{
    /**
     * A feature's standing
     *
     * @param ResolvedSettingsInterface $settings
     * @param string $providerCode the provider that serves the feature or would; empty when none is chosen
     * @param FeatureState|null $stop why no call would be sent; null when the feature is on and a connection serves it
     * @return FeatureStanding
     * @throws InvalidRequestException when the stop does not agree with the settings
     */
    public function create(
        ResolvedSettingsInterface $settings,
        string $providerCode,
        ?FeatureState $stop = null
    ): FeatureStanding;
}
