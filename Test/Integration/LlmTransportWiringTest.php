<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Test\Integration;

use Hryvinskyi\Llm\Api\ConnectionTesterInterface;
use Hryvinskyi\Llm\Api\Data\ConnectionRefusal;
use Hryvinskyi\Llm\Api\Data\ConnectionTestReason;
use Hryvinskyi\Llm\Api\Data\ConnectionTestResultFactoryInterface;
use Hryvinskyi\Llm\Api\Data\Outcome;
use Hryvinskyi\Llm\Api\Data\ProtocolReasonInterface;
use Hryvinskyi\Llm\Api\Protocol\ConnectionFactoryInterface;
use Hryvinskyi\Llm\Api\Protocol\ExchangeEndingFactoryInterface;
use Hryvinskyi\Llm\Api\Protocol\ExchangeEndingsInterface;
use Hryvinskyi\Llm\Api\Protocol\HttpExchangeFactoryInterface;
use Hryvinskyi\Llm\Api\Protocol\HttpMethod;
use Hryvinskyi\Llm\Api\Protocol\HttpRequestFactoryInterface;
use Hryvinskyi\Llm\Api\Protocol\HttpRequestInterface;
use Hryvinskyi\Llm\Api\Protocol\HttpTransportInterface;
use Hryvinskyi\Llm\Api\Protocol\TokenCountsInterface;
use Hryvinskyi\Llm\Api\Protocol\TransportFailure;
use Hryvinskyi\Llm\Api\ProviderRegistryInterface;
use Hryvinskyi\Llm\Model\Connection\ConnectionTester;
use Hryvinskyi\Llm\Model\Connection\ProbePool;
use Hryvinskyi\Llm\Model\Data\ExchangeEnding;
use Hryvinskyi\Llm\Model\Data\Factory\ConnectionTestResultFactoryAdapter;
use Hryvinskyi\Llm\Model\Data\Factory\ExchangeEndingFactoryAdapter;
use Hryvinskyi\Llm\Model\Data\Factory\HttpExchangeFactoryAdapter;
use Hryvinskyi\Llm\Model\Data\Factory\HttpRequestFactoryAdapter;
use Hryvinskyi\Llm\Model\Protocol\ExchangeEndings;
use Hryvinskyi\Llm\Model\Protocol\TokenCounts;
use Hryvinskyi\Llm\Model\Settings\DeploymentSettings;
use Hryvinskyi\Llm\Model\Settings\DeploymentSettingsInterface;
use Hryvinskyi\Llm\Model\Transport\HostResolverInterface;
use Hryvinskyi\Llm\Model\Transport\HttpClientTransport;
use Hryvinskyi\Llm\Model\Transport\HttpExchange;
use Hryvinskyi\Llm\Model\Transport\HttpRequest;
use Hryvinskyi\Llm\Model\Transport\SleeperInterface;
use Hryvinskyi\Llm\Model\Transport\SystemHostResolver;
use Hryvinskyi\Llm\Model\Transport\SystemSleeper;
use Hryvinskyi\Llm\Test\Unit\LoopbackServer;
use Magento\TestFramework\Fixture\AppArea;
use Magento\TestFramework\Fixture\Config;
use Magento\TestFramework\Fixture\DbIsolation;
use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\CurlHttpClient;

/**
 * The transport and the connection test resolve through the real container: every port to its implementation,
 * the generated factories build real values, the transport keeps nothing from one send to the next, no protocol
 * has a probe until a protocol module adds one, and private addresses are off unless the deployment says so
 */
#[
    AppArea('adminhtml'),
    DbIsolation(true),
]
class LlmTransportWiringTest extends TestCase
{
    use DeclaresTestProviders;

    protected function setUp(): void
    {
        $this->declareTestProviders();
    }

    protected function tearDown(): void
    {
        $this->forgetTestProviders();
    }

    /**
     * @param class-string $port
     * @param class-string $implementation
     */
    #[DataProvider('ports')]
    public function testEveryPortResolvesToItsImplementation(string $port, string $implementation): void
    {
        self::assertInstanceOf($implementation, $this->service($port));
    }

