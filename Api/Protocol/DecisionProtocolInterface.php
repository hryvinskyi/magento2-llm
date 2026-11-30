<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Api\Protocol;

use Hryvinskyi\Llm\Api\Data\DecisionRequestInterface;
use Hryvinskyi\Llm\Api\Data\DecisionResultInterface;
use Hryvinskyi\Llm\Api\Data\ThresholdsInterface;

/**
 * A wire protocol that answers typed questions: one adapter per protocol, in the protocol's own module,
 * registered in the protocol pool under its protocol code.
 *
 * The adapter answers a transport failure, a timeout, a refusal by the model and a body that cannot be read
 * with the matching outcome; it does not throw them. An answer to one question that cannot be read is an
 * unreadable answer, and the call's other answers stand. Whatever an adapter throws all the same, the core's
 * decision maker turns into a `failed` result: nothing an adapter throws reaches a consumer.
 *
 * An adapter returns the outcome and may name the reason (`unanswered(…, $reason)`): a code such as
 * `unauthorized`, `rate_limited`, `server_error` or a transport failure's value, matching Outcome::REASON_PATTERN,
 * never a text taken from the wire. A consumer shows a person its own wording keyed by that code.
 *
 * @api
 */
interface DecisionProtocolInterface
{
    /**
     * Send one decision request over the connection
     *
     * @param ConnectionInterface $connection
     * @param DecisionRequestInterface $request
     * @param ThresholdsInterface $thresholds
     * @return DecisionResultInterface
     */
    public function decide(
        ConnectionInterface $connection,
        DecisionRequestInterface $request,
        ThresholdsInterface $thresholds
    ): DecisionResultInterface;
}
