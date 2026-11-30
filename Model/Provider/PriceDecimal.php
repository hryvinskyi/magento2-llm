<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Provider;

/**
 * Reads a price written as US dollars per million tokens into billionths of a US dollar per token.
 *
 * The grammar is a decimal string: `0` or digits without a leading zero (at most six), then optionally a point and
 * one to three digits. `"1.25"` is 1250, `"0.075"` is 75, `"15"` is 15000. The string is read digit by digit and
 * never through a float, so no amount is rounded: a dollar per million tokens is a thousand billionths of a dollar
 * per token, and three decimals of it are whole billionths.
 */
class PriceDecimal
{
    /**
     * Grammar of a price: up to six integer digits without a leading zero, up to three decimals
     */
    public const PATTERN = '/^(0|[1-9][0-9]{0,5})(?:\.([0-9]{1,3}))?$/D';

    /**
     * Billionths of a US dollar per token in one US dollar per million tokens
     */
    private const NANO_PER_DOLLAR_PER_MILLION = 1000;

    /**
     * The price in billionths of a US dollar per token; null when the text is not a price
     *
     * @param string $dollarsPerMillion
     * @return int|null
     */
    public function nanoPerToken(string $dollarsPerMillion): ?int
    {
        if (preg_match(self::PATTERN, $dollarsPerMillion, $parts) !== 1) {
            return null;
        }
        $decimals = str_pad($parts[2] ?? '', 3, '0');

        return (int) $parts[1] * self::NANO_PER_DOLLAR_PER_MILLION + (int) $decimals;
    }
}
