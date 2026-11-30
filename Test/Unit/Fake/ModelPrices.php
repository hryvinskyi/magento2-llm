<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Test\Unit\Fake;

use Hryvinskyi\Llm\Api\Data\PriceQuoteInterface;
use Hryvinskyi\Llm\Api\Data\PriceSource;
use Hryvinskyi\Llm\Api\ModelPricesInterface;

/**
 * Prices set by the test, by provider and model; any other model is unpriced
 */
class ModelPrices implements ModelPricesInterface
{
    /**
     * @var array<string, PriceQuoteInterface> "provider/model" => price
     */
    public array $quotes = [];

    /**
     * Price a provider's model, per token in billionths of a US dollar
     *
     * @param string $providerCode
     * @param string $model
     * @param int $inNano
     * @param int $outNano
     * @param PriceSource $source
     * @return $this
     */
    public function price(
        string $providerCode,
        string $model,
        int $inNano,
        int $outNano,
        PriceSource $source = PriceSource::Catalogue
    ): self {
        $this->quotes[$providerCode . '/' . $model] = (new PriceQuoteFactory())->create(
            (new ModelPriceFactory())->create($inNano, $outNano),
            $source
        );

        return $this;
    }

    public function priceOf(string $providerCode, string $model): ?PriceQuoteInterface
    {
        return $this->quotes[$providerCode . '/' . $model] ?? null;
    }
}
