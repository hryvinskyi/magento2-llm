<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Transport;

use Hryvinskyi\Llm\Api\Exception\InvalidRequestException;
use Hryvinskyi\Llm\Api\Protocol\ConnectionInterface;
use Hryvinskyi\Llm\Api\Protocol\HttpMethod;
use Hryvinskyi\Llm\Api\Protocol\HttpRequestInterface;

/**
 * A request a protocol sends through the transport, valid by construction; built through
 * HttpRequestFactoryInterface.
 *
 * The header values never show up where a request can be printed or stored:
 * - the constructor marks them #[\SensitiveParameter], so a stack trace shows a placeholder for them;
 * - `var_dump()` and `print_r()` go through __debugInfo, which lists header names only;
 * - they are kept inside a closure rather than in an array property, so `var_export()` prints no trace of them;
 * - there is no string form and no JSON form (a JSON encoding holds no property at all);
 * - serializing a request throws, and so does unserializing one.
 * No refusal message repeats a header value, a query value or the credential. The query is checked like the path:
 * it carries what a service reads from the address and is refused when a name or value holds the credential, so
 * a credential never reaches an address.
 *
 * The total timeout is the connection's — the store's setting — and a timeout the protocol names is an upper bound
 * on it: the smaller of the two counts, so the merchant's setting holds for every provider and a protocol may only
 * shorten it. A protocol that names none gets the connection's; only when neither names one does the transport's
 * own default apply.
 */
class HttpRequest implements HttpRequestInterface
{
    /**
     * An HTTP token: the grammar of a header name
     */
    private const HEADER_NAME_PATTERN = '/^[!#$%&\'*+.^_`|~0-9A-Za-z-]+$/D';

    /**
     * RFC 3986 path characters and percent-escapes, starting with `/`
     */
    private const PATH_PATTERN = '#^/(?:[A-Za-z0-9\-._~!$&\'()*+,;=:@/]|%[0-9A-Fa-f]{2})*$#D';

    /**
     * Headers the transport sets itself, in lower case
     */
    private const RESERVED_HEADERS = ['host' => true, 'content-length' => true, 'transfer-encoding' => true];

    /**
     * Printable ASCII: the grammar of a query value
     */
    private const QUERY_VALUE_PATTERN = '/^[\x20-\x7E]*$/D';

    /**
     * @var array<string, string>
     */
    private readonly array $query;

    /**
     * @var \Closure(): array<string, string>
     */
    private readonly \Closure $headers;

    /**
     * @param ConnectionInterface $connection
     * @param HttpMethod $method
     * @param string $path
     * @param array<mixed> $headers header name => value
     * @param string $body
     * @param int $totalSeconds the protocol's upper bound on the connection's timeout; 0 for none
     * @param array<mixed> $query parameter name => value
     * @throws InvalidRequestException
     */
    public function __construct(
        private readonly ConnectionInterface $connection,
        private readonly HttpMethod $method,
        private readonly string $path,
        #[\SensitiveParameter] array $headers,
        private readonly string $body = '',
        private readonly int $totalSeconds = 0,
        array $query = []
    ) {
        $this->checkPath($path, $connection->getCredential());
        $this->query = $this->validQuery($query, $connection->getCredential());
        $valid = $this->validHeaders($headers);
        $this->checkBody($method, $body);
        if ($totalSeconds !== 0 && ($totalSeconds < 1 || $totalSeconds > self::MAX_TOTAL_SECONDS)) {
            throw new InvalidRequestException(
                InvalidRequestException::REASON_TIMEOUT,
                sprintf('A request\'s total timeout is 0 for the default or 1 to %d seconds.', self::MAX_TOTAL_SECONDS)
            );
        }
        $this->headers = static fn (): array => $valid;
    }

    /**
     * @inheritDoc
     */
    public function getConnection(): ConnectionInterface
    {
        return $this->connection;
    }

    /**
     * @inheritDoc
     */
    public function getMethod(): HttpMethod
    {
        return $this->method;
    }

    /**
     * @inheritDoc
     */
    public function getPath(): string
    {
        return $this->path;
    }

    /**
     * @inheritDoc
     */
    public function getQuery(): array
    {
        return $this->query;
    }

    /**
     * @inheritDoc
     */
    public function getHeaders(): array
    {
        return ($this->headers)();
    }

    /**
     * @inheritDoc
     */
    public function getBody(): string
    {
        return $this->body;
    }

    /**
     * @inheritDoc
     */
    public function getTotalSeconds(): int
    {
        $connectionSeconds = $this->connection->getTimeoutSeconds();
        if ($this->totalSeconds === 0 || $connectionSeconds === 0) {
            return max($this->totalSeconds, $connectionSeconds);
        }

        return min($this->totalSeconds, $connectionSeconds);
    }

    /**
     * What `var_dump()` and `print_r()` show: the header names, never their values, and the size of the body
     *
     * @return array<string, string|int|list<string>>
     */
    public function __debugInfo(): array
    {
        return [
            'provider' => $this->connection->getProvider()->getCode(),
            'endpoint' => $this->connection->getEndpoint(),
            'method' => $this->method->value,
            'path' => $this->path,
            'queryNames' => array_keys($this->query),
            'headerNames' => array_keys($this->getHeaders()),
            'bodyBytes' => strlen($this->body),
            'totalSeconds' => $this->getTotalSeconds(),
        ];
    }

    /**
     * A request carries a credential and is never stored
     *
     * @return array<string, mixed>
     * @throws \LogicException always
     */
    public function __serialize(): array
    {
        throw new \LogicException('A request carries a credential and cannot be serialized.');
    }

