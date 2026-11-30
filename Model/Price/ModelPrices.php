<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Price;

use Hryvinskyi\Llm\Api\Data\PriceQuoteInterface;
use Hryvinskyi\Llm\Api\Data\PriceSource;
use Hryvinskyi\Llm\Api\ModelCatalogueInterface;
use Hryvinskyi\Llm\Api\ModelPricesInterface;

/**
 * A model's price: the provider's catalogue first, then the merchant's manual prices, else none.
 *
 * Nothing is cached: the manual prices are read each time a price is asked for, so a saved row counts at once.
 */
class ModelPrices implements ModelPricesInterface
{
    /**
     * @param ModelCatalogueInterface $catalogue
     * @param ManualPriceRows $manualPrices
     * @param PriceQuoteFactoryInterface $quotes
     */
    public function __construct(
        private readonly ModelCatalogueInterface $catalogue,
        private readonly ManualPriceRows $manualPrices,
        private readonly PriceQuoteFactoryInterface $quotes
    ) {
    }

    /**
     * @inheritDoc
     */
    public function priceOf(string $providerCode, string $model): ?PriceQuoteInterface
    {
        $catalogued = $this->catalogue->find($providerCode, $model)?->getPrice();
        if ($catalogued !== null) {
            return $this->quotes->create(
                $catalogued,
                PriceSource::Catalogue,
                $this->catalogue->pricesAsOf($providerCode)
            );
        }
        $manual = $this->manualPrices->forProvider($providerCode)[$model] ?? null;

        return $manual === null ? null : $this->quotes->create($manual, PriceSource::Manual);
    }
}
