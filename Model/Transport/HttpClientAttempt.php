<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Transport;

use Hryvinskyi\Llm\Api\Protocol\HttpExchangeInterface;
use Hryvinskyi\Llm\Api\Protocol\HttpRequestInterface;
use Hryvinskyi\Llm\Api\Protocol\TransportFailure;
use Hryvinskyi\Llm\Model\Clock\ClockInterface;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\Exception\TimeoutExceptionInterface;
use Symfony\Contracts\HttpClient\Exception\TransportExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Symfony\Contracts\HttpClient\ResponseInterface;

/**
 * Sends one attempt of a request through an HTTP client and reads the answer within the caps.
 *
 * Every option that carries a rule of the transport is set on each request, so a default the client was built
 * with cannot undo it:
 * - `max_redirects` 0: a 3xx is the answer, its Location is never requested;
 * - `resolve`: the host name connects to the address the transport checked, while the URL keeps the name, so it
 *   still goes into TLS and the Host header;
 * - `no_proxy` `*`: no proxy is used for any host, whatever the proxy variables of the environment say; a proxy
 *   would look the host up itself and the pinned address would not hold;
 * - `verify_peer` and `verify_host` on;
 * - `max_connect_duration` the connect timeout, `max_duration` and `timeout` the time left for this attempt;
 * - `buffer` off: the body is read as a stream, and the response is cancelled the moment the body passes
 *   MAX_BODY_BYTES or the headers pass MAX_HEADER_BYTES, so an answer of any size is never held whole;
 * - `Accept-Encoding: identity` unless the request names an encoding, so the cap counts the bytes that came over
 *   the wire.
 *
 * An exception of the client becomes a failure through a map keyed by the exception types of the client's
 * contract, read for an attempt whose request was not sent (the connection or its TLS handshake did not complete)
 * and for one whose request was; an error after the request was sent, once the attempt's time has run out, is a
 * timeout whatever its type. The client's message is never kept: it may carry the address and the headers.
 *
 * @phpstan-type Attempt array{
 *     failure: TransportFailure|null,
 *     status: int,
 *     body: string,
 *     headers: array<string, string>,
 *     detail: string
 * }
 */
class HttpClientAttempt
{
    public const MAX_BODY_BYTES = 1048576;
    public const MAX_HEADER_BYTES = 16384;

    /**
     * Exception type of the client's contract => the failure it is, before and after the request was sent; the
     * first type the exception is an instance of decides
     */
    private const FAILURES = [
        TimeoutExceptionInterface::class => [
            'unsent' => TransportFailure::Connect,
            'sent' => TransportFailure::Timeout,
        ],
        TransportExceptionInterface::class => [
            'unsent' => TransportFailure::Connect,
            'sent' => TransportFailure::Protocol,
        ],
    ];

    /**
     * The text each failure is told by; never the client's own message
     */
    private const DETAILS = [
        'connect' => 'The connection or its TLS handshake did not complete; the request was not sent.',
        'timeout' => 'The time allowed ran out after the request was sent.',
        'too_large' => 'The answer passed %d bytes of body or %d bytes of headers.',
        'protocol' => 'The HTTP client reported an error.',
    ];

    /**
     * @param HttpClientInterface $client
     * @param ClockInterface $clock
     * @param int $connectSeconds
     */
    public function __construct(
        private readonly HttpClientInterface $client,
        private readonly ClockInterface $clock,
        private readonly int $connectSeconds = 5
    ) {
    }

    /**
     * Send one attempt; throws for nothing the client or the network can do
     *
     * @param HttpRequestInterface $request
     * @param string $url
     * @param array<string,string> $resolve host => the address it connects to; empty for an IP address host
     * @param int $budgetMs the time this attempt may take, connection and answer included
     * @return Attempt
     */
    public function send(HttpRequestInterface $request, string $url, array $resolve, int $budgetMs): array
    {
        $started = $this->clock->monotonicMs();
        try {
            $response = $this->client->request(
                $request->getMethod()->value,
                $url,
                $this->options($request, $resolve, $budgetMs)
            );
        } catch (ExceptionInterface) {
            return $this->failed(TransportFailure::Protocol);
        }
        try {
            return $this->read($response);
        } catch (ExceptionInterface $exception) {
            $timeUp = $this->clock->monotonicMs() - $started >= $budgetMs;

            return $this->failed($this->failureOf($exception, $this->wasSent($response), $timeUp));
        } finally {
            $response->cancel();
        }
    }

