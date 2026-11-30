<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Test\Unit\Model\Transport;

use Hryvinskyi\Llm\Api\Data\Ability;
use Hryvinskyi\Llm\Api\Exception\InvalidRequestException;
use Hryvinskyi\Llm\Api\Protocol\ConnectionInterface;
use Hryvinskyi\Llm\Api\Protocol\HttpMethod;
use Hryvinskyi\Llm\Api\Protocol\HttpRequestInterface;
use Hryvinskyi\Llm\Model\Data\Connection;
use Hryvinskyi\Llm\Model\Transport\HttpRequest;
use Hryvinskyi\Llm\Test\Unit\AssertsRefusal;
use Hryvinskyi\Llm\Test\Unit\Fake\HttpRequestFactory;
use Hryvinskyi\Llm\Test\Unit\Fake\ProviderFactory;
use Magento\Framework\Serialize\Serializer\Serialize;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * A request's address is the endpoint plus a checked path, its headers are checked, and no printed or stored form
 * of it carries a header value
 */
class HttpRequestTest extends TestCase
{
    use AssertsRefusal;

    private const KEY = 'sk-test-credential-5f3a';
    private const HEADER_VALUE = 'header-value-7781';

    public function testAValidRequestKeepsWhatItWasGiven(): void
    {
        $connection = $this->connection();
        $request = (new HttpRequestFactory())->create(
            $connection,
            HttpMethod::Post,
            '/v1/messages:create',
            $this->headers(),
            '{"a":1}',
            120
        );

        self::assertSame($connection, $request->getConnection());
        self::assertSame(HttpMethod::Post, $request->getMethod());
        self::assertSame('/v1/messages:create', $request->getPath());
        self::assertSame($this->headers(), $request->getHeaders());
        self::assertSame('{"a":1}', $request->getBody());
        self::assertSame(120, $request->getTotalSeconds());
    }

    public function testAQueryIsKeptInItsOrderAndARequestWithoutOneHasNone(): void
    {
        $request = (new HttpRequestFactory())->create(
            $this->connection(),
            HttpMethod::Get,
            '/v1/models',
            $this->headers(),
            '',
            0,
            ['pageSize' => '50', 'pageToken' => 'Q3Vyc29y/Mg==+:._- ~']
        );

        self::assertSame(['pageSize' => '50', 'pageToken' => 'Q3Vyc29y/Mg==+:._- ~'], $request->getQuery());
        self::assertSame([], $this->request()->getQuery());
    }

    public function testTheQueryLimitsThemselvesAreAccepted(): void
    {
        $query = [];
        for ($n = 1; $n <= HttpRequestInterface::MAX_QUERY_PARAMETERS; $n++) {
            $query['p' . $n] = '';
        }
        $names = strlen(implode('', array_keys($query)));
        $query['p1'] = str_repeat('v', HttpRequestInterface::MAX_QUERY_LENGTH - $names);

        $request = new HttpRequest($this->connection(), HttpMethod::Get, '/v1/models', $this->headers(), '', 0, $query);

        self::assertCount(HttpRequestInterface::MAX_QUERY_PARAMETERS, $request->getQuery());
    }

    /**
     * @param array<mixed> $query
     */
    #[DataProvider('refusedQueries')]
    public function testAQueryOutsideTheRulesIsRefused(array $query): void
    {
        $exception = self::assertRequestRefused(
            InvalidRequestException::REASON_QUERY,
            fn () => new HttpRequest(
                $this->connection(),
                HttpMethod::Get,
                '/v1/models',
                $this->headers(),
                '',
                0,
                $query
            )
        );

        $this->assertCarriesNoSecret($exception);
    }

    public function testVarDumpShowsQueryNamesButNoQueryValue(): void
    {
        $request = new HttpRequest(
            $this->connection(),
            HttpMethod::Get,
            '/v1/models',
            $this->headers(),
            '',
            0,
            ['after' => 'cursor-value-1234']
        );

        self::assertSame(['after'], $request->__debugInfo()['queryNames']);
        self::assertStringNotContainsString('cursor-value-1234', print_r($request, true));
    }

