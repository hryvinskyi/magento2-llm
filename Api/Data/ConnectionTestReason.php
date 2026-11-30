<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Api\Data;

/**
 * What a connection test found, without what the endpoint answered.
 *
 * Answered: `ok` (2xx), `unauthorized` (401, 403), `not_found` (404), `rate_limited` (429), `server_error` (5xx),
 * `unexpected` (any other status). Not answered: `refused_address`, `connect`, `timeout`, `too_large`, `protocol`
 * (the transport's failures). Not sent: `not_configured` (the provider's settings refuse a connection),
 * `credential_required` (an endpoint was typed that the stored credential may not go to), `no_probe` (the
 * provider's protocol offers no test request), `unknown_provider`.
 *
 * @api
 */
enum ConnectionTestReason: string
{
    case Ok = 'ok';
    case Unauthorized = 'unauthorized';
    case NotFound = 'not_found';
    case RateLimited = 'rate_limited';
    case ServerError = 'server_error';
    case Unexpected = 'unexpected';
    case RefusedAddress = 'refused_address';
    case Connect = 'connect';
    case Timeout = 'timeout';
    case TooLarge = 'too_large';
    case Protocol = 'protocol';
    case NotConfigured = 'not_configured';
    case CredentialRequired = 'credential_required';
    case NoProbe = 'no_probe';
    case UnknownProvider = 'unknown_provider';
}
