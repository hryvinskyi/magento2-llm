<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Api\Protocol;

/**
 * How an exchange with a provider ends a call before its body is read, the same for every protocol.
 *
 * - A transport failure ends the call with the failure's own value as the reason: `timeout` as `timed_out`, every
 *   other failure as `failed`.
 * - A delivered status other than ANSWERED_STATUS ends it as `failed` with one of the status reasons of
 *   Hryvinskyi\Llm\Api\Data\ProtocolReasonInterface (`unauthorized`, `rate_limited`, `rejected`, `server_error`).
 * - ANSWERED_STATUS has no ending here: its body is the protocol's to read, and how that body ends a call (a
 *   refusal, a cut-off answer, a body it cannot read) is the protocol's own rule.
 * Nothing of what the provider answered becomes an outcome or a reason.
 *
 * @api
 */
interface ExchangeEndingsInterface
{
    /**
     * The status whose body holds an answer to read
     */
    public const ANSWERED_STATUS = 200;

    /**
     * How the exchange ends the call; null when it holds an answer to read
     *
     * @param HttpExchangeInterface $exchange
     * @return ExchangeEndingInterface|null
     */
    public function endingOf(HttpExchangeInterface $exchange): ?ExchangeEndingInterface;
}
