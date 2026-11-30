/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

import assert from 'node:assert/strict';
import { describe, it } from 'node:test';
import { isRequestError } from '@hryvinskyi/admin-setup-wizard';
import { contractSlice } from '../test/harness.tsx';
import { report } from '../test/slices.ts';
import { createConnectionGateway, type ItemPost } from './gateway.ts';

describe('the connection gateway', () => {
    it('posts a test to the item\'s test endpoint and a save to its save endpoint, and parses each answer', async () => {
        const sent: { endpoint: string; body: unknown }[] = [];
        const post: ItemPost = async (endpoint, body) => {
            sent.push({ endpoint, body });
            return endpoint === 'test' ? report('ok') : contractSlice();
        };
        const gateway = createConnectionGateway(post);
        const signal = new AbortController().signal;

        assert.equal((await gateway.test({ provider: 'test_hosted' }, signal)).reason, 'ok');
        assert.equal((await gateway.save({ provider: 'test_hosted' }, signal)).offers.length, 2);
        assert.deepEqual(sent, [
            { endpoint: 'test', body: { provider: 'test_hosted' } },
            { endpoint: 'save', body: { provider: 'test_hosted' } },
        ]);
    });

    it('fails a test that runs out of its deadline as a timeout', async () => {
        const post: ItemPost = (_endpoint, _body, signal) => new Promise((_resolve, reject) => {
            signal.addEventListener('abort', () => reject(signal.reason), { once: true });
        });

        await assert.rejects(
            createConnectionGateway(post, 5).test({ provider: 'test_hosted' }, new AbortController().signal),
            (error: unknown) => isRequestError(error) && error.kind === 'timeout',
        );
    });

    it('passes the caller\'s abort on as it is', async () => {
        const controller = new AbortController();
        const post: ItemPost = (_endpoint, _body, signal) => new Promise((_resolve, reject) => {
            signal.addEventListener('abort', () => reject(signal.reason), { once: true });
        });

        const test = createConnectionGateway(post).test({ provider: 'test_hosted' }, controller.signal);
        controller.abort(new Error('left the step'));

        await assert.rejects(test, /left the step/);
    });

    it('refuses an answer of the wrong shape', async () => {
        const post: ItemPost = async () => ({ successful: 'yes' });

        await assert.rejects(
            createConnectionGateway(post).test({ provider: 'test_hosted' }, new AbortController().signal),
            (error: unknown) => error instanceof Error && error.name === 'ContractError',
        );
    });
});
