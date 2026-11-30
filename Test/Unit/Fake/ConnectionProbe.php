<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Test\Unit\Fake;

use Hryvinskyi\Llm\Api\Protocol\ConnectionInterface;
use Hryvinskyi\Llm\Api\Protocol\ConnectionProbeInterface;
use Hryvinskyi\Llm\Api\Protocol\HttpMethod;
use Hryvinskyi\Llm\Api\Protocol\HttpRequestInterface;
use Hryvinskyi\Llm\Model\Transport\HttpRequest;

/**
 * A probe that asks for the models list with the credential in a bearer header
 */
class ConnectionProbe implements ConnectionProbeInterface
{
    public function probe(ConnectionInterface $connection): HttpRequestInterface
    {
        return new HttpRequest(
            $connection,
            HttpMethod::Get,
            '/v1/models',
            ['Authorization' => 'Bearer ' . $connection->getCredential()]
        );
    }
}
