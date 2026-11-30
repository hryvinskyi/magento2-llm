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
use Hryvinskyi\Llm\Api\Protocol\HttpRequestInterface;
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
use Hryvinskyi\Llm\Test\Unit\LoopbackServer;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\CurlHttpClient;

/**
 * The transport and the cURL-backed HTTP client, real, against PHP's built-in web server on loopback; the host
 * lookup and the wait before a retry are fakes, so nothing reaches the network and nothing sleeps but the server's
 * slow route
 */
#[RequiresPhpExtension('curl')]
class HttpClientTransportTest extends TestCase
{
    private const KEY = 'sk-test-credential-5f3a';
    private const HEADER_VALUE = 'header-value-7781';

    /**
     * The variables an HTTP client reads a proxy from
     */
    private const PROXY_VARIABLES = [
        'http_proxy',
        'HTTP_PROXY',
        'https_proxy',
        'HTTPS_PROXY',
        'all_proxy',
        'ALL_PROXY',
    ];
    private const NO_PROXY_VARIABLES = ['no_proxy', 'NO_PROXY'];

    /**
     * @var LoopbackServer
     */
    private LoopbackServer $server;

    /**
     * @var HostResolver
     */
    private HostResolver $resolver;

    /**
     * @var Sleeper
     */
    private Sleeper $sleeper;

    /**
     * @var Logger
     */
    private Logger $logger;

    protected function setUp(): void
    {
        $this->server = new LoopbackServer();
        $this->resolver = (new HostResolver())->answer(LoopbackServer::HOST, LoopbackServer::HOST);
        $this->sleeper = new Sleeper();
        $this->logger = new Logger();
    }

    protected function tearDown(): void
    {
        $this->server->stop();
    }

    public function testA200WithAJsonBodyIsDelivered(): void
    {
        $exchange = $this->send($this->request('/ok'));

        self::assertTrue($exchange->isDelivered());
        self::assertNull($exchange->getFailure());
        self::assertSame(200, $exchange->getStatus());
        self::assertSame('{"answer":"ok"}', $exchange->getBody());
        self::assertSame('application/json', $exchange->getHeader('Content-Type'));
        self::assertNull($exchange->getHeader('x-powered-by'), 'Only the kept headers are kept.');
        self::assertSame(1, $exchange->getAttempts());
        self::assertSame([], $this->logger->lines);
        self::assertSame([LoopbackServer::HOST], $this->resolver->lookups);
    }

    public function testTheRequestCarriesItsMethodHeadersAndBody(): void
    {
        $this->send($this->request('/ok', HttpMethod::Post, '{"question":"x"}'));

        $requests = $this->server->requests();
        self::assertCount(1, $requests);
        self::assertSame('POST', $requests[0]['method']);
        self::assertSame(16, $requests[0]['bodyBytes']);
        self::assertSame(LoopbackServer::HOST . ':' . $this->server->port(), $requests[0]['host']);
        self::assertContains('authorization', $requests[0]['headers']);
        self::assertContains('x-test-header', $requests[0]['headers']);
        self::assertNotContains('expect', $requests[0]['headers']);
    }

    public function testARedirectIsDeliveredAsItIsAndItsTargetIsNeverRequested(): void
    {
        $exchange = $this->send($this->request('/redirect'));

        self::assertTrue($exchange->isDelivered());
        self::assertSame(302, $exchange->getStatus());
        self::assertSame(1, $exchange->getAttempts());
        self::assertSame(['/redirect'], array_column($this->server->requests(), 'path'));
    }

    public function testATotalTimeoutAfterTheRequestWasSentIsATimeoutAndIsNotRetried(): void
    {
        $exchange = $this->send($this->request('/slow/5', HttpMethod::Get, '', 1));

        self::assertFalse($exchange->isDelivered());
        self::assertSame(TransportFailure::Timeout, $exchange->getFailure());
        self::assertSame(1, $exchange->getAttempts());
        self::assertSame([], $this->sleeper->waits);
        self::assertCount(1, $this->server->requests());
        self::assertCount(1, $this->logger->lines);
    }

