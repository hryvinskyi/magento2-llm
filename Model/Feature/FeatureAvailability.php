<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Feature;

use Hryvinskyi\Llm\Api\Data\Outcome;
use Hryvinskyi\Llm\Api\FeatureAvailabilityInterface;
use Hryvinskyi\Llm\Api\FeatureStateReaderInterface;

/**
 * Whether a call for a feature would be sent: the feature's state (FeatureStateReaderInterface) as the outcome a call
 * stopped by it ends with (FeatureStateOutcomes) — `Off` when the module or the feature is switched off,
 * `NotConfigured` when no connection can serve it or its provider refused the stored key, `OverBudget` when the
 * money budget pauses it or its daily limit is spent, null when it is available.
 *
 * Answered through the state, so the two ports can never disagree. It only looks: it reserves no attempt and no
 * money, so a call that follows can still find either spent by another process.
 */
class FeatureAvailability implements FeatureAvailabilityInterface
{
    /**
     * @param FeatureStateReaderInterface $states
     * @param FeatureStateOutcomes $outcomes
     */
    public function __construct(
        private readonly FeatureStateReaderInterface $states,
        private readonly FeatureStateOutcomes $outcomes
    ) {
    }

    /**
     * @inheritDoc
     */
    public function refusalFor(string $featureKey): ?Outcome
    {
        return $this->outcomes->outcomeOf($this->states->of($featureKey)->getState());
    }
}
