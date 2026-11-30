<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Test\Unit\Model\Wizard;

use Hryvinskyi\Llm\Model\Price\ManualPriceRows;
use Hryvinskyi\Llm\Model\Wizard\CatalogueSlice;
use Hryvinskyi\Llm\Test\Unit\Fake\Logger;
use Hryvinskyi\Llm\Test\Unit\Fake\ProviderSettings;
use Hryvinskyi\Llm\Test\Unit\Model\Price\DeclaresPricedCatalogue;
use PHPUnit\Framework\TestCase;

/**
 * Each price reaches the wizard as the shortest decimal of the catalogue's grammar and as whole billionths; a stored
 * manual price row that breaks the rules is left out, as every price reader leaves it out
 */
class CatalogueSliceTest extends TestCase
{
    use DeclaresPricedCatalogue;

    public function testPricesTravelAsDecimalsAndBillionthsAndBrokenManualRowsAreLeftOut(): void
    {
        $settings = (new ProviderSettings())->setManualPriceRows('plain', [
            '_1' => ['model' => 'plain-small', 'price_in' => '0.075', 'price_out' => '0.300'],
            '_2' => ['model' => 'plain-broken', 'price_in' => '1,5', 'price_out' => '2'],
        ]);
        $slice = new CatalogueSlice(self::catalogue(), new ManualPriceRows($settings, self::rules(), new Logger()));

        self::assertSame(
            [
                [
                    'provider' => 'acme',
                    'models' => [
                        [
                            'id' => 'acme-priced',
                            'aliases' => ['acme-priced-20260101'],
                            'description' => '',
                            'contextTokens' => 0,
                            'price' => ['in' => '1.25', 'out' => '5', 'inNano' => 1250, 'outNano' => 5000],
                            'recommended' => false,
                        ],
                        [
                            'id' => 'acme-unpriced',
                            'aliases' => [],
                            'description' => '',
                            'contextTokens' => 0,
                            'price' => null,
                            'recommended' => false,
                        ],
                    ],
                    'pricesAsOf' => '2026-11-14',
                    'manualPrices' => [],
                ],
                [
                    'provider' => 'plain',
                    'models' => [],
                    'pricesAsOf' => '',
                    'manualPrices' => [
                        ['model' => 'plain-small', 'in' => '0.075', 'out' => '0.3', 'inNano' => 75, 'outNano' => 300],
                    ],
                ],
            ],
            $slice->forProviders(['acme', 'plain'])
        );
    }
}
