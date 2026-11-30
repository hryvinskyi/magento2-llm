<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Usage\Answer;

use Hryvinskyi\Llm\Api\Data\FeatureStateInterface;

/**
 * A feature's state as the Usage page's answers carry it: the state's code, and its two moments in UTC
 *
 * @phpstan-type State array{state: string, since: string|null, until: string|null}
 */
class FeatureStateAnswer
{
    /**
     * @param UtcTimes $times
     */
    public function __construct(
        private readonly UtcTimes $times
    ) {
    }

    /**
     * The state as data
     *
     * @param FeatureStateInterface $state
     * @return State
     */
    public function of(FeatureStateInterface $state): array
    {
        return [
            'state' => $state->getState()->value,
            'since' => $this->times->ofOptional($state->getSince()),
            'until' => $this->times->ofOptional($state->getUntil()),
        ];
    }
}
