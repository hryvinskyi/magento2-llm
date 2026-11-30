<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Data\Factory;

use Hryvinskyi\Llm\Api\Data\ProviderFactoryInterface;
use Hryvinskyi\Llm\Api\Data\ProviderInterface;
use Hryvinskyi\Llm\Api\Data\ProviderInterfaceFactory;

/**
 * Creates provider definitions through the factory Magento generates for ProviderInterface
 */
class ProviderFactoryAdapter implements ProviderFactoryInterface
{
    /**
     * @param ProviderInterfaceFactory $providerFactory
     */
    public function __construct(
        private readonly ProviderInterfaceFactory $providerFactory
    ) {
    }

    /**
     * @inheritDoc
     */
    public function create(
        string $code,
        string $label,
        string $protocol,
        array $abilities,
        string $defaultEndpoint,
        string $defaultModel,
        bool $requiresCredential,
        bool $requiresEndpoint
    ): ProviderInterface {
        return $this->providerFactory->create([
            'code' => $code,
            'label' => $label,
            'protocol' => $protocol,
            'abilities' => $abilities,
            'defaultEndpoint' => $defaultEndpoint,
            'defaultModel' => $defaultModel,
            'requiresCredential' => $requiresCredential,
            'requiresEndpoint' => $requiresEndpoint,
        ]);
    }
}
