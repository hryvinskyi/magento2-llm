/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

import assert from 'node:assert/strict';
import { afterEach, describe, it } from 'node:test';
import { cleanup, fireEvent, screen, within } from '@testing-library/preact';
import {
    ANSWERED_LINE,
    callDetail,
    callsPage,
    changed,
    firstPage,
    line,
    summary,
    summaryFresh,
    summaryKeyRefused,
    summaryManual,
    summaryNotSetUp,
    summaryReached,
    summaryUnbudgeted,
    summaryUnpriced,
    summaryWarn,
    switched,
    TIMED_OUT_LINE,
    WIZARD,
    type Json,
} from '../test/answers.ts';
import { drawPage, settle, textOf, type DrawnPage, type PageOptions } from '../test/harness.tsx';

afterEach(() => cleanup());

/** The page with its summary answered, and its first page of the log when one is given. */
async function page(summaryAnswer: Json, log: Json | null = firstPage(), options: PageOptions = {}): Promise<DrawnPage> {
    const drawn = drawPage(options);
    await drawn.gateway.next('summary').answer(summaryAnswer);
    if (log !== null) {
        await drawn.gateway.next('calls').answer(log);
    }

    return drawn;
}

const body = (): string => textOf(document.body);
const top = (): HTMLElement => {
    const card = document.querySelector<HTMLElement>('[data-role="ai-usage-top"]');
    assert.ok(card !== null, 'the top card is drawn');

    return card;
};
const linkNamed = (name: string): HTMLAnchorElement => {
    const link = screen.getByRole('link', { name });
    assert.ok(link instanceof HTMLAnchorElement);

    return link;
};
const featureRow = (label: string): HTMLElement => {
    const table = screen.getByRole('table', { name: 'Usage by feature' });
    const row = within(table).getAllByRole('row').find((candidate) => textOf(candidate).includes(label));
    assert.ok(row !== undefined, `the row of ${label}`);

    return row;
};
const logRow = (text: string): HTMLElement => {
    const table = screen.getByRole('table', { name: 'Recent requests' });
    const row = within(table).getAllByRole('row').find((candidate) => textOf(candidate).includes(text));
    assert.ok(row !== undefined, `the row of ${text}`);

    return row;
};

async function openRow(drawn: DrawnPage, text: string, detail: Json): Promise<HTMLElement> {
    const opener = within(logRow(text)).getByRole('button');
    opener.focus();
    fireEvent.click(opener);
    await settle();
    await drawn.gateway.next('call').answer(detail);

    return screen.getByRole('dialog');
}

