<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Api\Protocol;

/**
 * The one way a protocol sends a request out of the store.
 *
 * An endpoint is typed by a merchant, so every request is one the server makes on someone's behalf. The transport
 * enforces, for every protocol:
 * - `https`, or plain `http` only to this machine; no other protocol, and no redirect is ever followed;
 * - the host is looked up once, every address it resolves to is checked, and the connection goes to the address
 *   that was checked: link-local (cloud metadata), unspecified and multicast addresses are always refused,
 *   private ranges unless the deployment configuration allows them;
 * - TLS verification is never switched off;
 * - a connect timeout and a total timeout that covers both attempts and the wait between them;
 * - a cap on the size of the answer and of its headers;
 * - exactly one retry, for a failure to connect and for a delivered 429, 502, 503 or 504; never after a timeout,
 *   because the service may have answered and billed the request;
 * - the credential and every header value are in no text it produces.
 *
 * It throws for nothing a network can do: every outcome is an exchange.
 *
 * @api
 */
interface HttpTransportInterface
{
    /**
     * Send a request
     *
     * @param HttpRequestInterface $request
     * @return HttpExchangeInterface
     */
    public function send(HttpRequestInterface $request): HttpExchangeInterface;
}
