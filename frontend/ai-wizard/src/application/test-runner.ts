/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

/**
 * Testing a connection while the person works: the newest test wins.
 *
 * Starting a test aborts the one still running, and an answer that comes back after a newer test started — or after
 * the runner was cancelled, once its step is gone — is reported as superseded, never as the outcome. A failure of a
 * test that is still the newest is reported with what was thrown, for the step to word.
 */
import type { TestRequest } from '../domain/rules.ts';
import type { TestReport } from '../domain/test-state.ts';
import type { ConnectionGateway } from './ports.ts';

export type TestRun =
    | { readonly status: 'answered'; readonly report: TestReport }
    | { readonly status: 'failed'; readonly error: unknown }
    | { readonly status: 'superseded' };

export interface TestRunner {
    run(request: TestRequest): Promise<TestRun>;
    /** Aborts the test still running; its answer is superseded. */
    cancel(): void;
}

export function createTestRunner(gateway: Pick<ConnectionGateway, 'test'>): TestRunner {
    let latest: AbortController | null = null;
    const isLatest = (controller: AbortController): boolean => controller === latest && !controller.signal.aborted;

    return {
        async run(request: TestRequest): Promise<TestRun> {
            latest?.abort();
            const controller = new AbortController();
            latest = controller;
            try {
                const report = await gateway.test(request, controller.signal);

                return isLatest(controller) ? { status: 'answered', report } : { status: 'superseded' };
            } catch (error) {
                return isLatest(controller) ? { status: 'failed', error } : { status: 'superseded' };
            }
        },
        cancel(): void {
            latest?.abort();
            latest = null;
        },
    };
}
