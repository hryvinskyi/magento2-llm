/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

/**
 * The features draft: the tier select's three reasons to be disabled, the daily limit that is never "no limit", what
 * a save sends, and a review row for every change.
 */
import assert from 'node:assert/strict';
import { describe, it } from 'node:test';
import { featureEntry, featuresSlice } from '../test/slices.ts';
import {
    applyFeatureEdit,
    choiceOf,
    discardFeatureChange,
    featureChangeKey,
    featureChanges,
    featuresPending,
    featuresSaveRequest,
    limitIssues,
    parseLimit,
    rebaseFeatures,
    startFeatures,
    tierLock,
    type FeatureEdit,
    type FeaturesDraft,
} from './features.ts';

function edited(draft: FeaturesDraft, ...edits: readonly FeatureEdit[]): FeaturesDraft {
    return edits.reduce((current, edit) => {
        const result = applyFeatureEdit(current, edit);
        assert.ok(result.ok, `the edit ${edit.type} was refused`);
        return result.value;
    }, draft);
}

describe('the tier select', () => {
    const pinned = featureEntry('pinned', { enabled: true, pinnedTo: { code: 'other', label: 'Other' } });
    const on = featureEntry('on', { enabled: true });
    const off = featureEntry('off');

    it('is disabled for a pinned feature, a feature that is off, and while no stronger model is set', () => {
        const draft = startFeatures(featuresSlice(pinned, on, off));

        assert.equal(tierLock(pinned, choiceOf(draft, pinned), true), 'pinned');
        assert.equal(tierLock(off, choiceOf(draft, off), true), 'off');
        assert.equal(tierLock(on, choiceOf(draft, on), false), 'no_stronger');
        assert.equal(tierLock(on, choiceOf(draft, on), true), null);
    });
});

describe('the daily limits', () => {
    it('take a whole number from 1 to 1 000 000 and nothing else', () => {
        assert.deepEqual(parseLimit(' 50 '), { ok: true, value: 50 });
        assert.deepEqual(parseLimit(''), { ok: true, value: null });
        for (const refused of ['0', '-1', '1.5', '1000001', 'ten']) {
            assert.deepEqual(parseLimit(refused), { ok: false, error: 'daily_limit' }, refused);
        }
    });

    it('cannot be emptied over a stored limit, while a feature without one stays without', () => {
        const draft = edited(startFeatures(featuresSlice()), { type: 'typeLimit', key: 'suggest', text: '' });

        assert.deepEqual(limitIssues(draft).map((feature) => feature.key), ['suggest']);
        assert.equal(limitIssues(startFeatures(featuresSlice())).length, 0);
    });
});

describe('a save of the features', () => {
    it('sends every changed feature, and its limit only when the limit changed', () => {
        const draft = edited(startFeatures(featuresSlice()), { type: 'switchFeature', key: 'digest', enabled: true },
            { type: 'chooseTier', key: 'suggest', tier: 'stronger' }, { type: 'typeLimit', key: 'suggest', text: '75' });

        assert.ok(featuresPending(draft));
        assert.deepEqual(featuresSaveRequest(draft), {
            features: [
                { key: 'suggest', enabled: true, tier: 'stronger', dailyLimit: 75 },
                { key: 'digest', enabled: true, tier: 'default', dailyLimit: null },
            ],
        });
    });

    it('is not pending with the stored limit typed again', () => {
        const draft = edited(startFeatures(featuresSlice()), { type: 'typeLimit', key: 'suggest', text: '200' });

        assert.equal(featuresPending(draft), false);
    });

    it('refuses an edit of a feature the slice does not hold', () => {
        assert.deepEqual(applyFeatureEdit(startFeatures(featuresSlice()), {
            type: 'switchFeature',
            key: 'gone',
            enabled: true,
        }), { ok: false, error: 'unknown_feature' });
    });

    it('starts from the new stored settings for what was sent, and keeps a change made since', () => {
        const sent = edited(startFeatures(featuresSlice()), { type: 'switchFeature', key: 'digest', enabled: true });
        const later = edited(sent, { type: 'chooseTier', key: 'suggest', tier: 'stronger' });
        const answered = featuresSlice(featureEntry('suggest', { enabled: true }), featureEntry('digest', { enabled: true }));

        const rebased = rebaseFeatures(later, sent, answered);

        assert.deepEqual(featuresSaveRequest(rebased).features.map((feature) => feature.key), ['suggest']);
    });
});

describe('the review rows of the features', () => {
    it('lists the switch, the tier and the limit of each feature, and takes each back on its own', () => {
        const draft = edited(startFeatures(featuresSlice()), { type: 'switchFeature', key: 'suggest', enabled: false },
            { type: 'chooseTier', key: 'suggest', tier: 'stronger' }, { type: 'typeLimit', key: 'digest', text: '10' });

        const changes = featureChanges(draft);

        assert.deepEqual(changes.map((change) => [featureChangeKey(change), change.current, change.next]), [
            ['switch:suggest', { kind: 'on' }, { kind: 'off' }],
            ['tier:suggest', { kind: 'tier', tier: 'default' }, { kind: 'tier', tier: 'stronger' }],
            ['limit:digest', { kind: 'noLimit' }, { kind: 'limit', limit: 10 }],
        ]);
        const undone = discardFeatureChange(draft, 'tier:suggest');
        assert.deepEqual(featureChanges(undone).map(featureChangeKey), ['switch:suggest', 'limit:digest']);
        assert.equal(discardFeatureChange(draft, 'tier:gone'), draft);
    });
});
