<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Transport;

use Hryvinskyi\Llm\Api\Protocol\HttpExchangeFactoryInterface;
use Hryvinskyi\Llm\Api\Protocol\HttpExchangeInterface;
use Hryvinskyi\Llm\Api\Protocol\HttpRequestInterface;
use Hryvinskyi\Llm\Api\Protocol\HttpTransportInterface;
use Hryvinskyi\Llm\Api\Protocol\TransportFailure;
use Hryvinskyi\Llm\Model\Clock\ClockInterface;
use Hryvinskyi\Llm\Model\Endpoint\EndpointRules;
use Hryvinskyi\Llm\Model\Settings\DeploymentSettingsInterface;
use Psr\Log\LoggerInterface;

/**
 * Sends a request through an HTTP client, enforcing the outbound rules HttpTransportInterface states.
 *
 * - The endpoint is checked against the endpoint grammar again: a connection may be built by any caller.
 * - The host is looked up once, by the module's own resolver; when any address it resolves to is refused, IPv4 or
 *   IPv6, nothing is sent. The connection is pinned to the first address, so a second lookup cannot move the
 *   request, while the host name still goes into TLS and the Host header. Plain `http` goes only to a loopback
 *   address, whatever the name says.
 * - One attempt is sent by HttpClientAttempt, which sets the client's options for every other rule: no redirect,
 *   no proxy, TLS verification on, the timeouts, and the caps on the answer.
 * - The connect timeout is the attempt's; the default total timeout is a constructor argument, and a request may
 *   ask for another. The total timeout covers both attempts and the wait between them, measured on the module's
 *   monotonic clock.
 * - One retry after a failure to connect, or after a delivered 429, 502, 503 or 504 when response retries are
 *   enabled. The retry follows Retry-After for whole seconds, or waits one second, and needs at least a second
 *   of the total timeout left after that wait. A timeout once the request was sent is terminal.
 * - Every detail text passes the redactor with the credential and every header value named; a failed call writes
 *   one log line with the provider, the endpoint's origin, the failure and the attempts — no path, no header, no
 *   body.
 *
 * @phpstan-import-type Attempt from HttpClientAttempt
 */
class HttpClientTransport implements HttpTransportInterface
{
    private const MAX_RETRY_AFTER_SECONDS = 3600;
    private const DEFAULT_WAIT_MS = 1000;
    private const MIN_RETRY_BUDGET_MS = 1000;

    /**
     * Delivered statuses worth one more attempt
     */
    private const RETRIED_STATUSES = [429 => true, 502 => true, 503 => true, 504 => true];

    /**
     * @param EndpointRules $endpointRules
     * @param AddressRules $addressRules
     * @param HostResolverInterface $hostResolver
     * @param DeploymentSettingsInterface $deploymentSettings
     * @param HttpClientAttempt $attempt
     * @param SleeperInterface $sleeper
     * @param ClockInterface $clock
     * @param Redactor $redactor
     * @param HttpExchangeFactoryInterface $exchangeFactory
     * @param LoggerInterface $logger
     * @param int $totalSeconds the total timeout of a request that names none and whose connection carries none;
     *     a resolved connection carries the store's timeout setting, which is what normally decides
     * @param bool $retryDeliveredResponses allow retry when the provider may already have processed the request
     */
    public function __construct(
        private readonly EndpointRules $endpointRules,
        private readonly AddressRules $addressRules,
        private readonly HostResolverInterface $hostResolver,
        private readonly DeploymentSettingsInterface $deploymentSettings,
        private readonly HttpClientAttempt $attempt,
        private readonly SleeperInterface $sleeper,
        private readonly ClockInterface $clock,
        private readonly Redactor $redactor,
        private readonly HttpExchangeFactoryInterface $exchangeFactory,
        private readonly LoggerInterface $logger,
        private readonly int $totalSeconds = 30,
        private readonly bool $retryDeliveredResponses = true
    ) {
    }

    /**
     * @inheritDoc
     */
    public function send(HttpRequestInterface $request): HttpExchangeInterface
    {
        $endpoint = $request->getConnection()->getEndpoint();
        if (!$this->endpointRules->isValid($endpoint)) {
            return $this->failed(
                $request,
                TransportFailure::RefusedAddress,
                0,
                'The endpoint is not https://, or http:// to this machine.'
            );
        }
        $target = $this->endpointRules->targetOf($endpoint);
        $addresses = $this->hostResolver->resolve($target['host']);
        if ($addresses === []) {
            return $this->failed($request, TransportFailure::Connect, 0, 'The host did not resolve.');
        }
        $pinned = $this->pinnedAddress($addresses, $target['scheme']);
        if ($pinned === null) {
            return $this->failed(
                $request,
                TransportFailure::RefusedAddress,
                0,
                'The host resolves to an address the transport does not connect to.'
            );
        }
        $resolve = inet_pton($target['host']) === false ? [$target['host'] => (string) inet_ntop($pinned)] : [];

        return $this->exchange($request, $this->urlOf($request), $resolve);
    }

