/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

/**
 * A month's summary as the page holds it: the months it may show, the connection now, the money budget, the month's
 * facts, the one reason the attention strip shows, each feature's line, each day's cost and calls, what the journal
 * keeps, and where a feature can be tried.
 *
 * Moments are milliseconds since the epoch (the server sends them in UTC), days and months stay calendar values, and
 * amounts are billionths of a US dollar as `bigint`. Every closed set of words the server sends is a union here, so a
 * word the page does not know stops the parse instead of reaching a lookup that has no entry for it.
 */
import {
    boolOf,
    countOf,
    dayOf,
    field,
    filledTextOf,
    listOf,
    momentOf,
    monthOf,
    nanoOf,
    nullable,
    objectAt,
    oneOf,
    ratioOf,
    textOf,
    type Month,
} from './contract.ts';

export const FEATURE_STATES = [
    'available',
    'module_off',
    'feature_off',
    'not_configured',
    'key_refused',
    'budget_paused',
    'daily_limit_reached',
] as const;

/** Whether a feature sends now, and why not. */
export type FeatureStateCode = (typeof FEATURE_STATES)[number];

export const ATTENTIONS = ['budget_used_up', 'key_refused', 'budget_80', 'none'] as const;

/** The one reason the attention strip shows. */
export type Attention = (typeof ATTENTIONS)[number];

export const POLICIES = ['pause', 'warn'] as const;

/** What happens once the budget is used up. */
export type BudgetPolicy = (typeof POLICIES)[number];

export const PRICE_SOURCES = ['catalogue', 'manual', 'none'] as const;

/** Where the price of the writing provider's default model comes from. */
export type PriceSource = (typeof PRICE_SOURCES)[number];

export interface FeatureState {
    readonly state: FeatureStateCode;
    readonly since: number | null;
    readonly until: number | null;
}

export interface Provider {
    readonly code: string;
    readonly label: string;
    readonly icon: string;
}

export interface LastCall {
    readonly at: number;
    readonly outcome: string;
}

export interface Connection {
    readonly provider: Provider | null;
    readonly enabled: boolean;
    readonly usable: boolean;
    readonly refusal: string | null;
    readonly refusedSince: number | null;
    readonly lastCall: LastCall | null;
}

export interface Budget {
    readonly spentNano: bigint;
    readonly budgetNano: bigint | null;
    readonly policy: BudgetPolicy;
    readonly shareUsed: number | null;
    readonly resetsAt: number;
    readonly projectedNano: bigint;
    /** The day the budget runs out at this pace, its start in UTC. */
    readonly runsOutOn: number | null;
    readonly unpricedCalls: number;
    readonly warnsAt80: boolean;
    readonly model: string | null;
    readonly priceSource: PriceSource;
    /** The day of the price list, its start in UTC. */
    readonly pricesAsOf: number | null;
    readonly inactiveUnpriced: boolean;
}

export interface Facts {
    readonly calls: number;
    readonly failed: number;
    readonly failedShare: number;
    readonly inputTokens: number;
    readonly outputTokens: number;
    readonly unpricedCalls: number;
}

export interface FeatureLine {
    readonly key: string;
    readonly label: string;
    readonly moduleLabel: string;
    readonly places: readonly string[];
    readonly model: string | null;
    readonly calls: number;
    readonly failed: number;
    readonly inputTokens: number;
    readonly outputTokens: number;
    readonly costNano: bigint;
    readonly unpriced: number;
    readonly enabled: boolean;
    readonly state: FeatureState;
}

export interface DayFigures {
    /** The day's start in UTC. */
    readonly day: number;
    readonly calls: number;
    readonly costNano: bigint;
}

export interface Journal {
    readonly keepsTexts: boolean;
    readonly textDays: number;
    readonly retentionDays: number;
}

export interface TryIt {
    readonly feature: string;
    readonly label: string;
    readonly url: string;
}

export interface Summary {
    readonly month: Month;
    readonly months: readonly Month[];
    readonly currentMonth: boolean;
    readonly connection: Connection;
    readonly budget: Budget;
    readonly facts: Facts;
    readonly attention: Attention;
    readonly features: readonly FeatureLine[];
    readonly days: readonly DayFigures[];
    readonly journal: Journal;
    readonly tryIt: TryIt | null;
}

export function parseFeatureState(value: unknown, path: string): FeatureState {
    const fields = objectAt(value, path);

    return {
        state: field(fields, 'state', path, (raw, at) => oneOf(FEATURE_STATES, raw, at)),
        since: nullable(fields, 'since', path, momentOf),
        until: nullable(fields, 'until', path, momentOf),
    };
}

function providerOf(value: unknown, path: string): Provider {
    const fields = objectAt(value, path);

    return {
        code: field(fields, 'code', path, filledTextOf),
        label: field(fields, 'label', path, textOf),
        icon: field(fields, 'icon', path, textOf),
    };
}

function lastCallOf(value: unknown, path: string): LastCall {
    const fields = objectAt(value, path);

    return { at: field(fields, 'at', path, momentOf), outcome: field(fields, 'outcome', path, filledTextOf) };
}

