<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Test\Unit\Model\Endpoint;

use Hryvinskyi\Llm\Api\Exception\InvalidRequestException;
use Hryvinskyi\Llm\Model\Endpoint\EndpointRules;
use Hryvinskyi\Llm\Test\Unit\AssertsRefusal;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * What an endpoint is, how it is kept, and which origin it sends a request to
 */
class EndpointRulesTest extends TestCase
{
    use AssertsRefusal;

    /**
     * @var EndpointRules
     */
    private EndpointRules $rules;

    protected function setUp(): void
    {
        $this->rules = new EndpointRules();
    }

    #[DataProvider('validEndpoints')]
    public function testAnEndpointIsAccepted(string $endpoint): void
    {
        self::assertTrue($this->rules->isValid($endpoint));
    }

    #[DataProvider('invalidEndpoints')]
    public function testAValueThatIsNotAnEndpointIsRefused(string $endpoint): void
    {
        self::assertFalse($this->rules->isValid($endpoint));
        $exception = self::assertRequestRefused(
            InvalidRequestException::REASON_ENDPOINT,
            fn () => $this->rules->normalize($endpoint)
        );
        self::assertRequestRefused(
            InvalidRequestException::REASON_ENDPOINT,
            fn () => $this->rules->originOf($endpoint)
        );
        $refusalOfNothing = self::assertRequestRefused(
            InvalidRequestException::REASON_ENDPOINT,
            fn () => $this->rules->normalize('')
        );
        self::assertSame(
            $refusalOfNothing->getMessage(),
            $exception->getMessage(),
            'A refusal says the same whatever it was given, so it never repeats the value.'
        );
    }

    /**
     * @param array{scheme: string, host: string, port: int} $target
     */
    #[DataProvider('targets')]
    public function testTheTargetIsSchemeHostAndEffectivePort(string $endpoint, array $target): void
    {
        self::assertSame($target, $this->rules->targetOf($endpoint));
    }

    public function testAValueThatIsNotAnEndpointHasNoTarget(): void
    {
        self::assertRequestRefused(
            InvalidRequestException::REASON_ENDPOINT,
            fn () => $this->rules->targetOf('http://llm.test.example')
        );
    }

    /**
     * @return array<string, array{0: string, 1: array{scheme: string, host: string, port: int}}>
     */
    public static function targets(): array
    {
        return [
            'https, default port' => [
                'https://LLM.Test.Example/v1',
                ['scheme' => 'https', 'host' => 'llm.test.example', 'port' => 443],
            ],
            'https, a port' => [
                'https://llm.test.example:8443',
                ['scheme' => 'https', 'host' => 'llm.test.example', 'port' => 8443],
            ],
            'http to localhost, default port' => [
                'http://localhost',
                ['scheme' => 'http', 'host' => 'localhost', 'port' => 80],
            ],
            'an IPv4 literal' => [
                'http://127.0.0.1:11434/api',
                ['scheme' => 'http', 'host' => '127.0.0.1', 'port' => 11434],
            ],
            'an IPv6 literal, canonical and without brackets' => [
                'https://[2001:DB8:0:0::1]:9443',
                ['scheme' => 'https', 'host' => '2001:db8::1', 'port' => 9443],
            ],
        ];
    }

    public function testTheLongestEndpointIs2048Characters(): void
    {
        $prefix = 'https://llm.test.example/';
        $longest = $prefix . str_repeat('a', EndpointRules::MAX_LENGTH - strlen($prefix));

        self::assertSame(EndpointRules::MAX_LENGTH, strlen($longest));
        self::assertTrue($this->rules->isValid($longest));
        self::assertFalse($this->rules->isValid($longest . 'a'));
    }

    public function testARefusalNeverRepeatsAUserNameOrPassword(): void
    {
        $exception = self::assertRequestRefused(
            InvalidRequestException::REASON_ENDPOINT,
            fn () => $this->rules->originOf('https://user:hunter2@llm.test.example')
        );

        self::assertStringNotContainsString('hunter2', $exception->getMessage());
    }

    #[DataProvider('normalizedEndpoints')]
    public function testAnEndpointIsKeptWithoutItsTrailingSlash(string $endpoint, string $kept): void
    {
        self::assertSame($kept, $this->rules->normalize($endpoint));
    }

    #[DataProvider('origins')]
    public function testTheOriginIsSchemeHostAndAPortThatIsNotTheDefault(string $endpoint, string $origin): void
    {
        self::assertSame($origin, $this->rules->originOf($endpoint));
    }

