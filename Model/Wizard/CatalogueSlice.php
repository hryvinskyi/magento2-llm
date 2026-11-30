<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Wizard;

use Hryvinskyi\Llm\Api\Data\ModelInfoInterface;
use Hryvinskyi\Llm\Api\Data\ModelPriceInterface;
use Hryvinskyi\Llm\Api\Exception\InvalidDeclarationException;
use Hryvinskyi\Llm\Api\ModelCatalogueInterface;
use Hryvinskyi\Llm\Model\Price\ManualPriceRows;

/**
 * What the setup wizard's models step knows about each provider's models: the catalogue its module declares — a line
 * about each model (in the reader's language), its context size, its price and the recommended one — with the date
 * of the prices, and the manual prices the merchant stored for models the catalogue does not price.
 *
 * Every price travels twice: as a decimal string of US dollars per million tokens, for a field to show, and as whole
 * billionths of a US dollar per token, for the browser's arithmetic, which never uses a float. The decimal string is
 * the shortest one of the catalogue's grammar that reads back to the same amount (`1.25`, `5`, `0.075`).
 *
 * The manual prices are the stored rows that keep the rules, as every price reader reads them; a manual price of a
 * model the catalogue prices is carried as stored, and the catalogue still wins wherever a price is read.
 *
 * @phpstan-type Price array{in: string, out: string, inNano: int, outNano: int}
 * @phpstan-type CatalogueModel array{
 *     id: string,
 *     aliases: list<string>,
 *     description: string,
 *     contextTokens: int,
 *     price: Price|null,
 *     recommended: bool
 * }
 * @phpstan-type ManualPrice array{model: string, in: string, out: string, inNano: int, outNano: int}
 * @phpstan-type Catalogue array{
 *     provider: string,
 *     models: list<CatalogueModel>,
 *     pricesAsOf: string,
 *     manualPrices: list<ManualPrice>
 * }
 */
class CatalogueSlice
{
    /**
     * Billionths of a US dollar per token in one US dollar per million tokens
     */
    private const NANO_PER_DOLLAR_PER_MILLION = 1000;

    /**
     * @param ModelCatalogueInterface $catalogue
     * @param ManualPriceRows $manualPrices
     */
    public function __construct(
        private readonly ModelCatalogueInterface $catalogue,
        private readonly ManualPriceRows $manualPrices
    ) {
    }

    /**
     * The catalogue and the manual prices of each provider, in the order given
     *
     * @param list<string> $providerCodes
     * @return list<Catalogue>
     * @throws InvalidDeclarationException When a provider's catalogue is declared wrong
     */
    public function forProviders(array $providerCodes): array
    {
        return array_map(fn (string $code): array => $this->forProvider($code), $providerCodes);
    }

    /**
     * One provider's catalogue and manual prices
     *
     * @param string $code
     * @return Catalogue
     * @throws InvalidDeclarationException
     */
    private function forProvider(string $code): array
    {
        $manual = [];
        foreach ($this->manualPrices->forProvider($code) as $model => $price) {
            $manual[] = ['model' => (string) $model] + $this->price($price);
        }

        return [
            'provider' => $code,
            'models' => array_values(array_map(
                fn (ModelInfoInterface $model): array => $this->model($model),
                $this->catalogue->forProvider($code)
            )),
            'pricesAsOf' => $this->catalogue->pricesAsOf($code),
            'manualPrices' => $manual,
        ];
    }

    /**
     * One model of a catalogue
     *
     * @param ModelInfoInterface $model
     * @return CatalogueModel
     */
    private function model(ModelInfoInterface $model): array
    {
        $price = $model->getPrice();
        $description = $model->getDescription();

        return [
            'id' => $model->getId(),
            'aliases' => $model->getAliases(),
            'description' => $description === '' ? '' : (string) __($description),
            'contextTokens' => $model->getContextTokens(),
            'price' => $price === null ? null : $this->price($price),
            'recommended' => $model->isRecommended(),
        ];
    }

    /**
     * A price as a decimal string and as whole billionths, input and output
     *
     * @param ModelPriceInterface $price
     * @return Price
     */
    private function price(ModelPriceInterface $price): array
    {
        $input = $price->getInputNanoPerToken();
        $output = $price->getOutputNanoPerToken();

        return [
            'in' => $this->dollarsPerMillion($input),
            'out' => $this->dollarsPerMillion($output),
            'inNano' => $input,
            'outNano' => $output,
        ];
    }

    /**
     * Billionths of a US dollar per token as US dollars per million tokens, without trailing zeros
     *
     * @param int $nanoPerToken 0 or more
     * @return string
     */
    private function dollarsPerMillion(int $nanoPerToken): string
    {
        $whole = intdiv($nanoPerToken, self::NANO_PER_DOLLAR_PER_MILLION);
        $thousandths = (string) ($nanoPerToken % self::NANO_PER_DOLLAR_PER_MILLION);
        $fraction = rtrim(str_pad($thousandths, 3, '0', STR_PAD_LEFT), '0');

        return $fraction === '' ? (string) $whole : $whole . '.' . $fraction;
    }
}