describe('the Usage page', () => {
    it('u1: well inside the budget — status, spend, pace, facts, features, requests and the side panels', async () => {
        const drawn = await page(summary());

        assert.equal(textOf(screen.getByRole('heading', { level: 1 })), 'Usage');
        assert.match(body(), /AI Models/);
        assert.match(textOf(top()), /Connected Example AI · last request 2 minutes ago\./);
        assert.match(textOf(top()), /Spent in November of \$5\.00 budget \$0\.80 16%/);
        assert.match(textOf(top()), /Starts again on December 1 \(UTC\)\. At this pace about \$1\.71 by then\./);
        assert.match(textOf(top()), /Estimated from the provider’s price list \(as of October 1\)\./);
        assert.match(textOf(top()), /Requests 1,284 Failed 7 · 0\.5% Tokens in 412,300 Tokens out 76,900/);
        assert.doesNotMatch(textOf(top()), /Without a price/);
        const bar = screen.getByRole('progressbar');
        assert.equal(bar.getAttribute('data-tone'), 'accent');
        assert.equal(bar.getAttribute('aria-valuetext'), '16% of the monthly budget used');

        assert.match(textOf(featureRow('Suggest a purpose')), /Example Module · Notes and Lists · example-small-1 486 196,900 \$0\.31/);
        assert.equal(screen.getAllByRole('switch').length, 2);
        assert.match(body(), /The latest of 1,284 this month\. Click one to see what was sent\./);
        assert.equal(screen.getByRole('button', { name: /^All/ }).getAttribute('aria-pressed'), 'true');
        assert.match(textOf(logRow('chatw_visitor')), /Suggest a purpose chatw_visitor 342 \/ 58 \$0\.0006 1\.4s/);
        assert.equal(screen.getByRole('img', { name: 'Cost per day from November 1 to November 14' }).tagName, 'DIV');
        assert.match(body(), /Most on November 12\./);
        assert.match(body(), /Cost is the token count times the provider’s price list\./);
        assert.match(body(), /The log keeps each request for 90 days, with what was sent and what came back for 90 days\./);
        assert.equal(linkNamed('Setup').getAttribute('href'), WIZARD);
        assert.deepEqual(drawn.missing, []);
        assert.deepEqual(drawn.reported, []);
    });

    it('u2: 80 % used — the warning with the day it runs out, the bar in the warning tone', async () => {
        await page(summaryWarn());

        assert.match(body(), /86% of this month’s budget is used\. At this pace it runs out on November 17\./);
        assert.equal(linkNamed('Change the budget').getAttribute('href'), WIZARD);
        assert.equal(screen.getByRole('progressbar').getAttribute('data-tone'), 'warning');
    });

    it('u3: budget used up — the features paused until it starts again, their switches given way to the reason', async () => {
        await page(summaryReached());

        assert.match(body(), /This month’s budget is used up\. AI features are paused until December 1; their buttons say so\./);
        assert.equal(screen.getByRole('alert').querySelector('a')?.getAttribute('href'), WIZARD);
        assert.match(body(), /Paused: budget used up/);
        assert.equal(screen.getByRole('progressbar').getAttribute('data-tone'), 'error');
        assert.equal(screen.queryAllByRole('switch').length, 0);
        assert.match(textOf(featureRow('Translate a text')), /Paused until December 1/);
        assert.doesNotMatch(textOf(top()), /At this pace/);
    });

    it('u4: an answered request opens with what was sent, what came back, its cost and who asked', async () => {
        const drawn = await page(summary());
        const dialog = await openRow(drawn, 'chatw_visitor', callDetail(ANSWERED_LINE));

        assert.deepEqual(drawn.gateway.made.filter((call) => call.endpoint === 'call').map((call) => call.params), [{ id: 1284 }]);
        const text = textOf(dialog);
        assert.match(text, /Suggest a purpose/);
        assert.match(text, /asked by an admin/);
        assert.match(text, /About chatw_visitor Model example-small-1 \(default model\) Tokens 342 in, 58 out Cost \$0\.0006 Took 1\.4s/);
        assert.match(text, /Result Shown in the form; saved only when the form was saved/);
        assert.match(text, /Sent \{ "name": "chatw_visitor"/);
        assert.match(text, /Came back \{ "category": "Preferences"/);
        assert.match(text, /Kept for 90 days\. The request held no visitor, customer or order data\./);
        assert.equal(within(dialog).queryByRole('alert'), null);
    });

    it('u5: a request that got no answer — the reason, tokens not reported, the estimated cost, nothing back', async () => {
        const drawn = await page(summary());

        assert.match(textOf(logRow('wishlist_guest')), /Not reported \$0\.0004 No answer/);
        const dialog = await openRow(drawn, 'wishlist_guest', callDetail(TIMED_OUT_LINE));
        const text = textOf(dialog);
        assert.match(text, /No answer came back within the time limit set in Setup\./);
        assert.match(text, /Tokens Not reported Cost \$0\.0004 · estimated from what was sent/);
        assert.match(text, /Result Failed: No answer/);
        assert.match(text, /Came back Nothing\./);
        assert.doesNotMatch(text, /\(429\)|\(401\)/);
    });

    it('u6: key refused — since when, what it means, and the way to the Connect step', async () => {
        await page(summaryKeyRefused());

        assert.match(body(), /The provider has refused the API key since Nov 14, 01:40:00 PM\. AI features show “Not available” until a working key is saved\./);
        assert.equal(linkNamed('Open Connect').getAttribute('href'), WIZARD);
        assert.match(textOf(top()), /Key refused Example AI refused the key at Nov 14, 01:40:00 PM\./);
        assert.match(body(), /Not available: key refused/);
        assert.match(textOf(featureRow('Suggest a purpose')), /Not available/);
        assert.equal(screen.queryAllByRole('switch').length, 0);
    });

    it('u7: connected, nothing asked yet — no request yet, and the way to try a feature', async () => {
        const drawn = await page(summaryFresh(), callsPage([], { all: 0, failed: 0 }));

        assert.match(textOf(top()), /Example AI · no request yet\./);
        assert.match(textOf(top()), /Requests 0 Failed 0/);
        assert.match(body(), /Nothing yet/);
        assert.match(body(), /No requests yet A request appears here each time someone uses a feature backed by AI Models\./);
        assert.match(body(), /Nothing spent yet\./);
        fireEvent.click(screen.getByRole('button', { name: 'Try it in Example › Notes' }));
        assert.deepEqual(drawn.visited, ['https://admin.test/admin/example/notes/']);
    });

    it('u8: not set up — one action, and no request log asked for', async () => {
        const drawn = await page(summaryNotSetUp(), null);

        assert.match(body(), /AI Models is not connected Modules use it to write small pieces of text\./);
        assert.equal(linkNamed('Start setup').getAttribute('href'), WIZARD);
        assert.match(body(), /Not connected/);
        assert.equal(document.querySelector('[data-role="ai-usage-top"]'), null);
        assert.equal(drawn.gateway.made.filter((call) => call.endpoint === 'calls').length, 0);
    });

    it('u9: loading — the top card stays while the log shows placeholders', async () => {
        const drawn = drawPage();
        assert.equal(screen.getByRole('status').textContent, 'Loading…');
        await drawn.gateway.next('summary').answer(summary());

        top();
        const table = screen.getByRole('table', { name: 'Recent requests' });
        assert.equal(table.getAttribute('aria-busy'), 'true');
        assert.equal(table.querySelectorAll('.hui-table__row--skeleton').length > 0, true);
        assert.match(body(), /Requests Loading…/);
    });

    it('u10: the log could not be loaded — the budget and the switches stay, Try again loads it again', async () => {
        const drawn = drawPage();
        await drawn.gateway.next('summary').answer(summary());
        await drawn.gateway.next('calls').fail(new Error('offline'));

        assert.match(body(), /The log could not be loaded Requests are still counted and the features keep working\./);
        top();
        assert.equal(screen.getAllByRole('switch').length, 2);
        fireEvent.click(screen.getByRole('button', { name: 'Try again' }));
        await settle();
        await drawn.gateway.next('calls').answer(firstPage());
        logRow('chatw_visitor');
    });

    it('u11: at 900 px the top card wraps and the side panels drop under the tables, by the kit\'s layout', async () => {
        await page(summary());

        const columns = document.querySelector('.hui-columns');
        assert.ok(columns !== null);
        assert.equal(columns.classList.contains('hui-columns--single'), false);
        assert.ok(columns.querySelector('.hui-columns__aside .hui-panel') !== null);
        assert.equal(top().querySelector('.hui-card__body')?.getAttribute('style')?.includes('flex-wrap: wrap'), true);
        const table = screen.getByRole('table', { name: 'Usage by feature' });
        assert.match(table.getAttribute('style') ?? '', /--hui-table-columns-narrow/);
    });

    it('prints a subject and a text that came back as text, never as markup', async () => {
        const subject = '<img src=x onerror=alert(1)>';
        const drawn = await page(summary(), callsPage([{ ...ANSWERED_LINE, subject }]));
        const dialog = await openRow(drawn, subject, changed(callDetail({ ...ANSWERED_LINE, subject }), {
            cameBack: '<script>alert(1)</script><b>bold</b>',
            sent: '<iframe src="https://example.test/"></iframe>',
        }));

        assert.equal(document.querySelector('img, script, iframe, b'), null);
        assert.match(textOf(dialog), /About <img src=x onerror=alert\(1\)>/);
        assert.match(textOf(dialog), /<script>alert\(1\)<\/script><b>bold<\/b>/);
    });

    it('aborts the page still loading when another filter is chosen, and drops its late answer', async () => {
        const drawn = drawPage({ lateAnswers: true });
        await drawn.gateway.next('summary').answer(summary());
        await drawn.gateway.next('calls').answer(firstPage());

        fireEvent.click(screen.getByRole('button', { name: /^Failed/ }));
        await settle();
        const failedOnly = drawn.gateway.next('calls');
        assert.deepEqual(failedOnly.params, { filter: 'failed' });
        fireEvent.click(screen.getByRole('button', { name: /^All/ }));
        await settle();
        assert.equal(failedOnly.signal.aborted, true);

        const everything = drawn.gateway.made.filter((call) => call.endpoint === 'calls').at(-1);
        assert.ok(everything !== undefined && everything !== failedOnly);
        await everything.answer(firstPage());
        await failedOnly.answer(callsPage([{ ...ANSWERED_LINE, id: 7, subject: 'stale_answer' }], { all: 1284, failed: 7 }));

        assert.doesNotMatch(body(), /stale_answer/);
        logRow('chatw_visitor');
        assert.equal(screen.getByRole('button', { name: /^All/ }).getAttribute('aria-pressed'), 'true');
    });

    it('returns focus to the row once the drawer is closed', async () => {
        const drawn = await page(summary());
        const dialog = await openRow(drawn, 'chatw_visitor', callDetail(ANSWERED_LINE));
        const opener = document.getElementById('ai-usage-requests-open-1284');

        fireEvent.keyDown(dialog, { key: 'Escape' });
        await settle();
        assert.equal(screen.queryByRole('dialog'), null);
        assert.equal(document.activeElement, opener);
    });

    it('says a request is no longer in the log', async () => {
        const drawn = await page(summary());
        fireEvent.click(within(logRow('chatw_visitor')).getByRole('button'));
        await settle();
        const { CallNotFoundError } = await import('../application/ports.ts');
        await drawn.gateway.next('call').fail(new CallNotFoundError(1284));

        assert.match(textOf(screen.getByRole('dialog')), /This request is no longer in the log\./);
        assert.deepEqual(drawn.reported, []);
    });

    it('switches a feature only once the server answers, and shows the state it reports', async () => {
        const drawn = await page(summary());
        const purpose = within(featureRow('Suggest a purpose')).getByRole('switch');

        fireEvent.click(purpose);
        await settle();
        assert.equal(purpose.getAttribute('aria-checked'), 'true');
        assert.equal(purpose.hasAttribute('disabled'), true);
        const request = drawn.gateway.next('feature');
        assert.deepEqual(request.params, { key: 'purpose', enabled: false });
        await request.answer(switched('purpose', false));

        const after = within(featureRow('Suggest a purpose')).getByRole('switch');
        assert.equal(after.getAttribute('aria-checked'), 'false');
        assert.equal(after.hasAttribute('disabled'), false);
    });

    it('leaves a feature as it was when the switch could not be made, and says so', async () => {
        const drawn = await page(summary());
        fireEvent.click(within(featureRow('Translate a text')).getByRole('switch'));
        await settle();
        await drawn.gateway.next('feature').fail(new Error('refused'));

        assert.match(body(), /The feature could not be switched\. Try again\./);
        assert.equal(within(featureRow('Translate a text')).getByRole('switch').getAttribute('aria-checked'), 'true');
    });

    it('shows states in place of switches for a user who may not switch features, and no wizard links without it', async () => {
        await page(summaryWarn(), firstPage(), { canSwitchFeatures: false, wizard: false });

        assert.equal(screen.queryAllByRole('switch').length, 0);
        assert.match(textOf(featureRow('Suggest a purpose')), /On$/);
        assert.equal(screen.queryByRole('link', { name: 'Setup' }), null);
        assert.equal(screen.queryByRole('link', { name: 'Change the budget' }), null);
        assert.match(body(), /86% of this month’s budget is used/);
    });

    it('shows tokens and the way to the Models step when the default model has no price', async () => {
        await page(summaryUnpriced(), callsPage([{ ...ANSWERED_LINE, costNano: null, priceSource: null }]));

        assert.match(textOf(top()), /Tokens in November 489,200/);
        assert.match(textOf(top()), /No monthly budget: the model’s price is not known\. Enter its prices in Setup › Models\./);
        assert.equal(linkNamed('Enter prices').getAttribute('href'), WIZARD);
        assert.match(textOf(top()), /Without a price 1,284/);
        assert.equal(screen.queryByRole('progressbar'), null);
        assert.doesNotMatch(textOf(top()), /Estimated from/);
        assert.match(body(), /The model’s price is not known, so only tokens are counted\./);
        assert.match(textOf(logRow('chatw_visitor')), /342 \/ 58 — Price not known/);
    });

    it('names the prices the admin entered, on the top card and in the drawer of a request priced by them', async () => {
        const drawn = await page(summaryManual(), callsPage([{ ...ANSWERED_LINE, priceSource: 'manual' }]));

        assert.match(textOf(top()), /Estimated from the prices you entered\./);
        assert.match(body(), /Cost is the token count times the prices you entered\./);
        const dialog = await openRow(drawn, 'chatw_visitor', changed(callDetail({ ...ANSWERED_LINE, priceSource: 'manual' }), {
            costNotes: ['at the prices you entered'],
        }));
        assert.match(textOf(dialog), /Cost \$0\.0006 · at the prices you entered/);
    });

    it('shows what was spent and the way to set a budget when none is set', async () => {
        await page(summaryUnbudgeted());

        assert.match(textOf(top()), /Spent in November \$0\.80 No monthly budget set/);
        assert.equal(linkNamed('Set a budget').getAttribute('href'), WIZARD);
        assert.equal(screen.queryByRole('progressbar'), null);
    });

    it('appends the next page below the last line on Show more', async () => {
        const drawn = await page(summary());
        fireEvent.click(screen.getByRole('button', { name: 'Show more' }));
        await settle();
        const more = drawn.gateway.next('calls');
        assert.deepEqual(more.params, { filter: 'all', before: 1278 });
        await more.answer(callsPage([{ ...ANSWERED_LINE, id: 1200, subject: 'older_line' }], { all: 1284, failed: 7 }));

        logRow('chatw_visitor');
        logRow('older_line');
        assert.equal(screen.queryByRole('button', { name: 'Show more' }), null);
    });

    it('loads another month when one is chosen, and says when the summary cannot be loaded', async () => {
        const drawn = await page(summary());
        const choice = screen.getByRole('combobox', { name: 'Month' });
        fireEvent.change(choice, { target: { value: '2026-10' } });
        await settle();
        const october = drawn.gateway.next('summary');
        assert.deepEqual(october.params, { month: '2026-10' });
        await october.fail(new Error('down'));

        assert.match(body(), /Not available/);
        fireEvent.click(screen.getByRole('button', { name: 'Try again' }));
        await settle();
        assert.deepEqual(drawn.gateway.next('summary').params, { month: '2026-10' });
        await drawn.gateway.next('summary').answer({ ...summary(), month: '2026-10', currentMonth: false });
        assert.match(textOf(top()), /Spent in October/);
        assert.doesNotMatch(textOf(top()), /Starts again/);
    });

    it('draws the log\'s failed lines with their reason as the server words it', async () => {
        await page(summary(), callsPage([
            { ...TIMED_OUT_LINE },
            { id: 9, at: '2026-11-14T10:52:08Z', feature: 'translate', subject: 'ab_bucket', inputTokens: 0, outputTokens: 0, durationMs: 400, outcome: 'failed', reason: 'rate_limited', reasonText: 'Asked to slow down', costNano: null, priceSource: null },
        ], { all: 2, failed: 2 }));
        assert.match(textOf(logRow('ab_bucket')), /Not reported — Price not known Asked to slow down/);
        assert.equal(logRow('ab_bucket').getAttribute('data-flag'), 'error');
        assert.equal(JSON.stringify(line(TIMED_OUT_LINE)).includes('429'), false);
    });
});
