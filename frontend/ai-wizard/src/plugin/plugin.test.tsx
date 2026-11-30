/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

/**
 * The plug-in on the wizard's page: registered as the page registers it, each step rendered from the slice the server
 * prints, the test sent through the item's own endpoint over a fake network, and what the page may show of a key.
 */
import assert from 'node:assert/strict';
import { afterEach, describe, it } from 'node:test';
import type { JSX } from 'preact';
import { cleanup, fireEvent, render, screen, waitFor } from '@testing-library/preact';
import { KitProvider } from '@hryvinskyi/admin-ui';
import {
    useHeaderBadges,
    useSavedPanel,
    WizardProvider,
    type SaveReport,
    type WizardRuntime,
} from '@hryvinskyi/admin-setup-wizard';
import {
    contractSlice,
    createRuntime,
    fakeNetwork,
    json,
    StepPage,
    TEST_ENDPOINT,
    testKit,
    type Scripted,
} from '../test/harness.tsx';
import { CONNECT_STEP, PROVIDER_STEP } from '../ui/step-ids.ts';
import { createConnectionItem } from './connection-item.ts';

afterEach(() => cleanup());

const TYPED_KEY = 'tk-Qm7vT2xLr9ZkW4dN8pYc';

const answered = (reason: string, patch: Record<string, unknown> = {}): Record<string, unknown> => ({
    successful: reason === 'ok',
    reason,
    refusal: null,
    origin: 'https://hosted.test.example',
    listed: true,
    models: reason === 'ok' ? ['hosted-small'] : [],
    word: `word:${reason}`,
    note: `note:${reason}`,
    line: `line:${reason}`,
    ...patch,
});

/** A slice as the server prints it, with the stored connection changed. */
function sliceWith(current: Record<string, unknown>): unknown {
    const slice = contractSlice();
    assert.ok(typeof slice === 'object' && slice !== null && 'current' in slice);
    const stored = slice.current;
    assert.ok(typeof stored === 'object' && stored !== null);
    return { ...slice, current: { ...stored, ...current } };
}

/** Every four characters of a text, the pieces of a key no page text may hold. */
const piecesOf = (text: string): readonly string[] =>
    Array.from({ length: text.length - 3 }, (_unused, index) => text.slice(index, index + 4));

/** The contract slice with the merchant-endpoint provider stored, holding a key bound to its stored endpoint. */
function sliceWithCompatibleKey(): unknown {
    const slice = contractSlice();
    assert.ok(typeof slice === 'object' && slice !== null && 'providers' in slice && Array.isArray(slice.providers));
    const providers: unknown[] = slice.providers.map((offer: unknown) => {
        assert.ok(typeof offer === 'object' && offer !== null && 'code' in offer && 'stored' in offer);
        const stored = offer.stored;
        assert.ok(typeof stored === 'object' && stored !== null);
        return offer.code === 'test_compatible'
            ? { ...offer, stored: { ...stored, credentialSet: true, usable: true, refusal: null } }
            : offer;
    });
    return { ...slice, providers, current: { ...sliceCurrent(slice), provider: { code: 'test_compatible', label: 'Test Compatible' } } };
}

function sliceCurrent(slice: object): object {
    assert.ok('current' in slice && typeof slice.current === 'object' && slice.current !== null);
    return slice.current;
}

const held = (): string => screen.getByTestId('held').textContent ?? '';

/** Starts typing a new key over the stored one and types it. */
function typeKey(key: string): void {
    fireEvent.click(screen.getByRole('button', { name: /kit\.secret\.replace/ }));
    const input = document.getElementById('llm-wizard-key');
    assert.ok(input instanceof HTMLInputElement);
    fireEvent.input(input, { target: { value: key } });
}

describe('the provider step', () => {
    it('offers the providers the server sent, and holds Continue until one is picked', () => {
        const runtime = createRuntime(fakeNetwork(), sliceWith({ provider: null, decisionProvider: null }));
        render(<StepPage runtime={runtime} step={PROVIDER_STEP} />);

        assert.ok(screen.getByText('Test Hosted'));
        assert.ok(screen.getByText('Any service that speaks the test protocol.'));
        assert.match(held(), /llm\.wizard\.issue\.pick_provider/);

        fireEvent.click(screen.getByRole('radio', { name: /Test Compatible/ }));

        assert.equal(held(), '');
    });
});