    public function testTheFactoriesBuildRealValues(): void
    {
        $request = $this->request('https://llm.test.example', ['Authorization' => 'Bearer sk-test-credential-wire']);
        $exchanges = $this->service(HttpExchangeFactoryInterface::class);
        $delivered = $exchanges->delivered(200, '{}', ['Content-Type' => 'application/json'], 1, 'HTTP 200');
        $failed = $exchanges->failed(TransportFailure::Timeout, 1, 'Timeout was reached');
        $results = $this->service(ConnectionTestResultFactoryInterface::class);
        $ok = $results->create(ConnectionTestReason::Ok);
        $refused = $results->create(ConnectionTestReason::NotConfigured, ConnectionRefusal::NoCredential);

        self::assertInstanceOf(HttpRequest::class, $request);
        self::assertSame('/v1/models', $request->getPath());
        self::assertInstanceOf(HttpExchange::class, $delivered);
        self::assertTrue($delivered->isDelivered());
        self::assertNull($delivered->getFailure());
        self::assertSame('application/json', $delivered->getHeader('content-type'));
        self::assertSame(TransportFailure::Timeout, $failed->getFailure());
        self::assertTrue($ok->isSuccessful());
        self::assertNull($ok->getRefusal());
        self::assertSame(ConnectionRefusal::NoCredential, $refused->getRefusal());
    }

    public function testTheEndingsAProtocolSharesAreBuiltByTheContainer(): void
    {
        $exchanges = $this->service(HttpExchangeFactoryInterface::class);
        $endings = $this->service(ExchangeEndingsInterface::class);
        $unauthorized = $endings->endingOf($exchanges->delivered(401, '{}', [], 1, 'HTTP 401'));
        $timedOut = $endings->endingOf($exchanges->failed(TransportFailure::Timeout, 1, 'Timeout was reached'));
        $made = $this->service(ExchangeEndingFactoryInterface::class)
            ->create(Outcome::Malformed, ProtocolReasonInterface::UNREADABLE_BODY);

        self::assertNull($endings->endingOf($exchanges->delivered(200, '{}', [], 1, 'HTTP 200')));
        self::assertInstanceOf(ExchangeEnding::class, $unauthorized);
        self::assertSame(Outcome::Failed, $unauthorized->getOutcome());
        self::assertSame(ProtocolReasonInterface::UNAUTHORIZED, $unauthorized->getReason());
        self::assertInstanceOf(ExchangeEnding::class, $timedOut);
        self::assertSame(Outcome::TimedOut, $timedOut->getOutcome());
        self::assertSame('timeout', $timedOut->getReason());
        self::assertInstanceOf(ExchangeEnding::class, $made);
        self::assertSame(Outcome::Malformed, $made->getOutcome());
        self::assertSame(
            TokenCountsInterface::MAX,
            $this->service(TokenCountsInterface::class)->sum([TokenCountsInterface::MAX, 1])
        );
    }

    public function testTheTransportKeepsNothingFromOneSendToTheNext(): void
    {
        $server = new LoopbackServer();
        try {
            $transport = $this->service(HttpTransportInterface::class);
            $first = $transport->send($this->request($server->origin(), ['X-First' => 'first-value']));
            $second = $transport->send($this->request($server->origin(), ['X-Second' => 'second-value']));
            $requests = $server->requests();
        } finally {
            $server->stop();
        }

        self::assertSame(404, $first->getStatus(), 'The loopback router answers /v1/models with a 404.');
        self::assertSame(404, $second->getStatus());
        self::assertSame(1, $second->getAttempts());
        self::assertCount(2, $requests);
        self::assertContains('x-first', $requests[0]['headers']);
        self::assertNotContains('x-first', $requests[1]['headers'], 'A header of one send reached the next.');
        self::assertContains('x-second', $requests[1]['headers']);
    }

    public function testTheTransportSendsThroughTheCurlBackedClient(): void
    {
        $client = Bootstrap::getObjectManager()->get('Hryvinskyi\Llm\Model\Transport\OutboundHttpClient');

        self::assertInstanceOf(CurlHttpClient::class, $client);
    }

