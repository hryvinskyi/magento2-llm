/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

import assert from 'node:assert/strict';
import { describe, it } from 'node:test';
import type { TestRequest } from '../domain/rules.ts';
import type { TestReport } from '../domain/test-state.ts';
import { report } from '../test/slices.ts';
import { createTestRunner } from './test-runner.ts';

/** A gateway whose tests the test settles by hand, in any order, ignoring the abort as a late server would. */
function heldGateway() {
    const calls: { request: TestRequest; signal: AbortSignal; settle: (value: TestReport | Error) => void }[] = [];
    return {
        calls,
        gateway: {
            test: (request: TestRequest, signal: AbortSignal): Promise<TestReport> => new Promise((resolve, reject) => {
                calls.push({
                    request,
                    signal,
                    settle: (value) => (value instanceof Error ? reject(value) : resolve(value)),
                });
            }),
        },
    };
}

describe('the test runner', () => {
    it('answers the test it was asked', async () => {
        const { calls, gateway } = heldGateway();
        const runner = createTestRunner(gateway);

        const run = runner.run({ provider: 'test_hosted' });
        calls[0]?.settle(report('ok'));

        assert.deepEqual(await run, { status: 'answered', report: report('ok') });
    });

    it('aborts the first test when a second starts, and ignores the first answer when it comes late', async () => {
        const { calls, gateway } = heldGateway();
        const runner = createTestRunner(gateway);

        const first = runner.run({ provider: 'test_hosted', credential: 'tk-first-key-000000' });
        const second = runner.run({ provider: 'test_hosted', credential: 'tk-second-key-00000' });
        assert.equal(calls[0]?.signal.aborted, true);
        assert.equal(calls[1]?.signal.aborted, false);

        calls[1]?.settle(report('unauthorized'));
        calls[0]?.settle(report('ok'));

        assert.deepEqual(await second, { status: 'answered', report: report('unauthorized') });
        assert.deepEqual(await first, { status: 'superseded' });
    });

    it('reports the failure of the newest test, and a cancelled one as superseded', async () => {
        const { calls, gateway } = heldGateway();
        const runner = createTestRunner(gateway);

        const failing = runner.run({ provider: 'test_hosted' });
        const failure = new Error('network down');
        calls[0]?.settle(failure);
        assert.deepEqual(await failing, { status: 'failed', error: failure });

        const cancelled = runner.run({ provider: 'test_hosted' });
        runner.cancel();
        calls[1]?.settle(report('ok'));
        assert.equal(calls[1]?.signal.aborted, true);
        assert.deepEqual(await cancelled, { status: 'superseded' });
    });
});
