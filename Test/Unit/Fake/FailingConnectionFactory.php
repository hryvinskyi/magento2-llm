<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Test\Unit\Fake;

use Hryvinskyi\Llm\Api\Data\ProviderInterface;
use Hryvinskyi\Llm\Api\Protocol\ConnectionFactoryInterface;
use Hryvinskyi\Llm\Api\Protocol\ConnectionInterface;

/**
 * A connection factory that fails after it was handed the credential, to see what the failure carries
 */
class FailingConnectionFactory implements ConnectionFactoryInterface
{
    public function create(
        ProviderInterface $provider,
        string $endpoint,
        string $model,
        #[\SensitiveParameter] string $credential,
        int $timeoutSeconds = 0
    ): ConnectionInterface {
        throw new \RuntimeException(sprintf('No connection to %s could be built.', $provider->getCode()));
    }
}