    public function testTwoEndpointsOnTheSamePlaceHaveOneOrigin(): void
    {
        self::assertSame(
            $this->rules->originOf('https://LLM.test.example:443/v1'),
            $this->rules->originOf('https://llm.test.example/v2/')
        );
        self::assertNotSame(
            $this->rules->originOf('https://llm.test.example'),
            $this->rules->originOf('https://llm.test.example:8443')
        );
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function validEndpoints(): array
    {
        return [
            'https' => ['https://llm.test.example'],
            'https with a path prefix' => ['https://llm.test.example/v1/api'],
            'https with a port' => ['https://llm.test.example:8443/v1'],
            'https with a trailing slash' => ['https://llm.test.example/'],
            'an upper-case host' => ['https://LLM.Test.Example'],
            'an IPv4 literal' => ['https://192.0.2.10'],
            'an IPv6 literal' => ['https://[2001:db8::1]:8443'],
            'a percent-escape in the path' => ['https://llm.test.example/a%20b'],
            'http to localhost' => ['http://localhost:11434'],
            'http to 127.0.0.1' => ['http://127.0.0.1:8080/api'],
            'http to elsewhere in 127.0.0.0/8' => ['http://127.10.0.3'],
            'http to [::1]' => ['http://[::1]:8080'],
            'http to [::1] written in full' => ['http://[0:0:0:0:0:0:0:1]'],
        ];
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function invalidEndpoints(): array
    {
        return [
            'empty' => [''],
            'plain http to a public host' => ['http://llm.test.example'],
            'plain http to a private address' => ['http://10.0.0.5'],
            'plain http to an address that only starts like loopback' => ['http://127.0.0.1.test.example'],
            'user information' => ['https://user:secret@llm.test.example'],
            'a user name' => ['https://user@llm.test.example'],
            'a query' => ['https://llm.test.example/v1?key=value'],
            'a fragment' => ['https://llm.test.example/v1#part'],
            'a space' => ['https://llm.test.example/v 1'],
            'a leading space' => [' https://llm.test.example'],
            'a tab' => ["https://llm.test.example/\tv1"],
            'a line break' => ["https://llm.test.example\n"],
            'a control character' => ["https://llm.test.example/\x07"],
            '2049 characters' => ['https://llm.test.example/' . str_repeat('a', 2049 - 25)],
            'an empty host' => ['https://'],
            'an empty host before a path' => ['https:///v1'],
            'an empty port' => ['https://llm.test.example:/v1'],
            'port 0' => ['https://llm.test.example:0'],
            'port 65536' => ['https://llm.test.example:65536'],
            'another scheme' => ['ftp://llm.test.example'],
            'an upper-case scheme' => ['HTTPS://llm.test.example'],
            'no scheme' => ['llm.test.example/v1'],
            'relative' => ['/v1'],
            'a host label that starts with a hyphen' => ['https://-llm.test.example'],
            'a host with two dots in a row' => ['https://llm..test.example'],
            'a host with an underscore' => ['https://llm_test.example'],
            'a broken IPv6 literal' => ['https://[2001:db8:::1]'],
            'a broken percent-escape' => ['https://llm.test.example/a%2'],
            'a non-ASCII host' => ['https://llm.tést.example'],
        ];
    }

    /**
     * @return array<string, array{0: string, 1: string}>
     */
    public static function normalizedEndpoints(): array
    {
        return [
            'no trailing slash' => ['https://llm.test.example/v1', 'https://llm.test.example/v1'],
            'a trailing slash' => ['https://llm.test.example/v1/', 'https://llm.test.example/v1'],
            'only a slash' => ['https://llm.test.example/', 'https://llm.test.example'],
            'several trailing slashes' => ['https://llm.test.example:8443//', 'https://llm.test.example:8443'],
        ];
    }

    /**
     * @return array<string, array{0: string, 1: string}>
     */
    public static function origins(): array
    {
        return [
            'a plain host' => ['https://llm.test.example', 'https://llm.test.example'],
            'an upper-case host' => ['https://LLM.Test.EXAMPLE/v1', 'https://llm.test.example'],
            ':443 on https' => ['https://llm.test.example:443', 'https://llm.test.example'],
            ':8443' => ['https://llm.test.example:8443/v1', 'https://llm.test.example:8443'],
            ':80 on http' => ['http://localhost:80/api', 'http://localhost'],
            ':443 on http is kept' => ['http://localhost:443', 'http://localhost:443'],
            'a port with leading zeros' => ['https://llm.test.example:08443', 'https://llm.test.example:8443'],
            'an IPv6 literal' => ['https://[2001:DB8:0:0::1]:8443/v1', 'https://[2001:db8::1]:8443'],
            'a path prefix does not change the origin' => [
                'https://llm.test.example/a/b/c/',
                'https://llm.test.example',
            ],
        ];
    }
}
