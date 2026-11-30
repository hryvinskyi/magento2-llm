<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Test\Unit\Fake;

use Hryvinskyi\Llm\Api\Protocol\ConnectionInterface;
use Hryvinskyi\Llm\Api\Protocol\HttpMethod;
use Hryvinskyi\Llm\Api\Protocol\HttpRequestFactoryInterface;
use Hryvinskyi\Llm\Api\Protocol\HttpRequestInterface;
use Hryvinskyi\Llm\Model\Transport\HttpRequest;

/**
 * Builds real requests without the object manager
 */
class HttpRequestFactory implements HttpRequestFactoryInterface
{
    public function create(
        ConnectionInterface $connection,
        HttpMethod $method,
        string $path,
        #[\SensitiveParameter] array $headers,
        string $body = '',
        int $totalSeconds = 0,
        array $query = []
    ): HttpRequestInterface {
        return new HttpRequest($connection, $method, $path, $headers, $body, $totalSeconds, $query);
    }
}
