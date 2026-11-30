/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

/**
 * The connection draft: what the person has chosen and typed over the stored connection, and where the test stands.
 *
 * - Picking another provider starts its connection afresh: its stored endpoint, no key typed, no model chosen, no
 *   test.
 * - Any change of what a test would send — the provider, the endpoint, the key — raises the revision and drops the
 *   test, so an answer that comes back for fields that have changed since is refused (`stale_test`).
 * - A test whose answer will never come (its step was left, a newer test replaced it) is abandoned: a test still
 *   running for that revision goes back to idle, so the step can test again.
 * - A key typed lives in the draft only until it is saved; nothing here ever exposes it but the save and test
 *   requests (`rules.ts`).
 * - A test that lists models the catalogue knows chooses the default model, when none is chosen yet and the store
 *   holds none for the provider: the recommended one the key lists, else the first catalogue model it lists.
 * - Prices typed for a model live in the draft until they are saved with the connection; picking another provider
 *   drops them.
 *
 * Every edit answers the new draft, or a refusal code that changes nothing.
 */
import { defaultChoice } from './catalogue.ts';
import type { PriceText } from './prices.ts';
import { catalogueFor, offerFor, type ConnectionSlice, type ProviderCode, type ProviderOffer } from './slice.ts';
import { settledTest, type TestOutcome, type TestState } from './test-state.ts';

/** The models the person chose; empty asks for the provider's default. */
export interface ModelChoice {
    readonly model: string;
    readonly strongModel: string;
}

export interface ConnectionDraft {
    /** The stored connection and the providers offered. */
    readonly slice: ConnectionSlice;
    /** The provider chosen; null while none is. */
    readonly provider: ProviderCode | null;
    /** The endpoint as typed, for a provider whose endpoint the merchant sets. */
    readonly endpoint: string;
    /** The key typed over the stored one; null while none is (`''` once a replacement is started). */
    readonly key: string | null;
    /** The models chosen; null while the stored ones stay. */
    readonly models: ModelChoice | null;
    /** Prices typed in this session, by model id. */
    readonly prices: ReadonlyMap<string, PriceText>;
    /** Raised by every change of what a test would send. */
    readonly revision: number;
    readonly test: TestState;
}

export type ConnectionEdit =
    | { readonly type: 'pickProvider'; readonly provider: string }
    | { readonly type: 'typeEndpoint'; readonly endpoint: string }
    | { readonly type: 'typeKey'; readonly key: string }
    | { readonly type: 'keepKey' }
    | { readonly type: 'chooseModels'; readonly models: ModelChoice }
    | { readonly type: 'typePrices'; readonly model: string; readonly prices: PriceText }
    | { readonly type: 'testStarted'; readonly revision: number }
    | { readonly type: 'tested'; readonly revision: number; readonly outcome: TestOutcome }
    | { readonly type: 'testAbandoned'; readonly revision: number };

/** Why an edit was refused. */
export type EditRefusal =
    | 'unknown_provider'
    | 'no_provider'
    | 'endpoint_not_taken'
    | 'endpoint_locked'
    | 'credential_locked'
    | 'stale_test';

export type EditResult =
    | { readonly ok: true; readonly value: ConnectionDraft }
    | { readonly ok: false; readonly error: EditRefusal };

const applied = (value: ConnectionDraft): EditResult => ({ ok: true, value });
const refusedWith = (error: EditRefusal): EditResult => ({ ok: false, error });

const NO_PRICES: ReadonlyMap<string, PriceText> = new Map();

/** The draft a slice starts: the stored writing provider when the wizard offers it, nothing typed. */
export function startDraft(slice: ConnectionSlice, revision = 0): ConnectionDraft {
    const offer = offerFor(slice, slice.current.provider?.code ?? null);

    return {
        slice,
        provider: offer?.code ?? null,
        endpoint: offer?.stored.endpoint ?? '',
        key: null,
        models: null,
        prices: NO_PRICES,
        revision,
        test: { kind: 'idle' },
    };
}

/**
 * The models a passing listing chooses: the default choice, when nothing is chosen and the store holds no model of
 * the provider; otherwise the draft's own.
 */
function listedChoice(draft: ConnectionDraft, offer: ProviderOffer, test: TestState): ModelChoice | null {
    const stored = draft.slice.current;
    const storedModel = stored.provider?.code === offer.code ? stored.model : '';
    if (test.kind !== 'connected' || !test.report.listed || draft.models !== null || storedModel !== '') {
        return draft.models;
    }
    const choice = defaultChoice(test.report.models, catalogueFor(draft.slice, offer.code));

    return choice === null ? null : { model: choice, strongModel: '' };
}

