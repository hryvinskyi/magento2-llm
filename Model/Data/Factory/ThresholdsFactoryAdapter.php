<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Data\Factory;

use Hryvinskyi\Llm\Api\Data\ThresholdsFactoryInterface;
use Hryvinskyi\Llm\Api\Data\ThresholdsInterface;
use Hryvinskyi\Llm\Api\Data\ThresholdsInterfaceFactory;

/**
 * Creates thresholds through the factory Magento generates for ThresholdsInterface
 */
class ThresholdsFactoryAdapter implements ThresholdsFactoryInterface
{
    /**
     * @param ThresholdsInterfaceFactory $thresholdsFactory
     */
    public function __construct(
        private readonly ThresholdsInterfaceFactory $thresholdsFactory
    ) {
    }

    /**
     * @inheritDoc
     */
    public function create(float $yesAt, float $noAt): ThresholdsInterface
    {
        return $this->thresholdsFactory->create(['yesAt' => $yesAt, 'noAt' => $noAt]);
    }
}
