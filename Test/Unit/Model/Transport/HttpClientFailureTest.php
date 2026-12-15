<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Test\Unit\Model\Transport;

use Hryvinskyi\Llm\Api\Data\Ability;
use Hryvinskyi\Llm\Api\Protocol\HttpExchangeInterface;
use Hryvinskyi\Llm\Api\Protocol\HttpMethod;
use Hryvinskyi\Llm\Api\Protocol\TransportFailure;
use Hryvinskyi\Llm\Model\Clock\SystemClock;
use Hryvinskyi\Llm\Model\Data\Connection;
use Hryvinskyi\Llm\Model\Endpoint\EndpointRules;
use Hryvinskyi\Llm\Model\Transport\AddressRules;
use Hryvinskyi\Llm\Model\Transport\HttpClientAttempt;
use Hryvinskyi\Llm\Model\Transport\HttpClientTransport;
use Hryvinskyi\Llm\Model\Transport\HttpRequest;
use Hryvinskyi\Llm\Model\Transport\Redactor;
use Hryvinskyi\Llm\Test\Unit\Fake\DeploymentSettings;
use Hryvinskyi\Llm\Test\Unit\Fake\HostResolver;
use Hryvinskyi\Llm\Test\Unit\Fake\HttpExchangeFactory;
use Hryvinskyi\Llm\Test\Unit\Fake\Logger;
use Hryvinskyi\Llm\Test\Unit\Fake\ProviderFactory;
use Hryvinskyi\Llm\Test\Unit\Fake\Sleeper;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\Exception\TransportException;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Contracts\HttpClient\ResponseInterface;

/**
 * How each exception of the HTTP client becomes a failure of the exchange, through the client's own test double:
 * by its type, and by whether the request had gone out. The client's message names the address and the headers,
 * so none of it may reach a text the transport produces.
 */
class HttpClientFailureTest extends TestCase
{
    private const KEY = 'sk-test-credential-9c2e';
    private const HEADER_VALUE = 'header-value-4410';
    private const LEAK = 'Failed for "https://llm.test.example/v1/answer" with Authorization: Bearer ' . self::KEY
        . ', X-Test-Header: ' . self::HEADER_VALUE;

    /**
     * @var Sleeper
     */
    private Sleeper $sleeper;

    /**
     * @var Logger
     */
    private Logger $logger;

    /**
     * @var list<array{method: string, url: string, options: array<mixed>}>
     */
    private array $calls = [];

    protected function setUp(): void
    {
        $this->sleeper = new Sleeper();
        $this->logger = new Logger();
        $this->calls = [];
    }

    public function testAnErrorBeforeTheRequestWentOutIsAConnectFailureAndIsRetriedOnce(): void
    {
        $exchange = $this->send(fn (): ResponseInterface => new MockResponse('', ['error' => self::LEAK]));

        self::assertSame(TransportFailure::Connect, $exchange->getFailure());
        self::assertSame(2, $exchange->getAttempts());
        self::assertSame([1000], $this->sleeper->waits);
        $this->assertNothingLeaks($exchange);
    }

    public function testAnErrorAfterTheRequestWentOutIsAProtocolFailureAndIsNotRetried(): void
    {
        $exchange = $this->send(fn (): ResponseInterface => new MockResponse(
            $this->body('{"partial":', new TransportException(self::LEAK)),
            ['pretransfer_time' => 0.01]
        ));

        self::assertSame(TransportFailure::Protocol, $exchange->getFailure());
        self::assertSame(1, $exchange->getAttempts());
        self::assertSame([], $this->sleeper->waits);
        self::assertSame('', $exchange->getBody(), 'Nothing of a broken answer is kept.');
        $this->assertNothingLeaks($exchange);
    }

    public function testAnIdleTimeoutAfterTheRequestWentOutIsATimeoutAndIsNotRetried(): void
    {
        $exchange = $this->send(fn (): ResponseInterface => new MockResponse(
            $this->body('{"partial":', ''),
            ['pretransfer_time' => 0.01]
        ));

        self::assertSame(TransportFailure::Timeout, $exchange->getFailure());
        self::assertSame(1, $exchange->getAttempts());
        self::assertSame([], $this->sleeper->waits);
    }

    public function testAPostThatMayHaveBeenProcessedIsNotResentAfterAGatewayResponse(): void
    {
        $exchange = $this->send(
            fn (): ResponseInterface => new MockResponse('{}', ['http_code' => 504]),
            retryDeliveredResponses: false
        );

        self::assertSame(504, $exchange->getStatus());
        self::assertSame(1, $exchange->getAttempts());
        self::assertCount(1, $this->calls);
        self::assertSame([], $this->sleeper->waits);
    }

    public function testAnIdleTimeoutBeforeTheRequestWentOutIsAConnectFailure(): void
    {
        $exchange = $this->send(fn (): ResponseInterface => new MockResponse($this->body('')));

        self::assertSame(TransportFailure::Connect, $exchange->getFailure());
        self::assertSame(2, $exchange->getAttempts());
    }

