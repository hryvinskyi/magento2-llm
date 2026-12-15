<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Api;

/**
 * Read-only amounts shared across all features in the current UTC calendar month.
 *
 * @api
 */
interface MonthlyUsageInterface
{
    /**
     * Amounts in billionths of a US dollar
     *
     * The budget is null when unset.
     * Spend covers settled, priced calls only and is null when it cannot be read.
     *
     * @return array{budgetNano:?int,spentNano:?int}
     */
    public function current(): array;
}
