<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Feature;

use Hryvinskyi\Llm\Api\Data\FeatureSettingInterface;
use Hryvinskyi\Llm\Api\Data\FeatureSettingRefusal;
use Hryvinskyi\Llm\Api\Data\ProviderInterface;
use Hryvinskyi\Llm\Api\Exception\InvalidFeatureSettingException;
use Hryvinskyi\Llm\Api\FeatureRegistryInterface;
use Hryvinskyi\Llm\Model\Provider\ProviderEligibility;

/**
 * What a feature setting must satisfy to be saved, checked in this order:
 * - a feature is registered under its key;
 * - a provider it names is declared and can serve the feature's ability (itself, or a decision by estimate);
 * - a model it names is a model name;
 * - it names a model only together with a provider: the ability's default provider can change, and a model
 *   chosen for one provider means nothing to another;
 * - its daily limit is 0 (none) to MAX_DAILY_LIMIT.
 */
class FeatureSettingRules
{
    /**
     * @param FeatureRegistryInterface $features
     * @param ProviderEligibility $eligibility
     */
    public function __construct(
        private readonly FeatureRegistryInterface $features,
        private readonly ProviderEligibility $eligibility
    ) {
    }

    /**
     * Refuse a setting that may not be saved
     *
     * @param FeatureSettingInterface $setting
     * @return void
     * @throws InvalidFeatureSettingException
     */
    public function assertSavable(FeatureSettingInterface $setting): void
    {
        $key = $setting->getFeatureKey();
        if (!$this->features->has($key)) {
            $this->refuse(FeatureSettingRefusal::UnknownFeature, $key, 'no feature is registered under its key');
        }
        $provider = $setting->getProviderCode();
        if ($provider !== null && !$this->eligibility->canServe($provider, $this->features->get($key)->getAbility())) {
            $this->refuse(FeatureSettingRefusal::Provider, $key, 'its provider cannot serve the feature');
        }
        $model = $setting->getModel();
        if ($model !== null && preg_match(ProviderInterface::MODEL_PATTERN, $model) !== 1) {
            $this->refuse(FeatureSettingRefusal::Model, $key, 'its model is not a model name');
        }
        if ($model !== null && $provider === null) {
            $this->refuse(FeatureSettingRefusal::ModelWithoutProvider, $key, 'it names a model without a provider');
        }
        $limit = $setting->getDailyLimit();
        if ($limit !== null && ($limit < 0 || $limit > FeatureSettingInterface::MAX_DAILY_LIMIT)) {
            $this->refuse(
                FeatureSettingRefusal::DailyLimit,
                $key,
                sprintf('its daily limit is outside 0 to %d', FeatureSettingInterface::MAX_DAILY_LIMIT)
            );
        }
    }

    /**
     * Refuse the setting for one reason
     *
     * @param FeatureSettingRefusal $reason
     * @param string $featureKey
     * @param string $problem
     * @return never
     * @throws InvalidFeatureSettingException
     */
    private function refuse(FeatureSettingRefusal $reason, string $featureKey, string $problem): never
    {
        throw new InvalidFeatureSettingException(
            $reason,
            sprintf('The setting of feature "%s" is refused: %s.', $featureKey, $problem)
        );
    }
}
