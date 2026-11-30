/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

/**
 * One request at a time for a part of the page: starting a request aborts the one before it, and leaving the page
 * aborts the one in flight. `settle` hands an answer on only while its request is still the latest, so a late answer
 * never overwrites a newer one; a request that was aborted is dropped, and anything else that went wrong is reported.
 * The same object is kept from one drawing to the next.
 */
import { useEffect, useMemo, useRef } from 'preact/hooks';
import type { Report } from '../application/use-cases.ts';

export interface LatestRequest {
    /** Aborts the request before it and gives the new one its signal. */
    start(): AbortSignal;
    /** Aborts the request in flight, if any. */
    cancel(): void;
    /** Hands the answer to `apply` while its request is the latest. */
    settle<T>(work: Promise<T>, signal: AbortSignal, apply: (answer: T) => void): void;
}

export function useLatestRequest(report: Report): LatestRequest {
    const current = useRef<AbortController | null>(null);
    useEffect(() => () => current.current?.abort(), []);

    return useMemo(() => ({
        start() {
            current.current?.abort();
            const controller = new AbortController();
            current.current = controller;

            return controller.signal;
        },
        cancel() {
            current.current?.abort();
            current.current = null;
        },
        settle(work, signal, apply) {
            work.then(
                (answer) => {
                    if (!signal.aborted) {
                        apply(answer);
                    }
                },
                (error: unknown) => {
                    if (!signal.aborted) {
                        report('A request of the Usage page failed', error);
                    }
                },
            );
        },
    }), [report]);
}
