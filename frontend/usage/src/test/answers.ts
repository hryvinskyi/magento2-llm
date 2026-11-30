/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

/**
 * The page's answers for tests, in the shapes the server prints them (`summary`, `calls`, `call`, `feature`, and the
 * page part of the island's document): plain JSON values, built fresh on every call so a test may change its copy.
 *
 * The month is November 2026, priced with the example model at $1 per million tokens in and $5 out: two features,
 * 1,284 requests, $0.80 of a $5.00 budget. Each design state is this month with what makes it that state changed.
 */

export type Json = null | boolean | number | string | readonly Json[] | { readonly [key: string]: Json };

export type JsonObject = { readonly [key: string]: Json };

export const isJsonObject = (value: Json | undefined): value is JsonObject =>
    typeof value === 'object' && value !== null && !Array.isArray(value);

/** A copy of an answer's object with some of its fields changed. */
export function changed(value: Json | undefined, fields: JsonObject): JsonObject {
    return { ...(isJsonObject(value) ? value : {}), ...fields };
}

/** The moment the tests' clock reads: two minutes after the newest request. */
export const NOW = Date.parse('2026-11-14T14:00:40Z');

export const ENDPOINTS = {
    summary: 'https://admin.test/admin/hryvinskyi_llm/usage/summary/key/0a1b2c/',
    calls: 'https://admin.test/admin/hryvinskyi_llm/usage/calls/key/0a1b2c/',
    call: 'https://admin.test/admin/hryvinskyi_llm/usage/call/key/0a1b2c/',
    feature: 'https://admin.test/admin/hryvinskyi_llm/usage/feature/key/0a1b2c/',
} as const;

export const WIZARD = 'https://admin.test/admin/hryvinskyi_setup_wizard/wizard/index/id/ai_models/key/9f8e7d/';

/** The page part of the island's document. */
export function pageConfig(phrases: Readonly<Record<string, string>>, canSwitchFeatures = true, wizard = true): Json {
    return {
        endpoints: { ...ENDPOINTS },
        canSwitchFeatures,
        wizard: wizard ? { setup: WIZARD, connect: WIZARD, models: WIZARD, limits: WIZARD } : null,
        phrases: { ...phrases },
    };
}

const months = (): Json[] => [
    '2026-11', '2026-10', '2026-09', '2026-08', '2026-07', '2026-06', '2026-05',
    '2026-04', '2026-03', '2026-02', '2026-01', '2025-12', '2025-11',
];

export interface FeatureFigures {
    readonly key: string;
    readonly label: string;
    readonly calls: number;
    readonly failed: number;
    readonly inputTokens: number;
    readonly outputTokens: number;
    readonly costNano: number;
    readonly unpriced: number;
    readonly state: string;
    readonly until: string | null;
}

export function feature(figures: FeatureFigures, enabled = true): Json {
    return {
        key: figures.key,
        label: figures.label,
        moduleLabel: 'Example Module',
        places: figures.key === 'purpose' ? ['Notes', 'Lists'] : ['Lists'],
        model: figures.state === 'available' ? 'example-small-1' : null,
        calls: figures.calls,
        failed: figures.failed,
        inputTokens: figures.inputTokens,
        outputTokens: figures.outputTokens,
        costNano: figures.costNano,
        unpriced: figures.unpriced,
        enabled,
        state: { state: figures.state, since: null, until: figures.until },
    };
}

export const PURPOSE: FeatureFigures = {
    key: 'purpose',
    label: 'Suggest a purpose',
    calls: 486,
    failed: 3,
    inputTokens: 168_200,
    outputTokens: 28_700,
    costNano: 311_700_000,
    unpriced: 0,
    state: 'available',
    until: null,
};

export const TRANSLATE: FeatureFigures = {
    key: 'translate',
    label: 'Translate a text',
    calls: 798,
    failed: 4,
    inputTokens: 244_100,
    outputTokens: 48_200,
    costNano: 485_100_000,
    unpriced: 0,
    state: 'available',
    until: null,
};

const days = (): Json[] => Array.from({ length: 14 }, (_none, index) => ({
    day: `2026-11-${String(index + 1).padStart(2, '0')}`,
    calls: 90 + index,
    costNano: index === 11 ? 120_000_000 : 50_000_000 + index * 1_000_000,
}));

