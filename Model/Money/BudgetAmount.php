<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Money;

/**
 * Reads a monthly budget as the merchant writes it, in US dollars, into billionths of a US dollar.
 *
 * The grammar is one to seven digits, then optionally a point and one or two digits: `5`, `12.50`, at most
 * `9999999.99`. The text is read digit by digit and never through a float, so a cent is exactly 10 000 000
 * billionths.
 */
class BudgetAmount
{
    /**
     * Grammar of a budget: one to seven digits of dollars, then optionally a point and one or two of cents
     */
    public const PATTERN = '/^([0-9]{1,7})(?:\.([0-9]{1,2}))?$/D';

    /**
     * Billionths of a US dollar in one dollar
     */
    public const NANO_PER_DOLLAR = 1000000000;

    /**
     * Billionths of a US dollar in one cent
     */
    private const NANO_PER_CENT = 10000000;

    /**
     * The budget in billionths of a US dollar; null when the text is not an amount
     *
     * @param string $dollars
     * @return int|null
     */
    public function nanoOf(string $dollars): ?int
    {
        if (preg_match(self::PATTERN, $dollars, $parts) !== 1) {
            return null;
        }
        $cents = str_pad($parts[2] ?? '', 2, '0');

        return (int) $parts[1] * self::NANO_PER_DOLLAR + (int) $cents * self::NANO_PER_CENT;
    }
}
