<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Test\Unit\Model\Provider;

use Hryvinskyi\Llm\Api\Data\Ability;
use Hryvinskyi\Llm\Api\Exception\InvalidDeclarationException;
use Hryvinskyi\Llm\Model\Endpoint\EndpointRules;
use Hryvinskyi\Llm\Model\Provider\Provider;
use Hryvinskyi\Llm\Test\Unit\AssertsRefusal;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class ProviderTest extends TestCase
{
    use AssertsRefusal;

    public function testItKeepsItsDefinition(): void
    {
        $provider = new Provider(
            new EndpointRules(),
            'example_provider',
            'Example provider',
            'example_protocol',
            [Ability::Decision, Ability::Writing],
            'https://api.example.com/v1',
            'sample-model-1',
            true,
            false
        );

        self::assertSame('example_provider', $provider->getCode());
        self::assertSame('Example provider', $provider->getLabel());
        self::assertSame('example_protocol', $provider->getProtocol());
        self::assertSame([Ability::Decision, Ability::Writing], $provider->getAbilities());
        self::assertSame('https://api.example.com/v1', $provider->getDefaultEndpoint());
        self::assertSame('sample-model-1', $provider->getDefaultModel());
        self::assertTrue($provider->requiresCredential());
        self::assertFalse($provider->requiresEndpoint());
    }

    #[DataProvider('allowedEndpoints')]
    public function testAnAllowedDefaultEndpointIsAccepted(string $endpoint, bool $requiresEndpoint): void
    {
        $provider = self::writingProvider($endpoint, false, $requiresEndpoint);

        self::assertSame($endpoint, $provider->getDefaultEndpoint());
    }

    #[DataProvider('refusedEndpoints')]
    public function testADefaultEndpointOutsideTheRulesIsRefused(string $endpoint): void
    {
        $exception = self::assertDeclarationRefused(
            InvalidDeclarationException::REASON_ENDPOINT,
            static fn () => self::writingProvider($endpoint, false, true)
        );

        self::assertStringContainsString('"acme"', $exception->getMessage());
    }

    public function testADefaultEndpointIsKeptWithoutItsTrailingSlash(): void
    {
        $provider = self::writingProvider('https://llm.test.example/v1/', false, false);

        self::assertSame('https://llm.test.example/v1', $provider->getDefaultEndpoint());
    }

    public function testAProviderThatAsksForNoEndpointDeclaresOne(): void
    {
        self::assertDeclarationRefused(
            InvalidDeclarationException::REASON_ENDPOINT,
            static fn () => self::writingProvider('', true, false)
        );
    }

    /**
     * @param string $reason
     * @param array{0: string, 1: string, 2: string, 3: array<mixed>, 4: string} $arguments
     */
    #[DataProvider('invalidDeclarations')]
    public function testEveryInvalidDeclarationIsRefused(string $reason, array $arguments): void
    {
        [$code, $label, $protocol, $abilities, $model] = $arguments;

        self::assertDeclarationRefused(
            $reason,
            static fn () => new Provider(
                new EndpointRules(),
                $code,
                $label,
                $protocol,
                $abilities,
                'https://api.example.com',
                $model,
                true,
                false
            )
        );
    }

    /**
     * @return array<string, array{0: string, 1: bool}>
     */
    public static function allowedEndpoints(): array
    {
        return [
            'empty, when the merchant sets it' => ['', true],
            'https' => ['https://api.example.com/v1', false],
            'https with a port' => ['https://api.example.com:8443', false],
            'http to localhost' => ['http://localhost:11434', false],
            'http to 127.0.0.1' => ['http://127.0.0.1:8080/api', false],
            'http to [::1]' => ['http://[::1]:8080', false],
        ];
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function refusedEndpoints(): array
    {
        return [
            'http to another host' => ['http://api.example.com'],
            'http to a private address' => ['http://10.0.0.5'],
            'another scheme' => ['ftp://api.example.com'],
            'no scheme' => ['api.example.com/v1'],
            'relative' => ['/v1/answers'],
            'credentials in the address' => ['https://user:secret@api.example.com'],
            'a user name in the address' => ['https://user@api.example.com'],
            'upper-case scheme' => ['HTTPS://api.example.com'],
            'whitespace' => ['https://api.example.com/ v1'],
            'a query' => ['https://api.example.com/v1?version=2'],
            'a fragment' => ['https://api.example.com/v1#top'],
        ];
    }

    /**
     * @return array<string, array{0: string, 1: array{0: string, 1: string, 2: string, 3: array<mixed>, 4: string}}>
     */
    public static function invalidDeclarations(): array
    {
        $writing = [Ability::Writing];

        return [
            'code with capitals' => [
                InvalidDeclarationException::REASON_PROVIDER_CODE,
                ['Acme', 'Acme', 'acme', $writing, ''],
            ],
            'code of 33 characters' => [
                InvalidDeclarationException::REASON_PROVIDER_CODE,
                ['a' . str_repeat('b', 32), 'Acme', 'acme', $writing, ''],
            ],
            'blank label' => [InvalidDeclarationException::REASON_LABEL, ['acme', ' ', 'acme', $writing, '']],
            'empty protocol' => [InvalidDeclarationException::REASON_PROTOCOL, ['acme', 'Acme', '', $writing, '']],
            'protocol with a hyphen' => [
                InvalidDeclarationException::REASON_PROTOCOL,
                ['acme', 'Acme', 'acme-api', $writing, ''],
            ],
            'no ability' => [InvalidDeclarationException::REASON_ABILITY, ['acme', 'Acme', 'acme', [], '']],
            'an ability twice' => [
                InvalidDeclarationException::REASON_ABILITY,
                ['acme', 'Acme', 'acme', [Ability::Writing, Ability::Writing], ''],
            ],
            'an ability as a string' => [
                InvalidDeclarationException::REASON_ABILITY,
                ['acme', 'Acme', 'acme', ['writing'], ''],
            ],
            'model with a space' => [
                InvalidDeclarationException::REASON_MODEL,
                ['acme', 'Acme', 'acme', $writing, 'sample model'],
            ],
        ];
    }

    /**
     * A writing provider "acme" with the given endpoint settings
     *
     * @param string $endpoint
     * @param bool $requiresCredential
     * @param bool $requiresEndpoint
     * @return Provider
     */
    private static function writingProvider(
        string $endpoint,
        bool $requiresCredential,
        bool $requiresEndpoint
    ): Provider {
        return new Provider(
            new EndpointRules(),
            'acme',
            'Acme',
            'acme',
            [Ability::Writing],
            $endpoint,
            '',
            $requiresCredential,
            $requiresEndpoint
        );
    }
}
