/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

import assert from 'node:assert/strict';
import { describe, it } from 'node:test';
import { COMPATIBLE, HOSTED, slice } from '../test/slices.ts';
import { applyEdit, startDraft, type ConnectionDraft, type ConnectionEdit } from './draft.ts';
import { isPending, keyTooShort, saveRequestOf, testRequestOf } from './rules.ts';

function edited(draft: ConnectionDraft, ...edits: readonly ConnectionEdit[]): ConnectionDraft {
    return edits.reduce((current, edit) => {
        const result = applyEdit(current, edit);
        assert.ok(result.ok, `the edit ${edit.type} was refused`);
        return result.value;
    }, draft);
}

describe('what a test sends', () => {
    it('tests a stored key with nothing typed, and sends no key then', () => {
        assert.deepEqual(testRequestOf(startDraft(slice())), { provider: HOSTED });
    });

    it('sends a typed key, and the typed endpoint of a provider whose endpoint the merchant sets', () => {
        const draft = edited(startDraft(slice()), { type: 'pickProvider', provider: COMPATIBLE },
            { type: 'typeEndpoint', endpoint: ' https://other.test.example/v1 ' }, { type: 'typeKey', key: 'token-1' });

        assert.deepEqual(testRequestOf(draft), {
            provider: COMPATIBLE,
            endpoint: 'https://other.test.example/v1',
            credential: 'token-1',
        });
    });

    it('sends nothing without a key to test, without an endpoint to test, or while a test runs', () => {
        const compatible = edited(startDraft(slice()), { type: 'pickProvider', provider: COMPATIBLE });
        const noEndpoint = edited(compatible, { type: 'typeEndpoint', endpoint: '' }, { type: 'typeKey', key: 'token-1' });
        const running = edited(startDraft(slice()), { type: 'testStarted', revision: 0 });

        assert.equal(testRequestOf(compatible), null);
        assert.equal(testRequestOf(noEndpoint), null);
        assert.equal(testRequestOf(running), null);
    });

    it('holds back a short key for a provider with its own endpoint, not for a merchant endpoint', () => {
        const hosted = edited(startDraft(slice()), { type: 'typeKey', key: 'tk-short' });
        const compatible = edited(startDraft(slice()), { type: 'pickProvider', provider: COMPATIBLE },
            { type: 'typeKey', key: 'tok' });

        assert.equal(keyTooShort(hosted), true);
        assert.equal(testRequestOf(hosted), null);
        assert.equal(keyTooShort(compatible), false);
        assert.notEqual(testRequestOf(compatible), null);
    });

    it('leaves a fixed endpoint and a fixed key to the stored ones', () => {
        const draft = edited(
            startDraft(slice({ compatible: { endpointLocked: true, credentialLocked: true, credentialSet: true } })),
            { type: 'pickProvider', provider: COMPATIBLE },
        );

        assert.deepEqual(testRequestOf(draft), { provider: COMPATIBLE });
    });
});

describe('what a save sends', () => {
    it('sends the endpoint beside the key, and the models when chosen', () => {
        const draft = edited(startDraft(slice()), { type: 'pickProvider', provider: COMPATIBLE },
            { type: 'typeKey', key: 'token-1' }, { type: 'chooseModels', models: { model: 'm-1', strongModel: '' } });

        assert.deepEqual(saveRequestOf(draft), {
            provider: COMPATIBLE,
            endpoint: 'https://models.test.example/v1',
            credential: 'token-1',
            model: 'm-1',
            strongModel: '',
        });
    });

    it('sends no empty key and no endpoint for a provider with its own', () => {
        const draft = edited(startDraft(slice()), { type: 'typeKey', key: '   ' });

        assert.deepEqual(saveRequestOf(draft), { provider: HOSTED });
        assert.equal(isPending(draft), false);
    });

    it('sends nothing without a provider', () => {
        assert.equal(saveRequestOf(startDraft(slice({ stored: null }))), null);
    });
});
