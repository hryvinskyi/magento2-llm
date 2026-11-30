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
 * Creates the requests a protocol sends through the transport
 *
 * @api
 */
interface HttpRequestFactoryInterface
{
    /**
     * A request over a connection
     *
     * @param ConnectionInterface $connection
     * @param HttpMethod $method
     * @param string $path the path after the connection's endpoint, starting with `/`
     * @param array<string,string> $headers the credential goes here, never into the path
     * @param string $body
     * @param int $totalSeconds an upper bound on the connection's timeout (the store's setting); 0 for none
     * @param array<string,string> $query parameters the transport appends to the address; never the credential
     * @return HttpRequestInterface
     * @throws InvalidRequestException when a value breaks the rules HttpRequestInterface states; the message names
     *     no header value, no query value and no credential
     */
    public function create(
        ConnectionInterface $connection,
        HttpMethod $method,
        string $path,
        #[\SensitiveParameter] array $headers,
        string $body = '',
        int $totalSeconds = 0,
        array $query = []
    ): HttpRequestInterface;
}
