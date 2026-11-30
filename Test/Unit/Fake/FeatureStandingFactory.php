<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Test\Unit\Fake;

use Hryvinskyi\Llm\Api\Data\FeatureState;
use Hryvinskyi\Llm\Api\Protocol\ResolvedSettingsInterface;
use Hryvinskyi\Llm\Model\Settings\FeatureStanding;
use Hryvinskyi\Llm\Model\Settings\FeatureStandingFactoryInterface;

/**
 * Builds real feature standings without the object manager
 */
class FeatureStandingFactory implements FeatureStandingFactoryInterface
{
    public function create(
        ResolvedSettingsInterface $settings,
        string $providerCode,
        ?FeatureState $stop = null
    ): FeatureStanding {
        return new FeatureStanding($settings, $providerCode, $stop);
    }
}
