<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Settings;

use Hryvinskyi\Llm\Api\Data\ThresholdsFactoryInterface;
use Hryvinskyi\Llm\Api\Data\ThresholdsInterface;

/**
 * The thresholds this store turns answers into verdicts with: the stored pair, or 0.85 / 0.15 when the stored
 * pair is missing, not numbers, or not 0 ≤ no < yes ≤ 1.
 */
class DecisionThresholds
{
    /**
     * @param ModuleSettingsInterface $settings
     * @param ThresholdRules $rules
     * @param ThresholdsFactoryInterface $thresholdsFactory
     */
    public function __construct(
        private readonly ModuleSettingsInterface $settings,
        private readonly ThresholdRules $rules,
        private readonly ThresholdsFactoryInterface $thresholdsFactory
    ) {
    }

    /**
     * The thresholds in force now
     *
     * @return ThresholdsInterface
     */
    public function current(): ThresholdsInterface
    {
        $pair = $this->rules->pairOrDefaults($this->settings->yesAt(), $this->settings->noAt());

        return $this->thresholdsFactory->create($pair['yesAt'], $pair['noAt']);
    }
}
