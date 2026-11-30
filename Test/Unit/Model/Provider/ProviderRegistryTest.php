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
use Hryvinskyi\Llm\Api\Exception\UnknownProviderException;
use Hryvinskyi\Llm\Model\Provider\ProviderRegistry;
use Hryvinskyi\Llm\Test\Unit\AssertsRefusal;
use Hryvinskyi\Llm\Test\Unit\Fake\ProviderFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class ProviderRegistryTest extends TestCase
{
    use AssertsRefusal;

    public function testAProviderIsBuiltFromItsDeclarationWithTheDefaults(): void
    {
        $registry = $this->registry([
            'acme' => [
                'label' => 'Acme',
                'protocol' => 'acme_protocol',
                'abilities' => ['decision' => 'decision'],
                'default_endpoint' => 'https://api.example.com',
            ],
        ]);

        $provider = $registry->get('acme');

        self::assertSame('acme', $provider->getCode());
        self::assertSame('Acme', $provider->getLabel());
        self::assertSame('acme_protocol', $provider->getProtocol());
        self::assertSame([Ability::Decision], $provider->getAbilities());
        self::assertSame('https://api.example.com', $provider->getDefaultEndpoint());
        self::assertSame('', $provider->getDefaultModel());
        self::assertTrue($provider->requiresCredential());
        self::assertFalse($provider->requiresEndpoint());
        self::assertTrue($registry->has('acme'));
        self::assertSame(['acme' => $provider], $registry->all());
    }

    public function testEveryDeclaredSettingIsKept(): void
    {
        $provider = $this->registry([
            'local_models' => [
                'label' => 'Local models',
                'protocol' => 'example_protocol',
                'abilities' => ['writing'],
                'default_model' => 'small-model',
                'requires_credential' => false,
                'requires_endpoint' => true,
            ],
        ])->get('local_models');

        self::assertSame('small-model', $provider->getDefaultModel());
        self::assertFalse($provider->requiresCredential());
        self::assertTrue($provider->requiresEndpoint());
    }

    public function testThePartsOtherReadersOwnAreAdmittedAndKeptAsDeclared(): void
    {
        $presentation = ['icon' => 'auto_awesome'];
        $models = ['model-a' => ['price_in' => '1', 'price_out' => '2']];
        $registry = $this->registry([
            'acme' => $this->declaration(['writing']) + [
                'presentation' => $presentation,
                'models' => $models,
                'prices_as_of' => '2026-11-14',
            ],
            'plain' => $this->declaration(['writing']),
        ]);

        self::assertSame(['acme', 'plain'], $registry->providerCodes());
        self::assertSame($presentation, $registry->declaredValue('acme', 'presentation'));
        self::assertSame($models, $registry->declaredValue('acme', 'models'));
        self::assertSame('2026-11-14', $registry->declaredValue('acme', 'prices_as_of'));
        self::assertNull($registry->declaredValue('plain', 'models'));
        self::assertNull($registry->declaredValue('acme', 'label'), 'Only the parts other readers own are given.');
        self::assertNull($registry->declaredValue('gone', 'models'));
    }

    public function testAnUnknownCodeThrows(): void
    {
        $registry = $this->registry([]);

        self::assertFalse($registry->has('missing'));
        try {
            $registry->get('missing');
            self::fail('An unknown code was answered.');
        } catch (UnknownProviderException $exception) {
            self::assertSame('missing', $exception->getProviderCode());
            self::assertSame(UnknownProviderException::REASON, $exception->getReason());
        }
    }

    public function testProvidersAreListedByWhatTheyCanDoThemselves(): void
    {
        $registry = $this->registry([
            'decides' => $this->declaration(['decision']),
            'writes' => $this->declaration(['writing']),
            'both' => $this->declaration(['decision', 'writing']),
        ]);

        self::assertSame(['decides', 'both'], array_keys($registry->forAbility(Ability::Decision)));
        self::assertSame(['writes', 'both'], array_keys($registry->forAbility(Ability::Writing)));
    }

    public function testOnlyAWritingProviderWithoutTheDecisionAbilityDecidesByEstimate(): void
    {
        $registry = $this->registry([
            'decides' => $this->declaration(['decision']),
            'writes' => $this->declaration(['writing']),
            'both' => $this->declaration(['decision', 'writing']),
        ]);

        self::assertSame(['writes'], array_keys($registry->forDecisionByEstimate()));
    }

    /**
     * @param mixed $declaration
     */
    #[DataProvider('unreadableDeclarations')]
    public function testADeclarationThatCannotBeReadIsRefusedNamingTheProvider(mixed $declaration): void
    {
        $exception = self::assertDeclarationRefused(
            InvalidDeclarationException::REASON_DEFINITION,
            fn () => $this->registry(['acme' => $declaration])
        );

        self::assertStringContainsString('"acme"', $exception->getMessage());
    }

    /**
     * @param string $reason
     * @param array<string, mixed> $declaration
     */
    #[DataProvider('invalidValues')]
    public function testADeclarationWithAnInvalidValueIsRefused(string $reason, string $code, array $declaration): void
    {
        $exception = self::assertDeclarationRefused($reason, fn () => $this->registry([$code => $declaration]));

        self::assertStringContainsString($code, $exception->getMessage());
    }

    /**
     * @return array<string, array{0: mixed}>
     */
    public static function unreadableDeclarations(): array
    {
        $valid = ['label' => 'Acme', 'protocol' => 'acme', 'abilities' => ['writing']];

        return [
            'not an array' => ['acme'],
            'an unknown setting' => [$valid + ['requires_api_key' => true]],
            'no label' => [['protocol' => 'acme', 'abilities' => ['writing']]],
            'no protocol' => [['label' => 'Acme', 'abilities' => ['writing']]],
            'a label that is not a string' => [['label' => 5] + $valid],
            'no abilities' => [['label' => 'Acme', 'protocol' => 'acme']],
            'empty abilities' => [['abilities' => []] + $valid],
            'abilities that are not an array' => [['abilities' => 'writing'] + $valid],
            'an unknown ability' => [['abilities' => ['chat']] + $valid],
            'an ability that is not a string' => [['abilities' => [1]] + $valid],
            'requires_credential as a string' => [$valid + ['requires_credential' => '1']],
            'requires_endpoint as a number' => [$valid + ['requires_endpoint' => 0]],
            'default_endpoint that is not a string' => [$valid + ['default_endpoint' => ['https://a.example']]],
        ];
    }

    /**
     * @return array<string, array{0: string, 1: string, 2: array<string, mixed>}>
     */
    public static function invalidValues(): array
    {
        $valid = ['label' => 'Acme', 'protocol' => 'acme', 'abilities' => ['writing'], 'requires_endpoint' => true];

        return [
            'a code outside the grammar' => [InvalidDeclarationException::REASON_PROVIDER_CODE, 'Acme', $valid],
            'a blank label' => [InvalidDeclarationException::REASON_LABEL, 'acme', ['label' => ''] + $valid],
            'a protocol outside the grammar' => [
                InvalidDeclarationException::REASON_PROTOCOL,
                'acme',
                ['protocol' => 'Acme API'] + $valid,
            ],
            'plain http to another host' => [
                InvalidDeclarationException::REASON_ENDPOINT,
                'acme',
                $valid + ['default_endpoint' => 'http://api.example.com'],
            ],
            'a default model outside the grammar' => [
                InvalidDeclarationException::REASON_MODEL,
                'acme',
                $valid + ['default_model' => 'model <1>'],
            ],
            'the same ability twice' => [
                InvalidDeclarationException::REASON_ABILITY,
                'acme',
                ['abilities' => ['writing', 'writing']] + $valid,
            ],
        ];
    }

    /**
     * @param array<mixed> $providers
     * @return ProviderRegistry
     */
    private function registry(array $providers): ProviderRegistry
    {
        return new ProviderRegistry(new ProviderFactory(), $providers);
    }

    /**
     * @param list<string> $abilities
     * @return array<string, mixed>
     */
    private function declaration(array $abilities): array
    {
        return [
            'label' => 'Sample',
            'protocol' => 'example_protocol',
            'abilities' => $abilities,
            'default_endpoint' => 'https://api.example.com',
        ];
    }
}
