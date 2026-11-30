<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Config\Source;

use Hryvinskyi\Llm\Api\Data\Ability;
use Hryvinskyi\Llm\Api\ProviderRegistryInterface;
use Magento\Framework\Data\OptionSourceInterface;
use Magento\Framework\Phrase;

/**
 * The providers that may answer typed questions: an empty option, the providers that have the decision ability,
 * then the writing providers that estimate the probabilities, marked as estimating.
 *
 * A provider's label is a source phrase and is translated here, in the locale of the person reading.
 */
class DecisionProviders implements OptionSourceInterface
{
    /**
     * @param ProviderRegistryInterface $providers
     */
    public function __construct(
        private readonly ProviderRegistryInterface $providers
    ) {
    }

    /**
     * The options, the empty one first
     *
     * @return list<array{value: string, label: Phrase}>
     */
    public function toOptionArray(): array
    {
        $options = [['value' => '', 'label' => __('No provider')]];
        foreach ($this->providers->forAbility(Ability::Decision) as $code => $provider) {
            $options[] = ['value' => $code, 'label' => __($provider->getLabel())];
        }
        foreach ($this->providers->forDecisionByEstimate() as $code => $provider) {
            $options[] = ['value' => $code, 'label' => __('%1 (estimates)', __($provider->getLabel()))];
        }

        return $options;
    }
}
