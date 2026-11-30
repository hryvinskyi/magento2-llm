<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Api\Protocol;

use Hryvinskyi\Llm\Api\Data\ProviderInterface;

/**
 * A provider as this store configured it: where to send, which model, with which credential.
 *
 * Protocol side only: the core hands a connection to a protocol adapter for one call. A consumer of the decision
 * maker or the text writer never receives one. A connection is built for one call and is never cached, logged,
 * serialized or stored: it has no string form, is not JSON-serializable, leaves the credential out of its debug
 * output and refuses to be serialized. The endpoint is not empty; the model is empty or matches
 * ProviderInterface::MODEL_PATTERN; the credential is not empty when the provider requires one; the timeout is 0
 * or 1–HttpRequestInterface::MAX_TOTAL_SECONDS.
 *
 * @api
 */
interface ConnectionInterface
{
    /**
     * The provider's definition
     *
     * @return ProviderInterface
     */
    public function getProvider(): ProviderInterface;

    /**
     * Where the protocol sends its request
     *
     * @return string
     */
    public function getEndpoint(): string;

    /**
     * The model the request names; empty when the provider takes none
     *
     * @return string
     */
    public function getModel(): string;

    /**
     * The credential, for the request header only; empty when none is set
     *
     * @return string
     */
    public function getCredential(): string;

    /**
     * The total timeout, in seconds, of a request over this connection
     *
     * The store's setting, resolved with the connection; a timeout the protocol names may only shorten it. 0 for
     * the transport's default.
     *
     * @return int
     */
    public function getTimeoutSeconds(): int;
}