/** The draft with what a test would send changed: a new revision, no test. */
const retested = (draft: ConnectionDraft, change: Partial<ConnectionDraft>): ConnectionDraft => ({
    ...draft,
    ...change,
    revision: draft.revision + 1,
    test: { kind: 'idle' },
});

type EditOf<T extends ConnectionEdit['type']> = Extract<ConnectionEdit, { readonly type: T }>;

const EDITS: { readonly [T in ConnectionEdit['type']]: (draft: ConnectionDraft, edit: EditOf<T>) => EditResult } = {
    pickProvider: (draft, edit) => {
        const offer = offerFor(draft.slice, edit.provider);
        if (offer === null) {
            return refusedWith('unknown_provider');
        }
        if (offer.code === draft.provider) {
            return applied(draft);
        }

        return applied(retested(draft, {
            provider: offer.code,
            endpoint: offer.stored.endpoint,
            key: null,
            models: null,
            prices: NO_PRICES,
        }));
    },
    typeEndpoint: (draft, edit) => {
        const offer = offerFor(draft.slice, draft.provider);
        if (offer === null) {
            return refusedWith('no_provider');
        }
        if (!offer.requiresEndpoint) {
            return refusedWith('endpoint_not_taken');
        }
        if (offer.stored.endpointLocked) {
            return refusedWith('endpoint_locked');
        }

        return applied(retested(draft, { endpoint: edit.endpoint }));
    },
    typeKey: (draft, edit) => {
        const offer = offerFor(draft.slice, draft.provider);
        if (offer === null) {
            return refusedWith('no_provider');
        }
        if (offer.stored.credentialLocked) {
            return refusedWith('credential_locked');
        }

        return applied(retested(draft, { key: edit.key }));
    },
    keepKey: (draft) => (draft.key === null ? applied(draft) : applied(retested(draft, { key: null }))),
    chooseModels: (draft, edit) => (draft.provider === null
        ? refusedWith('no_provider')
        : applied({ ...draft, models: edit.models })),
    typePrices: (draft, edit) => (draft.provider === null
        ? refusedWith('no_provider')
        : applied({ ...draft, prices: new Map([...draft.prices, [edit.model, edit.prices]]) })),
    testStarted: (draft, edit) => (edit.revision !== draft.revision
        ? refusedWith('stale_test')
        : applied({ ...draft, test: { kind: 'testing', revision: edit.revision } })),
    tested: (draft, edit) => {
        const offer = offerFor(draft.slice, draft.provider);
        if (offer === null || draft.test.kind !== 'testing' || draft.test.revision !== edit.revision
            || edit.revision !== draft.revision) {
            return refusedWith('stale_test');
        }

        const test = settledTest(edit.outcome, edit.revision, offer.requiresEndpoint);

        return applied({ ...draft, test, models: listedChoice(draft, offer, test) });
    },
    testAbandoned: (draft, edit) => (draft.test.kind === 'testing' && draft.test.revision === edit.revision
        ? applied({ ...draft, test: { kind: 'idle' } })
        : refusedWith('stale_test')),
};

/** Applies one edit. */
export function applyEdit<T extends ConnectionEdit['type']>(draft: ConnectionDraft, edit: EditOf<T>): EditResult {
    const handle: (draft: ConnectionDraft, edit: EditOf<T>) => EditResult = EDITS[edit.type];

    return handle(draft, edit);
}

/** The draft without any change: the stored connection again, under a new revision so no test still running lands. */
export function discardDraft(draft: ConnectionDraft): ConnectionDraft {
    return startDraft(draft.slice, draft.revision + 1);
}

const sameModels = (one: ModelChoice | null, other: ModelChoice | null): boolean =>
    one === other || (one !== null && other !== null && one.model === other.model
        && one.strongModel === other.strongModel);

/**
 * The draft once the server stored what `sent` held and answered `slice`: what it stored is no longer pending, every
 * change made since `sent` stays, and the test stands as it was.
 */
export function rebaseDraft(current: ConnectionDraft, sent: ConnectionDraft, slice: ConnectionSlice): ConnectionDraft {
    const stored = offerFor(slice, current.provider);

    return {
        ...current,
        slice,
        endpoint: current.endpoint === sent.endpoint && stored !== null ? stored.stored.endpoint : current.endpoint,
        key: current.key === sent.key ? null : current.key,
        models: sameModels(current.models, sent.models) ? null : current.models,
        prices: current.prices === sent.prices ? NO_PRICES : current.prices,
    };
}
