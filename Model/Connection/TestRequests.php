<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Connection;

use Hryvinskyi\Llm\Api\Exception\InvalidRequestException;
use Hryvinskyi\Llm\Api\Protocol\ConnectionInterface;
use Hryvinskyi\Llm\Api\Protocol\HttpRequestFactoryInterface;
use Hryvinskyi\Llm\Api\Protocol\HttpRequestInterface;

/**
 * Turns the request a protocol built for a connection test into the one the test sends.
 *
 * The method, path, query, headers and body are the protocol's; the connection is the one the connection rule allowed
 * for the test, so the request goes nowhere else, and the total timeout is the test's, whatever the protocol set.
 * The request is built again through the request factory, so every rule a request keeps is checked again.
 */
class TestRequests
{
    /**
     * @param HttpRequestFactoryInterface $requests
     */
    public function __construct(
        private readonly HttpRequestFactoryInterface $requests
    ) {
    }

    /**
     * The request the test sends
     *
     * @param HttpRequestInterface $request what the protocol built
     * @param ConnectionInterface $connection the connection the test was allowed to build
     * @param int $totalSeconds the test's total timeout
     * @return HttpRequestInterface
     * @throws InvalidRequestException when the protocol's request breaks a rule of a request
     */
    public function forTest(
        HttpRequestInterface $request,
        ConnectionInterface $connection,
        int $totalSeconds
    ): HttpRequestInterface {
        return $this->requests->create(
            $connection,
            $request->getMethod(),
            $request->getPath(),
            $request->getHeaders(),
            $request->getBody(),
            $totalSeconds,
            $request->getQuery()
        );
    }
}
