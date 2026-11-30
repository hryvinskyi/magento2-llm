/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

/**
 * The page's three independent parts as states, each carrying exactly what it has, and the transitions between them:
 *
 * - the summary: `loading | loaded | failed`;
 * - the request log: `loading | loaded | empty | failed`; a loaded log may be fetching its next page (`more`), and
 *   a next page appends to the lines it has; a log loading another filter keeps the month's counts it knows;
 * - the request drawer: `closed | loading | open | failed`, failed either because the request is no longer in the log
 *   or because it could not be loaded.
 *
 * A feature switched on or off takes its new setting and state into the summary it is shown in; nothing else changes.
 */
import type { CallCounts, CallDetail, CallLine, CallsPage, FeatureSwitched } from './calls.ts';
import type { Summary } from './summary.ts';

/** What the summary carries in each state. */
export interface SummaryStates {
    readonly loading: Readonly<Record<never, never>>;
    readonly loaded: { readonly summary: Summary };
    readonly failed: Readonly<Record<never, never>>;
}

export type SummaryState<K extends keyof SummaryStates = keyof SummaryStates> = {
    [P in K]: { readonly status: P } & SummaryStates[P];
}[K];

/** Which lines the log shows: every request, or the ones that were not answered. */
export type LogFilter = 'all' | 'failed';

export type MoreState = 'idle' | 'loading' | 'failed';

/** What the log carries in each state, beside its filter. */
export interface LogStates {
    /** The month's counts while another filter's first page loads, so the filters stay; null before any arrived. */
    readonly loading: { readonly counts: CallCounts | null };
    readonly loaded: { readonly page: CallsPage; readonly more: MoreState };
    readonly empty: { readonly page: CallsPage };
    readonly failed: Readonly<Record<never, never>>;
}

export type LogState<K extends keyof LogStates = keyof LogStates> = {
    [P in K]: { readonly status: P; readonly filter: LogFilter } & LogStates[P];
}[K];

export type DrawerFailure = 'not_found' | 'failed';

/** What the drawer carries in each state while it is drawn, beside the row it was opened from. */
export interface DrawnStates {
    readonly loading: Readonly<Record<never, never>>;
    readonly open: { readonly detail: CallDetail };
    readonly failed: { readonly failure: DrawerFailure };
}

export type DrawnState<K extends keyof DrawnStates = keyof DrawnStates> = {
    [P in K]: { readonly status: P; readonly line: CallLine } & DrawnStates[P];
}[K];

export type DrawerState = { readonly status: 'closed' } | DrawnState;

/**
 * The log once its first page arrived: empty when no request was made this month at all (nothing to filter), else
 * loaded — a filter that leaves no line is a loaded log with no lines, which says so in its own words.
 */
export function logLoaded(filter: LogFilter, page: CallsPage): LogState {
    if (page.counts.all === 0 && page.lines.length === 0) {
        return { status: 'empty', filter, page };
    }

    return { status: 'loaded', filter, page, more: 'idle' };
}

/** The log loading the first page of a filter, keeping the month's counts it knows. */
export function logLoading(state: LogState, filter: LogFilter): LogState {
    const counts = state.status === 'loaded' || state.status === 'empty' ? state.page.counts : null;

    return { status: 'loading', filter, counts: state.status === 'loading' ? state.counts : counts };
}

/** The log with its next page appended; the counts and the next cursor are the newer page's. */
export function logExtended(state: LogState, next: CallsPage): LogState {
    if (state.status !== 'loaded') {
        return state;
    }
    const known = new Set(state.page.lines.map((line) => line.id));

    return {
        ...state,
        page: {
            lines: [...state.page.lines, ...next.lines.filter((line) => !known.has(line.id))],
            counts: next.counts,
            nextBefore: next.nextBefore,
        },
        more: 'idle',
    };
}

/** The log fetching its next page, or failing to. */
export function logMore(state: LogState, more: MoreState): LogState {
    return state.status === 'loaded' ? { ...state, more } : state;
}

/** The summary with a feature's new setting and state. */
export function summarySwitched(summary: Summary, switched: FeatureSwitched): Summary {
    return {
        ...summary,
        features: summary.features.map((feature) => (feature.key === switched.key
            ? { ...feature, enabled: switched.enabled, state: switched.state }
            : feature)),
    };
}