/** u1: well inside the budget. */
export function summary(): { [key: string]: Json } {
    return {
        month: '2026-11',
        months: months(),
        currentMonth: true,
        connection: {
            provider: { code: 'example_ai', label: 'Example AI', icon: 'example_ai' },
            enabled: true,
            usable: true,
            refusal: null,
            refusedSince: null,
            lastCall: { at: '2026-11-14T13:58:40Z', outcome: 'answered' },
        },
        budget: {
            spentNano: 796_800_000,
            budgetNano: 5_000_000_000,
            policy: 'pause',
            shareUsed: 0.15936,
            resetsAt: '2026-12-01T00:00:00Z',
            projectedNano: 1_707_428_571,
            runsOutOn: null,
            unpricedCalls: 0,
            warnsAt80: true,
            model: 'example-small-1',
            priceSource: 'catalogue',
            pricesAsOf: '2026-10-01',
            inactiveUnpriced: false,
        },
        facts: {
            calls: 1284,
            failed: 7,
            failedShare: 7 / 1284,
            inputTokens: 412_300,
            outputTokens: 76_900,
            unpricedCalls: 0,
        },
        attention: 'none',
        features: [feature(PURPOSE), feature(TRANSLATE)],
        days: days(),
        journal: { keepsTexts: true, textDays: 90, retentionDays: 90 },
        tryIt: { feature: 'Suggest a purpose', label: 'Try it in Example › Notes', url: 'https://admin.test/admin/example/notes/' },
    };
}

function withBudget(base: { [key: string]: Json }, budget: JsonObject): { [key: string]: Json } {
    return { ...base, budget: changed(base['budget'], budget) };
}

/** u2: 80 % used, running out on 17 November at this pace. */
export function summaryWarn(): { [key: string]: Json } {
    return {
        ...withBudget(summary(), { spentNano: 4_300_000_000, shareUsed: 0.86, runsOutOn: '2026-11-17', projectedNano: 9_214_285_714 }),
        attention: 'budget_80',
    };
}

/** u3: the budget used up; every feature paused until 1 December. */
export function summaryReached(): { [key: string]: Json } {
    const paused = { state: 'budget_paused', until: '2026-12-01T00:00:00Z' };

    return {
        ...withBudget(summary(), { spentNano: 5_000_000_000, shareUsed: 1, projectedNano: 10_000_000_000 }),
        attention: 'budget_used_up',
        features: [feature({ ...PURPOSE, ...paused }), feature({ ...TRANSLATE, ...paused })],
    };
}

/** u6: the provider refuses the key since 13:40. */
export function summaryKeyRefused(): { [key: string]: Json } {
    const base = summary();
    const refused = { state: 'key_refused', until: null };

    return {
        ...base,
        connection: {
            provider: { code: 'example_ai', label: 'Example AI', icon: 'example_ai' },
            enabled: true,
            usable: false,
            refusal: 'credential_refused',
            refusedSince: '2026-11-14T13:40:00Z',
            lastCall: { at: '2026-11-14T13:41:17Z', outcome: 'failed' },
        },
        attention: 'key_refused',
        features: [feature({ ...PURPOSE, ...refused }), feature({ ...TRANSLATE, ...refused })],
    };
}

/** u7: connected today, nothing asked yet. */
export function summaryFresh(): { [key: string]: Json } {
    const base = withBudget(summary(), { spentNano: 0, shareUsed: 0, projectedNano: 0 });
    const none = { calls: 0, failed: 0, inputTokens: 0, outputTokens: 0, costNano: 0 };

    return {
        ...base,
        connection: {
            provider: { code: 'example_ai', label: 'Example AI', icon: 'example_ai' },
            enabled: true,
            usable: true,
            refusal: null,
            refusedSince: null,
            lastCall: null,
        },
        facts: { calls: 0, failed: 0, failedShare: 0, inputTokens: 0, outputTokens: 0, unpricedCalls: 0 },
        features: [feature({ ...PURPOSE, ...none }), feature({ ...TRANSLATE, ...none })],
        days: [],
    };
}

/** u8: no provider chosen. */
export function summaryNotSetUp(): { [key: string]: Json } {
    return {
        ...summaryFresh(),
        connection: { provider: null, enabled: true, usable: false, refusal: null, refusedSince: null, lastCall: null },
    };
}

/** The writing provider's default model has neither a catalogue price nor a manual one. */
export function summaryUnpriced(): { [key: string]: Json } {
    const base = withBudget(summary(), {
        spentNano: 0,
        shareUsed: 0,
        projectedNano: 0,
        priceSource: 'none',
        pricesAsOf: null,
        inactiveUnpriced: true,
        unpricedCalls: 1284,
    });

    return { ...base, facts: { calls: 1284, failed: 7, failedShare: 7 / 1284, inputTokens: 412_300, outputTokens: 76_900, unpricedCalls: 1284 } };
}

/** Priced by the prices the admin entered. */
export function summaryManual(): { [key: string]: Json } {
    return withBudget(summary(), { priceSource: 'manual', pricesAsOf: null });
}

/** No monthly budget set. */
export function summaryUnbudgeted(): { [key: string]: Json } {
    return withBudget(summary(), { budgetNano: null, shareUsed: null });
}

