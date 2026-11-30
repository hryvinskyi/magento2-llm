/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

import assert from 'node:assert/strict';
import { describe, it } from 'node:test';
import {
    callsPage,
    changed,
    summary,
    summaryFresh,
    summaryKeyRefused,
    summaryManual,
    summaryNotSetUp,
    summaryReached,
    summaryUnbudgeted,
    summaryUnpriced,
    summaryWarn,
    type Json,
} from '../test/answers.ts';
import { barTone, budgetViewOf, paceOf, priceNoteOf } from './budget-view.ts';
import { parseCallsPage } from './calls.ts';
import { dayChartOf } from './day-chart.ts';
import { featureControlOf } from './feature-control.ts';
import { logExtended, logLoaded, summarySwitched } from './page-state.ts';
import { headerBadgeOf, isSetUp, standingOf } from './standing.ts';
import { FEATURE_STATES, parseSummary, type Summary } from './summary.ts';
import { timeSpanSince } from './time-span.ts';

const parsed = (value: Json): Summary => parseSummary(JSON.parse(JSON.stringify(value)));

describe('the budget block', () => {
    it('shows spent against the budget, with the bar\'s tone by share and pause', () => {
        assert.deepEqual(budgetViewOf(parsed(summary())), {
            kind: 'budgeted',
            spentNano: 796_800_000n,
            budgetNano: 5_000_000_000n,
            share: 0.15936,
            tone: 'accent',
        });
        assert.equal(barTone(0.79, false), 'accent');
        assert.equal(barTone(0.8, false), 'warning');
        assert.equal(barTone(1, true), 'error');
        const warned = budgetViewOf(parsed(summaryWarn()));
        assert.equal(warned.kind === 'budgeted' ? warned.tone : null, 'warning');
        const reached = budgetViewOf(parsed(summaryReached()));
        assert.equal(reached.kind === 'budgeted' ? reached.tone : null, 'error');
    });

    it('shows tokens with no bar when the model has no price, and spent with no bar when no budget is set', () => {
        assert.deepEqual(budgetViewOf(parsed(summaryUnpriced())), { kind: 'unpriced', tokens: 489_200 });
        assert.deepEqual(budgetViewOf(parsed(summaryUnbudgeted())), { kind: 'unbudgeted', spentNano: 796_800_000n });
    });

    it('heads for an amount at this pace only in the current month, with requests, before the budget is used up', () => {
        assert.equal(paceOf(parsed(summary())), 1_707_428_571n);
        assert.equal(paceOf(parsed(summaryFresh())), null);
        assert.equal(paceOf(parsed(summaryReached())), null);
        assert.equal(paceOf(parsed({ ...summary(), currentMonth: false })), null);
    });

    it('notes where the prices come from for each source', () => {
        assert.deepEqual(priceNoteOf(parsed(summary()).budget), { kind: 'catalogue', asOf: Date.parse('2026-10-01T00:00:00Z') });
        assert.deepEqual(priceNoteOf(parsed(summaryManual()).budget), { kind: 'manual' });
        assert.deepEqual(priceNoteOf(parsed(summaryUnpriced()).budget), { kind: 'none' });
    });
});

describe('where the connection stands', () => {
    it('chooses by the first rule that holds', () => {
        assert.equal(standingOf(parsed(summary())), 'connected');
        assert.equal(standingOf(parsed(summaryKeyRefused())), 'key_refused');
        assert.equal(standingOf(parsed(summaryNotSetUp())), 'not_connected');
        assert.equal(isSetUp(parsed(summaryNotSetUp())), false);
        const off = summaryKeyRefused();
        off['connection'] = { provider: { code: 'example_ai', label: 'Example AI', icon: '' }, enabled: false, usable: false, refusal: null, refusedSince: '2026-11-14T13:40:00Z', lastCall: null };
        assert.equal(standingOf(parsed(off)), 'off');
    });

    it('badges a budget that paused every feature, but not one that only warns', () => {
        assert.equal(headerBadgeOf(parsed(summaryReached())), 'budget_paused');
        const warned = summaryReached();
        warned['budget'] = changed(warned['budget'], { policy: 'warn' });
        assert.equal(headerBadgeOf(parsed(warned)), 'connected');
        assert.equal(headerBadgeOf(parsed(summaryKeyRefused())), 'key_refused');
    });
});

