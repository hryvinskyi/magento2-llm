/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

/**
 * The review rows of the models and the features, worded: the prices of a model entered or removed, a feature's
 * switch, its tier and its daily limit.
 */
import assert from 'node:assert/strict';
import { describe, it } from 'node:test';
import { createTranslator } from '@hryvinskyi/admin-setup-wizard';
import { featureView } from '../test/slices.ts';
import { wordFeatureChange } from './features-wording.ts';
import { wordChange } from './wording.ts';

const translator = createTranslator({
    locale: 'en_US',
    phrases: new Map([
        ['llm.wizard.review.prices', 'Prices of %1'],
        ['llm.wizard.prices.entered', '$%1 in, $%2 out per million tokens · entered by you'],
        ['llm.wizard.value.not_set', 'Not set'],
        ['llm.wizard.value.removed', 'Removed'],
        ['llm.wizard.review.feature_tier', '%1 uses'],
        ['llm.wizard.review.feature_limit', 'Daily limit of %1'],
        ['llm.wizard.features.tier.default', 'Default model'],
        ['llm.wizard.features.tier.stronger', 'Stronger model'],
        ['llm.wizard.value.on', 'On'],
        ['llm.wizard.value.off', 'Off'],
        ['llm.wizard.value.per_day', '%1 a day'],
        ['llm.wizard.value.no_limit', 'No limit'],
    ]),
    onMissing: (key) => {
        throw new Error(`no phrase ${key}`);
    },
});

describe('the review rows, worded', () => {
    it('words a model’s prices entered, and prices removed', () => {
        assert.deepEqual(wordChange(translator, {
            field: 'prices',
            subject: 'own-model',
            current: { kind: 'notSet' },
            next: { kind: 'price', price: { inNano: 1000n, outNano: 5000n } },
        }), {
            label: 'Prices of own-model',
            current: 'Not set',
            next: '$1.00 in, $5.00 out per million tokens · entered by you',
        });
        assert.equal(wordChange(translator, {
            field: 'prices',
            subject: 'own-model',
            current: { kind: 'price', price: { inNano: 200n, outNano: 800n } },
            next: { kind: 'removed' },
        }).next, 'Removed');
    });

    it('words a feature’s switch, tier and daily limit under the feature’s own name', () => {
        const feature = featureView('suggest', { label: 'Suggest a text' });

        assert.deepEqual(wordFeatureChange(translator, { field: 'switch', feature, current: { kind: 'on' }, next: { kind: 'off' } }), {
            label: 'Suggest a text',
            current: 'On',
            next: 'Off',
        });
        assert.deepEqual(wordFeatureChange(translator, {
            field: 'tier',
            feature,
            current: { kind: 'tier', tier: 'default' },
            next: { kind: 'tier', tier: 'stronger' },
        }), { label: 'Suggest a text uses', current: 'Default model', next: 'Stronger model' });
        assert.deepEqual(wordFeatureChange(translator, {
            field: 'limit',
            feature,
            current: { kind: 'noLimit' },
            next: { kind: 'limit', limit: 1500 },
        }), { label: 'Daily limit of Suggest a text', current: 'No limit', next: '1,500 a day' });
    });
});
