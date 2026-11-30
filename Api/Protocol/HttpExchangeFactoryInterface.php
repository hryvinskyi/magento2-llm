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
 * Creates exchanges: what a transport returns
 *
 * @api
 */
interface HttpExchangeFactoryInterface
{
    /**
     * An HTTP answer received in full
     *
     * @param int $status
     * @param string $body
     * @param array<string,string> $headers by name; only HttpExchangeInterface::KEPT_HEADERS are kept
     * @param int $attempts
     * @param string $detail already redacted
     * @return HttpExchangeInterface
     * @throws InvalidRequestException when a value breaks the rules HttpExchangeInterface states
     */
    public function delivered(
        int $status,
        string $body,
        array $headers,
        int $attempts,
        string $detail
    ): HttpExchangeInterface;

    /**
     * No answer received in full
     *
     * @param TransportFailure $failure
     * @param int $attempts
     * @param string $detail already redacted
     * @return HttpExchangeInterface
     * @throws InvalidRequestException when a value breaks the rules HttpExchangeInterface states
     */
    public function failed(TransportFailure $failure, int $attempts, string $detail): HttpExchangeInterface;
}
