<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Wizard;

use Hryvinskyi\Llm\Api\Data\FeatureInterface;
use Hryvinskyi\Llm\Api\Data\FeatureSettingInterface;
use Hryvinskyi\Llm\Api\Exception\InvalidDeclarationException;
use Hryvinskyi\Llm\Api\Exception\UnknownFeatureException;
use Hryvinskyi\Llm\Api\FeaturePresentationsInterface;
use Hryvinskyi\Llm\Api\FeatureRegistryInterface;
use Hryvinskyi\Llm\Api\FeatureSettingRepositoryInterface;
use Hryvinskyi\Llm\Api\ProviderRegistryInterface;

/**
 * The setup wizard's `features` item as the page starts from it and as its save endpoint answers it: every registered
 * feature, in registration order, as its module presents it, with what it discloses and how the merchant set it up.
 *
 * Every word is the feature's own declaration in the reader's language: the AI module names no consumer. The sample
 * input is data and stays as the feature's module built it. A setting reads as stored: on or off, the tier, the
 * daily limit that applies (the stored one, else the feature's declared default; 0 means none), and the provider the
 * configuration page pinned the feature to, if any — a pinned feature asks that provider's model and no tier. Nothing
 * secret is in it: no key, no endpoint.
 *
 * @phpstan-type Pin array{code: string, label: string}
 * @phpstan-type FeatureEntry array{
 *     key: string,
 *     label: string,
 *     moduleLabel: string,
 *     icon: string,
 *     description: string,
 *     places: list<string>,
 *     trigger: string,
 *     typicalInputTokens: int,
 *     typicalOutputTokens: int,
 *     sampleInput: string,
 *     resultNote: string,
 *     disclosure: string,
 *     setting: array{enabled: bool, tier: string, dailyLimit: int, pinnedTo: Pin|null}
 * }
 * @phpstan-type Slice array{features: list<FeatureEntry>}
 */
class FeaturesSlice
{
    /**
     * @param FeatureRegistryInterface $features
     * @param FeaturePresentationsInterface $presentations
     * @param FeatureSettingRepositoryInterface $settings
     * @param ProviderRegistryInterface $providers
     */
    public function __construct(
        private readonly FeatureRegistryInterface $features,
        private readonly FeaturePresentationsInterface $presentations,
        private readonly FeatureSettingRepositoryInterface $settings,
        private readonly ProviderRegistryInterface $providers
    ) {
    }

    /**
     * The slice as the store holds the features' settings now
     *
     * @return Slice
     * @throws InvalidDeclarationException When a feature's presentation is declared wrong
     */
    public function build(): array
    {
        $settings = $this->settings->all();
        $entries = [];
        foreach ($this->features->all() as $key => $feature) {
            $setting = $settings[$key] ?? null;
            if ($setting !== null) {
                $entries[] = $this->entry($feature, $setting);
            }
        }

        return ['features' => $entries];
    }

    /**
     * One feature as the wizard shows it
     *
     * @param FeatureInterface $feature
     * @param FeatureSettingInterface $setting
     * @return FeatureEntry
     * @throws UnknownFeatureException Never for a registered feature
     */
    private function entry(FeatureInterface $feature, FeatureSettingInterface $setting): array
    {
        $presentation = $this->presentations->of($feature->getKey());

        return [
            'key' => $feature->getKey(),
            'label' => $this->translated($feature->getLabel()),
            'moduleLabel' => $this->translated($presentation->getModuleLabel()),
            'icon' => $presentation->getIcon(),
            'description' => $this->translated($presentation->getDescription()),
            'places' => array_map(fn (string $place): string => $this->translated($place), $presentation->getPlaces()),
            'trigger' => $presentation->getTrigger()->value,
            'typicalInputTokens' => $presentation->getTypicalInputTokens(),
            'typicalOutputTokens' => $presentation->getTypicalOutputTokens(),
            'sampleInput' => $presentation->getSampleInput(),
            'resultNote' => $this->translated($presentation->getResultNote()),
            'disclosure' => $this->translated($feature->getDisclosure()),
            'setting' => [
                'enabled' => $setting->isEnabled(),
                'tier' => $setting->getTier()->value,
                'dailyLimit' => $setting->getDailyLimit() ?? $feature->getDefaultDailyLimit(),
                'pinnedTo' => $this->pin($setting->getProviderCode()),
            ],
        ];
    }

    /**
     * The provider a setting pins the feature to, with its name; the code names a provider no module declares
     *
     * @param string|null $code
     * @return Pin|null
     */
    private function pin(?string $code): ?array
    {
        if ($code === null) {
            return null;
        }

        $label = $this->providers->has($code) ? $this->translated($this->providers->get($code)->getLabel()) : $code;

        return ['code' => $code, 'label' => $label];
    }

    /**
     * A declared source phrase in the reader's language; empty stays empty
     *
     * @param string $phrase
     * @return string
     */
    private function translated(string $phrase): string
    {
        return $phrase === '' ? '' : (string) __($phrase);
    }
}
