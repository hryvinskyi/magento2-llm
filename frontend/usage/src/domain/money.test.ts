/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

import assert from 'node:assert/strict';
import { describe, it } from 'node:test';
import { ContractError, nanoOf } from './contract.ts';
import { moneyDigits } from './money.ts';

const shown = (nano: bigint): string => {
    const digits = moneyDigits(nano);

    return `${digits.below ? '<' : ''}${digits.whole.toString()}.${digits.fraction}`;
};

describe('money as the page shows it', () => {
    it('shows four decimals below a cent, rounded half up', () => {
        assert.equal(shown(650_000n), '0.0007');
        assert.equal(shown(300_000n), '0.0003');
        assert.equal(shown(351_000n), '0.0004');
        assert.equal(shown(632_000n), '0.0006');
    });

    it('shows dollars and cents from a cent up', () => {
        assert.equal(shown(3_420_000_000n), '3.42');
        assert.equal(shown(5_000_000_000n), '5.00');
        assert.equal(shown(10_000_000n), '0.01');
        assert.equal(shown(3_425_000_000n), '3.43');
    });

    it('shows a cent for an amount that four decimals would round to one, and less than the smallest for a trace', () => {
        assert.equal(shown(9_960_000n), '0.01');
        assert.equal(shown(40_000n), '<0.0001');
        assert.equal(shown(0n), '0.00');
    });

    it('keeps every digit of an amount beyond 2^53 billionths', () => {
        assert.equal(shown(nanoOf('9007199254740993000', '$')), '9007199254.74');
        assert.equal(shown(nanoOf('123456789012345678901', '$')), '123456789012.35');
        assert.equal(nanoOf(2 ** 53 + 2, '$'), 9_007_199_254_740_994n);
    });

    it('reads no fraction, sign or text as an amount', () => {
        for (const value of [1.5, -1, '1.5', '-3', '', 'abc', null, true]) {
            assert.throws(() => nanoOf(value, '$.cost'), (error: unknown) => error instanceof ContractError);
        }
    });
});
