/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

import assert from 'node:assert/strict';
import { describe, it } from 'node:test';
import { isContractError } from '@hryvinskyi/admin-setup-wizard';
import { contractSlice } from '../test/harness.tsx';
import { parseSlice, parseTestReport } from './answers.ts';

const answer = {
    successful: true,
    reason: 'ok',
    refusal: null,
    origin: 'https://hosted.test.example',
    listed: true,
    models: ['hosted-small', 'hosted-large'],
    word: 'Connected',
    note: '2 models available to this key.',
    line: 'https://hosted.test.example · 2 models',
};

function refusedAt(parse: () => unknown): string {
    try {
        parse();
    } catch (error) {
        assert.ok(isContractError(error), 'a contract error');
        return error.path;
    }
    assert.fail('the answer was accepted');
}

describe('the connection slice parser', () => {
    it('reads the slice as the server prints it', () => {
        const slice = parseSlice(contractSlice(), '$.items.connection');

        assert.deepEqual(slice.offers.map((offer) => [offer.code, offer.requiresEndpoint, offer.stored.credentialSet]), [
            ['test_hosted', false, true],
            ['test_compatible', true, false],
        ]);
        assert.deepEqual(slice.current.provider, { code: 'test_hosted', label: 'Test Hosted' });
        assert.deepEqual(slice.current.decisionProvider, { code: 'test_decider', label: 'Test Decider' });
        assert.equal(slice.links.tryIt?.label, 'Open the test page');
    });

    it('refuses a slice of the wrong shape at the first wrong path', () => {
        const slice = contractSlice();
        assert.ok(typeof slice === 'object' && slice !== null);
        const broken = { ...slice, providers: [{ code: 'Not A Code' }] };

        assert.equal(refusedAt(() => parseSlice(broken, '$')), '$["providers"][0]["code"]');
        assert.equal(refusedAt(() => parseSlice({ ...slice, links: {} }, '$')), '$["links"]["usage"]');
    });
});

describe('the test answer parser', () => {
    it('reads the answer', () => {
        assert.deepEqual(parseTestReport(answer, '$'), answer);
    });

    it('refuses an unknown reason, a model that is not text and a missing phrase', () => {
        assert.equal(refusedAt(() => parseTestReport({ ...answer, reason: 'teapot' }, '$')), '$["reason"]');
        assert.equal(refusedAt(() => parseTestReport({ ...answer, models: [42] }, '$')), '$["models"][0]');
        assert.equal(refusedAt(() => parseTestReport({ ...answer, note: '' }, '$')), '$["note"]');
        assert.equal(refusedAt(() => parseTestReport('ok', '$')), '$');
    });
});
