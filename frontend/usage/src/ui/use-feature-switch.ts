/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

/**
 * Binds a feature's switch to the page. The switch does not flip when it is pressed: it waits, unavailable, while the
 * server switches the feature, and then shows what the server reports — the setting and the state the feature is in
 * now. A switch that could not be made leaves the feature as it was and says so above the table. Leaving the page
 * drops every switch still waiting for its answer.
 */
import { useCallback, useEffect, useRef, useState } from 'preact/hooks';
import { switchFeature } from '../application/use-cases.ts';
import type { FeatureSwitched } from '../domain/calls.ts';
import { useUsage } from './usage-context.tsx';

export interface SwitchBinding {
    /** The keys of the features waiting for the server's answer. */
    readonly pending: ReadonlySet<string>;
    readonly failed: boolean;
    readonly toggle: (key: string, enabled: boolean) => void;
}

export function useFeatureSwitch(onSwitched: (switched: FeatureSwitched) => void): SwitchBinding {
    const { ports } = useUsage();
    const controllers = useRef(new Set<AbortController>());
    const [pending, setPending] = useState<ReadonlySet<string>>(new Set());
    const [failed, setFailed] = useState(false);
    useEffect(() => {
        const running = controllers.current;

        return () => running.forEach((controller) => controller.abort());
    }, []);

    const toggle = useCallback((key: string, enabled: boolean) => {
        if (pending.has(key)) {
            return;
        }
        const controller = new AbortController();
        controllers.current.add(controller);
        setFailed(false);
        setPending((before) => new Set([...before, key]));
        const settled = (): void => {
            controllers.current.delete(controller);
            setPending((before) => new Set([...before].filter((waiting) => waiting !== key)));
        };
        switchFeature(ports.gateway, ports.report, key, enabled, controller.signal).then(
            (outcome) => {
                if (controller.signal.aborted) {
                    return;
                }
                settled();
                if (outcome.status === 'switched') {
                    onSwitched(outcome.switched);
                } else {
                    setFailed(true);
                }
            },
            (error: unknown) => {
                if (!controller.signal.aborted) {
                    settled();
                    ports.report('A feature switch failed', error);
                    setFailed(true);
                }
            },
        );
    }, [pending, ports, onSwitched]);

    return { pending, failed, toggle };
}