    public function testAnAnswerOneByteOverTheCapIsTooLargeAndNothingOfItIsKept(): void
    {
        $exchange = $this->send($this->request('/bytes/' . (HttpClientAttempt::MAX_BODY_BYTES + 1)));

        self::assertSame(TransportFailure::TooLarge, $exchange->getFailure());
        self::assertSame('', $exchange->getBody());
        self::assertSame(0, $exchange->getStatus());
        self::assertNull($exchange->getHeader('content-type'));
        self::assertSame(1, $exchange->getAttempts());
    }

    public function testAnAnswerOfExactlyTheCapIsDelivered(): void
    {
        $exchange = $this->send($this->request('/bytes/' . HttpClientAttempt::MAX_BODY_BYTES));

        self::assertTrue($exchange->isDelivered());
        self::assertSame(HttpClientAttempt::MAX_BODY_BYTES, strlen($exchange->getBody()));
    }

    public function testAnAnswerFarOverTheCapIsCancelledLongBeforeItEnds(): void
    {
        $before = memory_get_peak_usage();

        $exchange = $this->send($this->request('/bytes/' . (64 * HttpClientAttempt::MAX_BODY_BYTES)));

        self::assertSame(TransportFailure::TooLarge, $exchange->getFailure());
        self::assertLessThan(
            8 * HttpClientAttempt::MAX_BODY_BYTES,
            memory_get_peak_usage() - $before,
            'The answer was read whole instead of being cancelled at the cap.'
        );
    }

    public function testHeadersPastTheirCapAreTooLarge(): void
    {
        $exchange = $this->send($this->request('/headers/' . HttpClientAttempt::MAX_HEADER_BYTES));

        self::assertSame(TransportFailure::TooLarge, $exchange->getFailure());
        self::assertSame('', $exchange->getBody());
        self::assertSame(1, $exchange->getAttempts());
    }

    public function testHeadersUnderTheirCapAreDelivered(): void
    {
        $exchange = $this->send($this->request('/headers/' . (HttpClientAttempt::MAX_HEADER_BYTES / 2)));

        self::assertTrue($exchange->isDelivered());
        self::assertSame('headers', $exchange->getBody());
    }

    public function testA503ThenA200IsRetriedOnceAfterOneSecond(): void
    {
        $exchange = $this->send($this->request('/sequence/503-200'));

        self::assertTrue($exchange->isDelivered());
        self::assertSame(200, $exchange->getStatus());
        self::assertSame(2, $exchange->getAttempts());
        self::assertSame([1000], $this->sleeper->waits);
        self::assertCount(2, $this->server->requests());
        self::assertSame([LoopbackServer::HOST], $this->resolver->lookups, 'The host is looked up once.');
    }

    public function testARetryAfterOfWholeSecondsIsWaitedThroughTheSleeper(): void
    {
        $exchange = $this->send($this->request('/sequence/429-200/retry-after/2'));

        self::assertSame(200, $exchange->getStatus());
        self::assertSame(2, $exchange->getAttempts());
        self::assertSame([2000], $this->sleeper->waits);
    }

    public function testARetryAfterThatIsNotWholeSecondsWaitsOneSecond(): void
    {
        $this->send($this->request('/sequence/503-200/retry-after/1.5'));

        self::assertSame([1000], $this->sleeper->waits);
    }

    public function testTwo503sAreDeliveredAsA503AfterTwoAttempts(): void
    {
        $exchange = $this->send($this->request('/sequence/503'));

        self::assertTrue($exchange->isDelivered());
        self::assertSame(503, $exchange->getStatus());
        self::assertSame(2, $exchange->getAttempts());
        self::assertCount(2, $this->server->requests());
        self::assertSame([], $this->logger->lines, 'A delivered answer is the protocol\'s to judge.');
    }

    public function testNoRetryWhenTheWaitWouldLeaveLessThanASecondOfTheTotalTimeout(): void
    {
        $exchange = $this->send($this->request('/sequence/503-200/retry-after/5', HttpMethod::Get, '', 5));

        self::assertSame(503, $exchange->getStatus());
        self::assertSame(1, $exchange->getAttempts());
        self::assertSame([], $this->sleeper->waits);
    }

    public function testAStatusThatIsNotTransientIsNotRetried(): void
    {
        $exchange = $this->send($this->request('/sequence/401-200'));

        self::assertSame(401, $exchange->getStatus());
        self::assertSame(1, $exchange->getAttempts());
    }

