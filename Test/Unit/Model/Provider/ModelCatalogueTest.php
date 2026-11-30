<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Test\Unit\Model\Provider;

use Hryvinskyi\Llm\Api\Exception\InvalidDeclarationException;
use Hryvinskyi\Llm\Model\Provider\CatalogueDeclaration;
use Hryvinskyi\Llm\Model\Provider\ModelCatalogue;
use Hryvinskyi\Llm\Model\Provider\PriceDecimal;
use Hryvinskyi\Llm\Model\Provider\ProviderRegistry;
use Hryvinskyi\Llm\Test\Unit\AssertsRefusal;
use Hryvinskyi\Llm\Test\Unit\Fake\ModelInfoFactory;
use Hryvinskyi\Llm\Test\Unit\Fake\ModelPriceFactory;
use Hryvinskyi\Llm\Test\Unit\Fake\ProviderFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * A provider's catalogue is read from its item of the provider registry: prices in billionths of a dollar per
 * token, found by exact id or declared alias only, and every declaration that breaks a rule refused naming the
 * provider
 */
class ModelCatalogueTest extends TestCase
{
    use AssertsRefusal;

    public function testTheCatalogueIsReadInDeclarationOrderWithItsPricesInNanoDollarsPerToken(): void
    {
        $catalogue = $this->catalogue([
            'models' => [
                'model-small' => [
                    'description' => 'Fast and cheap.',
                    'context_tokens' => '200000',
                    'price_in' => '1.25',
                    'price_out' => '5',
                    'recommended' => true,
                    'aliases' => ['model-small-20260101'],
                ],
                'model-large' => [
                    'description' => 'Careful writing.',
                    'context_tokens' => 1000000,
                    'price_in' => '0.075',
                    'price_out' => '15.5',
                ],
                'model-unpriced' => [],
            ],
            'prices_as_of' => '2026-11-14',
        ]);

        $models = $catalogue->forProvider('acme');

        self::assertSame(['model-small', 'model-large', 'model-unpriced'], array_keys($models));
        $small = $models['model-small'];
        self::assertSame('model-small', $small->getId());
        self::assertSame('Fast and cheap.', $small->getDescription());
        self::assertSame(200000, $small->getContextTokens());
        self::assertTrue($small->isRecommended());
        self::assertSame(['model-small-20260101'], $small->getAliases());
        $smallPrice = $small->getPrice();
        $largePrice = $models['model-large']->getPrice();
        self::assertNotNull($smallPrice);
        self::assertNotNull($largePrice);
        self::assertSame(1250, $smallPrice->getInputNanoPerToken());
        self::assertSame(5000, $smallPrice->getOutputNanoPerToken());
        self::assertSame(75, $largePrice->getInputNanoPerToken());
        self::assertSame(15500, $largePrice->getOutputNanoPerToken());
        self::assertSame(1000000, $models['model-large']->getContextTokens());
        self::assertFalse($models['model-large']->isRecommended());
        self::assertNull($models['model-unpriced']->getPrice());
        self::assertSame(0, $models['model-unpriced']->getContextTokens());
        self::assertSame('', $models['model-unpriced']->getDescription());
        self::assertSame('2026-11-14', $catalogue->pricesAsOf('acme'));
    }

    public function testAModelIsFoundByItsIdOrADeclaredAliasOnly(): void
    {
        $catalogue = $this->catalogue([
            'models' => [
                'model-small' => ['aliases' => ['model-small-20260101']],
                'model-large' => [],
            ],
        ]);

        self::assertSame('model-small', $catalogue->find('acme', 'model-small')?->getId());
        self::assertSame('model-small', $catalogue->find('acme', 'model-small-20260101')?->getId());
        self::assertNull($catalogue->find('acme', 'model-small-2026'), 'No prefix match.');
        self::assertNull($catalogue->find('acme', 'model-sm'), 'No prefix match.');
        self::assertNull($catalogue->find('acme', 'MODEL-SMALL'), 'No case-insensitive match.');
        self::assertNull($catalogue->find('acme', 'model-small-20260101-preview'));
        self::assertNull($catalogue->find('other', 'model-small'));
    }

    public function testAProviderWithoutACatalogueAndAnUnknownCodeHaveNone(): void
    {
        $catalogue = $this->catalogue(null);

        self::assertSame([], $catalogue->forProvider('acme'));
        self::assertSame('', $catalogue->pricesAsOf('acme'));
        self::assertNull($catalogue->find('acme', 'model-small'));
        self::assertSame([], $catalogue->forProvider('gone'));
        self::assertSame('', $catalogue->pricesAsOf('gone'));
    }

    public function testAnUnpricedCatalogueNeedsNoDate(): void
    {
        $catalogue = $this->catalogue(['models' => ['model-small' => ['description' => 'A model.']]]);

        self::assertSame('', $catalogue->pricesAsOf('acme'));
    }

    /**
     * @param string $reason
     * @param array<string, mixed> $declaration
     */
    #[DataProvider('invalidCatalogues')]
    public function testACatalogueThatBreaksARuleIsRefusedNamingTheProvider(string $reason, array $declaration): void
    {
        $exception = self::assertDeclarationRefused($reason, fn () => $this->catalogue($declaration));

        self::assertStringContainsString('"acme"', $exception->getMessage());
    }

