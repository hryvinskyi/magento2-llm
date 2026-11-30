<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Feature;

use Hryvinskyi\Llm\Api\Data\FeatureState;
use Hryvinskyi\Llm\Api\Data\FeatureStateInterface;
use Hryvinskyi\Llm\Api\Exception\InvalidRequestException;

/**
 * Creates the states of features
 */
interface FeatureStateFactoryInterface
{
    /**
     * A feature's state
     *
     * @param FeatureState $state
     * @param \DateTimeImmutable|null $since when the provider first refused the key; only with `key_refused`
     * @param \DateTimeImmutable|null $until when calls start again; with `budget_paused` and `daily_limit_reached`
     * @return FeatureStateInterface
     * @throws InvalidRequestException when a moment is given to a state it does not belong to, or an until is missing
     */
    public function create(
        FeatureState $state,
        ?\DateTimeImmutable $since = null,
        ?\DateTimeImmutable $until = null
    ): FeatureStateInterface;
}
