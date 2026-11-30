/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

/**
 * The models step's rules over the connection draft: the model a listing chooses, the issues that hold Continue, the
 * prices a save sends with the connection, and the review rows those prices make.
 */
import assert from 'node:assert/strict';
import { describe, it } from 'node:test';
import { COMPATIBLE, report, slice } from '../test/slices.ts';
import { applyEdit, rebaseDraft, startDraft, type ConnectionDraft, type ConnectionEdit } from './draft.ts';
import { changeKey, connectionChanges, discardChange } from './review.ts';
import {
    chosenModels,
    connectionIssues,
    isPending,
    listedModels,
    pricesToSend,
    saveRequestOf,
    takesManualPrice,
} from './rules.ts';

function edited(draft: ConnectionDraft, ...edits: readonly ConnectionEdit[]): ConnectionDraft {
    return edits.reduce((current, edit) => {
        const result = applyEdit(current, edit);
        assert.ok(result.ok, `the edit ${edit.type} was refused`);
        return result.value;
    }, draft);
}

/** The compatible provider picked, with its endpoint and a key typed. */
const compatible = (): ConnectionDraft => edited(startDraft(slice()), { type: 'pickProvider', provider: COMPATIBLE },
    { type: 'typeKey', key: 'token-1' });

/** The hosted provider, stored without a model, after a test that listed models. */
function listed(models: readonly string[]): ConnectionDraft {
    const stored = slice();
    const draft = startDraft({ ...stored, current: { ...stored.current, model: '' } });

    return edited(draft, { type: 'testStarted', revision: 0 }, {
        type: 'tested',
        revision: 0,
        outcome: { kind: 'answered', report: report('ok', { models }) },
    });
}

describe('the models a test lists', () => {
    it('chooses the recommended model the key lists when the store holds none', () => {
        const draft = listed(['hosted-large', 'hosted-small', 'other']);

        assert.deepEqual(listedModels(draft), ['hosted-large', 'hosted-small', 'other']);
        assert.deepEqual(chosenModels(draft), { model: 'hosted-small', strongModel: '' });
    });

    it('keeps the stored model, and offers the id field when no test listed any', () => {
        const draft = startDraft(slice());

        assert.equal(listedModels(draft), null);
        assert.deepEqual(chosenModels(draft), { model: 'hosted-small', strongModel: '' });
    });
});

describe('what holds the models step back', () => {
    it('asks for a model id where the endpoint is the merchant’s and none is chosen', () => {
        assert.deepEqual(connectionIssues(compatible()).filter((issue) => issue !== 'test_connection'), ['enter_model']);
    });

    it('refuses a model id that is not one, and a stronger model that is the default one', () => {
        const draft = edited(compatible(), { type: 'chooseModels', models: { model: 'two words', strongModel: 'two words' } });

        assert.deepEqual(connectionIssues(draft).filter((issue) => issue !== 'test_connection'), ['model_format', 'same_models']);
    });

    it('holds prices typed for a chosen model that do not read as prices', () => {
        const draft = edited(compatible(), { type: 'chooseModels', models: { model: 'own-model', strongModel: '' } },
            { type: 'typePrices', model: 'own-model', prices: { in: '1,5', out: '5' } });

        assert.deepEqual(connectionIssues(draft).filter((issue) => issue !== 'test_connection'), ['price_invalid']);
        assert.equal(pricesToSend(draft).size, 0);
    });
});

describe('the prices saved with the connection', () => {
    it('never offers the fields for a model the catalogue prices, and sends nothing typed for it', () => {
        const draft = edited(startDraft(slice()), { type: 'typePrices', model: 'hosted-small', prices: { in: '1', out: '1' } });

        assert.equal(takesManualPrice(draft, 'hosted-small'), false);
        assert.equal(takesManualPrice(draft, 'hosted-preview'), true);
        assert.equal(pricesToSend(draft).size, 0);
        assert.equal(isPending(draft), false);
    });

    it('sends the prices of the default and the stronger model, and only when they change what is stored', () => {
        const draft = edited(compatible(),
            { type: 'chooseModels', models: { model: 'own-model', strongModel: 'compatible-small' } },
            { type: 'typePrices', model: 'own-model', prices: { in: ' 1.25 ', out: '5' } },
            { type: 'typePrices', model: 'compatible-small', prices: { in: '0.2', out: '0.800' } },
            { type: 'typePrices', model: 'not-chosen', prices: { in: '1', out: '1' } });

        assert.deepEqual(saveRequestOf(draft)?.prices, { 'own-model': { in: '1.25', out: '5' } });
    });

    it('takes stored prices away with both fields emptied, and lists each price change as a row of its own', () => {
        const draft = edited(compatible(),
            { type: 'chooseModels', models: { model: 'own-model', strongModel: 'compatible-small' } },
            { type: 'typePrices', model: 'own-model', prices: { in: '1', out: '5' } },
            { type: 'typePrices', model: 'compatible-small', prices: { in: '', out: '' } });

        const rows = connectionChanges(draft).filter((change) => change.field === 'prices');

        assert.deepEqual(rows.map((change) => [changeKey(change), change.current, change.next]), [
            ['prices:own-model', { kind: 'notSet' }, { kind: 'price', price: { inNano: 1000n, outNano: 5000n } }],
            ['prices:compatible-small', { kind: 'price', price: { inNano: 200n, outNano: 800n } }, { kind: 'removed' }],
        ]);
        assert.equal(discardChange(draft, 'prices:own-model').prices.has('own-model'), false);
        assert.equal(discardChange(draft, 'prices:own-model').prices.has('compatible-small'), true);
    });

    it('forgets prices once a save stored them, and keeps prices typed since', () => {
        const sent = edited(compatible(), { type: 'chooseModels', models: { model: 'own-model', strongModel: '' } },
            { type: 'typePrices', model: 'own-model', prices: { in: '1', out: '5' } });
        const later = edited(sent, { type: 'typePrices', model: 'own-model', prices: { in: '2', out: '5' } });

        assert.equal(rebaseDraft(sent, sent, sent.slice).prices.size, 0);
        assert.equal(rebaseDraft(later, sent, sent.slice).prices.get('own-model')?.in, '2');
    });
});
