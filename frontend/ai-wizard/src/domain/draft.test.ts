/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

import assert from 'node:assert/strict';
import { describe, it } from 'node:test';
import { COMPATIBLE, HOSTED, report, slice } from '../test/slices.ts';
import { applyEdit, discardDraft, rebaseDraft, startDraft, type ConnectionDraft, type ConnectionEdit } from './draft.ts';
import { connectionIssues, connectionPasses, isPending } from './rules.ts';
import type { TestReason } from './test-state.ts';

function edited(draft: ConnectionDraft, ...edits: readonly ConnectionEdit[]): ConnectionDraft {
    return edits.reduce((current, edit) => {
        const result = applyEdit(current, edit);
        assert.ok(result.ok, `the edit ${edit.type} was refused`);
        return result.value;
    }, draft);
}

/** The draft after a test of its current revision answered for a reason. */
function testedFor(draft: ConnectionDraft, reason: TestReason, models?: readonly string[]): ConnectionDraft {
    return edited(
        draft,
        { type: 'testStarted', revision: draft.revision },
        {
            type: 'tested',
            revision: draft.revision,
            outcome: { kind: 'answered', report: report(reason, models === undefined ? {} : { models }) },
        },
    );
}

describe('the connection draft', () => {
    it('starts from the stored writing provider, with its stored endpoint and nothing typed', () => {
        const draft = startDraft(slice({ stored: COMPATIBLE }));

        assert.equal(draft.provider, COMPATIBLE);
        assert.equal(draft.endpoint, 'https://models.test.example/v1');
        assert.equal(draft.key, null);
        assert.equal(draft.test.kind, 'idle');
        assert.equal(isPending(draft), false);
    });

    it('starts with no provider when the stored one is not offered', () => {
        assert.equal(startDraft(slice({ stored: null })).provider, null);
    });

    it('resets the key, the models and the test when another provider is picked', () => {
        const typed = testedFor(edited(startDraft(slice()), { type: 'typeKey', key: 'tk-0123456789abcdef' },
            { type: 'chooseModels', models: { model: 'hosted-large', strongModel: '' } }), 'ok');

        const switched = edited(typed, { type: 'pickProvider', provider: COMPATIBLE });

        assert.equal(switched.provider, COMPATIBLE);
        assert.equal(switched.endpoint, 'https://models.test.example/v1');
        assert.equal(switched.key, null);
        assert.equal(switched.models, null);
        assert.equal(switched.test.kind, 'idle');
        assert.ok(switched.revision > typed.revision);
    });

    it('keeps everything when the same provider is picked again', () => {
        const typed = edited(startDraft(slice()), { type: 'typeKey', key: 'tk-0123456789abcdef' });

        assert.equal(edited(typed, { type: 'pickProvider', provider: HOSTED }), typed);
    });

    it('refuses a provider it does not offer, an endpoint for a provider with its own, and locked fields', () => {
        const draft = startDraft(slice({ compatible: { endpointLocked: true }, hosted: { credentialLocked: true } }));

        assert.deepEqual(applyEdit(draft, { type: 'pickProvider', provider: 'test_decider' }), {
            ok: false,
            error: 'unknown_provider',
        });
        assert.deepEqual(applyEdit(draft, { type: 'typeEndpoint', endpoint: 'https://elsewhere.example' }), {
            ok: false,
            error: 'endpoint_not_taken',
        });
        assert.deepEqual(applyEdit(draft, { type: 'typeKey', key: 'tk-new' }), { ok: false, error: 'credential_locked' });
        const compatible = edited(draft, { type: 'pickProvider', provider: COMPATIBLE });
        assert.deepEqual(applyEdit(compatible, { type: 'typeEndpoint', endpoint: 'https://elsewhere.example' }), {
            ok: false,
            error: 'endpoint_locked',
        });
    });

    it('drops an answer for fields that changed after the test started', () => {
        const draft = edited(startDraft(slice()), { type: 'typeKey', key: 'tk-0123456789abcdef' });
        const started = edited(draft, { type: 'testStarted', revision: draft.revision });
        const retyped = edited(started, { type: 'typeKey', key: 'tk-fedcba9876543210' });

        assert.deepEqual(applyEdit(retyped, {
            type: 'tested',
            revision: draft.revision,
            outcome: { kind: 'answered', report: report('ok') },
        }), { ok: false, error: 'stale_test' });
        assert.equal(retyped.test.kind, 'idle');
    });

    it('puts an abandoned test back to idle, and only the one still running for the draft', () => {
        const draft = startDraft(slice());
        const started = edited(draft, { type: 'testStarted', revision: draft.revision });

        assert.equal(edited(started, { type: 'testAbandoned', revision: draft.revision }).test.kind, 'idle');
        const retyped = edited(started, { type: 'typeKey', key: 'tk-0123456789abcdef' });
        assert.deepEqual(applyEdit(retyped, { type: 'testAbandoned', revision: draft.revision }), {
            ok: false,
            error: 'stale_test',
        });
    });

    it('discards every change under a new revision, so a test still running cannot land', () => {
        const typed = edited(startDraft(slice()), { type: 'pickProvider', provider: COMPATIBLE },
            { type: 'typeKey', key: 'token-1' });
        const discarded = discardDraft(typed);

        assert.equal(discarded.provider, HOSTED);
        assert.equal(discarded.key, null);
        assert.ok(discarded.revision > typed.revision);
    });

    it('rebases onto the saved slice: what was sent is stored, a key typed since stays', () => {
        const sent = edited(startDraft(slice({ stored: COMPATIBLE })), { type: 'typeEndpoint', endpoint: 'https://new.test.example/v1/' },
            { type: 'typeKey', key: 'token-1' });
        const later = edited(sent, { type: 'typeKey', key: 'token-2' });
        const saved = slice({ stored: COMPATIBLE, compatible: { endpoint: 'https://new.test.example/v1', credentialSet: true, usable: true } });

        const rebased = rebaseDraft(later, sent, saved);
        const settled = rebaseDraft(sent, sent, saved);

        assert.equal(rebased.key, 'token-2');
        assert.equal(settled.key, null);
        assert.equal(settled.endpoint, 'https://new.test.example/v1');
        assert.equal(isPending(settled), false);
    });
});