    public function testTheProxyVariablesOfTheEnvironmentDoNotReachTheTransport(): void
    {
        $server = new LoopbackServer();
        $proxy = new LoopbackServer();
        $names = ['http_proxy', 'HTTP_PROXY', 'https_proxy', 'HTTPS_PROXY', 'all_proxy', 'ALL_PROXY'];
        $saved = [];
        foreach ($names as $name) {
            $saved[$name] = ['server' => $_SERVER[$name] ?? null, 'env' => getenv($name)];
            $_SERVER[$name] = $proxy->origin();
            putenv($name . '=' . $proxy->origin());
        }
        try {
            $exchange = $this->service(HttpTransportInterface::class)
                ->send($this->request($server->origin(), ['X-First' => 'first-value']));
            $requests = $server->requests();
            $proxied = $proxy->requests();
        } finally {
            foreach ($saved as $name => $values) {
                if ($values['server'] === null) {
                    unset($_SERVER[$name]);
                } else {
                    $_SERVER[$name] = $values['server'];
                }
                putenv($values['env'] === false ? $name : $name . '=' . $values['env']);
            }
            $server->stop();
            $proxy->stop();
        }

        self::assertTrue($exchange->isDelivered());
        self::assertCount(1, $requests, 'The request did not reach the server directly.');
        self::assertSame([], $proxied, 'The request went through the proxy of the environment.');
    }

    public function testNoProtocolHasAProbeUntilAProtocolModuleAddsOne(): void
    {
        $probes = $this->service(ProbePool::class);

        self::assertNull($probes->get('test_protocol'));
    }

    #[Config('hryvinskyi_llm/provider_test_provider/credential', 'sk-test-credential-wire')]
    public function testTheTesterAnswersNoProbeForAConfiguredProvider(): void
    {
        $result = $this->service(ConnectionTesterInterface::class)->test('test_provider');

        self::assertSame(ConnectionTestReason::NoProbe, $result->getReason());
        self::assertFalse($result->isSuccessful());
    }

    public function testPrivateAddressesAreOffUnlessTheDeploymentAllowsThem(): void
    {
        self::assertFalse($this->service(DeploymentSettingsInterface::class)->allowsPrivateAddresses());
    }

    /**
     * @return array<string, array{0: class-string, 1: class-string}>
     */
    public static function ports(): array
    {
        return [
            'transport' => [HttpTransportInterface::class, HttpClientTransport::class],
            'request factory' => [HttpRequestFactoryInterface::class, HttpRequestFactoryAdapter::class],
            'exchange factory' => [HttpExchangeFactoryInterface::class, HttpExchangeFactoryAdapter::class],
            'connection tester' => [ConnectionTesterInterface::class, ConnectionTester::class],
            'test result factory' => [
                ConnectionTestResultFactoryInterface::class,
                ConnectionTestResultFactoryAdapter::class,
            ],
            'host resolver' => [HostResolverInterface::class, SystemHostResolver::class],
            'sleeper' => [SleeperInterface::class, SystemSleeper::class],
            'deployment settings' => [DeploymentSettingsInterface::class, DeploymentSettings::class],
            'exchange endings' => [ExchangeEndingsInterface::class, ExchangeEndings::class],
            'ending factory' => [ExchangeEndingFactoryInterface::class, ExchangeEndingFactoryAdapter::class],
            'token counts' => [TokenCountsInterface::class, TokenCounts::class],
        ];
    }

    /**
     * A GET of `/v1/models` for the test provider at an endpoint, built through the container's factories
     *
     * @param string $endpoint
     * @param array<string, string> $headers
     * @return HttpRequestInterface
     */
    private function request(string $endpoint, array $headers): HttpRequestInterface
    {
        $connection = $this->service(ConnectionFactoryInterface::class)->create(
            $this->service(ProviderRegistryInterface::class)->get('test_provider'),
            $endpoint,
            'test-model',
            'sk-test-credential-wire'
        );

        return $this->service(HttpRequestFactoryInterface::class)
            ->create($connection, HttpMethod::Get, '/v1/models', $headers);
    }
}
