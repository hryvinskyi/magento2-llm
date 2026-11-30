/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

/**
 * Binds the request log to the page: its first page when the log is drawn, the first page of another filter when a
 * chip is pressed, the same again on "Try again", and the next page below the last line on "Show more".
 *
 * Pressing a chip aborts the page still loading for the filter before it, and a late answer is dropped: the lines
 * shown are always the chosen filter's. A next page in flight is dropped the same way when the filter changes.
 */
import { useCallback, useEffect, useState } from 'preact/hooks';
import { loadLog, loadMore } from '../application/use-cases.ts';
import { logLoading, logMore, type LogFilter, type LogState } from '../domain/page-state.ts';
import { useLatestRequest } from './use-latest-request.ts';
import { useUsage } from './usage-context.tsx';

interface LogRequest {
    readonly filter: LogFilter;
    readonly attempt: number;
}

export interface LogBinding {
    readonly state: LogState;
    readonly filter: (filter: LogFilter) => void;
    readonly retry: () => void;
    readonly more: () => void;
}

export function useLog(): LogBinding {
    const { ports } = useUsage();
    const first = useLatestRequest(ports.report);
    const next = useLatestRequest(ports.report);
    const [state, setState] = useState<LogState>({ status: 'loading', filter: 'all', counts: null });
    const [request, setRequest] = useState<LogRequest>({ filter: 'all', attempt: 0 });

    useEffect(() => {
        next.cancel();
        const signal = first.start();
        first.settle(loadLog(ports.gateway, ports.report, request.filter, signal), signal, setState);

        return () => first.cancel();
    }, [request, first, next, ports]);

    const filter = useCallback((chosen: LogFilter) => {
        setState((before) => logLoading(before, chosen));
        setRequest((before) => ({ filter: chosen, attempt: before.attempt + 1 }));
    }, []);
    const retry = useCallback(() => {
        setState((before) => logLoading(before, before.filter));
        setRequest((before) => ({ ...before, attempt: before.attempt + 1 }));
    }, []);
    const more = useCallback(() => {
        if (state.status !== 'loaded' || state.more === 'loading') {
            return;
        }
        const signal = next.start();
        setState(logMore(state, 'loading'));
        next.settle(loadMore(ports.gateway, ports.report, state, signal), signal, setState);
    }, [state, next, ports]);

    return { state, filter, retry, more };
}
