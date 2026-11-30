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
use Hryvinskyi\Llm\Api\Protocol\ConnectionProbeInterface;
use Hryvinskyi\Llm\Api\Protocol\HttpExchangeInterface;
use Hryvinskyi\Llm\Api\Protocol\HttpTransportInterface;

/**
 * Sends a protocol's probe for a connection test: one request through the transport, over the test's connection
 * and with the test's timeout
 */
class Prober
{
    /**
     * @param HttpTransportInterface $transport
     * @param TestRequests $testRequests
     */
    public function __construct(
        private readonly HttpTransportInterface $transport,
        private readonly TestRequests $testRequests
    ) {
    }

    /**
     * Send the probe
     *
     * @param ConnectionProbeInterface $probe
     * @param ConnectionInterface $connection the connection the test was allowed to build
     * @param int $totalSeconds the test's total timeout
     * @return HttpExchangeInterface
     * @throws InvalidRequestException when the probe builds an invalid request: a programming error of the protocol
     *     module
     */
    public function send(
        ConnectionProbeInterface $probe,
        ConnectionInterface $connection,
        int $totalSeconds
    ): HttpExchangeInterface {
        return $this->transport->send(
            $this->testRequests->forTest($probe->probe($connection), $connection, $totalSeconds)
        );
    }
}
