/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

/**
 * The page's four actions over the gateway, each ending in the state the page shows next:
 *
 * - load a month's summary;
 * - load a page of the log for a filter (the first one, or the next one below a line);
 * - open a request in the drawer;
 * - switch a feature on or off — the page takes the server's answer, never a guess made before it.
 *
 * A failure becomes the failed state of its part; an aborted call rejects with its reason, for the caller (who
 * aborted) to drop. The detail of a failure goes to the reporter, never to the screen.
 */
import type { CallLine, FeatureSwitched } from '../domain/calls.ts';
import type { Month } from '../domain/contract.ts';
import {
    logExtended,
    logLoaded,
    type DrawerState,
    type LogFilter,
    type LogState,
    type SummaryState,
} from '../domain/page-state.ts';
import { isCallNotFound, type UsageGateway } from './ports.ts';

/** Where a failure is reported. */
export type Report = (message: string, detail: unknown) => void;

/** Rethrows what the caller's own abort caused, so it is dropped rather than shown as a failure. */
function rethrowAborted(signal: AbortSignal, error: unknown): void {
    if (signal.aborted) {
        throw error;
    }
}

export async function loadSummary(
    gateway: UsageGateway,
    report: Report,
    month: Month | null,
    signal: AbortSignal,
): Promise<SummaryState> {
    try {
        return { status: 'loaded', summary: await gateway.summary(month, signal) };
    } catch (error) {
        rethrowAborted(signal, error);
        report('The usage summary could not be loaded', error);

        return { status: 'failed' };
    }
}

export async function loadLog(
    gateway: UsageGateway,
    report: Report,
    filter: LogFilter,
    signal: AbortSignal,
): Promise<LogState> {
    try {
        return logLoaded(filter, await gateway.calls({ filter }, signal));
    } catch (error) {
        rethrowAborted(signal, error);
        report('The request log could not be loaded', error);

        return { status: 'failed', filter };
    }
}

/** The log with the page below its last line appended; unchanged but marked failed when that page fails. */
export async function loadMore(
    gateway: UsageGateway,
    report: Report,
    state: LogState,
    signal: AbortSignal,
): Promise<LogState> {
    if (state.status !== 'loaded' || state.page.nextBefore === null) {
        return state;
    }
    try {
        const next = await gateway.calls({ filter: state.filter, before: state.page.nextBefore }, signal);

        return logExtended(state, next);
    } catch (error) {
        rethrowAborted(signal, error);
        report('The next page of the request log could not be loaded', error);

        return { ...state, more: 'failed' };
    }
}

export async function openCall(
    gateway: UsageGateway,
    report: Report,
    line: CallLine,
    signal: AbortSignal,
): Promise<DrawerState> {
    try {
        return { status: 'open', line, detail: await gateway.call(line.id, signal) };
    } catch (error) {
        rethrowAborted(signal, error);
        if (isCallNotFound(error)) {
            return { status: 'failed', line, failure: 'not_found' };
        }
        report(`The request ${String(line.id)} could not be loaded`, error);

        return { status: 'failed', line, failure: 'failed' };
    }
}

export type SwitchOutcome =
    | { readonly status: 'switched'; readonly switched: FeatureSwitched }
    | { readonly status: 'failed' };

/** Switches a feature and answers the setting and state the server reports. */
export async function switchFeature(
    gateway: UsageGateway,
    report: Report,
    key: string,
    enabled: boolean,
    signal: AbortSignal,
): Promise<SwitchOutcome> {
    try {
        return { status: 'switched', switched: await gateway.switchFeature(key, enabled, signal) };
    } catch (error) {
        rethrowAborted(signal, error);
        report(`The feature ${key} could not be switched`, error);

        return { status: 'failed' };
    }
}
