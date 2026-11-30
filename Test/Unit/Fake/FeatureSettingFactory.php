<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Test\Unit\Fake;

use Hryvinskyi\Llm\Api\Data\FeatureSettingInterface;
use Hryvinskyi\Llm\Api\Data\ModelTier;
use Hryvinskyi\Llm\Api\FeatureSettingFactoryInterface;
use Hryvinskyi\Llm\Model\Feature\FeatureSetting;

/**
 * Builds real feature settings without the object manager
 */
class FeatureSettingFactory implements FeatureSettingFactoryInterface
{
    public function create(
        string $featureKey,
        bool $enabled,
        ?string $providerCode = null,
        ?string $model = null,
        ?int $dailyLimit = null,
        ModelTier $tier = ModelTier::Default
    ): FeatureSettingInterface {
        return new FeatureSetting($featureKey, $enabled, $providerCode, $model, $dailyLimit, $tier);
    }
}
