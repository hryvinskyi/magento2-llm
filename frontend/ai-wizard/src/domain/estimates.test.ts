/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

/**
 * What the chosen models make of the budget: a model without a price leaves the budget out, the same model with
 * prices entered brings it back, and a stronger model without a price keeps the budget with a notice.
 */
import assert from 'node:assert/strict';
import { describe, it } from 'node:test';
import { HOSTED_CATALOGUE, featureEntry, featuresSlice } from '../test/slices.ts';
import type { ModelChoice } from './draft.ts';
import { budgetStanding, featureEstimate, whatBudgetBuys, type PriceOf } from './estimates.ts';
import { choiceOf, startFeatures } from './features.ts';
import { effectivePrice, type PriceText } from './prices.ts';

const priceOf = (typed: Readonly<Record<string, PriceText>> = {}): PriceOf =>
    (model) => effectivePrice(HOSTED_CATALOGUE, model, typed[model]);

const UNPRICED: ModelChoice = { model: 'hosted-preview', strongModel: '' };

describe('the budget with the models chosen', () => {
    const features = startFeatures(featuresSlice());

    it('buys about 7 700 requests of the first button feature for $5 at $1 / $5 per million tokens', () => {
        const buys = whatBudgetBuys('5', features, { model: 'hosted-small', strongModel: '' }, priceOf());

        assert.equal(buys.kind, 'count');
        assert.ok(buys.kind === 'count');
        assert.equal(buys.count, 7700n);
        assert.equal(buys.cost, 650_000n);
        assert.equal(buys.feature.key, 'suggest');
    });

    it('does not apply to a model without a price, which has no cost', () => {
        const entry = features.slice.features[0];
        assert.ok(entry !== undefined);

        assert.deepEqual(budgetStanding(features, UNPRICED, priceOf()), { applies: false, strongUnpriced: false });
        assert.deepEqual(whatBudgetBuys('5', features, UNPRICED, priceOf()), { kind: 'noPrice' });
        assert.equal(featureEstimate(entry, choiceOf(features, entry), UNPRICED, priceOf())?.cost, null);
    });

    it('applies again to the same model once its prices are entered', () => {
        const entered = priceOf({ 'hosted-preview': { in: '1', out: '5' } });

        assert.equal(budgetStanding(features, UNPRICED, entered).applies, true);
        assert.equal(entered('hosted-preview').source, 'manual');
        assert.deepEqual(whatBudgetBuys('5', features, UNPRICED, entered), {
            kind: 'count',
            count: 7700n,
            cost: 650_000n,
            feature: features.slice.features[0]?.feature,
        });
    });

    it('keeps the budget and says so when only the stronger model, used by a feature that is on, has no price', () => {
        const stronger = startFeatures(featuresSlice(featureEntry('suggest', { enabled: true, tier: 'stronger' })));

        assert.deepEqual(
            budgetStanding(stronger, { model: 'hosted-small', strongModel: 'hosted-preview' }, priceOf()),
            { applies: true, strongUnpriced: true },
        );
        assert.deepEqual(
            budgetStanding(features, { model: 'hosted-small', strongModel: 'hosted-preview' }, priceOf()),
            { applies: true, strongUnpriced: false },
        );
    });

    it('says when there is no budget, or the budget typed is not an amount', () => {
        const models = { model: 'hosted-small', strongModel: '' };

        assert.deepEqual(whatBudgetBuys('', features, models, priceOf()), { kind: 'noBudget' });
        assert.deepEqual(whatBudgetBuys('fifty', features, models, priceOf()), { kind: 'notAmount' });
        assert.deepEqual(whatBudgetBuys('5', startFeatures(featuresSlice(featureEntry('x', {}, { trigger: 'background' }))), models, priceOf()), {
            kind: 'noFeature',
        });
    });

    it('counts no cost for a feature pinned to a provider', () => {
        const pinned = featureEntry('pinned', { enabled: true, pinnedTo: { code: 'other', label: 'Other' } });
        const draft = startFeatures(featuresSlice(pinned));

        assert.equal(featureEstimate(pinned, choiceOf(draft, pinned), { model: 'hosted-small', strongModel: '' }, priceOf()), null);
    });

    for (const tokenCount of ['typicalInputTokens', 'typicalOutputTokens'] as const) {
        it(`cannot estimate a request with an unknown ${tokenCount}`, () => {
            const entry = featureEntry('suggest', { enabled: true }, { [tokenCount]: 0 });
            const draft = startFeatures(featuresSlice(entry));
            const models = { model: 'hosted-small', strongModel: '' };

            assert.equal(featureEstimate(entry, choiceOf(draft, entry), models, priceOf()), null);
        });
    }

    it('uses the next button feature when the first has unknown token counts', () => {
        const chat = featureEntry('chat', { enabled: true }, { typicalInputTokens: 0, typicalOutputTokens: 0 });
        const writing = featureEntry('suggest', { enabled: true });
        const draft = startFeatures(featuresSlice(chat, writing));
        const models = { model: 'hosted-small', strongModel: '' };

        assert.deepEqual(whatBudgetBuys('5', draft, models, priceOf()), {
            kind: 'count', count: 7700n, cost: 650_000n, feature: writing.feature,
        });
    });

    it('offers no budget example when the button feature has no token estimate', () => {
        const chat = featureEntry('chat', { enabled: true }, { typicalInputTokens: 0, typicalOutputTokens: 0 });
        const draft = startFeatures(featuresSlice(chat));
        const models = { model: 'hosted-small', strongModel: '' };

        assert.deepEqual(whatBudgetBuys('5', draft, models, priceOf()), { kind: 'noEstimate' });
    });
});
