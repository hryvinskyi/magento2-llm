/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

/**
 * What the chosen models make of the features and the budget, as the models and limits steps show it before anything
 * is spent: what one request of each feature costs, whether a monthly budget can apply, and what it buys.
 *
 * - A feature asks the stronger model when its tier is `stronger` and one is set, else the default model; a feature
 *   pinned to a provider asks that provider's model, whose price the wizard does not know.
 * - A monthly budget applies only when the default model has a price (from the catalogue or entered); without one
 *   the daily limits are what stops the spending. A feature on the stronger model whose price is not known is not
 *   counted in the budget — the steps say so.
 * - "What the budget buys" is the budget divided by the cost of one request of the first feature run from a button
 *   (the first one switched on, else the first one), said as "about".
 */
import { parseBudget } from './budget.ts';
import type { ModelChoice } from './draft.ts';
import {
    choiceOf,
    type FeatureChoice,
    type FeatureEntry,
    type FeaturesDraft,
    type FeatureView,
    type Tier,
} from './features.ts';
import { aboutCount, budgetBuys, requestCost } from './money.ts';
import type { EffectivePrice } from './prices.ts';

/** The price of a model, as the connection draft counts it. */
export type PriceOf = (model: string) => EffectivePrice;

/** The model a tier asks for. */
export function tierModel(tier: Tier, models: ModelChoice): string {
    return tier === 'stronger' && models.strongModel.trim() !== '' ? models.strongModel.trim() : models.model.trim();
}

/** What one request of a feature costs with a model: its price and its cost; no cost without a price. */
export interface RequestEstimate {
    readonly model: string;
    readonly price: EffectivePrice;
    /** Null when the price is not known, or the feature asks a provider it is pinned to. */
    readonly cost: bigint | null;
}

export function requestEstimate(
    feature: FeatureView,
    model: string,
    price: EffectivePrice,
): RequestEstimate {
    return {
        model,
        price,
        cost: price.source === 'none'
            ? null
            : requestCost(feature.typicalInputTokens, feature.typicalOutputTokens, price.price),
    };
}

/** What one request of a feature costs as chosen; null for a feature pinned to a provider. */
export function featureEstimate(
    entry: FeatureEntry,
    choice: FeatureChoice,
    models: ModelChoice,
    priceOf: PriceOf,
): RequestEstimate | null {
    if (entry.stored.pinnedTo !== null) {
        return null;
    }
    const model = tierModel(choice.tier, models);

    return requestEstimate(entry.feature, model, priceOf(model));
}

/** The feature "what the budget buys" counts: the first run from a button that is on, else the first such one. */
export function budgetFeature(draft: FeaturesDraft): FeatureEntry | null {
    const buttons = draft.slice.features.filter((entry) => entry.feature.trigger === 'button');

    return buttons.find((entry) => choiceOf(draft, entry).enabled) ?? buttons[0] ?? null;
}

/** Whether the monthly budget applies, and what the steps say about the stronger model. */
export interface BudgetStanding {
    /** The default model has a price: the budget controls are offered. */
    readonly applies: boolean;
    /** A feature that is on asks the stronger model, whose price is not known. */
    readonly strongUnpriced: boolean;
}

export function budgetStanding(draft: FeaturesDraft, models: ModelChoice, priceOf: PriceOf): BudgetStanding {
    const strong = models.strongModel.trim();
    const strongUsed = strong !== '' && draft.slice.features.some((entry) => {
        const choice = choiceOf(draft, entry);

        return entry.stored.pinnedTo === null && choice.enabled && choice.tier === 'stronger';
    });

    return {
        applies: priceOf(models.model.trim()).source !== 'none',
        strongUnpriced: strongUsed && priceOf(strong).source === 'none',
    };
}

/** What the budget buys, as the panel says it. */
export type BudgetBuys =
    | { readonly kind: 'count'; readonly count: bigint; readonly feature: FeatureView; readonly cost: bigint }
    | { readonly kind: 'noBudget' }
    | { readonly kind: 'notAmount' }
    | { readonly kind: 'noPrice' }
    | { readonly kind: 'noFeature' };

export function whatBudgetBuys(
    budgetText: string,
    draft: FeaturesDraft,
    models: ModelChoice,
    priceOf: PriceOf,
): BudgetBuys {
    if (!budgetStanding(draft, models, priceOf).applies) {
        return { kind: 'noPrice' };
    }
    const budget = parseBudget(budgetText);
    if (!budget.ok) {
        return { kind: 'notAmount' };
    }
    if (budget.value === null) {
        return { kind: 'noBudget' };
    }
    const entry = budgetFeature(draft);
    if (entry === null) {
        return { kind: 'noFeature' };
    }
    const estimate = featureEstimate(entry, choiceOf(draft, entry), models, priceOf);
    const cost = estimate?.cost ?? null;
    const count = cost === null ? null : budgetBuys(budget.value, cost);

    return cost === null || count === null
        ? { kind: 'noPrice' }
        : { kind: 'count', count: aboutCount(count), feature: entry.feature, cost };
}
