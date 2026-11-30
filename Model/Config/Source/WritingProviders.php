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
 * The providers that may write: an empty option and the providers that have the writing ability.
 *
 * A provider's label is a source phrase and is translated here, in the locale of the person reading.
 */
class WritingProviders implements OptionSourceInterface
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
        foreach ($this->providers->forAbility(Ability::Writing) as $code => $provider) {
            $options[] = ['value' => $code, 'label' => __($provider->getLabel())];
        }

        return $options;
    }
}
