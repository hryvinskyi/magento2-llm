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
 * How one feature stands before the money and the daily limit are looked at: its resolved settings, what stops a
 * call when no connection serves it, and the provider that serves it or would.
 *
 * Valid by construction: a standing of a feature that is on and has a connection has no stop, and every other
 * names why — the module or the feature switched off, nothing to serve it, or a provider that refused the stored
 * key. The provider
 * code stays inside this module: it is how the state reader finds since when a key is refused.
 */
class FeatureStanding
{
    /**
     * The stops a standing may name: those decided before the money and the daily limit
     */
    private const STOPS = [
        FeatureState::ModuleOff->value => true,
        FeatureState::FeatureOff->value => true,
        FeatureState::NotConfigured->value => true,
        FeatureState::KeyRefused->value => true,
    ];

    /**
     * @param ResolvedSettingsInterface $settings
     * @param string $providerCode the provider that serves the feature or would; empty when none is chosen
     * @param FeatureState|null $stop why no call would be sent; null when the feature is on and a connection serves it
     * @throws InvalidRequestException when the stop does not agree with the settings
     */
    public function __construct(
        private readonly ResolvedSettingsInterface $settings,
        private readonly string $providerCode = '',
        private readonly ?FeatureState $stop = null
    ) {
        if ($stop !== null && !isset(self::STOPS[$stop->value])) {
            throw new InvalidRequestException(
                InvalidRequestException::REASON_FEATURE_STATE,
                sprintf('A feature\'s standing cannot be stopped by "%s".', $stop->value)
            );
        }
        if (($stop === null) !== ($settings->isEnabled() && $settings->getConnection() !== null)) {
            throw new InvalidRequestException(
                InvalidRequestException::REASON_FEATURE_STATE,
                'A feature\'s standing names a stop exactly when the feature is off or no connection serves it.'
            );
        }
    }

    /**
     * The resolved settings
     *
     * @return ResolvedSettingsInterface
     */
    public function getSettings(): ResolvedSettingsInterface
    {
        return $this->settings;
    }

    /**
     * Why no call would be sent: module_off, feature_off, not_configured or key_refused; null when one would
     *
     * @return FeatureState|null
     */
    public function getStop(): ?FeatureState
    {
        return $this->stop;
    }

    /**
     * The provider that serves the feature or would; empty when none is chosen
     *
     * @return string
     */
    public function getProviderCode(): string
    {
        return $this->providerCode;
    }
}
