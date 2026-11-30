/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

/**
 * The money arithmetic the wizard shows: what one request costs and how many such requests a monthly budget buys.
 *
 * Every amount is a whole number of billionths of a US dollar (`bigint`, since a budget of millions of dollars is
 * more billionths than a float holds exactly); a price is billionths per token, which is thousandths of a dollar per
 * million tokens. Nothing here is a float and nothing here is worded: the steps format at the edge. The server
 * counts the real spending; these figures are estimates shown before anything is spent.
 */

/** What a model's tokens cost, in billionths of a US dollar per token. */
export interface TokenPrice {
    readonly inNano: bigint;
    readonly outNano: bigint;
}

/** What one request costs: its typical input tokens at the input price plus its typical output at the output price. */
export const requestCost = (inputTokens: number, outputTokens: number, price: TokenPrice): bigint =>
    BigInt(inputTokens) * price.inNano + BigInt(outputTokens) * price.outNano;

/** How many whole requests of a cost a budget buys; null when a request costs nothing to count. */
export function budgetBuys(budgetNano: bigint, costNano: bigint): bigint | null {
    return costNano <= 0n ? null : budgetNano / costNano;
}

/** The count below which "about" is the exact count. */
const EXACT_BELOW = 1000n;

/**
 * A count as "about" says it: exact below a thousand, else rounded to its two leading digits (7 692 is about 7 700,
 * 153 846 about 150 000).
 */
export function aboutCount(count: bigint): bigint {
    if (count < EXACT_BELOW) {
        return count;
    }
    let scale = 1n;
    while (count / scale >= 100n) {
        scale *= 10n;
    }

    return ((count + scale / 2n) / scale) * scale;
}
