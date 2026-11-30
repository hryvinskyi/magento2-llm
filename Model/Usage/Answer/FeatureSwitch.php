<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Usage\Answer;

use Hryvinskyi\AdminSetupWizard\Api\Exception\InvalidWizardRequestException;
use Hryvinskyi\Llm\Api\Exception\InvalidFeatureSettingException;
use Hryvinskyi\Llm\Api\Exception\UnknownFeatureException;
use Hryvinskyi\Llm\Api\FeatureSettingFactoryInterface;
use Hryvinskyi\Llm\Api\FeatureSettingRepositoryInterface;
use Hryvinskyi\Llm\Api\FeatureStateReaderInterface;
use Magento\Framework\Exception\CouldNotSaveException;
use Magento\Framework\Exception\LocalizedException;

/**
 * Switches a feature on or off from the Usage page and answers the state it is in afterwards
 *
 * Only whether the feature is on changes: the provider and model the configuration page pinned it to, its tier and its
 * daily limit are kept as stored. The same switch sent twice leaves the same setting. A setting the feature settings'
 * own rules refuse (a pinned provider that no longer serves the feature) is refused with their reason.
 *
 * @phpstan-import-type State from FeatureStateAnswer
 * @phpstan-type Switched array{key: string, enabled: bool, state: State}
 */
class FeatureSwitch
{
    /**
     * No feature is registered under the key
     */
    public const REASON_UNKNOWN_FEATURE = 'unknown_feature';

    /**
     * @param FeatureSettingRepositoryInterface $settings
     * @param FeatureSettingFactoryInterface $settingFactory
     * @param FeatureStateReaderInterface $states
     * @param FeatureStateAnswer $stateAnswer
     */
    public function __construct(
        private readonly FeatureSettingRepositoryInterface $settings,
        private readonly FeatureSettingFactoryInterface $settingFactory,
        private readonly FeatureStateReaderInterface $states,
        private readonly FeatureStateAnswer $stateAnswer
    ) {
    }

    /**
     * Switch the feature on or off
     *
     * @param string $featureKey
     * @param bool $enabled
     * @return Switched
     * @throws InvalidWizardRequestException When no feature is registered under the key, or its setting is refused
     * @throws CouldNotSaveException When the setting cannot be written
     * @throws LocalizedException When the feature's state cannot be read afterwards
     */
    public function switch(string $featureKey, bool $enabled): array
    {
        try {
            $stored = $this->settings->get($featureKey);
            $this->settings->save($this->settingFactory->create(
                $featureKey,
                $enabled,
                $stored->getProviderCode(),
                $stored->getModel(),
                $stored->getDailyLimit(),
                $stored->getTier()
            ));
            $state = $this->states->of($featureKey);
        } catch (UnknownFeatureException $unknown) {
            throw new InvalidWizardRequestException(
                self::REASON_UNKNOWN_FEATURE,
                sprintf('No feature is registered under "%s".', $featureKey),
                $unknown
            );
        } catch (InvalidFeatureSettingException $refused) {
            throw new InvalidWizardRequestException(
                $refused->getReason()->value,
                sprintf('The setting of the feature "%s" is refused.', $featureKey),
                $refused
            );
        }

        return ['key' => $featureKey, 'enabled' => $enabled, 'state' => $this->stateAnswer->of($state)];
    }
}
