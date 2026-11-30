/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

/**
 * What a provider's module declares about its models, as the server sends it, and the two choices the models step
 * makes from it: the order the listed models are offered in, and the model chosen before the person chooses.
 *
 * - The models the key lists that the catalogue knows (by id or alias) come first, in catalogue order with the
 *   recommended one at the top; then every other listed id, alphabetically.
 * - The default choice is the recommended model the key lists, else the first catalogue model it lists, else none.
 */
import type { TokenPrice } from './money.ts';

/** A model the provider's catalogue declares. */
export interface CatalogueModel {
    readonly id: string;
    /** Other ids of the same model at the same price. */
    readonly aliases: readonly string[];
    /** Translated by the server; empty for none. */
    readonly description: string;
    /** How many tokens the model reads at most; 0 when not known. */
    readonly contextTokens: number;
    /** Null when the catalogue does not price the model. */
    readonly price: TokenPrice | null;
    readonly recommended: boolean;
}

/** A price the merchant stored for a model the catalogue does not price. */
export interface StoredManualPrice {
    readonly model: string;
    readonly price: TokenPrice;
    /** The prices as decimal text, US dollars per million tokens, for the fields to start from. */
    readonly inText: string;
    readonly outText: string;
}

export interface ProviderCatalogue {
    readonly provider: string;
    readonly models: readonly CatalogueModel[];
    /** The date the catalogue's prices were read, `YYYY-MM-DD`; empty when none is declared. */
    readonly pricesAsOf: string;
    readonly manualPrices: readonly StoredManualPrice[];
}

/** An empty catalogue: a provider whose module declares none. */
export const NO_CATALOGUE: ProviderCatalogue = { provider: '', models: [], pricesAsOf: '', manualPrices: [] };

/** The catalogue model an id names, by its id or an alias; null when the catalogue does not know it. */
export function catalogueModel(catalogue: ProviderCatalogue, id: string): CatalogueModel | null {
    return catalogue.models.find((model) => model.id === id || model.aliases.includes(id)) ?? null;
}

/** A listed id the catalogue knows, with what the catalogue says about it. */
export interface KnownModel {
    readonly id: string;
    readonly model: CatalogueModel;
}

export interface ModelList {
    /** Listed ids the catalogue knows: catalogue order, the recommended one first. */
    readonly known: readonly KnownModel[];
    /** Every other listed id, alphabetically. */
    readonly others: readonly string[];
}

const byText = (one: string, other: string): number => (one < other ? -1 : one > other ? 1 : 0);

/** The listed models in the order the step offers them. */
export function modelList(listed: readonly string[], catalogue: ProviderCatalogue): ModelList {
    const unique = [...new Set(listed)];
    const known: KnownModel[] = [];
    for (const model of catalogue.models) {
        const id = unique.find((candidate) => candidate === model.id || model.aliases.includes(candidate));
        if (id !== undefined) {
            known.push({ id, model });
        }
    }
    known.sort((one, other) => Number(other.model.recommended) - Number(one.model.recommended));
    const knownIds = new Set(known.map((entry) => entry.id));

    return { known, others: unique.filter((id) => !knownIds.has(id)).sort(byText) };
}

/** The model chosen before the person chooses; null when the key lists no model the catalogue knows. */
export function defaultChoice(listed: readonly string[], catalogue: ProviderCatalogue): string | null {
    const { known } = modelList(listed, catalogue);
    const recommended = known.find((entry) => entry.model.recommended);

    return (recommended ?? known[0])?.id ?? null;
}
