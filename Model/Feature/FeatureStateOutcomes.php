<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Feature;

use Hryvinskyi\Llm\Api\Data\CoreReasonInterface;
use Hryvinskyi\Llm\Api\Data\FeatureState;
use Hryvinskyi\Llm\Api\Data\Outcome;

/**
 * What a call ends with when a feature's state stops it: the outcome and the core reason, one pair per state.
 *
 * The call flow ends a call by it and FeatureAvailabilityInterface answers by it, so a call result, a feature's
 * state and the availability of a feature always name the same thing. `available` stops nothing.
 */
class FeatureStateOutcomes
{
    /**
     * The outcome of a call each stopping state ends with
     */
    private const OUTCOMES = [
        FeatureState::ModuleOff->value => Outcome::Off,
        FeatureState::FeatureOff->value => Outcome::Off,
        FeatureState::NotConfigured->value => Outcome::NotConfigured,
        FeatureState::KeyRefused->value => Outcome::NotConfigured,
        FeatureState::BudgetPaused->value => Outcome::OverBudget,
        FeatureState::DailyLimitReached->value => Outcome::OverBudget,
    ];

    /**
     * The reason a call stopped by each state carries; a state not listed carries none
     */
    private const REASONS = [
        FeatureState::ModuleOff->value => CoreReasonInterface::MODULE_OFF,
        FeatureState::FeatureOff->value => CoreReasonInterface::FEATURE_OFF,
        FeatureState::KeyRefused->value => CoreReasonInterface::CREDENTIAL_REFUSED,
        FeatureState::BudgetPaused->value => CoreReasonInterface::MONTHLY_BUDGET,
        FeatureState::DailyLimitReached->value => CoreReasonInterface::DAILY_LIMIT,
    ];

    /**
     * The outcome a call stopped by the state ends with; null for `available`, which stops nothing
     *
     * @param FeatureState $state
     * @return Outcome|null
     */
    public function outcomeOf(FeatureState $state): ?Outcome
    {
        return self::OUTCOMES[$state->value] ?? null;
    }

    /**
     * The reason a call stopped by the state carries; empty when it carries none
     *
     * @param FeatureState $state
     * @return string
     */
    public function reasonOf(FeatureState $state): string
    {
        return self::REASONS[$state->value] ?? '';
    }
}
