/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

import assert from 'node:assert/strict';
import { describe, it } from 'node:test';
import { COMPATIBLE, slice } from '../test/slices.ts';
import { applyEdit, startDraft, type ConnectionDraft, type ConnectionEdit } from './draft.ts';
import { connectionChanges, discardChange } from './review.ts';
import { isPending } from './rules.ts';

function edited(draft: ConnectionDraft, ...edits: readonly ConnectionEdit[]): ConnectionDraft {
    return edits.reduce((current, edit) => {
        const result = applyEdit(current, edit);
        assert.ok(result.ok, `the edit ${edit.type} was refused`);
        return result.value;
    }, draft);
}

describe('the connection changes the review lists', () => {
    it('lists nothing while nothing is pending', () => {
        assert.deepEqual(connectionChanges(startDraft(slice({ decision: 'test_decider', enabled: false }))), []);
    });

    it('lists the provider, the endpoint and the key as a fact, the decision provider and the switch', () => {
        const draft = edited(startDraft(slice({ decision: 'test_decider', enabled: false })), {
            type: 'pickProvider',
            provider: COMPATIBLE,
        }, { type: 'typeEndpoint', endpoint: 'https://new.test.example' }, { type: 'typeKey', key: 'token-1' });

        assert.deepEqual(connectionChanges(draft), [
            { field: 'provider', subject: '', current: { kind: 'text', text: 'Test Hosted' }, next: { kind: 'text', text: 'Test Compatible' } },
            {
                field: 'endpoint', subject: '',
                current: { kind: 'text', text: 'https://models.test.example/v1' },
                next: { kind: 'text', text: 'https://new.test.example' },
            },
            { field: 'credential', subject: '', current: { kind: 'notSet' }, next: { kind: 'keySet' } },
            {
                field: 'decisionProvider', subject: '',
                current: { kind: 'text', text: 'test_decider' },
                next: { kind: 'text', text: 'Test Compatible' },
            },
            { field: 'enabled', subject: '', current: { kind: 'off' }, next: { kind: 'on' } },
        ]);
    });

    it('says a stored key is replaced, without any of it', () => {
        const draft = edited(startDraft(slice()), { type: 'typeKey', key: 'tk-0123456789abcdef' });

        assert.deepEqual(connectionChanges(draft), [
            { field: 'credential', subject: '', current: { kind: 'keyStored' }, next: { kind: 'keyReplaced' } },
        ]);
    });

    it('takes one change back, and the whole connection back for a consequence of saving it', () => {
        const draft = edited(startDraft(slice({ enabled: false })), { type: 'pickProvider', provider: COMPATIBLE },
            { type: 'typeKey', key: 'token-1' });

        const keyless = discardChange(draft, 'credential');
        assert.equal(keyless.key, null);
        assert.equal(keyless.provider, COMPATIBLE);
        assert.equal(isPending(discardChange(draft, 'enabled')), false);
        assert.equal(discardChange(draft, 'unknown'), draft);
    });
});
