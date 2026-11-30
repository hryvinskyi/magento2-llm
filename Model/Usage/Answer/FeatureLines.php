<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Usage\Answer;

use Hryvinskyi\Llm\Api\Exception\UnknownFeatureException;
use Hryvinskyi\Llm\Api\FeaturePresentationsInterface;
use Hryvinskyi\Llm\Api\FeatureRegistryInterface;
use Hryvinskyi\Llm\Api\FeatureSettingRepositoryInterface;
use Hryvinskyi\Llm\Api\FeatureStateReaderInterface;
use Hryvinskyi\Llm\Model\Settings\FeatureStandingsInterface;
use Hryvinskyi\Llm\Model\Usage\FeatureFigures;
use Magento\Framework\Exception\LocalizedException;

/**
 * The Usage page's "By feature" table: each registered feature's month, its words as its module presents them, the
 * model its calls go to, whether the merchant switched it on, and its state now with the moments a pill needs
 *
 * Every word is the feature's own declaration in the reader's language: the AI module names no consumer. The model is
 * the one a call would name now; null when no call would be sent (the module or the feature is off, nothing serves it,
 * or its provider refused the key).
 *
 * @phpstan-import-type State from FeatureStateAnswer
 * @phpstan-type FeatureLine array{
 *     key: string,
 *     label: string,
 *     moduleLabel: string,
 *     places: list<string>,
 *     model: string|null,
 *     calls: int,
 *     failed: int,
 *     inputTokens: int,
 *     outputTokens: int,
 *     costNano: int,
 *     unpriced: int,
 *     enabled: bool,
 *     state: State
 * }
 */
class FeatureLines
{
    /**
     * @param FeatureRegistryInterface $features
     * @param FeaturePresentationsInterface $presentations
     * @param FeatureSettingRepositoryInterface $settings
     * @param FeatureStandingsInterface $standings
     * @param FeatureStateReaderInterface $states
     * @param FeatureStateAnswer $stateAnswer
     */
    public function __construct(
        private readonly FeatureRegistryInterface $features,
        private readonly FeaturePresentationsInterface $presentations,
        private readonly FeatureSettingRepositoryInterface $settings,
        private readonly FeatureStandingsInterface $standings,
        private readonly FeatureStateReaderInterface $states,
        private readonly FeatureStateAnswer $stateAnswer
    ) {
    }

    /**
     * The table's lines, one per registered feature the month's figures list, in their order
     *
     * @param list<FeatureFigures> $figures
     * @return list<FeatureLine>
     * @throws UnknownFeatureException Never for a feature the figures list
     * @throws LocalizedException When a feature's state cannot be read
     */
    public function of(array $figures): array
    {
        $settings = $this->settings->all();
        $lines = [];
        foreach ($figures as $figure) {
            $key = $figure->getFeatureKey();
            $presentation = $this->presentations->of($key);
            $lines[] = [
                'key' => $key,
                'label' => $this->translated($this->features->get($key)->getLabel()),
                'moduleLabel' => $this->translated($presentation->getModuleLabel()),
                'places' => array_map(
                    fn (string $place): string => $this->translated($place),
                    $presentation->getPlaces()
                ),
                'model' => $this->standings->standing($key)->getSettings()->getConnection()?->getModel(),
                'calls' => $figure->getCalls(),
                'failed' => $figure->getFailed(),
                'inputTokens' => $figure->getInputTokens(),
                'outputTokens' => $figure->getOutputTokens(),
                'costNano' => $figure->getCostNano(),
                'unpriced' => $figure->getUnpriced(),
                'enabled' => isset($settings[$key]) && $settings[$key]->isEnabled(),
                'state' => $this->stateAnswer->of($this->states->of($key)),
            ];
        }

        return $lines;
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
