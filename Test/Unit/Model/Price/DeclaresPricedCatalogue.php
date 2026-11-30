<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Test\Unit\Model\Price;

use Hryvinskyi\Llm\Model\Price\ManualPriceRules;
use Hryvinskyi\Llm\Model\Provider\CatalogueDeclaration;
use Hryvinskyi\Llm\Model\Provider\ModelCatalogue;
use Hryvinskyi\Llm\Model\Provider\PriceDecimal;
use Hryvinskyi\Llm\Model\Provider\ProviderRegistry;
use Hryvinskyi\Llm\Test\Unit\Fake\ModelInfoFactory;
use Hryvinskyi\Llm\Test\Unit\Fake\ModelPriceFactory;
use Hryvinskyi\Llm\Test\Unit\Fake\ProviderFactory;

/**
 * A provider `acme` whose catalogue prices `acme-priced` (alias `acme-priced-20260101`) at 1.25 / 5 dollars per
 * million tokens as of 2026-11-14 and lists `acme-unpriced` without a price; and a provider `plain` without a
 * catalogue
 */
trait DeclaresPricedCatalogue
{
    private static function catalogue(): ModelCatalogue
    {
        $provider = static fn (string $label): array => [
            'label' => $label,
            'protocol' => 'acme',
            'abilities' => ['writing'],
            'default_endpoint' => 'https://api.example.com',
        ];
        $registry = new ProviderRegistry(new ProviderFactory(), [
            'acme' => $provider('Acme') + [
                'models' => [
                    'acme-priced' => [
                        'price_in' => '1.25',
                        'price_out' => '5',
                        'aliases' => ['acme-priced-20260101'],
                    ],
                    'acme-unpriced' => [],
                ],
                'prices_as_of' => '2026-11-14',
            ],
            'plain' => $provider('Plain'),
        ]);

        return new ModelCatalogue(
            $registry,
            new CatalogueDeclaration(new ModelInfoFactory(), new ModelPriceFactory(), new PriceDecimal())
        );
    }

    private static function rules(): ManualPriceRules
    {
        return new ManualPriceRules(new PriceDecimal(), self::catalogue(), new ModelPriceFactory());
    }
}
