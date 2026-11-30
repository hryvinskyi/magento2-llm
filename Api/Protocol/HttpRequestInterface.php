<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Api\Protocol;

/**
 * One request a protocol asks the transport to send; immutable and valid by construction.
 *
 * The address is the connection's endpoint followed by the path and, when there is one, the query:
 * - the path starts with `/`, holds only RFC 3986 path characters and percent-escapes, has no `?`, no `#` and no
 *   `..` segment (also when the dots are percent-escaped), is at most MAX_PATH_LENGTH characters long and does
 *   not contain the connection's credential. A protocol cannot put a credential into an address: an address
 *   reaches access logs, proxy logs and an HTTP client's own error text;
 * - the query is a list of parameters the transport encodes by RFC 3986 and appends after `?`: at most
 *   MAX_QUERY_PARAMETERS of them, each name an HTTP token, each value printable ASCII, names and values together
 *   at most MAX_QUERY_LENGTH characters, and no name or value contains the connection's credential. It carries
 *   what a service reads from the address, such as a page cursor; it is never the place for a credential;
 * - a header name is an HTTP token, given once whatever its case; a value holds no CR, LF or NUL; `Host`,
 *   `Content-Length` and `Transfer-Encoding` are refused, because the transport sets what it must;
 * - only a method that carries a body has one, and it is at most MAX_BODY_BYTES bytes;
 * - the total timeout the protocol names is 0 (none) or 1–MAX_TOTAL_SECONDS seconds: an upper bound on the
 *   connection's timeout, never a way past it.
 *
 * The headers carry the credential, so a request follows the rules of the connection: it has no string form and
 * no JSON form, its debug output shows header names only, and serializing it throws.
 *
 * @api
 */
interface HttpRequestInterface
{
    public const MAX_PATH_LENGTH = 512;
    public const MAX_BODY_BYTES = 1048576;
    public const MAX_TOTAL_SECONDS = 120;
    public const MAX_QUERY_PARAMETERS = 8;
    public const MAX_QUERY_LENGTH = 1024;

    /**
     * The connection the request is sent over: its endpoint is the start of the address
     *
     * @return ConnectionInterface
     */
    public function getConnection(): ConnectionInterface;

    /**
     * The method
     *
     * @return HttpMethod
     */
    public function getMethod(): HttpMethod;

    /**
     * The path after the endpoint, starting with `/`
     *
     * @return string
     */
    public function getPath(): string;

    /**
     * The query parameters, by name, in the order given; empty for none
     *
     * @return array<string, string>
     */
    public function getQuery(): array;

    /**
     * The headers, by name as given; the values are for the request only
     *
     * @return array<string, string>
     */
    public function getHeaders(): array;

    /**
     * The body; empty for a method that carries none
     *
     * @return string
     */
    public function getBody(): string;

    /**
     * The total timeout in seconds, both attempts and the wait between them included; 0 for the transport's default
     *
     * The connection's timeout, which carries the store's setting; a timeout the protocol names is an upper bound on
     * it, so the smaller of the two counts. When only one of them is set it counts alone; only when both are 0 does
     * the transport's own default apply.
     *
     * @return int
     */
    public function getTotalSeconds(): int;
}
