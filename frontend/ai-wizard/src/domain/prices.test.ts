/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

/**
 * The manual price field mirrors the server's grammar, and a model's price is the catalogue's, else the manual one
 * (typed, else stored), else none.
 */
import assert from 'node:assert/strict';
import { describe, it } from 'node:test';
import { COMPATIBLE_CATALOGUE, HOSTED_CATALOGUE } from '../test/slices.ts';
import { catalogueModel, defaultChoice, modelList } from './catalogue.ts';
import { effectivePrice, parseManualPrice, type PriceReading } from './prices.ts';

describe('the manual price fields', () => {
    const cases: readonly (readonly [string, string, PriceReading])[] = [
        ['1.25', '5', { ok: true, value: { inNano: 1250n, outNano: 5000n } }],
        ['0', '0', { ok: true, value: { inNano: 0n, outNano: 0n } }],
        ['', ' ', { ok: true, value: null }],
        ['10000', '0.075', { ok: true, value: { inNano: 10_000_000n, outNano: 75n } }],
        ['1,5', '1', { ok: false, error: 'format' }],
        ['-1', '1', { ok: false, error: 'format' }],
        ['0.0001', '1', { ok: false, error: 'format' }],
        ['01', '1', { ok: false, error: 'format' }],
        ['10000.001', '1', { ok: false, error: 'too_high' }],
        ['1.25', '', { ok: false, error: 'one_missing' }],
        ['', '5', { ok: false, error: 'one_missing' }],
    ];
    for (const [input, output, expected] of cases) {
        it(`reads "${input}" and "${output}"`, () => {
            assert.deepEqual(parseManualPrice({ in: input, out: output }), expected);
        });
    }
});

describe('the effective price of a model', () => {
    it('is the catalogue’s with its date, under the id or an alias, whatever is typed', () => {
        const typed = { in: '9', out: '9' };

        assert.deepEqual(effectivePrice(HOSTED_CATALOGUE, 'hosted-large-20261101', typed), {
            source: 'catalogue',
            price: { inNano: 3000n, outNano: 15000n },
            asOf: '2026-11-14',
        });
    });

    it('is the typed one, else the stored one, for a model the catalogue does not price', () => {
        assert.deepEqual(effectivePrice(COMPATIBLE_CATALOGUE, 'compatible-small', undefined), {
            source: 'manual',
            price: { inNano: 200n, outNano: 800n },
        });
        assert.deepEqual(effectivePrice(HOSTED_CATALOGUE, 'hosted-preview', { in: '1', out: '5' }), {
            source: 'manual',
            price: { inNano: 1000n, outNano: 5000n },
        });
    });

    it('is none without a price, with prices typed away, or with prices that do not read', () => {
        assert.deepEqual(effectivePrice(HOSTED_CATALOGUE, 'hosted-preview', undefined), { source: 'none' });
        assert.deepEqual(effectivePrice(COMPATIBLE_CATALOGUE, 'compatible-small', { in: '', out: '' }), { source: 'none' });
        assert.deepEqual(effectivePrice(HOSTED_CATALOGUE, 'hosted-preview', { in: '1,5', out: '5' }), { source: 'none' });
        assert.deepEqual(effectivePrice(HOSTED_CATALOGUE, '', undefined), { source: 'none' });
    });
});

describe('the models the key lists', () => {
    it('offers the catalogue’s first, recommended at the top, then the others alphabetically', () => {
        const list = modelList(['zeta-1', 'hosted-large-20261101', 'alpha-2', 'hosted-small', 'zeta-1'], HOSTED_CATALOGUE);

        assert.deepEqual(list.known.map((known) => known.id), ['hosted-small', 'hosted-large-20261101']);
        assert.deepEqual(list.others, ['alpha-2', 'zeta-1']);
        assert.equal(catalogueModel(HOSTED_CATALOGUE, 'hosted-large-20261101')?.id, 'hosted-large');
    });

    it('chooses the recommended model the key lists, else the first catalogue model it lists, else none', () => {
        assert.equal(defaultChoice(['hosted-large', 'hosted-small'], HOSTED_CATALOGUE), 'hosted-small');
        assert.equal(defaultChoice(['other', 'hosted-preview', 'hosted-large'], HOSTED_CATALOGUE), 'hosted-large');
        assert.equal(defaultChoice(['other'], HOSTED_CATALOGUE), null);
    });
});