    /**
     * @return array<string, array{0: string, 1: array<string, mixed>}>
     */
    public static function invalidCatalogues(): array
    {
        $priced = static fn (mixed $in, mixed $out): array => [
            'models' => ['model-small' => ['price_in' => $in, 'price_out' => $out]],
            'prices_as_of' => '2026-11-14',
        ];
        $price = InvalidDeclarationException::REASON_PRICE;

        return [
            'a price with a comma' => [$price, $priced('1,5', '2')],
            'a negative price' => [$price, $priced('-1', '2')],
            'a price with four decimals' => [$price, $priced('0.0001', '2')],
            'a price as a float' => [$price, $priced(1.25, '2')],
            'a price as an integer' => [$price, $priced(1, '2')],
            'a price with a leading zero' => [$price, $priced('01.5', '2')],
            'a price with a point and no decimals' => [$price, $priced('1.', '2')],
            'a price with exponent' => [$price, $priced('1e3', '2')],
            'an input price without an output price' => [
                $price,
                ['models' => ['model-small' => ['price_in' => '1.25']], 'prices_as_of' => '2026-11-14'],
            ],
            'an output price without an input price' => [
                $price,
                ['models' => ['model-small' => ['price_out' => '5']], 'prices_as_of' => '2026-11-14'],
            ],
            'two recommended models' => [
                InvalidDeclarationException::REASON_RECOMMENDED,
                ['models' => ['model-a' => ['recommended' => true], 'model-b' => ['recommended' => true]]],
            ],
            'an alias of two models' => [
                InvalidDeclarationException::REASON_ALIAS,
                ['models' => ['model-a' => ['aliases' => ['shared']], 'model-b' => ['aliases' => ['shared']]]],
            ],
            'an alias twice for one model' => [
                InvalidDeclarationException::REASON_ALIAS,
                ['models' => ['model-a' => ['aliases' => ['snapshot', 'snapshot']]]],
            ],
            'an alias that is another model' => [
                InvalidDeclarationException::REASON_ALIAS,
                ['models' => ['model-a' => ['aliases' => ['model-b']], 'model-b' => []]],
            ],
            'an alias that is its own id' => [
                InvalidDeclarationException::REASON_ALIAS,
                ['models' => ['model-a' => ['aliases' => ['model-a']]]],
            ],
            'an alias that is not a model name' => [
                InvalidDeclarationException::REASON_ALIAS,
                ['models' => ['model-a' => ['aliases' => ['an alias']]]],
            ],
            'an alias that is not a string' => [
                InvalidDeclarationException::REASON_ALIAS,
                ['models' => ['model-a' => ['aliases' => [7]]]],
            ],
            'a date that does not exist' => [
                InvalidDeclarationException::REASON_DATE,
                ['models' => ['model-a' => ['price_in' => '1', 'price_out' => '2']], 'prices_as_of' => '2026-02-30'],
            ],
            'a date written another way' => [
                InvalidDeclarationException::REASON_DATE,
                ['models' => ['model-a' => ['price_in' => '1', 'price_out' => '2']], 'prices_as_of' => '14.11.2026'],
            ],
            'a priced catalogue without a date' => [
                InvalidDeclarationException::REASON_DATE,
                ['models' => ['model-a' => ['price_in' => '1', 'price_out' => '2']]],
            ],
            'a date that is not a string' => [
                InvalidDeclarationException::REASON_DATE,
                ['models' => [], 'prices_as_of' => 20261114],
            ],
            'a model id outside the grammar' => [
                InvalidDeclarationException::REASON_MODEL,
                ['models' => ['a model' => []]],
            ],
            'a model id with markup' => [
                InvalidDeclarationException::REASON_MODEL,
                ['models' => ['<b>model</b>' => []]],
            ],
            'models that are not an array' => [InvalidDeclarationException::REASON_DEFINITION, ['models' => 'model-a']],
            'a model that is not an array' => [
                InvalidDeclarationException::REASON_DEFINITION,
                ['models' => ['model-a' => 'Fast.']],
            ],
            'an unknown model setting' => [
                InvalidDeclarationException::REASON_DEFINITION,
                ['models' => ['model-a' => ['price' => '1']]],
            ],
            'a negative context size' => [
                InvalidDeclarationException::REASON_DEFINITION,
                ['models' => ['model-a' => ['context_tokens' => -1]]],
            ],
            'a context size that is not a number' => [
                InvalidDeclarationException::REASON_DEFINITION,
                ['models' => ['model-a' => ['context_tokens' => '200k']]],
            ],
            'recommended as a string' => [
                InvalidDeclarationException::REASON_DEFINITION,
                ['models' => ['model-a' => ['recommended' => '1']]],
            ],
        ];
    }

    /**
     * The catalogue over one provider `acme` declaring the given catalogue keys, and one declaring none
     *
     * @param array<string, mixed>|null $catalogue
     * @return ModelCatalogue
     */
    private function catalogue(?array $catalogue): ModelCatalogue
    {
        $registry = new ProviderRegistry(new ProviderFactory(), [
            'acme' => self::provider('Acme') + ($catalogue ?? []),
            'plain' => self::provider('Plain'),
        ]);

        return new ModelCatalogue(
            $registry,
            new CatalogueDeclaration(new ModelInfoFactory(), new ModelPriceFactory(), new PriceDecimal())
        );
    }

    /**
     * A provider declaration without a catalogue
     *
     * @param string $label
     * @return array<string, mixed>
     */
    private static function provider(string $label): array
    {
        return [
            'label' => $label,
            'protocol' => 'acme',
            'abilities' => ['writing'],
            'default_endpoint' => 'https://api.example.com',
        ];
    }
}
