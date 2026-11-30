<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Maker\Shape;

/**
 * Reads a probability out of a decoded JSON value a model wrote: a number from 0 to 1, or nothing
 */
class Probability
{
    /**
     * The value as a probability; null when it is not a number or lies outside 0–1
     *
     * @param mixed $value
     * @return float|null
     */
    public function of(mixed $value): ?float
    {
        if (!is_int($value) && !is_float($value)) {
            return null;
        }
        $probability = (float) $value;

        return $probability >= 0.0 && $probability <= 1.0 ? $probability : null;
    }
}