    /**
     * A request is never restored from stored data
     *
     * @param array<string,mixed> $data
     * @return void
     * @throws \LogicException always
     */
    public function __unserialize(array $data): void
    {
        throw new \LogicException('A request cannot be unserialized.');
    }

    /**
     * Refuse a path outside the grammar, a `..` segment, an overlong path and a path holding the credential
     *
     * @param string $path
     * @param string $credential
     * @return void
     * @throws InvalidRequestException
     */
    private function checkPath(string $path, #[\SensitiveParameter] string $credential): void
    {
        if (strlen($path) > self::MAX_PATH_LENGTH || preg_match(self::PATH_PATTERN, $path) !== 1) {
            throw new InvalidRequestException(
                InvalidRequestException::REASON_PATH,
                sprintf(
                    'A request path starts with "/", holds only path characters and percent-escapes (no query,'
                    . ' no fragment) and is at most %d characters long.',
                    self::MAX_PATH_LENGTH
                )
            );
        }
        foreach (explode('/', $path) as $segment) {
            if (str_ireplace('%2e', '.', $segment) === '..') {
                throw new InvalidRequestException(
                    InvalidRequestException::REASON_PATH,
                    'A request path has no ".." segment.'
                );
            }
        }
        if (strlen($credential) >= Redactor::MIN_LENGTH && str_contains($path, $credential)) {
            throw new InvalidRequestException(
                InvalidRequestException::REASON_PATH,
                'A credential travels in a header, never in the request path.'
            );
        }
    }

    /**
     * The query parameters, each checked; a refusal names no value
     *
     * @param array<mixed> $query
     * @param string $credential
     * @return array<string, string>
     * @throws InvalidRequestException
     */
    private function validQuery(array $query, #[\SensitiveParameter] string $credential): array
    {
        if (count($query) > self::MAX_QUERY_PARAMETERS) {
            $this->refuseQuery(sprintf('A request has at most %d query parameters.', self::MAX_QUERY_PARAMETERS));
        }
        $valid = [];
        $length = 0;
        foreach ($query as $name => $value) {
            $name = (string) $name;
            if (preg_match(self::HEADER_NAME_PATTERN, $name) !== 1) {
                $this->refuseQuery('A query parameter name is an HTTP token.');
            }
            if (!is_string($value) || preg_match(self::QUERY_VALUE_PATTERN, $value) !== 1) {
                $this->refuseQuery(sprintf('The value of query parameter "%s" is printable ASCII.', $name));
            }
            if (strlen($credential) >= Redactor::MIN_LENGTH
                && (str_contains($name, $credential) || str_contains($value, $credential))
            ) {
                $this->refuseQuery('A credential travels in a header, never in the query.');
            }
            $length += strlen($name) + strlen($value);
            $valid[$name] = $value;
        }
        if ($length > self::MAX_QUERY_LENGTH) {
            $this->refuseQuery(
                sprintf('The query parameters are at most %d characters together.', self::MAX_QUERY_LENGTH)
            );
        }

        return $valid;
    }

    /**
     * Refuse a query that breaks a rule
     *
     * @param string $problem
     * @return never
     * @throws InvalidRequestException
     */
    private function refuseQuery(string $problem): never
    {
        throw new InvalidRequestException(InvalidRequestException::REASON_QUERY, $problem);
    }

    /**
     * The headers, each checked; a refusal names the header, never its value
     *
     * @param array<mixed> $headers
     * @return array<string, string>
     * @throws InvalidRequestException
     */
    private function validHeaders(#[\SensitiveParameter] array $headers): array
    {
        $valid = [];
        $seen = [];
        foreach ($headers as $name => $value) {
            $name = (string) $name;
            if (preg_match(self::HEADER_NAME_PATTERN, $name) !== 1) {
                throw new InvalidRequestException(
                    InvalidRequestException::REASON_HEADER,
                    'A request header name is an HTTP token.'
                );
            }
            $lowerName = strtolower($name);
            if (isset(self::RESERVED_HEADERS[$lowerName]) || isset($seen[$lowerName])) {
                throw new InvalidRequestException(
                    InvalidRequestException::REASON_HEADER,
                    sprintf(
                        'Header "%s" is given twice or is one the transport sets itself (Host, Content-Length,'
                        . ' Transfer-Encoding).',
                        $name
                    )
                );
            }
            if (!is_string($value) || strpbrk($value, "\r\n\0") !== false) {
                throw new InvalidRequestException(
                    InvalidRequestException::REASON_HEADER,
                    sprintf('The value of header "%s" is a string without CR, LF or NUL.', $name)
                );
            }
            $seen[$lowerName] = true;
            $valid[$name] = $value;
        }

        return $valid;
    }

    /**
     * Refuse a body for a method that carries none, and a body over the cap
     *
     * @param HttpMethod $method
     * @param string $body
     * @return void
     * @throws InvalidRequestException
     */
    private function checkBody(HttpMethod $method, string $body): void
    {
        if ($body !== '' && !$method->carriesBody()) {
            throw new InvalidRequestException(
                InvalidRequestException::REASON_BODY,
                sprintf('A %s request carries no body.', $method->value)
            );
        }
        if (strlen($body) > self::MAX_BODY_BYTES) {
            throw new InvalidRequestException(
                InvalidRequestException::REASON_BODY,
                sprintf('A request body is at most %d bytes.', self::MAX_BODY_BYTES)
            );
        }
    }
}
