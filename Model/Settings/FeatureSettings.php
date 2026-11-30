<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Settings;

use Hryvinskyi\Llm\Api\Data\ConnectionRefusal;
use Hryvinskyi\Llm\Api\Data\FeatureState;
use Hryvinskyi\Llm\Api\FeatureRegistryInterface;
use Hryvinskyi\Llm\Api\FeatureSettingRepositoryInterface;
use Hryvinskyi\Llm\Api\Protocol\FeatureSettingsInterface;
use Hryvinskyi\Llm\Api\Protocol\ResolvedSettingsFactoryInterface;
use Hryvinskyi\Llm\Api\Protocol\ResolvedSettingsInterface;
use Hryvinskyi\Llm\Model\Connection\ConnectionResolver;
use Hryvinskyi\Llm\Model\Provider\ProviderEligibility;

/**
 * How one feature is served now, read in this order:
 * 1. the feature is registered, or this is a programming error;
 * 2. the thresholds are the stored pair, or 0.85 / 0.15 when it is not usable;
 * 3. the daily limit is the feature setting's, else the feature's declared default (0 stays 0: no limit);
 * 4. the module's main switch must be on, else every feature is off (`module_off`); then the feature setting must
 *    be on, else the feature is off (`feature_off`);
 * 5. the provider is the feature setting's, else the ability's default; none, or one that cannot serve the
 *    feature's ability, leaves the feature on and unserved (`not_configured`);
 * 6. the model: when the setting names a provider, the setting's model (else the provider's default model), and
 *    the setting's tier is ignored; otherwise the model the provider's settings name for the setting's tier — for
 *    `stronger` the provider's stronger model when one is set — else the provider's default model. A tier names no
 *    model of its own, so switching the ability's provider takes every feature on a tier to the new provider's
 *    models;
 * 7. the connection rule answers with that model; when it refuses, the feature is on and unserved: `key_refused`
 *    when the provider refused the stored key, `not_configured` for every other refusal.
 * The standing names the step that stopped the feature; the resolved settings are the same answer without it.
 * Nothing is cached: a connection is built for one call.
 */
class FeatureSettings implements FeatureSettingsInterface, FeatureStandingsInterface
{
    /**
     * The connection refusals with a stop of their own; every other refusal leaves the feature not configured
     */
    private const REFUSAL_STOPS = [
        ConnectionRefusal::CredentialRefused->value => FeatureState::KeyRefused,
    ];

    /**
     * @param FeatureRegistryInterface $features
     * @param FeatureSettingRepositoryInterface $featureSettings
     * @param ModuleSettingsInterface $moduleSettings
     * @param DecisionThresholds $thresholds
     * @param ProviderEligibility $eligibility
     * @param ConnectionResolver $connectionResolver
     * @param ResolvedSettingsFactoryInterface $resolvedSettingsFactory
     * @param ProviderSettingsInterface $providerSettings
     * @param FeatureStandingFactoryInterface $standingFactory
     */
    public function __construct(
        private readonly FeatureRegistryInterface $features,
        private readonly FeatureSettingRepositoryInterface $featureSettings,
        private readonly ModuleSettingsInterface $moduleSettings,
        private readonly DecisionThresholds $thresholds,
        private readonly ProviderEligibility $eligibility,
        private readonly ConnectionResolver $connectionResolver,
        private readonly ResolvedSettingsFactoryInterface $resolvedSettingsFactory,
        private readonly ProviderSettingsInterface $providerSettings,
        private readonly FeatureStandingFactoryInterface $standingFactory
    ) {
    }

    /**
     * @inheritDoc
     */
    public function forFeature(string $featureKey): ResolvedSettingsInterface
    {
        return $this->standing($featureKey)->getSettings();
    }

    /**
     * @inheritDoc
     */
    public function standing(string $featureKey): FeatureStanding
    {
        $feature = $this->features->get($featureKey);
        $setting = $this->featureSettings->get($featureKey);
        $thresholds = $this->thresholds->current();
        $dailyLimit = $setting->getDailyLimit() ?? $feature->getDefaultDailyLimit();

        if (!$this->moduleSettings->isEnabled()) {
            return $this->standingFactory->create(
                $this->resolvedSettingsFactory->withoutConnection(false, $thresholds, $dailyLimit),
                '',
                FeatureState::ModuleOff
            );
        }
        if (!$setting->isEnabled()) {
            return $this->standingFactory->create(
                $this->resolvedSettingsFactory->withoutConnection(false, $thresholds, $dailyLimit),
                '',
                FeatureState::FeatureOff
            );
        }
        $unserved = $this->resolvedSettingsFactory->withoutConnection(true, $thresholds, $dailyLimit);
        $chosenProvider = $setting->getProviderCode();
        $providerCode = $chosenProvider ?? $this->moduleSettings->defaultProvider($feature->getAbility());
        if ($providerCode === '' || !$this->eligibility->canServe($providerCode, $feature->getAbility())) {
            return $this->standingFactory->create($unserved, $providerCode, FeatureState::NotConfigured);
        }
        $model = $chosenProvider !== null
            ? $setting->getModel()
            : $this->providerSettings->tierModel($providerCode, $setting->getTier());
        $connection = $this->connectionResolver->connection($providerCode, $model);
        if ($connection !== null) {
            return $this->standingFactory->create(
                $this->resolvedSettingsFactory->enabled($connection, $thresholds, $dailyLimit),
                $providerCode
            );
        }

        return $this->standingFactory->create($unserved, $providerCode, $this->stopOf($providerCode, $model));
    }

    /**
     * Why the connection rule refused the provider, as the feature's stop
     *
     * Asked only once the rule refused, so a served feature reads the rule once.
     *
     * @param string $providerCode
     * @param string|null $model
     * @return FeatureState
     */
    private function stopOf(string $providerCode, ?string $model): FeatureState
    {
        $refusal = $this->connectionResolver->status($providerCode, $model)->getRefusal();

        return $refusal === null
            ? FeatureState::NotConfigured
            : self::REFUSAL_STOPS[$refusal->value] ?? FeatureState::NotConfigured;
    }
}
