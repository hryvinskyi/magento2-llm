<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Usage\Answer;

use Hryvinskyi\Llm\Api\Data\ModelTier;
use Hryvinskyi\Llm\Api\ProviderRegistryInterface;
use Hryvinskyi\Llm\Model\Connection\EffectiveModelInterface;
use Hryvinskyi\Llm\Model\Settings\ProviderSettingsInterface;

/**
 * A provider's two models as its settings name them now, for the Usage page: the default one — the model a call names
 * when no feature asks for another — and the stronger one when it is set
 */
class ProviderModels
{
    /**
     * @param ProviderRegistryInterface $providers
     * @param ProviderSettingsInterface $settings
     * @param EffectiveModelInterface $models
     */
    public function __construct(
        private readonly ProviderRegistryInterface $providers,
        private readonly ProviderSettingsInterface $settings,
        private readonly EffectiveModelInterface $models
    ) {
    }

    /**
     * The provider's default model
     *
     * Empty when neither its settings nor its module name one, or no module declares the provider any more.
     *
     * @param string $providerCode
     * @return string
     */
    public function defaultModel(string $providerCode): string
    {
        return $this->providers->has($providerCode)
            ? $this->models->of($this->providers->get($providerCode))
            : '';
    }

    /**
     * Which of the provider's models a model is now: the default one, the stronger one, or neither
     *
     * A stronger model that is the default one too reads as the default one.
     *
     * @param string $providerCode
     * @param string $model
     * @return ModelTier|null
     */
    public function tierOf(string $providerCode, string $model): ?ModelTier
    {
        if ($model === '') {
            return null;
        }
        if ($model === $this->defaultModel($providerCode)) {
            return ModelTier::Default;
        }

        return $model === $this->settings->tierModel($providerCode, ModelTier::Stronger) ? ModelTier::Stronger : null;
    }
}