function connectionOf(value: unknown, path: string): Connection {
    const fields = objectAt(value, path);

    return {
        provider: nullable(fields, 'provider', path, providerOf),
        enabled: field(fields, 'enabled', path, boolOf),
        usable: field(fields, 'usable', path, boolOf),
        refusal: nullable(fields, 'refusal', path, textOf),
        refusedSince: nullable(fields, 'refusedSince', path, momentOf),
        lastCall: nullable(fields, 'lastCall', path, lastCallOf),
    };
}

function budgetOf(value: unknown, path: string): Budget {
    const fields = objectAt(value, path);

    return {
        spentNano: field(fields, 'spentNano', path, nanoOf),
        budgetNano: nullable(fields, 'budgetNano', path, nanoOf),
        policy: field(fields, 'policy', path, (raw, at) => oneOf(POLICIES, raw, at)),
        shareUsed: nullable(fields, 'shareUsed', path, ratioOf),
        resetsAt: field(fields, 'resetsAt', path, momentOf),
        projectedNano: field(fields, 'projectedNano', path, nanoOf),
        runsOutOn: nullable(fields, 'runsOutOn', path, dayOf),
        unpricedCalls: field(fields, 'unpricedCalls', path, countOf),
        warnsAt80: field(fields, 'warnsAt80', path, boolOf),
        model: nullable(fields, 'model', path, textOf),
        priceSource: field(fields, 'priceSource', path, (raw, at) => oneOf(PRICE_SOURCES, raw, at)),
        pricesAsOf: nullable(fields, 'pricesAsOf', path, dayOf),
        inactiveUnpriced: field(fields, 'inactiveUnpriced', path, boolOf),
    };
}

function factsOf(value: unknown, path: string): Facts {
    const fields = objectAt(value, path);

    return {
        calls: field(fields, 'calls', path, countOf),
        failed: field(fields, 'failed', path, countOf),
        failedShare: field(fields, 'failedShare', path, ratioOf),
        inputTokens: field(fields, 'inputTokens', path, countOf),
        outputTokens: field(fields, 'outputTokens', path, countOf),
        unpricedCalls: field(fields, 'unpricedCalls', path, countOf),
    };
}

function featureOf(value: unknown, path: string): FeatureLine {
    const fields = objectAt(value, path);

    return {
        key: field(fields, 'key', path, filledTextOf),
        label: field(fields, 'label', path, textOf),
        moduleLabel: field(fields, 'moduleLabel', path, textOf),
        places: field(fields, 'places', path, (raw, at) => listOf(raw, at, textOf)),
        model: nullable(fields, 'model', path, textOf),
        calls: field(fields, 'calls', path, countOf),
        failed: field(fields, 'failed', path, countOf),
        inputTokens: field(fields, 'inputTokens', path, countOf),
        outputTokens: field(fields, 'outputTokens', path, countOf),
        costNano: field(fields, 'costNano', path, nanoOf),
        unpriced: field(fields, 'unpriced', path, countOf),
        enabled: field(fields, 'enabled', path, boolOf),
        state: field(fields, 'state', path, parseFeatureState),
    };
}

function dayFiguresOf(value: unknown, path: string): DayFigures {
    const fields = objectAt(value, path);

    return {
        day: field(fields, 'day', path, dayOf),
        calls: field(fields, 'calls', path, countOf),
        costNano: field(fields, 'costNano', path, nanoOf),
    };
}

function journalOf(value: unknown, path: string): Journal {
    const fields = objectAt(value, path);

    return {
        keepsTexts: field(fields, 'keepsTexts', path, boolOf),
        textDays: field(fields, 'textDays', path, countOf),
        retentionDays: field(fields, 'retentionDays', path, countOf),
    };
}

function tryItOf(value: unknown, path: string): TryIt {
    const fields = objectAt(value, path);

    return {
        feature: field(fields, 'feature', path, textOf),
        label: field(fields, 'label', path, filledTextOf),
        url: field(fields, 'url', path, filledTextOf),
    };
}

export function parseSummary(value: unknown, path = '$'): Summary {
    const fields = objectAt(value, path);

    return {
        month: field(fields, 'month', path, monthOf),
        months: field(fields, 'months', path, (raw, at) => listOf(raw, at, monthOf)),
        currentMonth: field(fields, 'currentMonth', path, boolOf),
        connection: field(fields, 'connection', path, connectionOf),
        budget: field(fields, 'budget', path, budgetOf),
        facts: field(fields, 'facts', path, factsOf),
        attention: field(fields, 'attention', path, (raw, at) => oneOf(ATTENTIONS, raw, at)),
        features: field(fields, 'features', path, (raw, at) => listOf(raw, at, featureOf)),
        days: field(fields, 'days', path, (raw, at) => listOf(raw, at, dayFiguresOf)),
        journal: field(fields, 'journal', path, journalOf),
        tryIt: nullable(fields, 'tryIt', path, tryItOf),
    };
}
