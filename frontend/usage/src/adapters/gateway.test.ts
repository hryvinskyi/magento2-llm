/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

import assert from 'node:assert/strict';
import { describe, it } from 'node:test';
import { isContractError, isRequestError, type Fetch, type HttpResponse } from '@hryvinskyi/admin-ui';
import { isCallNotFound } from '../application/ports.ts';
import { monthOf } from '../domain/contract.ts';
import { callDetail, ENDPOINTS, firstPage, summary, switched, TIMED_OUT_LINE, type Json } from '../test/answers.ts';
import { createUsageGateway } from './gateway.ts';

interface Sent {
    readonly url: URL;
    readonly init: RequestInit;
}

/** A network that answers every request with the next scripted status and body, and records what was sent. */
function network(answers: readonly { readonly status: number; readonly body: Json | string }[]): { fetch: Fetch; sent: Sent[] } {
    const sent: Sent[] = [];
    const queue = [...answers];
    const fetch: Fetch = async (url, init) => {
        sent.push({ url: new URL(url), init });
        const next = queue.shift() ?? { status: 500, body: '' };
        const response: HttpResponse = {
            status: next.status,
            redirected: false,
            text: async () => (typeof next.body === 'string' ? next.body : JSON.stringify(next.body)),
        };

        return response;
    };

    return { fetch, sent };
}

const gatewayOver = (fetch: Fetch) => createUsageGateway(ENDPOINTS, {
    fetch,
    formKey: () => 'fk-123',
    baseUrl: 'https://admin.test/admin/',
});

const signal = (): AbortSignal => new AbortController().signal;

describe('the usage gateway', () => {
    it('reads a month\'s summary, the current one when none is named', async () => {
        const { fetch, sent } = network([{ status: 200, body: summary() }, { status: 200, body: summary() }]);
        const gateway = gatewayOver(fetch);

        assert.equal((await gateway.summary(null, signal())).month, '2026-11');
        await gateway.summary(monthOf('2026-10', '$'), signal());
        assert.equal(sent[0]?.url.searchParams.get('isAjax'), 'true');
        assert.equal(sent[0]?.url.searchParams.has('month'), false);
        assert.equal(sent[0]?.url.pathname, new URL(ENDPOINTS.summary).pathname);
        assert.equal(sent[1]?.url.searchParams.get('month'), '2026-10');
    });

    it('asks for a page of the log by filter, feature and the line to page before', async () => {
        const { fetch, sent } = network([{ status: 200, body: firstPage() }]);
        const page = await gatewayOver(fetch).calls({ filter: 'failed', feature: 'purpose', before: 1278 }, signal());

        assert.equal(page.lines.length, 4);
        const params = sent[0]?.url.searchParams;
        assert.deepEqual([params?.get('filter'), params?.get('feature'), params?.get('before')], ['failed', 'purpose', '1278']);
        assert.equal(sent[0]?.init.method, 'GET');
    });

    it('opens one request by its id, and tells a request the log no longer holds by its 404', async () => {
        const { fetch, sent } = network([
            { status: 200, body: callDetail(TIMED_OUT_LINE) },
            { status: 404, body: { error: 'not_found' } },
        ]);
        const gateway = gatewayOver(fetch);

        assert.equal((await gateway.call(1282, signal())).line.id, 1282);
        assert.equal(sent[0]?.url.searchParams.get('id'), '1282');
        await assert.rejects(gateway.call(99, signal()), (error: unknown) => isCallNotFound(error));
    });

    it('treats a 404 from any other endpoint as the failure it is', async () => {
        const { fetch } = network([{ status: 404, body: { error: 'not_found' } }]);

        await assert.rejects(
            gatewayOver(fetch).summary(null, signal()),
            (error: unknown) => isRequestError(error) && error.kind === 'server' && !isCallNotFound(error),
        );
    });

    it('posts a switch as JSON with the form key in the address, and reads the state the server reports', async () => {
        const { fetch, sent } = network([{ status: 200, body: switched('purpose', false) }]);
        const answer = await gatewayOver(fetch).switchFeature('purpose', false, signal());

        assert.equal(answer.state.state, 'feature_off');
        assert.equal(sent[0]?.init.method, 'POST');
        assert.equal(sent[0]?.url.searchParams.get('form_key'), 'fk-123');
        assert.deepEqual(JSON.parse(String(sent[0]?.init.body)), { key: 'purpose', enabled: false });
    });

    it('refuses an answer of the wrong shape and passes a refusal on with its reason', async () => {
        const { fetch } = network([
            { status: 200, body: { lines: 'none' } },
            { status: 400, body: { error: 'unknown_feature' } },
        ]);
        const gateway = gatewayOver(fetch);

        await assert.rejects(gateway.calls({ filter: 'all' }, signal()), (error: unknown) => isContractError(error));
        await assert.rejects(
            gateway.switchFeature('gone', true, signal()),
            (error: unknown) => isRequestError(error) && error.kind === 'rejected' && error.reason === 'unknown_feature',
        );
    });

    it('rejects with the caller\'s own reason once the caller aborts', async () => {
        const fetch: Fetch = (_url, init) => new Promise((_resolve, reject) => {
            init.signal?.addEventListener('abort', () => reject(new Error('aborted fetch')), { once: true });
        });
        const controller = new AbortController();
        const reading = gatewayOver(fetch).call(5, controller.signal);
        controller.abort(new Error('the drawer closed'));

        await assert.rejects(reading, /the drawer closed/);
    });
});