describe('Continue', () => {
    it('waits on the provider step until a provider is picked', () => {
        assert.deepEqual(connectionIssues(startDraft(slice({ stored: null }))), ['pick_provider', 'test_connection']);
        assert.deepEqual(connectionIssues(edited(startDraft(slice({ stored: null })), {
            type: 'pickProvider',
            provider: HOSTED,
        })), ['test_connection']);
    });

    it('lets an unchanged stored connection that works through without a test', () => {
        assert.equal(connectionPasses(startDraft(slice())), true);
        assert.equal(connectionPasses(startDraft(slice({ hosted: { usable: false } }))), false);
    });

    it('needs a test once the connection changed, and a passing one', () => {
        const typed = edited(startDraft(slice()), { type: 'typeKey', key: 'tk-0123456789abcdef' });

        assert.deepEqual(connectionIssues(typed), ['test_connection']);
        assert.equal(connectionPasses(testedFor(typed, 'ok')), true);
        for (const reason of ['unauthorized', 'timeout', 'connect', 'credential_required', 'not_found'] as const) {
            assert.equal(connectionPasses(testedFor(typed, reason)), false, reason);
        }
    });

    it('takes an endpoint that answers without listing models only for a provider whose endpoint the merchant sets', () => {
        const hosted = edited(startDraft(slice()), { type: 'typeKey', key: 'tk-0123456789abcdef' });
        const compatible = edited(startDraft(slice()), { type: 'pickProvider', provider: COMPATIBLE },
            { type: 'typeKey', key: 'token-1' });

        assert.equal(testedFor(hosted, 'ok', []).test.kind, 'listedNone');
        assert.equal(connectionPasses(testedFor(hosted, 'ok', [])), false);
        assert.equal(connectionPasses(testedFor(compatible, 'ok', [])), true);
        assert.equal(testedFor(compatible, 'not_found').test.kind, 'listedNone');
        assert.equal(connectionPasses(testedFor(compatible, 'not_found')), true);
    });

    it('holds a stored connection back once a test of it failed', () => {
        const draft = startDraft(slice());

        assert.equal(connectionPasses(testedFor(draft, 'unauthorized')), false);
        assert.equal(testedFor(draft, 'unauthorized').test.kind, 'rejected');
        assert.equal(testedFor(draft, 'credential_required').test.kind, 'refused');
        assert.equal(testedFor(draft, 'server_error').test.kind, 'unreachable');
    });

    it('records a test request that failed on the way to the store', () => {
        const draft = startDraft(slice());
        const failed = edited(draft, { type: 'testStarted', revision: 0 },
            { type: 'tested', revision: 0, outcome: { kind: 'failed', failure: 'timeout' } });

        assert.deepEqual(failed.test, { kind: 'failed', revision: 0, failure: 'timeout' });
        assert.equal(connectionPasses(failed), false);
    });
});