    /**
     * @return array<string, array{0: array<mixed>}>
     */
    public static function refusedQueries(): array
    {
        $tooMany = [];
        for ($n = 0; $n <= HttpRequestInterface::MAX_QUERY_PARAMETERS; $n++) {
            $tooMany['p' . $n] = 'v';
        }

        return [
            'the credential as a value' => [['after' => self::KEY]],
            'the credential inside a value' => [['after' => 'x' . self::KEY . 'y']],
            'the credential as a name' => [[self::KEY => 'v']],
            'a name that is not a token' => [['page token' => 'v']],
            'an empty name' => [['' => 'v']],
            'a value with a line break' => [['after' => "a\nb"]],
            'a value with a NUL' => [['after' => "a\0b"]],
            'a value outside ASCII' => [['after' => "curs\u{00f6}r"]],
            'a value that is not a string' => [['pageSize' => 50]],
            'too many parameters' => [$tooMany],
            'too long together' => [['after' => str_repeat('v', HttpRequestInterface::MAX_QUERY_LENGTH)]],
        ];
    }

    public function testTheLimitsThemselvesAreAccepted(): void
    {
        $longest = '/' . str_repeat('a', HttpRequestInterface::MAX_PATH_LENGTH - 1);
        $body = str_repeat('b', HttpRequestInterface::MAX_BODY_BYTES);

        $request = new HttpRequest($this->connection(), HttpMethod::Post, $longest, [], $body, 1);

        self::assertSame($longest, $request->getPath());
        self::assertSame(HttpRequestInterface::MAX_BODY_BYTES, strlen($request->getBody()));
        self::assertSame(1, $request->getTotalSeconds());
        self::assertSame('/a/%2Fb/.../.x', (new HttpRequest($this->connection(), HttpMethod::Get, '/a/%2Fb/.../.x', []))
            ->getPath());
    }

    #[DataProvider('refusedPaths')]
    public function testAPathOutsideTheRulesIsRefused(string $path): void
    {
        $exception = self::assertRequestRefused(
            InvalidRequestException::REASON_PATH,
            fn () => new HttpRequest($this->connection(), HttpMethod::Get, $path, $this->headers())
        );

        $this->assertCarriesNoSecret($exception);
    }

    /**
     * @param array<mixed> $headers
     */
    #[DataProvider('refusedHeaders')]
    public function testAHeaderOutsideTheRulesIsRefused(array $headers): void
    {
        $exception = self::assertRequestRefused(
            InvalidRequestException::REASON_HEADER,
            fn () => new HttpRequest($this->connection(), HttpMethod::Get, '/v1', $headers)
        );

        $this->assertCarriesNoSecret($exception);
    }

    public function testABodyOneByteOverTheCapIsRefused(): void
    {
        self::assertRequestRefused(
            InvalidRequestException::REASON_BODY,
            fn () => new HttpRequest(
                $this->connection(),
                HttpMethod::Post,
                '/v1',
                [],
                str_repeat('b', HttpRequestInterface::MAX_BODY_BYTES + 1)
            )
        );
    }

    public function testAGetCarriesNoBody(): void
    {
        self::assertRequestRefused(
            InvalidRequestException::REASON_BODY,
            fn () => new HttpRequest($this->connection(), HttpMethod::Get, '/v1', [], 'x')
        );
    }

    #[DataProvider('refusedTimeouts')]
    public function testATotalTimeoutOutsideTheRangeIsRefused(int $seconds): void
    {
        self::assertRequestRefused(
            InvalidRequestException::REASON_TIMEOUT,
            fn () => new HttpRequest($this->connection(), HttpMethod::Get, '/v1', [], '', $seconds)
        );
    }

    /**
     * @param int $connectionSeconds
     */
    #[DataProvider('connectionTimeouts')]
    public function testARequestThatNamesNoTimeoutGetsTheConnections(int $connectionSeconds): void
    {
        $request = new HttpRequest($this->connection($connectionSeconds), HttpMethod::Get, '/v1', []);

        self::assertSame($connectionSeconds, $request->getTotalSeconds());
    }

    /**
     * @return array<string, array{0: int}>
     */
    public static function connectionTimeouts(): array
    {
        return ['10 seconds' => [10], '20 seconds' => [20], '60 seconds' => [60], 'none' => [0]];
    }

    /**
     * @param int $protocolSeconds
     * @param int $connectionSeconds
     * @param int $expected
     */
    #[DataProvider('boundedTimeouts')]
    public function testATimeoutTheProtocolNamesIsAnUpperBoundOnTheConnections(
        int $protocolSeconds,
        int $connectionSeconds,
        int $expected
    ): void {
        $request = new HttpRequest(
            $this->connection($connectionSeconds),
            HttpMethod::Post,
            '/v1',
            [],
            '{}',
            $protocolSeconds
        );

        self::assertSame($expected, $request->getTotalSeconds());
    }