    /**
     * Read the answer as a stream, within the caps
     *
     * @param ResponseInterface $response
     * @return Attempt
     * @throws ExceptionInterface
     */
    private function read(ResponseInterface $response): array
    {
        $status = 0;
        $headers = [];
        $body = '';
        foreach ($this->client->stream($response) as $chunk) {
            if ($chunk->isFirst()) {
                $received = $response->getHeaders(false);
                if ($this->headerBytes($response) > self::MAX_HEADER_BYTES) {
                    return $this->failed(TransportFailure::TooLarge);
                }
                $status = $response->getStatusCode();
                $headers = $this->keptHeaders($received);
                continue;
            }
            $content = $chunk->getContent();
            if (strlen($body) + strlen($content) > self::MAX_BODY_BYTES) {
                return $this->failed(TransportFailure::TooLarge);
            }
            $body .= $content;
        }
        if ($status < 100 || $status > 599) {
            return $this->failed(TransportFailure::Protocol);
        }

        return [
            'failure' => null,
            'status' => $status,
            'body' => $body,
            'headers' => $headers,
            'detail' => sprintf('HTTP %d', $status),
        ];
    }

    /**
     * The options of one attempt
     *
     * @param HttpRequestInterface $request
     * @param array<string,string> $resolve
     * @param int $budgetMs
     * @return array<string, mixed>
     */
    private function options(HttpRequestInterface $request, array $resolve, int $budgetMs): array
    {
        $method = $request->getMethod();
        $seconds = $budgetMs / 1000;

        return [
            'headers' => $this->headers($request),
            'body' => $method->carriesBody() ? $request->getBody() : '',
            'max_redirects' => 0,
            'resolve' => $resolve,
            'no_proxy' => '*',
            'verify_peer' => true,
            'verify_host' => true,
            'timeout' => $seconds,
            'max_duration' => $seconds,
            'max_connect_duration' => min($this->connectSeconds * 1000, $budgetMs) / 1000,
            'buffer' => false,
        ];
    }

    /**
     * The request's headers, asking for the body as it is unless the request names an encoding
     *
     * @param HttpRequestInterface $request
     * @return array<string, string>
     */
    private function headers(HttpRequestInterface $request): array
    {
        $headers = $request->getHeaders();
        $names = array_map('strtolower', array_map('strval', array_keys($headers)));

        return in_array('accept-encoding', $names, true) ? $headers : $headers + ['Accept-Encoding' => 'identity'];
    }

    /**
     * Which failure an exception of the client is
     *
     * @param ExceptionInterface $exception
     * @param bool $sent whether the request went out
     * @param bool $timeUp whether the attempt's time has run out
     * @return TransportFailure
     */
    private function failureOf(ExceptionInterface $exception, bool $sent, bool $timeUp): TransportFailure
    {
        if ($sent && $timeUp) {
            return TransportFailure::Timeout;
        }
        foreach (self::FAILURES as $type => $failures) {
            if ($exception instanceof $type) {
                return $failures[$sent ? 'sent' : 'unsent'];
            }
        }

        return TransportFailure::Protocol;
    }

    /**
     * Whether the connection, TLS included, was made and the request went out
     *
     * The client tells the moment the transfer started as `pretransfer_time`, named after curl_getinfo() as its
     * contract asks; it stays 0 while the connection is not ready.
     *
     * @param ResponseInterface $response
     * @return bool
     */
    private function wasSent(ResponseInterface $response): bool
    {
        $started = $response->getInfo('pretransfer_time');

        return (is_float($started) || is_int($started)) && $started > 0;
    }

    /**
     * The bytes of the answer's status line and header lines, line ends included
     *
     * @param ResponseInterface $response
     * @return int
     */
    private function headerBytes(ResponseInterface $response): int
    {
        $lines = $response->getInfo('response_headers');
        $bytes = 0;
        foreach (is_array($lines) ? $lines : [] as $line) {
            $bytes += is_string($line) ? strlen($line) + 2 : 0;
        }

        return $bytes;
    }

    /**
     * The headers a protocol may read, by lower-case name: the first value of each
     *
     * @param array<string,list<string>> $received keyed by lower-case name
     * @return array<string, string>
     */
    private function keptHeaders(array $received): array
    {
        $kept = [];
        foreach (HttpExchangeInterface::KEPT_HEADERS as $name) {
            if (isset($received[$name][0])) {
                $kept[$name] = $received[$name][0];
            }
        }

        return $kept;
    }

    /**
     * An attempt that delivered nothing
     *
     * @param TransportFailure $failure
     * @return Attempt
     */
    private function failed(TransportFailure $failure): array
    {
        return [
            'failure' => $failure,
            'status' => 0,
            'body' => '',
            'headers' => [],
            'detail' => sprintf(self::DETAILS[$failure->value] ?? '', self::MAX_BODY_BYTES, self::MAX_HEADER_BYTES),
        ];
    }
}
