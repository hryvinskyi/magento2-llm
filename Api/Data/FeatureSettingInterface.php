<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Api\Data;

/**
 * How the merchant set up one feature: whether it is on, and what overrides its defaults.
 *
 * An immutable value. A feature with no stored setting is off: it sends store data to another company, so it
 * runs only once a merchant switches it on. The repository checks a setting when it is saved, not when it is
 * built.
 *
 * @api
 */
interface FeatureSettingInterface
{
    /**
     * Highest daily limit a merchant may set
     */
    public const MAX_DAILY_LIMIT = 1000000;

    /**
     * The key of the feature the setting belongs to
     *
     * @return string
     */
    public function getFeatureKey(): string;

    /**
     * Whether the merchant switched the feature on
     *
     * @return bool
     */
    public function isEnabled(): bool;

    /**
     * The provider that serves the feature; null for the default provider of the feature's ability
     *
     * @return string|null
     */
    public function getProviderCode(): ?string;

    /**
     * The model the feature asks for; null for the provider's model. Set only together with a provider.
     *
     * @return string|null
     */
    public function getModel(): ?string;

    /**
     * Which of the provider's models the feature asks for when the setting names no provider
     *
     * Ignored when the setting names a provider: the setting's model then decides.
     *
     * @return ModelTier
     */
    public function getTier(): ModelTier;

    /**
     * Attempts per UTC day; null for the feature's declared default, 0 for no limit
     *
     * @return int|null
     */
    public function getDailyLimit(): ?int;
}