export interface LineFigures {
    readonly id: number;
    readonly at: string;
    readonly feature: 'purpose' | 'translate';
    readonly subject: string;
    readonly inputTokens: number;
    readonly outputTokens: number;
    readonly durationMs: number;
    readonly outcome?: string;
    readonly reason?: string;
    readonly reasonText?: string | null;
    readonly costNano?: number | null;
    readonly estimated?: boolean;
    readonly priceSource?: string | null;
}

const LABELS = { purpose: 'Suggest a purpose', translate: 'Translate a text' } as const;

export function line(figures: LineFigures): { [key: string]: Json } {
    const reported = figures.inputTokens > 0 || figures.outputTokens > 0;

    return {
        id: figures.id,
        at: figures.at,
        feature: { key: figures.feature, label: LABELS[figures.feature] },
        subject: figures.subject,
        provider: 'example_ai',
        model: 'example-small-1',
        inputTokens: figures.inputTokens,
        outputTokens: figures.outputTokens,
        tokensReported: reported,
        costNano: figures.costNano === undefined ? figures.inputTokens * 1000 + figures.outputTokens * 5000 : figures.costNano,
        estimated: figures.estimated ?? false,
        priceSource: figures.priceSource === undefined ? 'catalogue' : figures.priceSource,
        durationMs: figures.durationMs,
        outcome: figures.outcome ?? 'answered',
        reason: figures.reason ?? '',
        reasonText: figures.reasonText === undefined ? null : figures.reasonText,
    };
}

export const ANSWERED_LINE: LineFigures = {
    id: 1284,
    at: '2026-11-14T13:58:40Z',
    feature: 'purpose',
    subject: 'chatw_visitor',
    inputTokens: 342,
    outputTokens: 58,
    durationMs: 1400,
};

export const TIMED_OUT_LINE: LineFigures = {
    id: 1282,
    at: '2026-11-14T13:41:17Z',
    feature: 'purpose',
    subject: 'wishlist_guest',
    inputTokens: 0,
    outputTokens: 0,
    durationMs: 20_000,
    outcome: 'timed_out',
    reason: 'timeout',
    reasonText: 'No answer',
    costNano: 351_000,
    estimated: true,
};

export const SLOWED_LINE: LineFigures = {
    id: 1278,
    at: '2026-11-14T10:52:08Z',
    feature: 'translate',
    subject: 'ad_click_id · en → de',
    inputTokens: 0,
    outputTokens: 0,
    durationMs: 400,
    outcome: 'failed',
    reason: 'rate_limited',
    reasonText: 'Asked to slow down',
    costNano: null,
    priceSource: null,
};

/** A page of the log. */
export function callsPage(lines: readonly LineFigures[], counts = { all: 1284, failed: 7 }, nextBefore: number | null = null): Json {
    return { lines: lines.map(line), counts, nextBefore };
}

/** The first page of the u1 log. */
export function firstPage(): Json {
    return callsPage([
        ANSWERED_LINE,
        { id: 1283, at: '2026-11-14T13:58:02Z', feature: 'translate', subject: 'session_clip · en → de', inputTokens: 214, outputTokens: 81, durationMs: 1100 },
        TIMED_OUT_LINE,
        SLOWED_LINE,
    ], { all: 1284, failed: 7 }, 1278);
}

/** One request with its texts, as the drawer gets it. */
export function callDetail(figures: LineFigures, overrides: { readonly [key: string]: Json } = {}): Json {
    const answered = (figures.outcome ?? 'answered') === 'answered';

    return {
        line: line(figures),
        sent: '{ "name": "chatw_visitor", "kind": "Note", "language": "en" }',
        instructions: null,
        cameBack: answered ? '{ "category": "Preferences", "purpose": "Recognises a visitor in the support chat." }' : null,
        textsPurged: false,
        provider: { code: 'example_ai', label: 'Example AI' },
        model: { name: 'example-small-1', tier: 'default', text: 'example-small-1 (default model)' },
        costNotes: figures.estimated === true ? ['estimated from what was sent'] : [],
        actor: { kind: 'admin', text: 'asked by an admin' },
        result: answered ? 'Shown in the form; saved only when the form was saved' : 'Failed: No answer',
        explanation: answered
            ? null
            : 'No answer came back within the time limit set in Setup. The provider may still bill the tokens sent, so the cost is estimated from what was sent.',
        privacyNote: 'The request held no visitor, customer or order data.',
        ...overrides,
    };
}

/** A feature's state after a switch. */
export function switched(key: string, enabled: boolean): Json {
    return { key, enabled, state: { state: enabled ? 'available' : 'feature_off', since: null, until: null } };
}
