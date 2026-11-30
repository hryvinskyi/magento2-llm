<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Api\Protocol;

use Hryvinskyi\Llm\Api\Data\WritingRequestInterface;
use Hryvinskyi\Llm\Api\Data\WritingResultInterface;

/**
 * A wire protocol that writes: one adapter per protocol, in the protocol's own module, registered in the protocol
 * pool under its protocol code.
 *
 * The adapter answers a transport failure, a timeout, a refusal by the model and a body that cannot be read
 * with the matching outcome; it does not throw them. Whatever an adapter throws all the same, the core's text
 * writer turns into a `failed` result: nothing an adapter throws reaches a consumer.
 *
 * An adapter returns the outcome and may name the reason (`unanswered(…, $reason)`): a code such as
 * `unauthorized`, `rate_limited`, `server_error` or a transport failure's value, matching Outcome::REASON_PATTERN,
 * never a text taken from the wire. A consumer shows a person its own wording keyed by that code.
 *
 * @api
 */
interface WritingProtocolInterface
{
    /**
     * Send one writing request over the connection
     *
     * @param ConnectionInterface $connection
     * @param WritingRequestInterface $request
     * @return WritingResultInterface
     */
    public function write(ConnectionInterface $connection, WritingRequestInterface $request): WritingResultInterface;
}
