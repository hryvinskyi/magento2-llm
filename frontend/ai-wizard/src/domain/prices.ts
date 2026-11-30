/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

/**
 * The price a model is counted at, and the merchant's own prices for a model the catalogue does not price.
 *
 * The effective price of a model is the catalogue's (by id or alias), else the manual one — typed in this session,
 * else stored — else none. Prices typed with both fields empty take a stored manual price away; prices typed that do
 * not parse count as none until corrected.
 *
 * A manual price mirrors the server's grammar for feedback: both prices or neither; each `0` or up to six digits
 * without a leading zero, then optionally a point and one to three digits; at most 10 000 dollars per million tokens.
 * Read digit by digit into billionths of a dollar per token, never through a float. The server checks every price
 * again and refuses one for a model the catalogue prices.
 */
import { catalogueModel, type ProviderCatalogue } from './catalogue.ts';
import type { TokenPrice } from './money.ts';

/** A model's prices as typed: US dollars per million tokens, input and output. */
export interface PriceText {
    readonly in: string;
    readonly out: string;
}

/** Where a model's price comes from: a closed set, worded by an exhaustive map at the edge. */
export type EffectivePrice =
    | { readonly source: 'catalogue'; readonly price: TokenPrice; readonly asOf: string }
    | { readonly source: 'manual'; readonly price: TokenPrice }
    | { readonly source: 'none' };

export type PriceRefusal = 'one_missing' | 'format' | 'too_high';

export type PriceReading =
    | { readonly ok: true; readonly value: TokenPrice | null }
    | { readonly ok: false; readonly error: PriceRefusal };

const PRICE = /^(0|[1-9]\d{0,5})(?:\.(\d{1,3}))?$/;

/** Billionths of a dollar per token in a dollar per million tokens. */
const NANO_PER_DOLLAR_PER_MILLION = 1000n;

/** The highest price: 10 000 dollars per million tokens. */
export const MAX_NANO_PER_TOKEN = 10_000n * NANO_PER_DOLLAR_PER_MILLION;

type AmountReading = { readonly ok: true; readonly value: bigint } | { readonly ok: false; readonly error: PriceRefusal };

function amount(text: string): AmountReading {
    const parts = PRICE.exec(text.trim());
    if (parts === null) {
        return { ok: false, error: 'format' };
    }
    const nano = BigInt(parts[1] ?? '0') * NANO_PER_DOLLAR_PER_MILLION + BigInt((parts[2] ?? '').padEnd(3, '0'));

    return nano > MAX_NANO_PER_TOKEN ? { ok: false, error: 'too_high' } : { ok: true, value: nano };
}

/** Typed prices as a price; null when both fields are empty. */
export function parseManualPrice(text: PriceText): PriceReading {
    const inEmpty = text.in.trim() === '';
    const outEmpty = text.out.trim() === '';
    if (inEmpty && outEmpty) {
        return { ok: true, value: null };
    }
    if (inEmpty || outEmpty) {
        return { ok: false, error: 'one_missing' };
    }
    const input = amount(text.in);
    if (!input.ok) {
        return input;
    }
    const output = amount(text.out);
    if (!output.ok) {
        return output;
    }

    return { ok: true, value: { inNano: input.value, outNano: output.value } };
}

/** Whether the catalogue prices a model: then no manual price is ever offered for it. */
export function cataloguePrices(catalogue: ProviderCatalogue, model: string): boolean {
    return (catalogueModel(catalogue, model)?.price ?? null) !== null;
}

/** The stored manual price of a model; null when none is stored. */
export function storedManualPrice(catalogue: ProviderCatalogue, model: string): TokenPrice | null {
    return catalogue.manualPrices.find((manual) => manual.model === model)?.price ?? null;
}

/** The price a model is counted at, and its source. */
export function effectivePrice(
    catalogue: ProviderCatalogue,
    model: string,
    typed: PriceText | undefined,
): EffectivePrice {
    if (model === '') {
        return { source: 'none' };
    }
    const catalogued = catalogueModel(catalogue, model)?.price ?? null;
    if (catalogued !== null) {
        return { source: 'catalogue', price: catalogued, asOf: catalogue.pricesAsOf };
    }
    if (typed !== undefined) {
        const reading = parseManualPrice(typed);

        return reading.ok && reading.value !== null ? { source: 'manual', price: reading.value } : { source: 'none' };
    }
    const stored = storedManualPrice(catalogue, model);

    return stored === null ? { source: 'none' } : { source: 'manual', price: stored };
}

export const samePrice = (one: TokenPrice | null, other: TokenPrice | null): boolean =>
    one === other || (one !== null && other !== null && one.inNano === other.inNano && one.outNano === other.outNano);
