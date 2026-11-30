<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Api;

use Hryvinskyi\Llm\Api\Data\PriceQuoteInterface;
use Hryvinskyi\Llm\Api\Exception\InvalidDeclarationException;

/**
 * Whether a call to a model is priced, and at what: the one question everything that counts money asks.
 *
 * Read in this order:
 * 1. the provider's catalogue (ModelCatalogueInterface::find, the exact id or a declared alias): its price, when
 *    it has one, with the catalogue's date;
 * 2. the manual prices the merchant stored for the provider at `hryvinskyi_llm/provider_<code>/manual_prices`,
 *    by the exact model id;
 * 3. otherwise the call is unpriced.
 * The catalogue always wins: a manual price stored for a model the catalogue prices later is ignored. A stored
 * row that breaks the rules a save applies (a value edited by hand) is ignored too, and logged.
 *
 * @api
 */
interface ModelPricesInterface
{
    /**
     * The price of a provider's model; null when neither the catalogue nor a manual price prices it
     *
     * @param string $providerCode
     * @param string $model
     * @return PriceQuoteInterface|null
     * @throws InvalidDeclarationException when the provider's catalogue is declared wrong
     */
    public function priceOf(string $providerCode, string $model): ?PriceQuoteInterface;
}
