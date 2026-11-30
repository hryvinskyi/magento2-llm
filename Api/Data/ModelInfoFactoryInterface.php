<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Api\Data;

use Hryvinskyi\Llm\Api\Exception\InvalidDeclarationException;

/**
 * Creates what a catalogue says about a model
 *
 * @api
 */
interface ModelInfoFactoryInterface
{
    /**
     * A catalogue entry
     *
     * @param string $id
     * @param list<string> $aliases
     * @param string $description source phrase
     * @param int $contextTokens 0 when not known
     * @param bool $recommended
     * @param ModelPriceInterface|null $price null when the price is not known
     * @return ModelInfoInterface
     * @throws InvalidDeclarationException when the id, an alias or the context size breaks its rule
     */
    public function create(
        string $id,
        array $aliases = [],
        string $description = '',
        int $contextTokens = 0,
        bool $recommended = false,
        ?ModelPriceInterface $price = null
    ): ModelInfoInterface;
}
