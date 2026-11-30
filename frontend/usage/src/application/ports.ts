/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

/**
 * What the page's use cases need from outside: the usage endpoints, and the time now.
 *
 * Every gateway call follows the caller's signal, has a deadline of its own, answers parsed values, and rejects with
 * the reason it failed. A call the caller aborted rejects with the signal's reason, which the caller ignores.
 */
import type { CallDetail, CallsPage, FeatureSwitched } from '../domain/calls.ts';
import type { Month } from '../domain/contract.ts';
import type { LogFilter } from '../domain/page-state.ts';
import type { Summary } from '../domain/summary.ts';

export interface CallsQuery {
    readonly filter: LogFilter;
    /** A feature's key; every feature when left out. */
    readonly feature?: string | undefined;
    /** The id of the line the page starts below; the newest lines when left out. */
    readonly before?: number | undefined;
}

export interface UsageGateway {
    /** The summary of a month the page shows; the current month for `null`. */
    summary(month: Month | null, signal: AbortSignal): Promise<Summary>;
    calls(query: CallsQuery, signal: AbortSignal): Promise<CallsPage>;
    /** One request with its texts; rejects with a `CallNotFoundError` when the log no longer holds it. */
    call(id: number, signal: AbortSignal): Promise<CallDetail>;
    switchFeature(key: string, enabled: boolean, signal: AbortSignal): Promise<FeatureSwitched>;
}

export interface Clock {
    /** Milliseconds since the epoch. */
    now(): number;
}

export const CALL_NOT_FOUND = 'CallNotFoundError';

/** The log no longer holds the request asked for. */
export class CallNotFoundError extends Error {
    readonly id: number;

    constructor(id: number, options?: ErrorOptions) {
        super(`The log holds no request ${String(id)}`, options);
        this.name = CALL_NOT_FOUND;
        this.id = id;
    }
}

export const isCallNotFound = (error: unknown): error is CallNotFoundError =>
    error instanceof Error && error.name === CALL_NOT_FOUND;
