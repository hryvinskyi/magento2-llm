<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Data\Factory;

use Hryvinskyi\Llm\Api\Data\PriceSource;
use Hryvinskyi\Llm\Model\Money\CostFactoryInterface;
use Hryvinskyi\Llm\Model\Money\CostInterface;
use Hryvinskyi\Llm\Model\Money\CostInterfaceFactory;

/**
 * Creates call costs through the factory Magento generates for CostInterface.
 *
 * An unpriced cost passes no argument, so the cost's defaults (no amount, no source) apply.
 */
class CostFactoryAdapter implements CostFactoryInterface
{
    /**
     * @param CostInterfaceFactory $costFactory
     */
    public function __construct(
        private readonly CostInterfaceFactory $costFactory
    ) {
    }

    /**
     * @inheritDoc
     */
    public function priced(int $nano, PriceSource $source, bool $estimated = false): CostInterface
    {
        return $this->costFactory->create(['nano' => $nano, 'estimated' => $estimated, 'source' => $source]);
    }

    /**
     * @inheritDoc
     */
    public function unpriced(): CostInterface
    {
        return $this->costFactory->create();
    }
}
