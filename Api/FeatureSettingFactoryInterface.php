<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Api;

use Hryvinskyi\Llm\Api\Data\FeatureSettingInterface;
use Hryvinskyi\Llm\Api\Data\ModelTier;

/**
 * Creates feature settings
 *
 * @api
 */
interface FeatureSettingFactoryInterface
{
    /**
     * A feature setting; nothing is checked until it is saved
     *
     * @param string $featureKey
     * @param bool $enabled
     * @param string|null $providerCode null for the ability's default provider
     * @param string|null $model null for the provider's model
     * @param int|null $dailyLimit null for the feature's declared default, 0 for no limit
     * @param ModelTier $tier which of the provider's models, when no provider is named
     * @return FeatureSettingInterface
     */
    public function create(
        string $featureKey,
        bool $enabled,
        ?string $providerCode = null,
        ?string $model = null,
        ?int $dailyLimit = null,
        ModelTier $tier = ModelTier::Default
    ): FeatureSettingInterface;
}