    /**
     * @return array<string, array{0: int, 1: int, 2: int}>
     */
    public static function boundedTimeouts(): array
    {
        return [
            'a longer protocol bound keeps the setting of 20' => [120, 20, 20],
            'a longer protocol bound keeps the setting of 10' => [120, 10, 10],
            'a longer protocol bound keeps the setting of 60' => [120, 60, 60],
            'a shorter protocol bound shortens the setting' => [10, 60, 10],
            'equal values' => [60, 60, 60],
            'a protocol bound over a connection without one' => [15, 0, 15],
            'neither: the transport default' => [0, 0, 0],
        ];
    }

    public function testVarDumpShowsHeaderNamesOnly(): void
    {
        ob_start();
        var_dump($this->request());
        $dumped = (string) ob_get_clean();

        self::assertStringContainsString('X-Test-Header', $dumped);
        self::assertStringNotContainsString(self::HEADER_VALUE, $dumped);
        self::assertStringNotContainsString(self::KEY, $dumped);
    }

    public function testPrintRVarExportAndJsonShowNoHeaderValue(): void
    {
        $request = $this->request();

        foreach ([print_r($request, true), var_export($request, true), (string) json_encode($request)] as $printed) {
            self::assertStringNotContainsString(self::HEADER_VALUE, $printed);
            self::assertStringNotContainsString(self::KEY, $printed);
        }
    }

    public function testSerializingARequestThrows(): void
    {
        $this->expectException(\LogicException::class);

        (new Serialize())->serialize([$this->request()]);
    }

    public function testARequestRefusesToBeRestoredFromStoredData(): void
    {
        $this->expectException(\LogicException::class);

        $this->request()->__unserialize(['headers' => ['Authorization' => 'forged']]);
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function refusedPaths(): array
    {
        return [
            'empty' => [''],
            'no leading slash' => ['v1/messages'],
            'a query' => ['/v1/messages?key=1'],
            'a fragment' => ['/v1/messages#top'],
            'a dot-dot segment' => ['/v1/../admin'],
            'a dot-dot segment at the end' => ['/v1/..'],
            'a percent-escaped dot-dot segment' => ['/v1/%2E%2e/admin'],
            'a scheme' => ['https://elsewhere.test.example/v1'],
            'a space' => ['/v1/a b'],
            'a broken percent-escape' => ['/v1/%zz'],
            'one character over the limit' => ['/' . str_repeat('a', HttpRequestInterface::MAX_PATH_LENGTH)],
            'the credential' => ['/v1/' . self::KEY . '/models'],
        ];
    }

    /**
     * @return array<string, array{0: array<mixed>}>
     */
    public static function refusedHeaders(): array
    {
        return [
            'a CR in a value' => [['X-Test-Header' => self::HEADER_VALUE . "\rX-Other: 1"]],
            'an LF in a value' => [['X-Test-Header' => self::HEADER_VALUE . "\nX-Other: 1"]],
            'a NUL in a value' => [['X-Test-Header' => self::HEADER_VALUE . "\0"]],
            'a value that is not a string' => [['X-Count' => 3]],
            'a name that is not a token' => [['X Test' => self::HEADER_VALUE]],
            'a name with a colon' => [['X-Test:' => self::HEADER_VALUE]],
            'Host' => [['Host' => 'elsewhere.test.example']],
            'Content-Length in lower case' => [['content-length' => '10']],
            'Transfer-Encoding' => [['Transfer-Encoding' => 'chunked']],
            'a name twice in two cases' => [['X-Test-Header' => self::HEADER_VALUE, 'x-test-header' => 'again']],
        ];
    }

    /**
     * @return array<string, array{0: int}>
     */
    public static function refusedTimeouts(): array
    {
        return [
            'negative' => [-1],
            'one second over' => [HttpRequestInterface::MAX_TOTAL_SECONDS + 1],
        ];
    }

    /**
     * Neither the credential nor a header value is in a refusal
     *
     * @param InvalidRequestException $exception
     * @return void
     */
    private function assertCarriesNoSecret(InvalidRequestException $exception): void
    {
        self::assertStringNotContainsString(self::KEY, $exception->getMessage());
        self::assertStringNotContainsString(self::HEADER_VALUE, $exception->getMessage());
    }

    /**
     * @return array<string, string>
     */
    private function headers(): array
    {
        return ['Authorization' => 'Bearer ' . self::KEY, 'X-Test-Header' => self::HEADER_VALUE];
    }

    private function request(): HttpRequest
    {
        return new HttpRequest($this->connection(), HttpMethod::Post, '/v1/messages', $this->headers(), '{}');
    }

    private function connection(int $timeoutSeconds = 0): ConnectionInterface
    {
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

        return new Connection($provider, 'https://llm.test.example', 'test-model', self::KEY, $timeoutSeconds);
    }
}
