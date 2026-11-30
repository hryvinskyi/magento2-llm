/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

import assert from 'node:assert/strict';
import { describe, it } from 'node:test';
import {
    ANSWERED_LINE,
    callDetail,
    changed,
    isJsonObject,
    firstPage,
    pageConfig,
    summary,
    switched,
    TIMED_OUT_LINE,
    type Json,
} from '../test/answers.ts';
import { PHRASES } from '../test/phrases.ts';
import { parseCallDetail, parseCallsPage, parseFeatureSwitched } from './calls.ts';
import { ContractError } from './contract.ts';
import { parsePageConfig } from './page-config.ts';
import { parseSummary } from './summary.ts';

/** The answer as the browser parses it from the server's text. */
const wire = (value: Json): unknown => JSON.parse(JSON.stringify(value));

/** The answer with an own `__proto__` key in the object at `path`, as JSON text can carry one. */
function withProtoKey(value: Json, path: readonly string[]): unknown {
    const mark = '__own_prototype_key__';
    const marked = (item: Json, rest: readonly string[]): Json => {
        if (!isJsonObject(item)) {
            throw new Error(`No object at ${path.join('.')}`);
        }
        const fields = item;
        const [key, ...deeper] = rest;
        if (key === undefined) {
            return { [mark]: { polluted: true }, ...fields };
        }
        const inner = fields[key];
        if (inner === undefined) {
            throw new Error(`No object at ${path.join('.')}`);
        }

        return { ...fields, [key]: marked(inner, deeper) };
    };

    return JSON.parse(JSON.stringify(marked(value, path)).replace(`"${mark}"`, '"__proto__"'));
}

const rejects = (parse: () => unknown, path: string): void => {
    assert.throws(parse, (error: unknown) => error instanceof ContractError && error.path === path);
};

describe('the parsers of the page\'s answers', () => {
    it('read each answer as the server prints it', () => {
        const parsed = parseSummary(wire(summary()));
        assert.equal(parsed.month, '2026-11');
        assert.equal(parsed.months.length, 13);
        assert.equal(parsed.connection.provider?.label, 'Example AI');
        assert.equal(parsed.connection.lastCall?.at, Date.parse('2026-11-14T13:58:40Z'));
        assert.equal(parsed.budget.spentNano, 796_800_000n);
        assert.equal(parsed.budget.budgetNano, 5_000_000_000n);
        assert.equal(parsed.budget.pricesAsOf, Date.parse('2026-10-01T00:00:00Z'));
        assert.equal(parsed.features[0]?.state.state, 'available');
        assert.equal(parsed.days.length, 14);
        assert.equal(parsed.tryIt?.label, 'Try it in Example › Notes');

        const page = parseCallsPage(wire(firstPage()));
        assert.deepEqual(page.counts, { all: 1284, failed: 7 });
        assert.equal(page.nextBefore, 1278);
        assert.equal(page.lines[2]?.costNano, 351_000n);
        assert.equal(page.lines[3]?.costNano, null);

        const detail = parseCallDetail(wire(callDetail(TIMED_OUT_LINE)));
        assert.equal(detail.cameBack, null);
        assert.deepEqual(detail.costNotes, ['estimated from what was sent']);

        assert.deepEqual(parseFeatureSwitched(wire(switched('purpose', false))), {
            key: 'purpose',
            enabled: false,
            state: { state: 'feature_off', since: null, until: null },
        });

        const config = parsePageConfig(wire(pageConfig(PHRASES)));
        assert.equal(config.phrases.get('usage.title'), 'Usage');
        assert.equal(config.wizard?.limits.startsWith('https://admin.test/'), true);
        assert.equal(parsePageConfig(wire(pageConfig(PHRASES, false, false))).wizard, null);
    });

    it('refuses a missing field, and a nullable one left out rather than sent as null', () => {
        const missing = summary();
        delete missing['attention'];
        rejects(() => parseSummary(wire(missing)), '$.attention');

        const answer = summary();
        answer['tryIt'] = null;
        assert.equal(parseSummary(wire(answer)).tryIt, null);
        delete answer['tryIt'];
        rejects(() => parseSummary(wire(answer)), '$.tryIt');
    });

    it('refuses a field of the wrong type, naming its path', () => {
        const wrong = summary();
        wrong['currentMonth'] = 'yes';
        rejects(() => parseSummary(wire(wrong)), '$.currentMonth');

        const words = summary();
        words['attention'] = 'panic';
        rejects(() => parseSummary(wire(words)), '$.attention');

        const answered = callDetail(ANSWERED_LINE);
        const fraction = changed(answered, { line: changed(isJsonObject(answered) ? answered['line'] : null, { inputTokens: 1.5 }) });
        rejects(() => parseCallDetail(wire(fraction)), '$.line.inputTokens');

        rejects(() => parseCallsPage(wire({ lines: [], counts: { all: -1, failed: 0 }, nextBefore: null })), '$.counts.all');
        rejects(() => parseCallsPage(wire({ lines: {}, counts: { all: 0, failed: 0 }, nextBefore: null })), '$.lines');
    });

    it('refuses an object that carries its own __proto__ key, at the top and deep inside', () => {
        rejects(() => parseSummary(withProtoKey(summary(), [])), '$.__proto__');
        rejects(() => parseSummary(withProtoKey(summary(), ['budget'])), '$.budget.__proto__');
        rejects(() => parsePageConfig(withProtoKey(pageConfig(PHRASES), ['phrases'])), '$.page.phrases.__proto__');
        rejects(() => parseFeatureSwitched(JSON.parse('{"__proto__":{},"key":"purpose","enabled":true}')), '$.__proto__');
    });

    it('reads an amount above 2^53 billionths sent as digits without losing one', () => {
        const big = summary();
        big['budget'] = changed(big['budget'], { spentNano: '9007199254740993' });
        assert.equal(parseSummary(wire(big)).budget.spentNano, 9_007_199_254_740_993n);
    });
});
