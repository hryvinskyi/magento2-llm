<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Api\Data;

/**
 * What a provider's module declares about one of its models: a line about it, its context size, its price and
 * whether it is the one to start with.
 *
 * Declared as an item of `models` inside the provider's item of the provider registry, named after the model id.
 * Valid by construction: the id and every alias match ProviderInterface::MODEL_PATTERN, no alias is the id or
 * given twice, the context size is 0 or more. The description is a source phrase, translated by the admin layer
 * that prints it.
 *
 * @api
 */
interface ModelInfoInterface
{
    /**
     * The model id, as a request names it
     *
     * @return string
     */
    public function getId(): string;

    /**
     * Other ids of the same model at the same price, such as a dated snapshot
     *
     * @return list<string>
     */
    public function getAliases(): array;

    /**
     * One line about the model, as a source phrase; empty when none is declared
     *
     * @return string
     */
    public function getDescription(): string;

    /**
     * How many tokens the model reads at most; 0 when not known
     *
     * @return int
     */
    public function getContextTokens(): int;

    /**
     * What the model's tokens cost, in billionths of a US dollar per token; null when the price is not known
     *
     * @return ModelPriceInterface|null
     */
    public function getPrice(): ?ModelPriceInterface;

    /**
     * Whether the declaring module recommends the model; at most one per provider
     *
     * @return bool
     */
    public function isRecommended(): bool;
}