describe('a feature\'s state cell', () => {
    it('has an answer for every state, a switch only where switching decides', () => {
        const kinds = FEATURE_STATES.map((state) => featureControlOf({ state, since: null, until: null }, true).kind);
        assert.deepEqual(kinds, ['switch', 'pill', 'switch', 'pill', 'reason', 'reason', 'reason']);
        assert.deepEqual(featureControlOf({ state: 'feature_off', since: null, until: null }, true), { kind: 'switch', on: false });
    });

    it('shows a state in place of the switch for a user who may not switch', () => {
        assert.deepEqual(featureControlOf({ state: 'available', since: null, until: null }, false), { kind: 'pill', state: 'available', tone: 'ok' });
        assert.deepEqual(featureControlOf({ state: 'budget_paused', since: null, until: 5 }, false), { kind: 'reason', state: 'budget_paused', until: 5 });
    });
});

describe('the chart\'s scale', () => {
    it('labels the first day, every seventh and the last, and marks the costliest', () => {
        const chart = dayChartOf(parsed(summary()).days);
        assert.ok(chart !== null);
        assert.deepEqual(chart.bars.flatMap((bar, index) => (bar.labelled ? [index + 1] : [])), [1, 7, 14]);
        assert.equal(chart.highestDay, Date.parse('2026-11-12T00:00:00Z'));
        assert.deepEqual(chart.bars.filter((bar) => bar.highest).length, 1);
    });

    it('has nothing to draw for a month in which nothing cost anything', () => {
        assert.equal(dayChartOf([]), null);
        assert.equal(dayChartOf([{ day: 0, calls: 3, costNano: 0n }]), null);
    });
});

describe('how long ago', () => {
    it('says it in the largest whole unit', () => {
        const now = Date.parse('2026-11-14T14:00:40Z');
        assert.deepEqual(timeSpanSince(now - 120_000, now), { value: -2, unit: 'minute' });
        assert.deepEqual(timeSpanSince(now - 5_000, now), { value: -5, unit: 'second' });
        assert.deepEqual(timeSpanSince(now - 7_200_000, now), { value: -2, unit: 'hour' });
        assert.deepEqual(timeSpanSince(now - 90_000_000, now), { value: -1, unit: 'day' });
        assert.deepEqual(timeSpanSince(now + 4_000, now), { value: -0, unit: 'second' });
    });
});

describe('the page\'s states', () => {
    const page = (ids: readonly number[], counts = { all: 9, failed: 2 }, next: number | null = null) => parseCallsPage(JSON.parse(JSON.stringify(callsPage(
        ids.map((id) => ({ id, at: '2026-11-14T13:58:40Z', feature: 'purpose', subject: 's', inputTokens: 1, outputTokens: 1, durationMs: 1 })),
        counts,
        next,
    ))));

    it('is empty only when the month had no request at all', () => {
        assert.equal(logLoaded('all', page([], { all: 0, failed: 0 })).status, 'empty');
        assert.equal(logLoaded('failed', page([], { all: 4, failed: 0 })).status, 'loaded');
    });

    it('appends a next page without repeating a line, taking its counts and cursor', () => {
        const extended = logExtended(logLoaded('all', page([9, 8], { all: 9, failed: 2 }, 8)), page([8, 7], { all: 10, failed: 2 }, null));
        assert.equal(extended.status, 'loaded');
        assert.deepEqual(extended.status === 'loaded' ? extended.page.lines.map((line) => line.id) : [], [9, 8, 7]);
        assert.deepEqual(extended.status === 'loaded' ? [extended.page.counts.all, extended.page.nextBefore, extended.more] : [], [10, null, 'idle']);
    });

    it('takes a switched feature\'s setting and state and leaves the rest', () => {
        const before = parsed(summary());
        const after = summarySwitched(before, { key: 'purpose', enabled: false, state: { state: 'feature_off', since: null, until: null } });
        assert.equal(after.features[0]?.enabled, false);
        assert.equal(after.features[0]?.state.state, 'feature_off');
        assert.equal(after.features[1], before.features[1]);
        assert.equal(after.budget, before.budget);
    });
});
