<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Wizard;

use Hryvinskyi\AdminSetupWizard\Api\Exception\InvalidWizardRequestException;
use Hryvinskyi\Llm\Api\Data\FeatureSettingInterface;
use Hryvinskyi\Llm\Api\Exception\InvalidFeatureSettingException;
use Hryvinskyi\Llm\Api\Exception\UnknownFeatureException;
use Hryvinskyi\Llm\Api\FeatureRegistryInterface;
use Hryvinskyi\Llm\Api\FeatureSettingFactoryInterface;
use Hryvinskyi\Llm\Api\FeatureSettingRepositoryInterface;
use Magento\Framework\Exception\CouldNotSaveException;

/**
 * Saves what the setup wizard sets for each feature — on or off, the tier, the daily limit — through the feature
 * settings, keeping what the wizard does not set: a provider and a model the configuration page pinned the feature
 * to, and the stored daily limit when none is sent.
 *
 * The wizard never sets "no limit": a daily limit sent is a whole number from 1 to the settings' highest. Every
 * feature sent is checked before any is written: a key no feature is registered under, or a limit out of range,
 * refuses the whole request. A setting the feature settings' own rules refuse (a pinned provider that no longer
 * serves the feature) is refused with their reason. Safe to repeat: each setting is stored under its feature's key.
 *
 * @phpstan-import-type FeatureRequest from FeaturesRequestReader
 */
class FeaturesSaver
{
    /**
     * No feature is registered under a key sent
     */
    public const REASON_UNKNOWN_FEATURE = 'unknown_feature';

    /**
     * A daily limit sent is not from 1 to the settings' highest
     */
    public const REASON_DAILY_LIMIT = 'daily_limit';

    /**
     * The lowest daily limit the wizard sets
     */
    private const MIN_DAILY_LIMIT = 1;

    /**
     * @param FeatureRegistryInterface $features
     * @param FeatureSettingRepositoryInterface $settings
     * @param FeatureSettingFactoryInterface $settingFactory
     */
    public function __construct(
        private readonly FeatureRegistryInterface $features,
        private readonly FeatureSettingRepositoryInterface $settings,
        private readonly FeatureSettingFactoryInterface $settingFactory
    ) {
    }

    /**
     * Save the features sent
     *
     * @param list<FeatureRequest> $requests
     * @return void
     * @throws InvalidWizardRequestException When the request is refused
     * @throws CouldNotSaveException When a setting cannot be written
     */
    public function save(array $requests): void
    {
        $settings = array_map(fn (array $request): FeatureSettingInterface => $this->setting($request), $requests);
        foreach ($settings as $setting) {
            try {
                $this->settings->save($setting);
            } catch (InvalidFeatureSettingException $refused) {
                throw new InvalidWizardRequestException(
                    $refused->getReason()->value,
                    sprintf('The setting of the feature "%s" is refused.', $setting->getFeatureKey()),
                    $refused
                );
            }
        }
    }

    /**
     * The setting a request asks for, over the one stored
     *
     * @param FeatureRequest $request
     * @return FeatureSettingInterface
     * @throws InvalidWizardRequestException
     */
    private function setting(array $request): FeatureSettingInterface
    {
        $key = $request['key'];
        if (!$this->features->has($key)) {
            throw new InvalidWizardRequestException(
                self::REASON_UNKNOWN_FEATURE,
                sprintf('No feature is registered under "%s".', $key)
            );
        }
        $limit = $request['dailyLimit'];
        if ($limit !== null && ($limit < self::MIN_DAILY_LIMIT || $limit > FeatureSettingInterface::MAX_DAILY_LIMIT)) {
            throw new InvalidWizardRequestException(
                self::REASON_DAILY_LIMIT,
                sprintf('The daily limit of the feature "%s" is out of range.', $key)
            );
        }
        try {
            $stored = $this->settings->get($key);
        } catch (UnknownFeatureException $unknown) {
            throw new InvalidWizardRequestException(
                self::REASON_UNKNOWN_FEATURE,
                sprintf('No feature is registered under "%s".', $key),
                $unknown
            );
        }

        return $this->settingFactory->create(
            $key,
            $request['enabled'],
            $stored->getProviderCode(),
            $stored->getModel(),
            $limit ?? $stored->getDailyLimit(),
            $request['tier']
        );
    }
}
