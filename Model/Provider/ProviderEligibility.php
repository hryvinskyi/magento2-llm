<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Provider;

use Hryvinskyi\Llm\Api\Data\Ability;
use Hryvinskyi\Llm\Api\ProviderRegistryInterface;

/**
 * Which providers may serve a feature of an ability: those that have the ability, and for a decision also the
 * writing providers that estimate the probabilities. A code no provider is declared under serves nothing.
 */
class ProviderEligibility
{
    /**
     * @param ProviderRegistryInterface $providers
     */
    public function __construct(
        private readonly ProviderRegistryInterface $providers
    ) {
    }

    /**
     * Whether the provider declared under a code can serve a feature of the ability
     *
     * @param string $providerCode
     * @param Ability $ability
     * @return bool
     */
    public function canServe(string $providerCode, Ability $ability): bool
    {
        if (isset($this->providers->forAbility($ability)[$providerCode])) {
            return true;
        }

        return $ability === Ability::Decision && isset($this->providers->forDecisionByEstimate()[$providerCode]);
    }
}
