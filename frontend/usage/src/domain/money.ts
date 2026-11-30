/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

/**
 * Amounts of money as the page shows them, from whole billionths of a US dollar, without a float:
 *
 * - a cent or more in dollars and cents, rounded half up to the cent (`3.42`, `5.00`);
 * - above nothing but below a cent to four decimals, rounded half up (`0.0007` for 0.00065, `0.0003`), so one
 *   request's cost reads as more than nothing; an amount that would round to a cent reads as `0.01`;
 * - below 0.00005 as "less than 0.0001", since four decimals would show nothing;
 * - nothing as `0.00`.
 *
 * The result is digits only: the whole dollars as a `bigint` and the decimals as text, so an amount above 2^53
 * billionths keeps every digit. The page puts the currency sign and the locale's separators around them.
 */

const NANO_PER_CENT = 10_000_000n;
/** A ten-thousandth of a dollar, the last of the four decimals. */
const NANO_PER_SMALL_UNIT = 100_000n;

/** An amount ready to be printed: its whole dollars, its decimals, and whether it is below the smallest it shows. */
export interface MoneyDigits {
    readonly whole: bigint;
    readonly fraction: string;
    /** Above nothing but below what four decimals show: printed as "less than" the amount. */
    readonly below: boolean;
}

const roundHalfUp = (value: bigint, unit: bigint): bigint => (value + unit / 2n) / unit;

function cents(count: bigint): MoneyDigits {
    return { whole: count / 100n, fraction: (count % 100n).toString().padStart(2, '0'), below: false };
}

export function moneyDigits(nano: bigint): MoneyDigits {
    if (nano <= 0n) {
        return cents(0n);
    }
    if (nano >= NANO_PER_CENT) {
        return cents(roundHalfUp(nano, NANO_PER_CENT));
    }
    const units = roundHalfUp(nano, NANO_PER_SMALL_UNIT);
    if (units === 0n) {
        return { whole: 0n, fraction: '0001', below: true };
    }
    if (units >= 100n) {
        return cents(1n);
    }

    return { whole: 0n, fraction: units.toString().padStart(4, '0'), below: false };
}
