<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Data\Factory;

use Hryvinskyi\Llm\Api\Data\ConnectionRefusal;
use Hryvinskyi\Llm\Api\Data\ProviderStatusFactoryInterface;
use Hryvinskyi\Llm\Api\Data\ProviderStatusInterface;
use Hryvinskyi\Llm\Api\Data\ProviderStatusInterfaceFactory;

/**
 * Creates provider statuses through the factory Magento generates for ProviderStatusInterface.
 *
 * A usable status leaves the refusal out rather than passing null: the compiled object manager reads a null
 * handed to an enum-typed parameter as "not given".
 */
class ProviderStatusFactoryAdapter implements ProviderStatusFactoryInterface
{
    /**
     * @param ProviderStatusInterfaceFactory $statusFactory
     */
    public function __construct(
        private readonly ProviderStatusInterfaceFactory $statusFactory
    ) {
    }

    /**
     * @inheritDoc
     */
    public function create(
        bool $credentialSet,
        string $boundOrigin,
        string $endpointOrigin,
        ?ConnectionRefusal $refusal = null
    ): ProviderStatusInterface {
        $arguments = [
            'credentialSet' => $credentialSet,
            'boundOrigin' => $boundOrigin,
            'endpointOrigin' => $endpointOrigin,
        ];
        if ($refusal !== null) {
            $arguments['refusal'] = $refusal;
        }

        return $this->statusFactory->create($arguments);
    }
}
