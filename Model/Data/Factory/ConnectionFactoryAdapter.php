<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Data\Factory;

use Hryvinskyi\Llm\Api\Data\ProviderInterface;
use Hryvinskyi\Llm\Api\Protocol\ConnectionFactoryInterface;
use Hryvinskyi\Llm\Api\Protocol\ConnectionInterface;
use Hryvinskyi\Llm\Api\Protocol\ConnectionInterfaceFactory;

/**
 * Creates connections through the factory Magento generates for ConnectionInterface.
 *
 * The credential reaches the generated factory inside its argument array, which a stack trace prints as `Array`.
 */
class ConnectionFactoryAdapter implements ConnectionFactoryInterface
{
    /**
     * @param ConnectionInterfaceFactory $connectionFactory
     */
    public function __construct(
        private readonly ConnectionInterfaceFactory $connectionFactory
    ) {
    }

    /**
     * @inheritDoc
     */
    public function create(
        ProviderInterface $provider,
        string $endpoint,
        string $model,
        #[\SensitiveParameter] string $credential,
        int $timeoutSeconds = 0
    ): ConnectionInterface {
        return $this->connectionFactory->create([
            'provider' => $provider,
            'endpoint' => $endpoint,
            'model' => $model,
            'credential' => $credential,
            'timeoutSeconds' => $timeoutSeconds,
        ]);
    }
}
