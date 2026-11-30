/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

/**
 * Money printed from whole billionths, never through a float.
 */
import assert from 'node:assert/strict';
import { describe, it } from 'node:test';
import { perMillion, usd } from './money-text.ts';

describe('money as the steps print it', () => {
    it('prints an amount of a cent or more in dollars and cents, and less by its two leading digits', () => {
        assert.equal(usd(650_000n), '$0.00065');
        assert.equal(usd(123_456n), '$0.00012');
        assert.equal(usd(5_000_000_000n), '$5.00');
        assert.equal(usd(12_345_000_000n), '$12.35');
        assert.equal(usd(9_999_999_990_000_000n), '$9999999.99');
        assert.equal(usd(0n), '$0.00');
    });

    it('prints a price per million tokens with two decimals, or three when it has them', () => {
        assert.equal(perMillion(1000n), '1.00');
        assert.equal(perMillion(1250n), '1.25');
        assert.equal(perMillion(75n), '0.075');
        assert.equal(perMillion(10_000_000n), '10000.00');
    });
});
