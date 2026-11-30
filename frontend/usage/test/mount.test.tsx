/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

/**
 * The island from the markup the admin page host prints for it — the root with its loading line and its document,
 * as the host's island page has them — started by importing the entry module the way the page's module script does,
 * with the bare specifiers resolved as the page's import map resolves them (the kit's built `kit.js`).
 */
import assert from 'node:assert/strict';
import { describe, it } from 'node:test';
import { callsPage, changed, ENDPOINTS, pageConfig, summary } from '../src/test/answers.ts';
import { PHRASES } from '../src/test/phrases.ts';
import { KIT_PHRASES } from '../src/test/harness.tsx';

interface Request {
    readonly url: URL;
    readonly method: string;
}

const requests: Request[] = [];

/** The answers of the page's endpoints, by path. */
const ANSWERS = new Map<string, unknown>([
    [new URL(ENDPOINTS.summary).pathname, summary()],
    [new URL(ENDPOINTS.calls).pathname, callsPage([], { all: 0, failed: 0 })],
]);

function fakeFetch(input: string, init: RequestInit): Promise<{ status: number; redirected: boolean; text(): Promise<string> }> {
    const url = new URL(input);
    requests.push({ url, method: init.method ?? 'GET' });
    const answer = ANSWERS.get(url.pathname);

    return Promise.resolve({
        status: answer === undefined ? 500 : 200,
        redirected: false,
        text: () => Promise.resolve(JSON.stringify(answer ?? {})),
    });
}

/** The root the host prints for an island named `ai-usage`, with the document it carries. */
function islandMarkup(documentJson: string): string {
    const escaped = documentJson.replace(/</g, '\\u003C').replace(/>/g, '\\u003E');

    return `<div data-role="ai-usage" class="hui ai-usage" data-failed-text="The Usage page could not be shown. Reload the page to try again.">`
        + '<p class="hui-island__loading" data-role="ai-usage-loading" role="status">Loading the AI usage…</p>'
        + `<script type="application/json" data-role="ai-usage-config">${escaped}</script>`
        + '</div>';
}

const kit = { locale: 'en_US', phrases: Object.fromEntries(KIT_PHRASES) };

const waitFor = async (holds: () => boolean): Promise<void> => {
    for (let attempt = 0; attempt < 100 && !holds(); attempt++) {
        await new Promise((resolve) => {
            setTimeout(resolve, 10);
        });
    }
};

describe('the island on the page', () => {
    it('starts from the host\'s markup, reads its document and loads the month', async () => {
        Reflect.set(window, 'fetch', fakeFetch);
        Reflect.set(window, 'FORM_KEY', 'fk-123');
        const good = islandMarkup(JSON.stringify({ kit, page: pageConfig(PHRASES) }));
        const broken = islandMarkup(JSON.stringify({ kit, page: changed(pageConfig(PHRASES), { canSwitchFeatures: 'yes' }) }));
        const errors: unknown[] = [];
        const consoleError = console.error;
        console.error = (...args: unknown[]) => void errors.push(args);
        document.body.innerHTML = `${good}<section id="second">${broken}</section>`;

        try {
            await import('../src/index.ts');
            const [first, second] = [...document.querySelectorAll('[data-role="ai-usage"]')];
            await waitFor(() => (first?.textContent ?? '').includes('Tokens in'));

            assert.match(first?.textContent ?? '', /Usage/);
            assert.match(first?.textContent ?? '', /Spent in November/);
            assert.equal(first?.querySelector('[data-role="ai-usage-config"]'), null);
            assert.equal(requests[0]?.url.pathname, new URL(ENDPOINTS.summary).pathname);
            assert.equal(requests[0]?.url.searchParams.get('isAjax'), 'true');
            await waitFor(() => (first?.textContent ?? '').includes('No requests yet'));
            assert.match(first?.textContent ?? '', /No requests yet/);

            assert.equal(
                second?.querySelector('[data-role="ai-usage-loading"]')?.textContent,
                'The Usage page could not be shown. Reload the page to try again.',
            );
            assert.equal(second?.querySelector('[data-role="ai-usage-top"]'), null);
            assert.match(JSON.stringify(errors.map(String)), /canSwitchFeatures/);
        } finally {
            console.error = consoleError;
        }
    });
});
