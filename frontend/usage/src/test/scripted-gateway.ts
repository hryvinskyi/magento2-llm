/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

/**
 * A gateway for tests whose every call waits until the test answers it: with a value as the server prints it (parsed
 * by the real parsers, as the gateway does) or with an error. A call the caller aborts rejects with the signal's
 * reason, as the real gateway's does — unless the gateway is made to ignore aborts, so a test can deliver an answer
 * that arrives after its request was given up and prove the page drops it. After an answer the test waits for `settle` — a macrotask by default, so the
 * caller's promise chain has run; a page test passes one that also lets the page draw.
 */
import type { CallsQuery, UsageGateway } from '../application/ports.ts';
import { parseCallDetail, parseCallsPage, parseFeatureSwitched } from '../domain/calls.ts';
import type { Month } from '../domain/contract.ts';
import { parseSummary } from '../domain/summary.ts';
import type { Json } from './answers.ts';

export type Endpoint = 'summary' | 'calls' | 'call' | 'feature';

/** One call of the gateway, waiting for the test to answer it. */
export interface PendingCall {
    readonly endpoint: Endpoint;
    readonly params: Readonly<Record<string, unknown>>;
    readonly signal: AbortSignal;
    answer(value: Json): Promise<void>;
    fail(error: unknown): Promise<void>;
}

export interface ScriptedGateway extends UsageGateway {
    /** Every call made, oldest first. */
    readonly made: PendingCall[];
    /** The newest call of an endpoint, still waiting; throws when there is none. */
    next(endpoint: Endpoint): PendingCall;
}

const tick = (): Promise<void> => new Promise((resolve) => {
    setTimeout(resolve, 0);
});

export function scriptedGateway(settle: () => Promise<void> = tick, ignoresAborts = false): ScriptedGateway {
    const made: PendingCall[] = [];
    const settled = new WeakSet<PendingCall>();

    function wait<T>(
        endpoint: Endpoint,
        params: Readonly<Record<string, unknown>>,
        signal: AbortSignal,
        parse: (value: unknown) => T,
    ): Promise<T> {
        return new Promise<T>((resolve, reject) => {
            const call: PendingCall = {
                endpoint,
                params,
                signal,
                answer: async (value) => {
                    if (!settled.has(call)) {
                        settled.add(call);
                        try {
                            resolve(parse(value));
                        } catch (error) {
                            reject(error);
                        }
                    }
                    await settle();
                },
                fail: async (error) => {
                    if (!settled.has(call)) {
                        settled.add(call);
                        reject(error);
                    }
                    await settle();
                },
            };
            signal.addEventListener('abort', () => {
                if (!ignoresAborts && !settled.has(call)) {
                    settled.add(call);
                    const reason: unknown = signal.reason;
                    reject(reason);
                }
            }, { once: true });
            made.push(call);
        });
    }

    return {
        made,
        next(endpoint) {
            const call = [...made].reverse().find((candidate) => candidate.endpoint === endpoint && !settled.has(candidate)
                && (ignoresAborts || !candidate.signal.aborted));
            if (call === undefined) {
                throw new Error(`No ${endpoint} call is waiting`);
            }

            return call;
        },
        summary: (month: Month | null, signal: AbortSignal) => wait('summary', { month }, signal, parseSummary),
        calls: (query: CallsQuery, signal: AbortSignal) => wait('calls', { ...query }, signal, parseCallsPage),
        call: (id: number, signal: AbortSignal) => wait('call', { id }, signal, parseCallDetail),
        switchFeature: (key: string, enabled: boolean, signal: AbortSignal) =>
            wait('feature', { key, enabled }, signal, parseFeatureSwitched),
    };
}

