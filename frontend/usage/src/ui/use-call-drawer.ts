/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

/**
 * Binds the request drawer to the page: opening a row loads its request (opening another drops the first answer),
 * "Try again" loads it again, and closing drops whatever is still loading.
 */
import { useCallback, useState } from 'preact/hooks';
import { openCall } from '../application/use-cases.ts';
import type { CallLine } from '../domain/calls.ts';
import type { DrawerState } from '../domain/page-state.ts';
import { useLatestRequest } from './use-latest-request.ts';
import { useUsage } from './usage-context.tsx';

export interface DrawerBinding {
    readonly state: DrawerState;
    readonly open: (line: CallLine) => void;
    readonly close: () => void;
}

export function useCallDrawer(): DrawerBinding {
    const { ports } = useUsage();
    const latest = useLatestRequest(ports.report);
    const [state, setState] = useState<DrawerState>({ status: 'closed' });

    const open = useCallback((line: CallLine) => {
        const signal = latest.start();
        setState({ status: 'loading', line });
        latest.settle(openCall(ports.gateway, ports.report, line, signal), signal, setState);
    }, [latest, ports]);
    const close = useCallback(() => {
        latest.cancel();
        setState({ status: 'closed' });
    }, [latest]);

    return { state, open, close };
}