describe('the connect step', () => {
    it('says a key is saved without showing any of it, and lets a stored connection that works through', () => {
        render(<StepPage runtime={createRuntime()} step={CONNECT_STEP} />);

        assert.ok(screen.getByText(/llm\.wizard\.connect\.key\.saved/));
        assert.ok(screen.getByText('Create a key in the test console.'));
        assert.equal(document.getElementById('llm-wizard-endpoint'), null);
        assert.equal(held(), '');
        assert.ok(screen.getByText('llm.wizard.status.stored.word'));
    });

    it('tests a typed key through the item\'s endpoint and shows the server\'s words as they are', async () => {
        const network = fakeNetwork(async () => json(200, answered('ok')));
        render(<StepPage runtime={createRuntime(network)} step={CONNECT_STEP} />);

        typeKey(TYPED_KEY);
        assert.match(held(), /test_connection/);
        fireEvent.click(screen.getByRole('button', { name: 'llm.wizard.connect.test.start' }));

        await waitFor(() => assert.ok(screen.getByText('word:ok')));
        assert.ok(screen.getByText('note:ok'));
        assert.ok(screen.getByText('line:ok'));
        assert.equal(held(), '');
        assert.equal(network.sent.length, 1);
        assert.ok(network.sent[0]?.url.startsWith(TEST_ENDPOINT));
        assert.deepEqual(network.sent[0]?.body, { provider: 'test_hosted', credential: TYPED_KEY });
    });

    it('marks a refused key with the server\'s note and keeps Continue held', async () => {
        render(<StepPage runtime={createRuntime(fakeNetwork(async () => json(200, answered('unauthorized'))))}
            step={CONNECT_STEP} />);

        typeKey(TYPED_KEY);
        fireEvent.click(screen.getByRole('button', { name: 'llm.wizard.connect.test.start' }));

        await waitFor(() => assert.ok(screen.getAllByText('note:unauthorized').length > 0));
        assert.match(held(), /test_connection/);
    });

    it('asks for the key again when a typed address may not take the stored one', async () => {
        const network = fakeNetwork(async () => json(200, answered('credential_required', {
            successful: false,
            refusal: 'origin_mismatch',
        })));
        const slice = sliceWithCompatibleKey();
        render(<StepPage runtime={createRuntime(network, slice)} step={CONNECT_STEP} />);
        const endpoint = document.getElementById('llm-wizard-endpoint');
        assert.ok(endpoint instanceof HTMLInputElement);

        fireEvent.input(endpoint, { target: { value: 'https://other.test.example/v1' } });
        fireEvent.click(screen.getByRole('button', { name: 'llm.wizard.connect.test.start' }));

        await waitFor(() => assert.ok(screen.getByText('llm.wizard.connect.key.again')));
        assert.deepEqual(network.sent[0]?.body, { provider: 'test_compatible', endpoint: 'https://other.test.example/v1' });
        assert.match(held(), /test_connection/);
    });

    it('drops the answer of a test whose fields changed, and shows the newer test\'s', async () => {
        const gate: { release?: () => void } = {};
        const first: Scripted = () => new Promise((resolve) => {
            gate.release = () => resolve(json(200, answered('ok', { word: 'first' })));
        });
        const network = fakeNetwork(first, async () => json(200, answered('unauthorized', { word: 'second' })));
        render(<StepPage runtime={createRuntime(network)} step={CONNECT_STEP} />);

        typeKey(TYPED_KEY);
        fireEvent.click(screen.getByRole('button', { name: 'llm.wizard.connect.test.start' }));
        await waitFor(() => assert.equal(network.sent.length, 1));
        const input = document.getElementById('llm-wizard-key');
        assert.ok(input instanceof HTMLInputElement);
        fireEvent.input(input, { target: { value: `${TYPED_KEY}X` } });
        fireEvent.click(screen.getByRole('button', { name: 'llm.wizard.connect.test.start' }));
        await waitFor(() => assert.ok(screen.getByText('second')));

        assert.equal(network.sent[0]?.signal?.aborted, true);
        gate.release?.();
        await new Promise((resolve) => setTimeout(resolve, 10));

        assert.equal(screen.queryByText('first'), null);
        assert.ok(screen.getByText('second'));
    });

    it('shows no piece of a typed key anywhere on the page', () => {
        render(<StepPage runtime={createRuntime()} step={CONNECT_STEP} />);

        typeKey(TYPED_KEY);

        const page = document.body.innerHTML;
        for (const piece of piecesOf(TYPED_KEY)) {
            assert.equal(page.includes(piece), false, piece);
        }
    });
});

