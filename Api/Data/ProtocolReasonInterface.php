<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Api\Data;

/**
 * The reason codes more than one protocol adapter ends a call with, as a result's getReason() and its journal line
 * carry them.
 *
 * Beside these, a transport failure's value is a reason itself (Hryvinskyi\Llm\Api\Protocol\TransportFailure),
 * the core's own codes are CoreReasonInterface's, and a code only one protocol names is that protocol's to
 * document. Every code matches Outcome::REASON_PATTERN, and no code here means anything else in either of those
 * places. A consumer keys its own wording on the code.
 *
 * @api
 */
interface ProtocolReasonInterface
{
    /**
     * `failed`: the provider answered 401 or 403; the credential or its rights were refused
     */
    public const UNAUTHORIZED = 'unauthorized';

    /**
     * `failed`: the provider answered 429, after the transport's one retry
     */
    public const RATE_LIMITED = 'rate_limited';

    /**
     * `failed`: the provider answered another 4xx; it would not take the request
     */
    public const REJECTED = 'rejected';

    /**
     * `failed`: the provider answered a 5xx, or any other status but the one that holds an answer
     */
    public const SERVER_ERROR = 'server_error';

    /**
     * `failed`: the request could not be written for the provider (a schema that is not JSON); nothing was sent
     */
    public const UNENCODABLE_REQUEST = 'unencodable_request';

    /**
     * `malformed`: the answer's body is not the document the protocol reads
     */
    public const UNREADABLE_BODY = 'unreadable_body';

    /**
     * `refused`: the model declined to answer
     */
    public const REFUSAL = 'refusal';

    /**
     * `malformed`: the answer was cut off at the output cap
     */
    public const CUT_OFF = 'cut_off';

    /**
     * `malformed`: the answer stopped for another reason before it was whole
     */
    public const UNFINISHED = 'unfinished';

    /**
     * `malformed`: the answer holds no text, or only white space
     */
    public const NO_TEXT = 'no_text';

    /**
     * `malformed`: an answer bound to a schema is not a JSON object
     */
    public const NOT_JSON = 'not_json';

    /**
     * `malformed`: the answer holds the connection's credential, so it is never handed on
     */
    public const ECHOED_CREDENTIAL = 'echoed_credential';
}
