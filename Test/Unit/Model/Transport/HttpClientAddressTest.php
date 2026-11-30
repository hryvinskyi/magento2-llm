<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Test\Unit\Model\Transport;

use Hryvinskyi\Llm\Api\Data\Ability;
use Hryvinskyi\Llm\Api\Protocol\HttpMethod;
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
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Contracts\HttpClient\ResponseInterface;

/**
 * The address the HTTP client is handed: the endpoint, the path and the query encoded by RFC 3986, through the
 * client's own test double
 */
class HttpClientAddressTest extends TestCase
{
    private const KEY = 'sk-test-credential-3d7a';

    /**
     * @var list<string>
     */
    private array $urls = [];

    public function testARequestWithoutAQueryGoesToTheEndpointAndPath(): void
    {
        $this->send([]);

        self::assertSame(['https://llm.test.example/v1/models'], $this->urls);
    }

    public function testTheQueryIsEncodedByRfc3986AndAppendedAfterThePath(): void
    {
        $this->send(['pageSize' => '50', 'pageToken' => 'Q3Vy c29y/Mg==+&x=1']);

        self::assertSame(
            ['https://llm.test.example/v1/models?pageSize=50&pageToken=Q3Vy%20c29y%2FMg%3D%3D%2B%26x%3D1'],
            $this->urls
        );
    }

    public function testTheCredentialIsInNoAddressTheClientIsHanded(): void
    {
        $this->send(['after' => 'model-a']);

        self::assertCount(1, $this->urls);
        self::assertStringNotContainsString(self::KEY, $this->urls[0]);
    }

    /**
     * Send a GET of `/v1/models` with a query through a real transport over the client's test double
     *
     * @param array<string, string> $query
     * @return void
     */
    private function send(array $query): void
    {
        $client = new MockHttpClient(
            function (string $method, string $url): ResponseInterface {
                $this->urls[] = $url;

                return new MockResponse('{"data":[]}', ['http_code' => 200]);
            }
        );
        $clock = new SystemClock();
        $transport = new HttpClientTransport(
            new EndpointRules(),
            new AddressRules(),
            (new HostResolver())->answer('llm.test.example', '2001:db8::7'),
            new DeploymentSettings(false),
            new HttpClientAttempt($client, $clock),
            new Sleeper(),
            $clock,
            new Redactor(),
            new HttpExchangeFactory(),
            new Logger()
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

        $exchange = $transport->send(new HttpRequest(
            $connection,
            HttpMethod::Get,
            '/v1/models',
            ['Authorization' => 'Bearer ' . self::KEY],
            '',
            0,
            $query
        ));

        self::assertSame(200, $exchange->getStatus());
    }
}
