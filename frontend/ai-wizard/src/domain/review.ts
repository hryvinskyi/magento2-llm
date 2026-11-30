/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

/**
 * The changes saving the connection makes, as the review lists them, before they are worded.
 *
 * A key appears only as a fact — set, not set, set and stored encrypted, replaced — never as text: no value here can
 * carry a character of a key, typed or stored. The decision provider and the module's switch change only because the
 * connection is saved, so they are listed only while it is pending, and taking one of them back takes the whole
 * connection back.
 *
 * Each model whose manual prices a save changes has a row of its own, keyed by the model id: the prices entered, or
 * that the stored ones are removed.
 */
import { discardDraft, type ConnectionDraft } from './draft.ts';
import type { TokenPrice } from './money.ts';
import { parseManualPrice, storedManualPrice } from './prices.ts';
import { chosenOffer, isPending, pricesToSend, typedKey } from './rules.ts';
import { catalogueFor } from './slice.ts';

export type ChangeField =
    | 'provider'
    | 'endpoint'
    | 'credential'
    | 'model'
    | 'strongModel'
    | 'prices'
    | 'decisionProvider'
    | 'enabled';

export type ChangeValue =
    | { readonly kind: 'text'; readonly text: string }
    | { readonly kind: 'notSet' }
    /** A key is stored now. */
    | { readonly kind: 'keyStored' }
    /** A key will be stored where none is. */
    | { readonly kind: 'keySet' }
    /** The stored key will be replaced. */
    | { readonly kind: 'keyReplaced' }
    /** A model left to the provider's default. */
    | { readonly kind: 'defaultModel' }
    | { readonly kind: 'on' }
    | { readonly kind: 'off' }
    /** Prices the merchant entered. */
    | { readonly kind: 'price'; readonly price: TokenPrice }
    /** Stored prices taken away. */
    | { readonly kind: 'removed' };

export interface ConnectionChange {
    readonly field: ChangeField;
    /** What the row is about within its field (the model of a price row); empty for a field of one row. */
    readonly subject: string;
    readonly current: ChangeValue;
    readonly next: ChangeValue;
}

const textOr = (text: string | null | undefined, empty: ChangeValue): ChangeValue =>
    (text === null || text === undefined || text === '' ? empty : { kind: 'text', text });

const NOT_SET: ChangeValue = { kind: 'notSet' };

/** The key of a change's review row: its field, and its subject when the field has a row per subject. */
export const changeKey = (change: ConnectionChange): string =>
    (change.subject === '' ? change.field : `${change.field}:${change.subject}`);

/** One row of each price change a save makes. */
function priceChanges(draft: ConnectionDraft): readonly ConnectionChange[] {
    const catalogue = catalogueFor(draft.slice, draft.provider);

    return [...pricesToSend(draft)].map(([model, text]): ConnectionChange => {
        const stored = storedManualPrice(catalogue, model);
        const reading = parseManualPrice(text);
        const next: ChangeValue = reading.ok && reading.value !== null
            ? { kind: 'price', price: reading.value }
            : { kind: 'removed' };

        return {
            field: 'prices',
            subject: model,
            current: stored === null ? NOT_SET : { kind: 'price', price: stored },
            next,
        };
    });
}
const DEFAULT_MODEL: ChangeValue = { kind: 'defaultModel' };

/** Every change saving the draft makes, in the order the review lists them. */
export function connectionChanges(draft: ConnectionDraft): readonly ConnectionChange[] {
    const offer = chosenOffer(draft);
    if (offer === null || !isPending(draft)) {
        return [];
    }
    const stored = draft.slice.current;
    const changes: ConnectionChange[] = [];
    if (offer.code !== stored.provider?.code) {
        changes.push({
            field: 'provider',
            subject: '',
            current: textOr(stored.provider?.label, NOT_SET),
            next: textOr(offer.label, NOT_SET),
        });
    }
    const endpoint = draft.endpoint.trim();
    if (offer.requiresEndpoint && !offer.stored.endpointLocked && endpoint !== offer.stored.endpoint) {
        changes.push({
            field: 'endpoint',
            subject: '',
            current: textOr(offer.stored.endpoint, NOT_SET),
            next: textOr(endpoint, NOT_SET),
        });
    }
    if (typedKey(draft) !== null && !offer.stored.credentialLocked) {
        changes.push({
            field: 'credential',
            subject: '',
            current: offer.stored.credentialSet ? { kind: 'keyStored' } : NOT_SET,
            next: offer.stored.credentialSet ? { kind: 'keyReplaced' } : { kind: 'keySet' },
        });
    }
    if (draft.models !== null) {
        const sameProvider = offer.code === stored.provider?.code;
        changes.push({
            field: 'model',
            subject: '',
            current: sameProvider ? textOr(stored.model, DEFAULT_MODEL) : NOT_SET,
            next: textOr(draft.models.model, DEFAULT_MODEL),
        });
        changes.push({
            field: 'strongModel',
            subject: '',
            current: sameProvider ? textOr(stored.strongModel, NOT_SET) : NOT_SET,
            next: textOr(draft.models.strongModel, NOT_SET),
        });
    }
    changes.push(...priceChanges(draft));
    if (stored.decisionProvider !== null && stored.decisionProvider.code !== offer.code) {
        changes.push({
            field: 'decisionProvider',
            subject: '',
            current: textOr(stored.decisionProvider.label, NOT_SET),
            next: textOr(offer.label, NOT_SET),
        });
    }
    if (!stored.enabled) {
        changes.push({ field: 'enabled', subject: '', current: { kind: 'off' }, next: { kind: 'on' } });
    }

    return changes;
}

/** The draft without the prices typed for one model. */
function withoutPrices(draft: ConnectionDraft, model: string): ConnectionDraft {
    const prices = new Map(draft.prices);
    prices.delete(model);

    return { ...draft, prices };
}

/** What taking one change back leaves: each field its own, the consequences of saving the whole draft. */
const DISCARDS: {
    readonly [F in ChangeField]: (draft: ConnectionDraft, subject: string) => ConnectionDraft;
} = {
    provider: discardDraft,
    decisionProvider: discardDraft,
    enabled: discardDraft,
    endpoint: (draft) => ({
        ...draft,
        endpoint: chosenOffer(draft)?.stored.endpoint ?? '',
        revision: draft.revision + 1,
        test: { kind: 'idle' },
    }),
    credential: (draft) => ({ ...draft, key: null, revision: draft.revision + 1, test: { kind: 'idle' } }),
    model: (draft) => ({ ...draft, models: null }),
    strongModel: (draft) => ({ ...draft, models: null }),
    prices: withoutPrices,
};

const FIELDS: ReadonlySet<string> = new Set(Object.keys(DISCARDS));

export const isChangeField = (raw: string): raw is ChangeField => FIELDS.has(raw);

/** The draft without the change a review row names; an unknown row changes nothing. */
export function discardChange(draft: ConnectionDraft, row: string): ConnectionDraft {
    const colon = row.indexOf(':');
    const field = colon === -1 ? row : row.slice(0, colon);
    const subject = colon === -1 ? '' : row.slice(colon + 1);

    return isChangeField(field) ? DISCARDS[field](draft, subject) : draft;
}
