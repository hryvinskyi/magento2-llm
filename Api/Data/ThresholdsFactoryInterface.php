<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Api\Data;

use Hryvinskyi\Llm\Api\Exception\InvalidRequestException;

/**
 * Creates thresholds
 *
 * @api
 */
interface ThresholdsFactoryInterface
{
    /**
     * A pair of thresholds
     *
     * @param float $yesAt
     * @param float $noAt
     * @return ThresholdsInterface
     * @throws InvalidRequestException unless 0 ≤ noAt < yesAt ≤ 1
     */
    public function create(float $yesAt, float $noAt): ThresholdsInterface;
}