    public function testAClosedPortIsAConnectFailureAfterTwoAttempts(): void
    {
        $origin = 'http://' . LoopbackServer::HOST . ':' . LoopbackServer::freePort();

        $exchange = $this->send($this->request('/ok', HttpMethod::Get, '', 0, $origin));

        self::assertSame(TransportFailure::Connect, $exchange->getFailure());
        self::assertSame(2, $exchange->getAttempts());
        self::assertSame([1000], $this->sleeper->waits);
        self::assertCount(1, $this->logger->lines);
    }

    public function testAHostThatDoesNotResolveIsAConnectFailureWithNothingSent(): void
    {
        $exchange = $this->send($this->request('/ok', HttpMethod::Get, '', 0, 'https://llm.test.example'));

        self::assertSame(TransportFailure::Connect, $exchange->getFailure());
        self::assertSame(0, $exchange->getAttempts());
        self::assertSame([], $this->sleeper->waits);
    }

    public function testPlainHttpToANameThatResolvesToAPublicAddressIsRefused(): void
    {
        $this->resolver->answer('localhost', '93.184.216.34');

        $exchange = $this->send($this->request('/ok', HttpMethod::Get, '', 0, $this->localhostOrigin()));

        $this->assertRefusedAndNothingSent($exchange);
    }

    public function testANameThatResolvesToTheMetadataAddressIsRefused(): void
    {
        $this->resolver->answer('llm.test.example', '169.254.169.254');

        $exchange = $this->send($this->request('/ok', HttpMethod::Get, '', 0, 'https://llm.test.example'));

        $this->assertRefusedAndNothingSent($exchange);
    }

    public function testTheMetadataAddressWrittenAsIpv6IsRefused(): void
    {
        $this->resolver->answer('llm.test.example', '::ffff:169.254.169.254');

        $exchange = $this->send($this->request('/ok', HttpMethod::Get, '', 0, 'https://llm.test.example'), true);

        $this->assertRefusedAndNothingSent($exchange);
    }

    /**
     * @param string $address
     * @param bool $privateAllowed
     */
    #[DataProvider('refusedIpv6Addresses')]
    public function testANameThatResolvesToARefusedIpv6AddressIsRefused(string $address, bool $privateAllowed): void
    {
        $this->resolver->answer('llm.test.example', $address);

        $exchange = $this->send(
            $this->request('/ok', HttpMethod::Get, '', 0, 'https://llm.test.example'),
            $privateAllowed
        );

        $this->assertRefusedAndNothingSent($exchange);
    }

    public function testAHostWithOneRefusedAddressAmongOthersIsRefusedAsAWhole(): void
    {
        $this->resolver->answer('localhost', LoopbackServer::HOST, '::1', 'fe80::1');

        $exchange = $this->send($this->request('/ok', HttpMethod::Get, '', 0, $this->localhostOrigin()), true);

        $this->assertRefusedAndNothingSent($exchange);
    }

    public function testAnEndpointOutsideTheGrammarIsRefusedWithoutALookup(): void
    {
        $exchange = $this->send($this->request('/ok', HttpMethod::Get, '', 0, 'http://llm.test.example'));

        $this->assertRefusedAndNothingSent($exchange);
        self::assertSame([], $this->resolver->lookups);
    }

    public function testAPrivateAddressIsRefusedUnlessTheDeploymentAllowsIt(): void
    {
        $this->resolver->answer('localhost', LoopbackServer::HOST, '10.0.0.5');
        $request = $this->request('/ok', HttpMethod::Get, '', 0, $this->localhostOrigin());

        $refused = $this->send($request);
        $this->assertRefusedAndNothingSent($refused);

        $allowed = $this->send($request, true);
        self::assertTrue($allowed->isDelivered());
        self::assertSame(200, $allowed->getStatus());
        $requests = $this->server->requests();
        self::assertCount(1, $requests);
        self::assertSame('localhost:' . $this->server->port(), $requests[0]['host'], 'The Host header names the host.');
    }

    public function testTheConnectionGoesToThePinnedAddressAndNoOther(): void
    {
        $this->resolver->answer('localhost', '127.0.0.3');

        $exchange = $this->send($this->request('/ok', HttpMethod::Get, '', 0, $this->localhostOrigin()));

        self::assertSame(TransportFailure::Connect, $exchange->getFailure());
        self::assertSame([], $this->server->requests(), 'A second lookup of localhost would have reached the server.');
        self::assertSame(['localhost'], $this->resolver->lookups);
    }

