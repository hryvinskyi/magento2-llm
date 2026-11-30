<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Api\Protocol;

use Hryvinskyi\Llm\Api\Exception\InvalidRequestException;

/**
 * A protocol's cheapest request, sent by the connection test to learn whether a provider answers.
 *
 * A protocol module adds its probe to the `probes` argument of Hryvinskyi\Llm\Model\Connection\ProbePool in its
 * global `etc/di.xml`, under its protocol code. What the endpoint answers is never shown: the test maps the
 * exchange to a reason. The probe should cost nothing or as little as the service allows (a model list, a
 * one-token request), because a merchant may press the button often.
 *
 * @api
 */
interface ConnectionProbeInterface
{
    /**
     * The request that tests a connection
     *
     * @param ConnectionInterface $connection
     * @return HttpRequestInterface
     * @throws InvalidRequestException
     */
    public function probe(ConnectionInterface $connection): HttpRequestInterface;
}
