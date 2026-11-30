/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

/**
 * The money arithmetic in whole billionths: the design's own numbers, a budget beyond what a float holds exactly, and
 * the budget parser mirroring the server's grammar.
 */
import assert from 'node:assert/strict';
import { describe, it } from 'node:test';
import { parseBudget } from './budget.ts';
import { aboutCount, budgetBuys, requestCost } from './money.ts';

const ONE_FIVE = { inNano: 1000n, outNano: 5000n };

describe('what one request costs and what a budget buys', () => {
    it('costs 350 tokens in and 60 out at $1 / $5 per million as $0.00065, and $5 buys about 7 700', () => {
        const cost = requestCost(350, 60, ONE_FIVE);

        assert.equal(cost, 650_000n);
        assert.equal(budgetBuys(5_000_000_000n, cost), 7692n);
        assert.equal(aboutCount(7692n), 7700n);
    });

    it('says a count below a thousand exactly, and a larger one by its two leading digits', () => {
        assert.equal(aboutCount(999n), 999n);
        assert.equal(aboutCount(1000n), 1000n);
        assert.equal(aboutCount(1049n), 1000n);
        assert.equal(aboutCount(153_846n), 150_000n);
        assert.equal(aboutCount(155_000n), 160_000n);
    });

    it('buys nothing to count when a request costs nothing, and stays exact beyond a float', () => {
        assert.equal(budgetBuys(5_000_000_000n, 0n), null);
        assert.equal(budgetBuys(9_999_999_990_000_000n, 1n), 9_999_999_990_000_000n);
    });
});

describe('the budget as typed', () => {
    const cases: readonly (readonly [string, bigint | null | 'format'])[] = [
        ['5', 5_000_000_000n],
        ['12.50', 12_500_000_000n],
        [' 12.5 ', 12_500_000_000n],
        ['', null],
        ['9999999.99', 9_999_999_990_000_000n],
        ['fifty', 'format'],
        ['1,5', 'format'],
        ['-1', 'format'],
        ['10000000', 'format'],
        ['1.234', 'format'],
    ];
    for (const [text, expected] of cases) {
        it(`reads "${text}"`, () => {
            const reading = parseBudget(text);

            assert.deepEqual(reading, expected === 'format' ? { ok: false, error: 'format' } : { ok: true, value: expected });
        });
    }
});
