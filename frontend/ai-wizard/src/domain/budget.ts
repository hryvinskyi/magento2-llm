/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

/**
 * The monthly budget as the merchant types it, read the way the server reads it: one to seven digits of US dollars,
 * then optionally a point and one or two digits of cents (`5`, `12.50`, at most `9999999.99`), read digit by digit
 * into billionths of a dollar. Empty is no budget. The server checks the value again when it is saved and stays the
 * authority; this mirror only gives feedback and feeds "what the budget buys".
 */

const BUDGET = /^(\d{1,7})(?:\.(\d{1,2}))?$/;

const NANO_PER_DOLLAR = 1_000_000_000n;
const NANO_PER_CENT = 10_000_000n;

export type BudgetReading =
    | { readonly ok: true; readonly value: bigint | null }
    | { readonly ok: false; readonly error: 'format' };

/** The budget in billionths of a US dollar; null for none; `format` for text that is not an amount. */
export function parseBudget(text: string): BudgetReading {
    const trimmed = text.trim();
    if (trimmed === '') {
        return { ok: true, value: null };
    }
    const parts = BUDGET.exec(trimmed);
    if (parts === null) {
        return { ok: false, error: 'format' };
    }
    const dollars = BigInt(parts[1] ?? '0');
    const cents = BigInt((parts[2] ?? '').padEnd(2, '0'));

    return { ok: true, value: dollars * NANO_PER_DOLLAR + cents * NANO_PER_CENT };
}