describe('the connection item', () => {
    function draftWithKey(runtime: WizardRuntime) {
        const item = createConnectionItem(runtime.translator);
        const slice = contractSlice();
        assert.ok(typeof slice === 'object' && slice !== null && !Array.isArray(slice));
        const cell = item.read(Object.fromEntries(Object.entries(slice)), '$');
        const edited = item.edit(cell, { type: 'typeKey', key: TYPED_KEY });
        assert.ok(edited.ok);
        return { item, cell: edited.value };
    }

    it('lists a typed key in the review as a fact, never by any of its characters', () => {
        const { item, cell } = draftWithKey(createRuntime());

        const rows = item.reviewRows(cell);
        const text = JSON.stringify(rows);

        assert.deepEqual(rows.map((row) => [row.key, row.current, row.next]), [
            ['credential', 'llm.wizard.value.key_stored', 'llm.wizard.value.key_replaced'],
            ['decisionProvider', 'Test Decider', 'Test Hosted'],
            ['enabled', 'llm.wizard.value.off', 'llm.wizard.value.on'],
        ]);
        for (const piece of piecesOf(TYPED_KEY)) {
            assert.equal(text.includes(piece), false, piece);
        }
    });

    it('saves through its save endpoint and rebases onto the slice it answers', async () => {
        const { item, cell } = draftWithKey(createRuntime());
        const posted: unknown[] = [];
        const settle = await item.send(cell, {
            post: async (endpoint, body) => {
                posted.push([endpoint, body]);
                return sliceWith({ enabled: true });
            },
        }, new AbortController().signal);

        const settled = settle(cell);

        assert.deepEqual(posted, [['save', { provider: 'test_hosted', credential: TYPED_KEY }]]);
        assert.equal(item.isPending(settled.cell), false);
        assert.deepEqual(item.reviewRows(settled.cell), []);
    });
});

describe('the header and the saved panel', () => {
    const report: SaveReport = { rows: new Map(), session: 'not_needed' };

    function Slots(): JSX.Element {
        const badges = useHeaderBadges();
        const panel = useSavedPanel(report);
        return (
            <div>
                <p data-testid="badges">{badges.map((badge) => `${badge.variant}:${badge.text}`).join('|')}</p>
                <p data-testid="title">{panel.title ?? ''}</p>
                <p data-testid="links">
                    {panel.links.flatMap((list) => list.items.map((link) => `${link.title}>${link.action}>${link.href}`)).join('|')}
                </p>
            </div>
        );
    }

    function renderSlots(runtime: WizardRuntime): void {
        render(
            <KitProvider kit={testKit()}>
                <WizardProvider runtime={runtime}><Slots /></WizardProvider>
            </KitProvider>,
        );
    }

    it('says connected, and offers trying the first feature and the Usage page once saved', () => {
        renderSlots(createRuntime());

        assert.equal(screen.getByTestId('badges').textContent, 'on:llm.wizard.badge.connected');
        assert.equal(screen.getByTestId('title').textContent, 'llm.wizard.saved.title');
        assert.equal(screen.getByTestId('links').textContent, [
            'llm.wizard.saved.try.title>Open the test page>https://admin.test/admin/test/try/index/key/0a1b2c/',
            'llm.wizard.saved.usage.title>llm.wizard.saved.usage.action>'
                + 'https://admin.test/admin/hryvinskyi_llm/usage/index/key/0a1b2c/',
        ].join('|'));
    });

    it('says not connected when the stored provider cannot be called, and leaves the panel to the frame', () => {
        renderSlots(createRuntime(fakeNetwork(), sliceWith({ provider: { code: 'test_compatible', label: 'Test Compatible' } })));

        assert.equal(screen.getByTestId('badges').textContent, 'off:llm.wizard.badge.not_connected');
        assert.equal(screen.getByTestId('title').textContent, '');
        assert.equal(screen.getByTestId('links').textContent, '');
    });
});