    /**
     * The address a request goes to: the endpoint, the path and, when there is one, the query encoded by RFC 3986
     *
     * @param HttpRequestInterface $request
     * @return string
     */
    private function urlOf(HttpRequestInterface $request): string
    {
        $url = $this->endpointRules->normalize($request->getConnection()->getEndpoint()) . $request->getPath();
        $query = $request->getQuery();

        return $query === [] ? $url : $url . '?' . http_build_query($query, '', '&', PHP_QUERY_RFC3986);
    }

    /**
     * Send the request, and send it once more when the first attempt allows it
     *
     * @param HttpRequestInterface $request
     * @param string $url
     * @param array<string,string> $resolve
     * @return HttpExchangeInterface
     */
    private function exchange(HttpRequestInterface $request, string $url, array $resolve): HttpExchangeInterface
    {
        $requested = $request->getTotalSeconds();
        $budgetMs = ($requested > 0 ? $requested : $this->totalSeconds) * 1000;
        $started = $this->clock->monotonicMs();
        $attempt = $this->attempt->send($request, $url, $resolve, $budgetMs);
        $attempts = 1;
        $waitMs = $this->retryWaitMs($attempt);
        if ($waitMs !== null) {
            $leftMs = $budgetMs - ($this->clock->monotonicMs() - $started);
            if ($leftMs - $waitMs >= self::MIN_RETRY_BUDGET_MS) {
                $this->sleeper->sleep($waitMs);
                $attempt = $this->attempt->send($request, $url, $resolve, $leftMs - $waitMs);
                $attempts = 2;
            }
        }
        if ($attempt['failure'] !== null) {
            return $this->failed($request, $attempt['failure'], $attempts, $attempt['detail']);
        }

        return $this->exchangeFactory->delivered(
            $attempt['status'],
            $attempt['body'],
            $attempt['headers'],
            $attempts,
            $this->redacted($request, $attempt['detail'])
        );
    }

    /**
     * The address to pin the connection to; null when the request must not be sent
     *
     * The first address, when every address the host resolves to is allowed and, for plain http, the first one
     * is this machine.
     *
     * @param list<string> $addresses packed
     * @param string $scheme
     * @return string|null
     */
    private function pinnedAddress(array $addresses, string $scheme): ?string
    {
        $privateAllowed = $this->deploymentSettings->allowsPrivateAddresses();
        foreach ($addresses as $address) {
            if (!$this->addressRules->permits($address, $privateAllowed)) {
                return null;
            }
        }
        $first = $addresses[0];

        return $scheme === 'https' || $this->addressRules->isLoopback($first) ? $first : null;
    }

    /**
     * How long to wait before the one retry; null when the attempt is not retried
     *
     * @param Attempt $attempt
     * @return int|null
     */
    private function retryWaitMs(array $attempt): ?int
    {
        $retried = $attempt['failure'] === TransportFailure::Connect
            || ($this->retryDeliveredResponses && $attempt['failure'] === null
                && isset(self::RETRIED_STATUSES[$attempt['status']]));
        if (!$retried) {
            return null;
        }
        $retryAfter = trim($attempt['headers']['retry-after'] ?? '');
        $wholeSeconds = ctype_digit($retryAfter) && strlen($retryAfter) <= 4;

        return $wholeSeconds && (int) $retryAfter <= self::MAX_RETRY_AFTER_SECONDS
            ? (int) $retryAfter * 1000
            : self::DEFAULT_WAIT_MS;
    }

    /**
     * A failed exchange, logged once
     *
     * @param HttpRequestInterface $request
     * @param TransportFailure $failure
     * @param int $attempts
     * @param string $detail
     * @return HttpExchangeInterface
     */
    private function failed(
        HttpRequestInterface $request,
        TransportFailure $failure,
        int $attempts,
        string $detail
    ): HttpExchangeInterface {
        $detail = $this->redacted($request, $detail);
        $connection = $request->getConnection();
        $endpoint = $connection->getEndpoint();
        $this->logger->warning('A request to an AI provider failed.', [
            'provider' => $connection->getProvider()->getCode(),
            'origin' => $this->endpointRules->isValid($endpoint)
                ? $this->endpointRules->originOf($endpoint)
                : '(not an endpoint)',
            'failure' => $failure->value,
            'attempts' => $attempts,
            'detail' => $detail,
        ]);

        return $this->exchangeFactory->failed($failure, $attempts, $detail);
    }

    /**
     * A text without the credential and without any header value of the request
     *
     * @param HttpRequestInterface $request
     * @param string $text
     * @return string
     */
    private function redacted(HttpRequestInterface $request, string $text): string
    {
        return $this->redactor->redact(
            $text,
            [$request->getConnection()->getCredential(), ...array_values($request->getHeaders())]
        );
    }
}