    public function testANameWithOnlyAnIpv6LoopbackAddressIsReachedAtThatAddress(): void
    {
        $server = new LoopbackServer(LoopbackServer::HOST_IPV6);
        try {
            $this->resolver->answer('localhost', LoopbackServer::HOST_IPV6);
            $origin = 'http://localhost:' . $server->port();

            $exchange = $this->send($this->request('/ok', HttpMethod::Get, '', 0, $origin));
            $requests = $server->requests();
        } finally {
            $server->stop();
        }

        self::assertTrue($exchange->isDelivered());
        self::assertSame(200, $exchange->getStatus());
        self::assertCount(1, $requests);
        self::assertSame('localhost:' . $server->port(), $requests[0]['host'], 'The Host header names the host.');
        self::assertSame([], $this->server->requests());
    }

    public function testAnIpv6LoopbackEndpointIsReached(): void
    {
        $server = new LoopbackServer(LoopbackServer::HOST_IPV6);
        try {
            $this->resolver->answer(LoopbackServer::HOST_IPV6, LoopbackServer::HOST_IPV6);

            $exchange = $this->send($this->request('/ok', HttpMethod::Get, '', 0, $server->origin()));
            $requests = $server->requests();
        } finally {
            $server->stop();
        }

        self::assertSame(200, $exchange->getStatus());
        self::assertCount(1, $requests);
        self::assertSame('[::1]:' . $server->port(), $requests[0]['host']);
    }

    public function testTheProxyVariablesOfTheEnvironmentChangeNothing(): void
    {
        $proxy = new LoopbackServer();
        $this->resolver->answer('localhost', LoopbackServer::HOST);
        $saved = $this->setProxyVariables($proxy->origin());
        try {
            (new CurlHttpClient())->request('GET', $this->server->origin() . '/ok')->getStatusCode();
            $proxiedByDefault = count($proxy->requests());

            $exchange = $this->send($this->request('/ok', HttpMethod::Get, '', 0, $this->localhostOrigin()));
            $proxyRequests = $proxy->requests();
        } finally {
            $this->restoreVariables($saved);
            $proxy->stop();
        }

        self::assertSame(1, $proxiedByDefault, 'The proxy variables did not reach a client that honours them.');
        self::assertTrue($exchange->isDelivered());
        self::assertSame(200, $exchange->getStatus());
        self::assertCount(1, $proxyRequests, 'The transport went through the proxy.');
        self::assertCount(1, $this->server->requests(), 'The transport did not reach the server directly.');
    }

    public function testNeitherTheCredentialNorAHeaderValueIsInADetailOrALogLine(): void
    {
        $this->resolver->answer('llm.test.example', '169.254.169.254');
        $closed = 'http://' . LoopbackServer::HOST . ':' . LoopbackServer::freePort();
        $exchanges = [
            $this->send($this->request('/ok', HttpMethod::Get, '', 0, $closed)),
            $this->send($this->request('/bytes/' . (HttpClientAttempt::MAX_BODY_BYTES + 1))),
            $this->send($this->request('/ok', HttpMethod::Get, '', 0, 'https://llm.test.example')),
            $this->send($this->request('/ok', HttpMethod::Get, '', 0, 'https://nowhere.test.example')),
            // last: the server is single-threaded and holds this one past the test
            $this->send($this->request('/slow/5', HttpMethod::Get, '', 1)),
        ];

        self::assertCount(5, $this->logger->lines, 'One line per failed call.');
        foreach ($exchanges as $exchange) {
            self::assertNotNull($exchange->getFailure());
            self::assertNotSame('', $exchange->getDetail());
            self::assertStringNotContainsString(self::KEY, $exchange->getDetail());
            self::assertStringNotContainsString(self::HEADER_VALUE, $exchange->getDetail());
        }
        foreach ($this->logger->lines as $line) {
            self::assertStringNotContainsString(self::KEY, $line);
            self::assertStringNotContainsString(self::HEADER_VALUE, $line);
            self::assertStringNotContainsString('/slow', $line, 'No path beyond the endpoint\'s.');
            self::assertStringContainsString('test_provider', $line);
        }
    }

