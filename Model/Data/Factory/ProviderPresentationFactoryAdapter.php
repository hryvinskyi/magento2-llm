<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Data\Factory;

use Hryvinskyi\Llm\Api\Data\ProviderPresentationFactoryInterface;
use Hryvinskyi\Llm\Api\Data\ProviderPresentationInterface;
use Hryvinskyi\Llm\Api\Data\ProviderPresentationInterfaceFactory;

/**
 * Creates provider presentations through the factory Magento generates for ProviderPresentationInterface
 */
class ProviderPresentationFactoryAdapter implements ProviderPresentationFactoryInterface
{
    /**
     * @param ProviderPresentationInterfaceFactory $presentationFactory
     */
    public function __construct(
        private readonly ProviderPresentationInterfaceFactory $presentationFactory
    ) {
    }

    /**
     * @inheritDoc
     */
    public function create(
        string $description = '',
        string $icon = ProviderPresentationInterface::DEFAULT_ICON,
        string $keyHint = '',
        string $consoleHint = '',
        int $sortOrder = 0
    ): ProviderPresentationInterface {
        return $this->presentationFactory->create([
            'description' => $description,
            'icon' => $icon,
            'keyHint' => $keyHint,
            'consoleHint' => $consoleHint,
            'sortOrder' => $sortOrder,
        ]);
    }
}
