<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Feature;

use Hryvinskyi\Llm\Api\Data\FeatureSettingInterface;
use Hryvinskyi\Llm\Api\Data\ModelTier;

/**
 * One feature's setting; built through FeatureSettingFactoryInterface and checked by the repository when saved.
 *
 * Every nullable argument defaults to null, so the factory adapter leaves a null out instead of passing it: the
 * compiled object manager reads a null it is handed as "not given". The tier is never null and is always passed.
 */
class FeatureSetting implements FeatureSettingInterface
{
    /**
     * @param string $featureKey
     * @param bool $enabled
     * @param string|null $providerCode
     * @param string|null $model
     * @param int|null $dailyLimit
     * @param ModelTier $tier
     */
    public function __construct(
        private readonly string $featureKey,
        private readonly bool $enabled,
        private readonly ?string $providerCode = null,
        private readonly ?string $model = null,
        private readonly ?int $dailyLimit = null,
        private readonly ModelTier $tier = ModelTier::Default
    ) {
    }

    /**
     * @inheritDoc
     */
    public function getFeatureKey(): string
    {
        return $this->featureKey;
    }

    /**
     * @inheritDoc
     */
    public function isEnabled(): bool
    {
        return $this->enabled;
    }

    /**
     * @inheritDoc
     */
    public function getProviderCode(): ?string
    {
        return $this->providerCode;
    }

    /**
     * @inheritDoc
     */
    public function getModel(): ?string
    {
        return $this->model;
    }

    /**
     * @inheritDoc
     */
    public function getDailyLimit(): ?int
    {
        return $this->dailyLimit;
    }

    /**
     * @inheritDoc
     */
    public function getTier(): ModelTier
    {
        return $this->tier;
    }
}
