<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Data\Factory;

use Hryvinskyi\Llm\Api\Protocol\ConnectionInterface;
use Hryvinskyi\Llm\Api\Protocol\HttpMethod;
use Hryvinskyi\Llm\Api\Protocol\HttpRequestFactoryInterface;
use Hryvinskyi\Llm\Api\Protocol\HttpRequestInterface;
use Hryvinskyi\Llm\Api\Protocol\HttpRequestInterfaceFactory;

/**
 * Creates requests through the factory Magento generates for HttpRequestInterface.
 *
 * The headers reach the generated factory inside its argument array, which a stack trace prints as `Array`.
 */
class HttpRequestFactoryAdapter implements HttpRequestFactoryInterface
{
    /**
     * @param HttpRequestInterfaceFactory $requestFactory
     */
    public function __construct(
        private readonly HttpRequestInterfaceFactory $requestFactory
    ) {
    }

    /**
     * @inheritDoc
     */
    public function create(
        ConnectionInterface $connection,
        HttpMethod $method,
        string $path,
        #[\SensitiveParameter] array $headers,
        string $body = '',
        int $totalSeconds = 0,
        array $query = []
    ): HttpRequestInterface {
        return $this->requestFactory->create([
            'connection' => $connection,
            'method' => $method,
            'path' => $path,
            'headers' => $headers,
            'body' => $body,
            'totalSeconds' => $totalSeconds,
            'query' => $query,
        ]);
    }
}
