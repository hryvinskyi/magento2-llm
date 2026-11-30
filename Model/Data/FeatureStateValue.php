<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Data;

use Hryvinskyi\Llm\Api\Data\FeatureState;
use Hryvinskyi\Llm\Api\Data\FeatureStateInterface;
use Hryvinskyi\Llm\Api\Exception\InvalidRequestException;

/**
 * A feature's state now; built through the module's feature state factory.
 *
 * The moments come last and default to null, so the factory adapter leaves out the ones there are not: the compiled
 * object manager reads a null it is handed for a class-typed parameter as "not given".
 */
class FeatureStateValue implements FeatureStateInterface
{
    /**
     * The one state that may say since when
     */
    private const TAKES_SINCE = [
        FeatureState::KeyRefused->value => true,
    ];

    /**
     * The states that end by themselves, and so must say until when
     */
    private const NEEDS_UNTIL = [
        FeatureState::BudgetPaused->value => true,
        FeatureState::DailyLimitReached->value => true,
    ];

    /**
     * @param FeatureState $state
     * @param \DateTimeImmutable|null $since when the provider first refused the key; only with `key_refused`
     * @param \DateTimeImmutable|null $until when calls start again; with `budget_paused` and `daily_limit_reached`
     * @throws InvalidRequestException when a moment is given to a state it does not belong to, or an until is missing
     */
    public function __construct(
        private readonly FeatureState $state,
        private readonly ?\DateTimeImmutable $since = null,
        private readonly ?\DateTimeImmutable $until = null
    ) {
        if ($since !== null && !isset(self::TAKES_SINCE[$state->value])) {
            throw new InvalidRequestException(
                InvalidRequestException::REASON_FEATURE_STATE,
                sprintf('The state "%s" has no since; only key_refused has one.', $state->value)
            );
        }
        if (($until !== null) !== isset(self::NEEDS_UNTIL[$state->value])) {
            throw new InvalidRequestException(
                InvalidRequestException::REASON_FEATURE_STATE,
                sprintf(
                    'The state "%s" %s an until; budget_paused and daily_limit_reached have one, no other does.',
                    $state->value,
                    $until === null ? 'needs' : 'has no'
                )
            );
        }
    }

    /**
     * @inheritDoc
     */
    public function getState(): FeatureState
    {
        return $this->state;
    }

    /**
     * @inheritDoc
     */
    public function getSince(): ?\DateTimeImmutable
    {
        return $this->since;
    }

    /**
     * @inheritDoc
     */
    public function getUntil(): ?\DateTimeImmutable
    {
        return $this->until;
    }
}
