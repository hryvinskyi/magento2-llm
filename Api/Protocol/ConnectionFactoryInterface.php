<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Api\Protocol;

use Hryvinskyi\Llm\Api\Data\ProviderInterface;
use Hryvinskyi\Llm\Api\Exception\InvalidRequestException;

/**
 * Creates connections, for one call each
 *
 * @api
 */
interface ConnectionFactoryInterface
{
    /**
     * A connection to a provider
     *
     * @param ProviderInterface $provider
     * @param string $endpoint
     * @param string $model
     * @param string $credential empty when none is set
     * @param int $timeoutSeconds the total timeout of a request that names none; 0 for the transport's default
     * @return ConnectionInterface
     * @throws InvalidRequestException when a value breaks the rules ConnectionInterface states; the message never
     *     carries the credential
     */
    public function create(
        ProviderInterface $provider,
        string $endpoint,
        string $model,
        #[\SensitiveParameter] string $credential,
        int $timeoutSeconds = 0
    ): ConnectionInterface;
}
