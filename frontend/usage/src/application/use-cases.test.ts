/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

import assert from 'node:assert/strict';
import { describe, it } from 'node:test';
import { callDetail, firstPage, summary, switched, TIMED_OUT_LINE } from '../test/answers.ts';
import { scriptedGateway } from '../test/scripted-gateway.ts';
import { parseCallLine } from '../domain/calls.ts';
import { logLoaded } from '../domain/page-state.ts';
import { CallNotFoundError } from './ports.ts';
import { loadLog, loadMore, loadSummary, openCall, switchFeature } from './use-cases.ts';

const line = parseCallLine(JSON.parse(JSON.stringify(callDetail(TIMED_OUT_LINE))).line, '$.line');

describe('the page\'s use cases', () => {
    it('load each part into its loaded state', async () => {
        const gateway = scriptedGateway();
        const reported: unknown[] = [];
        const report = (_message: string, detail: unknown): void => void reported.push(detail);
        const signal = new AbortController().signal;

        const summaryState = loadSummary(gateway, report, null, signal);
        await gateway.next('summary').answer(summary());
        assert.equal((await summaryState).status, 'loaded');

        const log = loadLog(gateway, report, 'failed', signal);
        assert.deepEqual(gateway.next('calls').params, { filter: 'failed' });
        await gateway.next('calls').answer(firstPage());
        const loaded = await log;
        assert.equal(loaded.status, 'loaded');

        const more = loadMore(gateway, report, loaded, signal);
        assert.deepEqual(gateway.next('calls').params, { filter: 'failed', before: 1278 });
        await gateway.next('calls').answer(firstPage());
        assert.equal((await more).status, 'loaded');

        const drawer = openCall(gateway, report, line, signal);
        assert.deepEqual(gateway.next('call').params, { id: 1282 });
        await gateway.next('call').answer(callDetail(TIMED_OUT_LINE));
        assert.equal((await drawer).status, 'open');

        const switching = switchFeature(gateway, report, 'purpose', false, signal);
        await gateway.next('feature').answer(switched('purpose', false));
        assert.deepEqual(await switching, {
            status: 'switched',
            switched: { key: 'purpose', enabled: false, state: { state: 'feature_off', since: null, until: null } },
        });
        assert.deepEqual(reported, []);
    });

    it('turn a failure into the failed state of its part and report it, and an answer of the wrong shape too', async () => {
        const gateway = scriptedGateway();
        const reported: unknown[] = [];
        const report = (_message: string, detail: unknown): void => void reported.push(detail);
        const signal = new AbortController().signal;

        const summaryState = loadSummary(gateway, report, null, signal);
        await gateway.next('summary').answer({ month: 'not a month' });
        assert.deepEqual(await summaryState, { status: 'failed' });

        const log = loadLog(gateway, report, 'all', signal);
        await gateway.next('calls').fail(new Error('offline'));
        assert.deepEqual(await log, { status: 'failed', filter: 'all' });

        const switching = switchFeature(gateway, report, 'purpose', true, signal);
        await gateway.next('feature').fail(new Error('refused'));
        assert.deepEqual(await switching, { status: 'failed' });
        assert.equal(reported.length, 3);
    });

    it('tell a request the log no longer holds from one that could not be loaded', async () => {
        const gateway = scriptedGateway();
        const report = (): void => undefined;
        const signal = new AbortController().signal;

        const gone = openCall(gateway, report, line, signal);
        await gateway.next('call').fail(new CallNotFoundError(1282));
        assert.deepEqual(await gone, { status: 'failed', line, failure: 'not_found' });

        const broken = openCall(gateway, report, line, signal);
        await gateway.next('call').fail(new Error('server'));
        assert.deepEqual(await broken, { status: 'failed', line, failure: 'failed' });
    });

    it('reject with the abort for a call the caller aborted, so it is dropped rather than shown', async () => {
        const gateway = scriptedGateway();
        const controller = new AbortController();
        const log = loadLog(gateway, () => undefined, 'all', controller.signal);
        controller.abort(new Error('the filter changed'));
        await assert.rejects(log, /the filter changed/);
    });

    it('leave a log with no next page as it is', async () => {
        const gateway = scriptedGateway();
        const state = logLoaded('all', { lines: [], counts: { all: 3, failed: 0 }, nextBefore: null });
        assert.equal(await loadMore(gateway, () => undefined, state, new AbortController().signal), state);
        assert.equal(gateway.made.length, 0);
    });
});
