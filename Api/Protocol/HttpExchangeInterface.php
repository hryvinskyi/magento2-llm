<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Api\Protocol;

/**
 * What came back from sending a request, as a value: the transport throws for nothing a network can do.
 *
 * Delivered: an HTTP answer was received in full, whatever its status; the status is 100–599, there is no failure
 * and at least one attempt. Not delivered: a failure, status 0, no body and no header; `refused_address` comes
 * with no attempt. At most two attempts.
 *
 * Of the answer's headers only KEPT_HEADERS are kept.
 *
 * @api
 */
interface HttpExchangeInterface
{
    /**
     * The answer headers a protocol may read, in lower case
     */
    public const KEPT_HEADERS = ['content-type', 'retry-after'];

    /**
     * Whether an HTTP answer was received in full
     *
     * @return bool
     */
    public function isDelivered(): bool;

    /**
     * The HTTP status; 0 unless delivered
     *
     * @return int
     */
    public function getStatus(): int;

    /**
     * The answer's body; empty unless delivered
     *
     * @return string
     */
    public function getBody(): string;

    /**
     * One of KEPT_HEADERS, looked up in any case; null when the answer had none
     *
     * @param string $name
     * @return string|null
     */
    public function getHeader(string $name): ?string;

    /**
     * Why nothing was delivered; null when an answer was
     *
     * @return TransportFailure|null
     */
    public function getFailure(): ?TransportFailure;

    /**
     * How many requests were sent: 0, 1 or 2. A daily limit counts these.
     *
     * @return int
     */
    public function getAttempts(): int;

    /**
     * A short text for a log line; never the body
     *
     * The credential and every header value of the request are taken out of it.
     *
     * @return string
     */
    public function getDetail(): string;
}
