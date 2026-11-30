<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Api\Data;

/**
 * A feature's state now, with the moments a button needs to say why it cannot run.
 *
 * Immutable and valid by construction: a "since" only with `key_refused`; an "until" with `budget_paused` and
 * `daily_limit_reached`, and with nothing else. Every moment is in UTC. Nothing in it names the provider, the
 * connection or the credential: a consumer words the state itself and links to the setup for details.
 *
 * @api
 */
interface FeatureStateInterface
{
    /**
     * The state
     *
     * @return FeatureState
     */
    public function getState(): FeatureState;

    /**
     * When the provider first refused the stored key; null for every other state, or when the moment is not known
     *
     * @return \DateTimeImmutable|null
     */
    public function getSince(): ?\DateTimeImmutable;

    /**
     * When calls start again by themselves; null for every state that does not end by itself
     *
     * The first instant of the next month for a paused budget, the next midnight for a spent daily limit.
     *
     * @return \DateTimeImmutable|null
     */
    public function getUntil(): ?\DateTimeImmutable;
}
