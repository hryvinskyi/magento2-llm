/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

/**
 * Money as the steps print it, from whole billionths of a US dollar, without a float:
 *
 * - an amount of a cent or more in dollars and cents (`$5.00`);
 * - a smaller amount, such as one request, to its two leading digits (`$0.00065`), since it is an estimate;
 * - a price per million tokens with two decimals, or three when the price has them (`1.00`, `0.075`).
 *
 * The phrases put the currency sign and the words around these numbers.
 */

const NANO_PER_CENT = 10_000_000n;
const NANO_PER_DOLLAR = 1_000_000_000n;
const NANO_PER_DOLLAR_PER_MILLION = 1000n;

/** A whole number of billionths as a decimal number of dollars, trailing zeros dropped. */
function dollars(nano: bigint): string {
    const whole = nano / NANO_PER_DOLLAR;
    const fraction = (nano % NANO_PER_DOLLAR).toString().padStart(9, '0').replace(/0+$/, '');

    return fraction === '' ? whole.toString() : `${whole.toString()}.${fraction}`;
}

/** An amount of money, with its sign. */
export function usd(nano: bigint): string {
    if (nano >= NANO_PER_CENT || nano <= 0n) {
        const cents = nano <= 0n ? 0n : (nano + NANO_PER_CENT / 2n) / NANO_PER_CENT;

        return `$${(cents / 100n).toString()}.${(cents % 100n).toString().padStart(2, '0')}`;
    }
    let scale = 1n;
    while (nano / scale >= 100n) {
        scale *= 10n;
    }

    return `$${dollars(((nano + scale / 2n) / scale) * scale)}`;
}

/** A price in billionths per token as dollars per million tokens, without the sign. */
export function perMillion(nanoPerToken: bigint): string {
    const whole = nanoPerToken / NANO_PER_DOLLAR_PER_MILLION;
    const thousandths = (nanoPerToken % NANO_PER_DOLLAR_PER_MILLION).toString().padStart(3, '0');

    return `${whole.toString()}.${thousandths.endsWith('0') ? thousandths.slice(0, 2) : thousandths}`;
}
