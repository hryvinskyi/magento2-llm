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
 * The providers that can continue a conversation, with labels in the reader's locale.
 */
class ConversationProviders implements OptionSourceInterface
{
    /**
     * @param ProviderRegistryInterface $providers
     */
    public function __construct(
        private readonly ProviderRegistryInterface $providers
    ) {
    }

    /**
     * The selector choices, starting with the empty choice.
     *
     * @return list<array{value: string, label: Phrase}>
     */
    public function toOptionArray(): array
    {
        $options = [['value' => '', 'label' => __('No provider')]];
        foreach ($this->providers->forAbility(Ability::Conversation) as $code => $provider) {
            $options[] = ['value' => $code, 'label' => __($provider->getLabel())];
        }

        return $options;
    }
}
