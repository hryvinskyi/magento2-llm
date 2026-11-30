<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Data\Factory;

use Hryvinskyi\Llm\Api\Data\FeatureSettingInterface;
use Hryvinskyi\Llm\Api\Data\FeatureSettingInterfaceFactory;
use Hryvinskyi\Llm\Api\Data\ModelTier;
use Hryvinskyi\Llm\Api\FeatureSettingFactoryInterface;

/**
 * Creates feature settings through the factory Magento generates for FeatureSettingInterface.
 *
 * A null is left out rather than passed: the compiled object manager reads a null it is handed as "not given".
 */
class FeatureSettingFactoryAdapter implements FeatureSettingFactoryInterface
{
    /**
     * @param FeatureSettingInterfaceFactory $settingFactory
     */
    public function __construct(
        private readonly FeatureSettingInterfaceFactory $settingFactory
    ) {
    }

    /**
     * @inheritDoc
     */
    public function create(
        string $featureKey,
        bool $enabled,
        ?string $providerCode = null,
        ?string $model = null,
        ?int $dailyLimit = null,
        ModelTier $tier = ModelTier::Default
    ): FeatureSettingInterface {
        $optional = [
            'providerCode' => $providerCode,
            'model' => $model,
            'dailyLimit' => $dailyLimit,
        ];
        $arguments = array_filter($optional, static fn (string|int|null $value): bool => $value !== null);

        return $this->settingFactory->create(
            ['featureKey' => $featureKey, 'enabled' => $enabled, 'tier' => $tier] + $arguments
        );
    }
}
