<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Api\Protocol;

/**
 * Why no HTTP answer was received in full:
 * - `refused_address`: the endpoint, or an address its host resolves to, is outside the transport's rules; nothing
 *   was sent;
 * - `connect`: the host lookup, the connection or the TLS handshake failed; the request was not sent;
 * - `timeout`: the total timeout passed after the request was sent; the service may have answered and billed it;
 * - `too_large`: the answer passed the size cap; nothing of it is kept;
 * - `protocol`: anything else the HTTP client reported.
 *
 * @api
 */
enum TransportFailure: string
{
    case RefusedAddress = 'refused_address';
    case Connect = 'connect';
    case Timeout = 'timeout';
    case TooLarge = 'too_large';
    case Protocol = 'protocol';
}
