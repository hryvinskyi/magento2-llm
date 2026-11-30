<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Test\Unit\Fake;

use Hryvinskyi\Llm\Api\Data\ThresholdsFactoryInterface;
use Hryvinskyi\Llm\Api\Data\ThresholdsInterface;
use Hryvinskyi\Llm\Model\Data\Thresholds;

/**
 * Builds real thresholds without the object manager
 */
class ThresholdsFactory implements ThresholdsFactoryInterface
{
    public function create(float $yesAt, float $noAt): ThresholdsInterface
    {
        return new Thresholds($yesAt, $noAt);
    }
}
