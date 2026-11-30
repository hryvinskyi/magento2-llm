/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

/**
 * The request log as the page holds it: a page of lines with the month's two counts and the id to ask the next page
 * before; one request with its texts and facts for the drawer; and a feature's state after it was switched.
 *
 * Every text here — the subject a feature labelled the call with, what was sent, what came back — is data the page
 * prints as text, never as markup. A line's cost is `null` for a call that had no price.
 */
import {
    boolOf,
    countOf,
    field,
    filledTextOf,
    idOf,
    listOf,
    momentOf,
    nanoOf,
    nullable,
    objectAt,
    oneOf,
    textOf,
} from './contract.ts';
import { parseFeatureState, type FeatureState } from './summary.ts';

export const LINE_PRICE_SOURCES = ['catalogue', 'manual'] as const;

/** Where the price of a priced call came from. */
export type LinePriceSource = (typeof LINE_PRICE_SOURCES)[number];

/** The outcome of a call that was answered; every other outcome is a failure the line words through its reason. */
export const ANSWERED = 'answered';

export interface CallLine {
    readonly id: number;
    readonly at: number;
    readonly feature: { readonly key: string; readonly label: string };
    readonly subject: string;
    readonly provider: string;
    readonly model: string;
    readonly inputTokens: number;
    readonly outputTokens: number;
    readonly tokensReported: boolean;
    readonly costNano: bigint | null;
    readonly estimated: boolean;
    readonly priceSource: LinePriceSource | null;
    readonly durationMs: number;
    readonly outcome: string;
    readonly reason: string;
    readonly reasonText: string | null;
}

export interface CallCounts {
    readonly all: number;
    readonly failed: number;
}

export interface CallsPage {
    readonly lines: readonly CallLine[];
    readonly counts: CallCounts;
    readonly nextBefore: number | null;
}

export interface CallDetail {
    readonly line: CallLine;
    readonly sent: string | null;
    readonly instructions: string | null;
    readonly cameBack: string | null;
    readonly textsPurged: boolean;
    readonly provider: { readonly code: string; readonly label: string };
    readonly model: { readonly name: string; readonly tier: string | null; readonly text: string };
    readonly costNotes: readonly string[];
    readonly actor: { readonly kind: string; readonly text: string };
    readonly result: string;
    readonly explanation: string | null;
    readonly privacyNote: string;
}

export interface FeatureSwitched {
    readonly key: string;
    readonly enabled: boolean;
    readonly state: FeatureState;
}

/** Whether a line is of a call that was answered. */
export const isAnswered = (line: CallLine): boolean => line.outcome === ANSWERED;

function featureOf(value: unknown, path: string): CallLine['feature'] {
    const fields = objectAt(value, path);

    return { key: field(fields, 'key', path, filledTextOf), label: field(fields, 'label', path, textOf) };
}

export function parseCallLine(value: unknown, path: string): CallLine {
    const fields = objectAt(value, path);

    return {
        id: field(fields, 'id', path, idOf),
        at: field(fields, 'at', path, momentOf),
        feature: field(fields, 'feature', path, featureOf),
        subject: field(fields, 'subject', path, textOf),
        provider: field(fields, 'provider', path, textOf),
        model: field(fields, 'model', path, textOf),
        inputTokens: field(fields, 'inputTokens', path, countOf),
        outputTokens: field(fields, 'outputTokens', path, countOf),
        tokensReported: field(fields, 'tokensReported', path, boolOf),
        costNano: nullable(fields, 'costNano', path, nanoOf),
        estimated: field(fields, 'estimated', path, boolOf),
        priceSource: nullable(fields, 'priceSource', path, (raw, at) => oneOf(LINE_PRICE_SOURCES, raw, at)),
        durationMs: field(fields, 'durationMs', path, countOf),
        outcome: field(fields, 'outcome', path, filledTextOf),
        reason: field(fields, 'reason', path, textOf),
        reasonText: nullable(fields, 'reasonText', path, textOf),
    };
}

function countsOf(value: unknown, path: string): CallCounts {
    const fields = objectAt(value, path);

    return { all: field(fields, 'all', path, countOf), failed: field(fields, 'failed', path, countOf) };
}

export function parseCallsPage(value: unknown, path = '$'): CallsPage {
    const fields = objectAt(value, path);

    return {
        lines: field(fields, 'lines', path, (raw, at) => listOf(raw, at, parseCallLine)),
        counts: field(fields, 'counts', path, countsOf),
        nextBefore: nullable(fields, 'nextBefore', path, idOf),
    };
}

function providerOf(value: unknown, path: string): CallDetail['provider'] {
    const fields = objectAt(value, path);

    return { code: field(fields, 'code', path, textOf), label: field(fields, 'label', path, textOf) };
}

function modelOf(value: unknown, path: string): CallDetail['model'] {
    const fields = objectAt(value, path);

    return {
        name: field(fields, 'name', path, textOf),
        tier: nullable(fields, 'tier', path, textOf),
        text: field(fields, 'text', path, textOf),
    };
}

function actorOf(value: unknown, path: string): CallDetail['actor'] {
    const fields = objectAt(value, path);

    return { kind: field(fields, 'kind', path, textOf), text: field(fields, 'text', path, textOf) };
}

export function parseCallDetail(value: unknown, path = '$'): CallDetail {
    const fields = objectAt(value, path);

    return {
        line: field(fields, 'line', path, parseCallLine),
        sent: nullable(fields, 'sent', path, textOf),
        instructions: nullable(fields, 'instructions', path, textOf),
        cameBack: nullable(fields, 'cameBack', path, textOf),
        textsPurged: field(fields, 'textsPurged', path, boolOf),
        provider: field(fields, 'provider', path, providerOf),
        model: field(fields, 'model', path, modelOf),
        costNotes: field(fields, 'costNotes', path, (raw, at) => listOf(raw, at, textOf)),
        actor: field(fields, 'actor', path, actorOf),
        result: field(fields, 'result', path, textOf),
        explanation: nullable(fields, 'explanation', path, textOf),
        privacyNote: field(fields, 'privacyNote', path, textOf),
    };
}

export function parseFeatureSwitched(value: unknown, path = '$'): FeatureSwitched {
    const fields = objectAt(value, path);

    return {
        key: field(fields, 'key', path, filledTextOf),
        enabled: field(fields, 'enabled', path, boolOf),
        state: field(fields, 'state', path, parseFeatureState),
    };
}