    /**
     * IPv6 addresses the transport refuses, with whether the deployment allows private addresses
     *
     * @return array<string, array{0: string, 1: bool}>
     */
    public static function refusedIpv6Addresses(): array
    {
        return [
            'unspecified' => ['::', true],
            'link-local' => ['fe80::1', true],
            'link-local, end of the range' => ['febf:ffff::1', true],
            'multicast' => ['ff02::1', true],
            'unique local' => ['fd12:3456:789a::1', false],
            'unique local, fc half' => ['fc00::1', false],
            'IPv4-mapped private' => ['::ffff:10.0.0.5', false],
            'IPv4-mapped link-local' => ['::ffff:169.254.0.1', true],
            'IPv4-compatible' => ['::10.0.0.5', true],
        ];
    }

    /**
     * A refused address: nothing was sent, the router saw nothing, one log line
     *
     * @param HttpExchangeInterface $exchange
     * @return void
     */
    private function assertRefusedAndNothingSent(HttpExchangeInterface $exchange): void
    {
        self::assertSame(TransportFailure::RefusedAddress, $exchange->getFailure());
        self::assertSame(0, $exchange->getAttempts());
        self::assertSame([], $this->server->requests());
        self::assertSame([], $this->sleeper->waits);
        self::assertNotSame([], $this->logger->lines);
    }

    /**
     * Send a request through a real transport and a real client
     *
     * @param HttpRequestInterface $request
     * @param bool $privateAllowed
     * @return HttpExchangeInterface
     */
    private function send(HttpRequestInterface $request, bool $privateAllowed = false): HttpExchangeInterface
    {
        $clock = new SystemClock();
        $transport = new HttpClientTransport(
            new EndpointRules(),
            new AddressRules(),
            $this->resolver,
            new DeploymentSettings($privateAllowed),
            new HttpClientAttempt(new CurlHttpClient(), $clock),
            $this->sleeper,
            $clock,
            new Redactor(),
            new HttpExchangeFactory(),
            $this->logger
        );

        return $transport->send($request);
    }

    /**
     * A request with the credential in a bearer header, to the loopback server unless another endpoint is given
     *
     * @param string $path
     * @param HttpMethod $method
     * @param string $body
     * @param int $totalSeconds
     * @param string|null $endpoint
     * @return HttpRequestInterface
     */
    private function request(
        string $path,
        HttpMethod $method = HttpMethod::Get,
        string $body = '',
        int $totalSeconds = 0,
        ?string $endpoint = null
    ): HttpRequestInterface {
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
        $connection = new Connection($provider, $endpoint ?? $this->server->origin(), 'test-model', self::KEY);

        return new HttpRequest(
            $connection,
            $method,
            $path,
            ['Authorization' => 'Bearer ' . self::KEY, 'X-Test-Header' => self::HEADER_VALUE],
            $body,
            $totalSeconds
        );
    }

    /**
     * `http://localhost:<the server's port>`
     *
     * @return string
     */
    private function localhostOrigin(): string
    {
        return 'http://localhost:' . $this->server->port();
    }

    /**
     * Point every proxy variable of the environment at a proxy and clear the exceptions to it
     *
     * @param string $proxy
     * @return array<string, array{server: mixed, env: string|false}> what each variable held before
     */
    private function setProxyVariables(string $proxy): array
    {
        $saved = [];
        foreach ([...self::PROXY_VARIABLES, ...self::NO_PROXY_VARIABLES] as $name) {
            $saved[$name] = ['server' => $_SERVER[$name] ?? null, 'env' => getenv($name)];
        }
        foreach (self::PROXY_VARIABLES as $name) {
            $_SERVER[$name] = $proxy;
            putenv($name . '=' . $proxy);
        }
        foreach (self::NO_PROXY_VARIABLES as $name) {
            unset($_SERVER[$name]);
            putenv($name);
        }

        return $saved;
    }

    /**
     * Put the variables back as they were
     *
     * @param array<string, array{server: mixed, env: string|false}> $saved
     * @return void
     */
    private function restoreVariables(array $saved): void
    {
        foreach ($saved as $name => $values) {
            if ($values['server'] === null) {
                unset($_SERVER[$name]);
            } else {
                $_SERVER[$name] = $values['server'];
            }
            putenv($values['env'] === false ? $name : $name . '=' . $values['env']);
        }
    }
}
