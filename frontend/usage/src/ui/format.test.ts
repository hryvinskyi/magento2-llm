/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

import assert from 'node:assert/strict';
import { describe, it } from 'node:test';
import { monthOf } from '../domain/contract.ts';
import { createFormat } from './format.ts';

describe('the page\'s formats', () => {
    const format = createFormat('en_US');

    it('prints money with the locale\'s sign around the domain\'s digits', () => {
        assert.equal(format.money(650_000n), '$0.0007');
        assert.equal(format.money(300_000n), '$0.0003');
        assert.equal(format.money(3_420_000_000n), '$3.42');
        assert.equal(format.money(5_000_000_000n), '$5.00');
        assert.equal(format.money(40_000n), '<$0.0001');
        assert.equal(format.money(1_234_567_890_000_000_000n), '$1,234,567,890.00');
        assert.equal(createFormat('de_DE').money(3_420_000_000n), '3,42 $');
    });

    it('prints the month, the days of UTC and a request\'s duration', () => {
        const now = Date.parse('2026-11-14T14:00:40Z');
        assert.equal(format.month(monthOf('2026-11', '$'), now), 'November');
        assert.equal(format.month(monthOf('2025-12', '$'), now), 'December 2025');
        assert.equal(format.day(Date.parse('2026-12-01T00:00:00Z')), 'December 1');
        assert.equal(format.shortDay(Date.parse('2026-11-12T00:00:00Z')), 'Nov 12');
        assert.equal(format.duration(1400), '1.4s');
        assert.equal(format.ago({ value: -2, unit: 'minute' }), '2 minutes ago');
        assert.equal(format.ago({ value: -1, unit: 'day' }), 'yesterday');
        assert.equal(format.percent(0.86), '86%');
        assert.equal(format.percent(7 / 1284, 1), '0.5%');
    });

    it('falls back to the runtime\'s locale for a code it cannot read', () => {
        assert.equal(typeof createFormat('not a locale!').money(1n), 'string');
    });
});