    public function testAClientThatRefusesTheRequestIsAProtocolFailure(): void
    {
        $exchange = $this->send(static function (): ResponseInterface {
            throw new TransportException(self::LEAK);
        });

        self::assertSame(TransportFailure::Protocol, $exchange->getFailure());
        self::assertSame(1, $exchange->getAttempts());
        $this->assertNothingLeaks($exchange);
    }

    public function testEveryRuleOfThePortIsAnOptionOfEveryRequest(): void
    {
        $exchange = $this->send(fn (): ResponseInterface => new MockResponse('{}', ['http_code' => 200]), 7);

        self::assertTrue($exchange->isDelivered());
        self::assertCount(1, $this->calls);
        $call = $this->calls[0];
        $options = $call['options'];
        self::assertSame('POST', $call['method']);
        self::assertSame('https://llm.test.example/v1/answer', $call['url'], 'The address keeps the host name.');
        self::assertSame(0, $options['max_redirects']);
        self::assertSame(['llm.test.example' => '2001:db8::7'], $options['resolve']);
        self::assertSame('*', $options['no_proxy']);
        self::assertTrue($options['verify_peer']);
        self::assertTrue($options['verify_host']);
        self::assertEqualsWithDelta(7.0, $options['max_duration'], 0.001);
        self::assertEqualsWithDelta(7.0, $options['timeout'], 0.001);
        self::assertEqualsWithDelta(5.0, $options['max_connect_duration'], 0.001);
        self::assertFalse($options['buffer']);
        self::assertContains('Accept-Encoding: identity', $this->headerLines($options));
    }

    /**
     * The credential and the header value are in no detail and no log line
     *
     * @param HttpExchangeInterface $exchange
     * @return void
     */
    private function assertNothingLeaks(HttpExchangeInterface $exchange): void
    {
        self::assertNotSame('', $exchange->getDetail());
        self::assertStringNotContainsString(self::KEY, $exchange->getDetail());
        self::assertStringNotContainsString(self::HEADER_VALUE, $exchange->getDetail());
        self::assertStringNotContainsString('/v1/answer', $exchange->getDetail());
        self::assertCount(1, $this->logger->lines);
        foreach ($this->logger->lines as $line) {
            self::assertStringNotContainsString(self::KEY, $line);
            self::assertStringNotContainsString(self::HEADER_VALUE, $line);
            self::assertStringNotContainsString('/v1/answer', $line);
        }
    }

    /**
     * Send a POST to `https://llm.test.example/v1/answer`, which resolves to a public IPv6 address, through a mock
     * client answering each request with what the callback returns
     *
     * @param callable(): ResponseInterface $answer
     * @param int $totalSeconds
     * @param bool $retryDeliveredResponses
     * @return HttpExchangeInterface
     */
    private function send(
        callable $answer,
        int $totalSeconds = 0,
        bool $retryDeliveredResponses = true
    ): HttpExchangeInterface {
        $client = new MockHttpClient(
            function (string $method, string $url, array $options) use ($answer): ResponseInterface {
                $this->calls[] = ['method' => $method, 'url' => $url, 'options' => $options];

                return $answer();
            }
        );
        $clock = new SystemClock();
        $transport = new HttpClientTransport(
            new EndpointRules(),
            new AddressRules(),
            (new HostResolver())->answer('llm.test.example', '2001:db8::7'),
            new DeploymentSettings(false),
            new HttpClientAttempt($client, $clock),
            $this->sleeper,
            $clock,
            new Redactor(),
            new HttpExchangeFactory(),
            $this->logger,
            30,
            $retryDeliveredResponses
        );
        $provider = (new ProviderFactory())->create(
            'test_provider',
            'Test provider',
            'test_protocol',
            [Ability::Writing],
            'https://llm.test.example',
            'test-model',
            true,
            false
        );
        $connection = new Connection($provider, 'https://llm.test.example', 'test-model', self::KEY);

        return $transport->send(new HttpRequest(
            $connection,
            HttpMethod::Post,
            '/v1/answer',
            ['Authorization' => 'Bearer ' . self::KEY, 'X-Test-Header' => self::HEADER_VALUE],
            '{"question":"x"}',
            $totalSeconds
        ));
    }

    /**
     * A body that yields its parts in order: a string is data, an empty string an idle timeout, a throwable an error
     *
     * @param string|\Throwable ...$parts
     * @return \Generator<int, string|\Throwable>
     */
    private function body(string|\Throwable ...$parts): \Generator
    {
        foreach ($parts as $part) {
            yield $part;
        }
    }

    /**
     * The header lines the client was given
     *
     * @param array<mixed> $options
     * @return list<string>
     */
    private function headerLines(array $options): array
    {
        $headers = is_array($options['headers'] ?? null) ? $options['headers'] : [];

        return array_values(array_filter($headers, 'is_string'));
    }
}
