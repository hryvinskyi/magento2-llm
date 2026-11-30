<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Api;

use Hryvinskyi\Llm\Api\Data\ModelInfoInterface;
use Hryvinskyi\Llm\Api\Exception\InvalidDeclarationException;

/**
 * What each provider's module declares about the provider's models: a line about each, its context size, its
 * price and the one to start with.
 *
 * A provider module declares its catalogue inside its provider's item of the provider registry's `providers`
 * argument:
 * - `models`: item name = the model id (a model name); item = `description` (a source phrase), `context_tokens`
 *   (an integer, 0 or more; 0 when not known), `price_in` and `price_out` (both or neither: US dollars per
 *   million tokens as a decimal string with up to three decimals, such as `"1.25"`), `recommended` (a boolean, at
 *   most one model) and `aliases` (other ids of the same model at the same price, each a model name that belongs
 *   to this model only), each optional;
 * - `prices_as_of`: the date the prices were read, `YYYY-MM-DD`; required when a model has a price.
 *
 * Amounts are US dollars because the providers price in them. A catalogue is the declaring module's copy of the
 * provider's public price list, kept as of its date: an estimate, and the provider's invoice is what counts.
 *
 * A code no provider is declared under has an empty catalogue.
 *
 * @api
 */
interface ModelCatalogueInterface
{
    /**
     * The models declared for a provider, by id, in declaration order
     *
     * @param string $providerCode
     * @return array<string, ModelInfoInterface>
     * @throws InvalidDeclarationException when a provider's catalogue is declared wrong
     */
    public function forProvider(string $providerCode): array;

    /**
     * The model a provider declares under an id or an alias; null when it declares none
     *
     * Only the exact id or a declared alias is found, never a model whose id merely starts the same: a wrong
     * price is worse than none.
     *
     * @param string $providerCode
     * @param string $model
     * @return ModelInfoInterface|null
     * @throws InvalidDeclarationException when a provider's catalogue is declared wrong
     */
    public function find(string $providerCode, string $model): ?ModelInfoInterface;

    /**
     * The date a provider's prices were read, `YYYY-MM-DD`; empty when none is declared
     *
     * @param string $providerCode
     * @return string
     * @throws InvalidDeclarationException when a provider's catalogue is declared wrong
     */
    public function pricesAsOf(string $providerCode): string;
}
