<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Api;

use Hryvinskyi\Llm\Api\Data\Ability;
use Hryvinskyi\Llm\Api\Data\ProviderInterface;
use Hryvinskyi\Llm\Api\Exception\UnknownProviderException;

/**
 * The providers other modules declare through `di.xml`
 *
 * @api
 */
interface ProviderRegistryInterface
{
    /**
     * The provider declared under a code
     *
     * @param string $code
     * @return ProviderInterface
     * @throws UnknownProviderException
     */
    public function get(string $code): ProviderInterface;

    /**
     * Whether a provider is declared under a code
     *
     * @param string $code
     * @return bool
     */
    public function has(string $code): bool;

    /**
     * Every declared provider, by code
     *
     * @return array<string, ProviderInterface>
     */
    public function all(): array;

    /**
     * The providers that have the ability themselves, by code
     *
     * @param Ability $ability
     * @return array<string, ProviderInterface>
     */
    public function forAbility(Ability $ability): array;

    /**
     * The writing providers that have no decision ability, by code.
     *
     * A decision feature may be served by one of them: the core asks the writing model to estimate the
     * probabilities, and the result says so (`isEstimated()`). The settings screens list these beside
     * forAbility(Ability::Decision) for a decision feature and mark them as estimating.
     *
     * @return array<string, ProviderInterface>
     */
    public function forDecisionByEstimate(): array;
}
