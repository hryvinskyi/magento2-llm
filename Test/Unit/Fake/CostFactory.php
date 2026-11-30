<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Test\Unit\Fake;

use Hryvinskyi\Llm\Api\Data\PriceSource;
use Hryvinskyi\Llm\Model\Money\Cost;
use Hryvinskyi\Llm\Model\Money\CostFactoryInterface;
use Hryvinskyi\Llm\Model\Money\CostInterface;

/**
 * Builds real call costs without the object manager
 */
class CostFactory implements CostFactoryInterface
{
    public function priced(int $nano, PriceSource $source, bool $estimated = false): CostInterface
    {
        return new Cost($nano, $estimated, $source);
    }

    public function unpriced(): CostInterface
    {
        return new Cost();
    }
}
