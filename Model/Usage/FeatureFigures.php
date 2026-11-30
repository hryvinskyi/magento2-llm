<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Usage;

/**
 * What one registered feature counted in a month; built through UsageFiguresFactoryInterface
 *
 * A feature that made no call is listed with zeros.
 */
class FeatureFigures
{
    /**
     * @param string $featureKey
     * @param string $label
     * @param int $calls
     * @param int $failed
     * @param int $inputTokens
     * @param int $outputTokens
     * @param int $costNano
     * @param int $unpriced
     */
    public function __construct(
        private readonly string $featureKey,
        private readonly string $label,
        private readonly int $calls,
        private readonly int $failed,
        private readonly int $inputTokens,
        private readonly int $outputTokens,
        private readonly int $costNano,
        private readonly int $unpriced
    ) {
    }

    /**
     * The feature's key
     *
     * @return string
     */
    public function getFeatureKey(): string
    {
        return $this->featureKey;
    }

    /**
     * The feature's label, as it was registered
     *
     * @return string
     */
    public function getLabel(): string
    {
        return $this->label;
    }

    /**
     * Calls that got as far as a provider
     *
     * @return int
     */
    public function getCalls(): int
    {
        return $this->calls;
    }

    /**
     * Calls that were not answered
     *
     * @return int
     */
    public function getFailed(): int
    {
        return $this->failed;
    }

    /**
     * Tokens sent
     *
     * @return int
     */
    public function getInputTokens(): int
    {
        return $this->inputTokens;
    }

    /**
     * Tokens that came back
     *
     * @return int
     */
    public function getOutputTokens(): int
    {
        return $this->outputTokens;
    }

    /**
     * What the priced calls cost, in billionths of a US dollar
     *
     * @return int
     */
    public function getCostNano(): int
    {
        return $this->costNano;
    }

    /**
     * Calls whose cost is not known: their model had no price
     *
     * @return int
     */
    public function getUnpriced(): int
    {
        return $this->unpriced;
    }
}
