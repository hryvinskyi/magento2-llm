/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

/**
 * Binds the summary to the page: loads the current month when the page opens, another month when one is chosen, the
 * same one again on "Try again", and takes a feature's new state once the server reports it. Choosing a month while
 * one loads drops the earlier answer.
 */
import { useCallback, useEffect, useState } from 'preact/hooks';
import { loadSummary } from '../application/use-cases.ts';
import type { FeatureSwitched } from '../domain/calls.ts';
import type { Month } from '../domain/contract.ts';
import { summarySwitched, type SummaryState } from '../domain/page-state.ts';
import { useLatestRequest } from './use-latest-request.ts';
import { useUsage } from './usage-context.tsx';

interface SummaryRequest {
    readonly month: Month | null;
    readonly attempt: number;
}

export interface SummaryBinding {
    readonly state: SummaryState;
    readonly showMonth: (month: Month) => void;
    readonly retry: () => void;
    readonly switched: (switched: FeatureSwitched) => void;
}

export function useSummary(): SummaryBinding {
    const { ports } = useUsage();
    const latest = useLatestRequest(ports.report);
    const [state, setState] = useState<SummaryState>({ status: 'loading' });
    const [request, setRequest] = useState<SummaryRequest>({ month: null, attempt: 0 });

    useEffect(() => {
        const signal = latest.start();
        latest.settle(loadSummary(ports.gateway, ports.report, request.month, signal), signal, setState);

        return () => latest.cancel();
    }, [request, latest, ports]);

    const showMonth = useCallback((month: Month) => {
        setState({ status: 'loading' });
        setRequest((before) => ({ month, attempt: before.attempt + 1 }));
    }, []);
    const retry = useCallback(() => {
        setState({ status: 'loading' });
        setRequest((before) => ({ ...before, attempt: before.attempt + 1 }));
    }, []);
    const switched = useCallback((answer: FeatureSwitched) => {
        setState((before) => (before.status === 'loaded'
            ? { status: 'loaded', summary: summarySwitched(before.summary, answer) }
            : before));
    }, []);

    return { state, showMonth, retry, switched };
}
