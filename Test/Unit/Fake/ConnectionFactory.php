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
use Hryvinskyi\Llm\Model\Data\Connection;

/**
 * Builds real connections without the object manager
 */
class ConnectionFactory implements ConnectionFactoryInterface
{
    public function create(
        ProviderInterface $provider,
        string $endpoint,
        string $model,
        #[\SensitiveParameter] string $credential,
        int $timeoutSeconds = 0
    ): ConnectionInterface {
        return new Connection($provider, $endpoint, $model, $credential, $timeoutSeconds);
    }
}
