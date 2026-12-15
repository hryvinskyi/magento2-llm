/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

/**
 * How the steps word a model's price and where it comes from: one wording per source of the closed set (the
 * catalogue with its date, the prices the merchant entered, none), chosen by an exhaustive map.
 */
import type { Translator } from '@hryvinskyi/admin-setup-wizard';
import type { BudgetBuys } from '../domain/estimates.ts';
import type { TokenPrice } from '../domain/money.ts';
import type { EffectivePrice, PriceRefusal } from '../domain/prices.ts';
import { usd, perMillion } from './money-text.ts';

type SourceOf<S extends EffectivePrice['source']> = Extract<EffectivePrice, { readonly source: S }>;

type Wording<R> = { readonly [S in EffectivePrice['source']]: (t: Translator, price: SourceOf<S>, model: string) => R };

function worded<R, S extends EffectivePrice['source']>(
    words: Wording<R>,
    t: Translator,
    price: SourceOf<S>,
    model: string,
): R {
    const word: (t: Translator, price: SourceOf<S>, model: string) => R = words[price.source];

    return word(t, price, model);
}

/** "$1.00 in, $5.00 out per million tokens". */
export const priceText = (t: Translator, price: TokenPrice): string =>
    t.t('llm.wizard.models.price', perMillion(price.inNano), perMillion(price.outNano));

const PRICE_LINES: Wording<string> = {
    catalogue: (t, price) => priceText(t, price.price),
    manual: (t, price) => t.t('llm.wizard.prices.entered', perMillion(price.price.inNano), perMillion(price.price.outNano)),
    none: (t) => t.t('llm.wizard.models.price_unknown'),
};

/** A model's price line on its card or under its field. */
export const priceLine = (t: Translator, price: EffectivePrice, model: string): string =>
    worded(PRICE_LINES, t, price, model);

const COST_NOTES: Wording<string> = {
    catalogue: (t, price, model) => t.t('llm.wizard.cost.note.catalogue', model, price.asOf),
    manual: (t, _price, model) => t.t('llm.wizard.cost.note.manual', model),
    none: (t, _price, model) => t.t(model === '' ? 'llm.wizard.cost.note.no_model' : 'llm.wizard.cost.note.none'),
};

/** The note under "What one request costs", from the default model's price. */
export const costNote = (t: Translator, price: EffectivePrice, model: string): string =>
    worded(COST_NOTES, t, price, model);

const BUDGET_NOTES: Wording<string> = {
    catalogue: (t) => t.t('llm.wizard.limits.budget.note'),
    manual: (t) => t.t('llm.wizard.limits.budget.note_manual'),
    none: (t) => t.t('llm.wizard.limits.budget.note'),
};

/** The note beside the budget field, from the default model's price. */
export const budgetNote = (t: Translator, price: EffectivePrice): string => worded(BUDGET_NOTES, t, price, '');

export const PRICE_PROBLEMS = {
    one_missing: 'llm.wizard.prices.error.one_missing',
    format: 'llm.wizard.prices.error.format',
    too_high: 'llm.wizard.prices.error.too_high',
} as const satisfies Record<PriceRefusal, string>;

/** What the "What the budget buys" panel shows: the number, what it counts, and a note. */
export interface BuysView {
    readonly count: string;
    readonly unit: string;
    readonly note: string;
}

type BuysOf<K extends BudgetBuys['kind']> = Extract<BudgetBuys, { readonly kind: K }>;

const BUYS_VIEWS: { readonly [K in BudgetBuys['kind']]: (t: Translator, buys: BuysOf<K>) => BuysView } = {
    count: (t, buys) => ({
        count: t.t('llm.wizard.buys.count', t.n(Number(buys.count))),
        unit: t.t('llm.wizard.buys.unit', buys.feature.label),
        note: t.t('llm.wizard.buys.note', usd(buys.cost)),
    }),
    noBudget: (t) => ({ count: t.t('llm.wizard.status.none'), unit: t.t('llm.wizard.buys.no_budget'), note: '' }),
    notAmount: (t) => ({ count: t.t('llm.wizard.status.none'), unit: t.t('llm.wizard.buys.not_amount'), note: '' }),
    noPrice: (t) => ({ count: t.t('llm.wizard.status.none'), unit: '', note: t.t('llm.wizard.buys.no_price') }),
    noFeature: (t) => ({ count: t.t('llm.wizard.status.none'), unit: '', note: t.t('llm.wizard.buys.no_feature') }),
    noEstimate: (t) => ({ count: t.t('llm.wizard.status.none'), unit: '', note: '' }),
};

export function buysView<K extends BudgetBuys['kind']>(t: Translator, buys: BuysOf<K>): BuysView {
    const view: (t: Translator, buys: BuysOf<K>) => BuysView = BUYS_VIEWS[buys.kind];

    return view(t, buys);
}
