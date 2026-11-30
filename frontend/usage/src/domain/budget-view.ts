/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

/**
 * What the top card's middle block shows for a month, from the summary the server computed (the client displays the
 * budget, it never decides it):
 *
 * - `unpriced`: the writing provider's default model has no price, so the budget neither counts nor stops anything:
 *   the month's tokens, no bar, and a way to enter prices;
 * - `unbudgeted`: no monthly budget is set: what was spent, no bar, and a way to set one;
 * - `budgeted`: what was spent against the budget, its share and the bar's tone — the accent below 80 %, the warning
 *   colour from 80 %, the error colour once the budget has paused the features.
 *
 * Beside it: whether the month starts again (only the current month does), the amount the month heads for at the
 * pace so far (only while there is a pace and the budget is not used up), and the note on where the prices come from.
 */
import { budgetPaused } from './standing.ts';
import type { Budget, PriceSource, Summary } from './summary.ts';

export type BarTone = 'accent' | 'warning' | 'error';

/** What each kind of block carries. */
export interface BudgetViews {
    readonly unpriced: { readonly tokens: number };
    readonly unbudgeted: { readonly spentNano: bigint };
    readonly budgeted: {
        readonly spentNano: bigint;
        readonly budgetNano: bigint;
        readonly share: number;
        readonly tone: BarTone;
    };
}

export type BudgetView<K extends keyof BudgetViews = keyof BudgetViews> = {
    [P in K]: { readonly kind: P } & BudgetViews[P];
}[K];

/** The share of the budget from which the bar and the strip warn. */
export const WARNING_SHARE = 0.8;

/** The share of the budget that is all of it. */
const USED_UP_SHARE = 1;

export function barTone(share: number, paused: boolean): BarTone {
    if (paused) {
        return 'error';
    }

    return share >= WARNING_SHARE ? 'warning' : 'accent';
}

export function budgetViewOf(summary: Summary): BudgetView {
    const { budget, facts } = summary;
    if (budget.inactiveUnpriced) {
        return { kind: 'unpriced', tokens: facts.inputTokens + facts.outputTokens };
    }
    if (budget.budgetNano === null) {
        return { kind: 'unbudgeted', spentNano: budget.spentNano };
    }
    const share = budget.shareUsed ?? 0;

    return {
        kind: 'budgeted',
        spentNano: budget.spentNano,
        budgetNano: budget.budgetNano,
        share,
        tone: barTone(share, budgetPaused(summary)),
    };
}

/** The amount the month heads for at the pace so far; null when the page has none to say. */
export function paceOf(summary: Summary): bigint | null {
    const share = summary.budget.shareUsed ?? 0;
    const heading = summary.currentMonth && summary.facts.calls > 0 && share < USED_UP_SHARE;

    return heading && summary.budget.projectedNano > 0n ? summary.budget.projectedNano : null;
}

/** What each kind of price note carries. */
export interface PriceNotes {
    readonly catalogue: { readonly asOf: number };
    readonly manual: Readonly<Record<never, never>>;
    readonly none: Readonly<Record<never, never>>;
}

/** Where the prices of the costs come from, as the top card notes it. */
export type PriceNote<K extends keyof PriceNotes = keyof PriceNotes> = {
    [P in K]: { readonly kind: P } & PriceNotes[P];
}[K];

const PRICE_NOTES = {
    catalogue: (budget) => (budget.pricesAsOf === null ? { kind: 'none' } : { kind: 'catalogue', asOf: budget.pricesAsOf }),
    manual: () => ({ kind: 'manual' }),
    none: () => ({ kind: 'none' }),
} as const satisfies Record<PriceSource, (budget: Budget) => PriceNote>;

/**
 * The note on the prices: the provider's price list with its date, the prices the admin entered, or nothing — no
 * price at all is said by the unpriced block itself, and a price list without a date has no date to give.
 */
export const priceNoteOf = (budget: Budget): PriceNote => PRICE_NOTES[budget.priceSource](budget);
