/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

/**
 * The connection's rules, as the browser mirrors them for the person: what is pending, what holds Continue back,
 * which fields the connect step shows, when a test can be sent, and what the test and the save send. The server
 * checks every value again and stays the authority; its own rule for a key is only "not empty".
 *
 * - The provider step holds Continue until a provider is picked.
 * - The connect step holds Continue until the connection passes: a test answered `connected`, or `listedNone` for a
 *   provider whose endpoint the merchant sets (the models step then asks for the id). An unchanged stored connection
 *   that can be called passes too, unless a test of it just failed.
 * - A key shorter than KEY_HINT_LENGTH is not tested for a provider whose endpoint is the provider's own (its keys
 *   are long); a merchant's endpoint may take any token.
 * - The models step holds Continue while a model id is needed and missing (a provider whose endpoint the merchant
 *   sets has no default model), while a model id is not one (the server's MODEL_PATTERN, mirrored), while the
 *   stronger model is the default one, and while prices typed for a chosen model do not read as prices.
 * - Prices are sent for the default and the stronger model alone, and only when they change what the store holds;
 *   a model the catalogue prices never sends any.
 */
import type { ConnectionDraft, ModelChoice } from './draft.ts';
import {
    cataloguePrices,
    effectivePrice,
    parseManualPrice,
    samePrice,
    storedManualPrice,
    type EffectivePrice,
    type PriceRefusal,
    type PriceText,
} from './prices.ts';
import { catalogueFor, offerFor, type ProviderOffer } from './slice.ts';
import { needsLook } from './test-state.ts';

/** The fewest characters a key of a provider with its own endpoint is expected to have. */
export const KEY_HINT_LENGTH = 16;

/** What a model id may be: the server's MODEL_PATTERN. */
export const MODEL_PATTERN = /^[A-Za-z0-9._:/-]{1,128}$/;

/** What holds a step's Continue back. */
export type ConnectionIssue =
    | 'pick_provider'
    | 'test_connection'
    | 'enter_model'
    | 'model_format'
    | 'same_models'
    | 'price_invalid';

/** What a test sends: the provider, and an endpoint and a key only when typed. */
export interface TestRequest {
    readonly provider: string;
    readonly endpoint?: string;
    readonly credential?: string;
}

/** What a save sends: the provider, and each field the draft sets. */
export interface SaveRequest {
    readonly provider: string;
    readonly endpoint?: string;
    readonly credential?: string;
    readonly model?: string;
    readonly strongModel?: string;
    /** By model id; both prices empty take a stored price away. */
    readonly prices?: Readonly<Record<string, PriceText>>;
}

/** The offer of the chosen provider; null while none is chosen. */
export const chosenOffer = (draft: ConnectionDraft): ProviderOffer | null => offerFor(draft.slice, draft.provider);

/** The key typed, when it holds anything. */
export function typedKey(draft: ConnectionDraft): string | null {
    return draft.key !== null && draft.key.trim() !== '' ? draft.key : null;
}

/** Whether the step shows the endpoint field: the merchant sets the provider's endpoint. */
export const takesEndpoint = (offer: ProviderOffer): boolean => offer.requiresEndpoint;

/** Whether the typed endpoint differs from the stored one, for a provider whose endpoint the merchant may set. */
function endpointChanged(draft: ConnectionDraft, offer: ProviderOffer): boolean {
    return offer.requiresEndpoint && !offer.stored.endpointLocked && draft.endpoint.trim() !== offer.stored.endpoint;
}

/** Whether the draft holds changes the store does not hold yet. */
export function isPending(draft: ConnectionDraft): boolean {
    const offer = chosenOffer(draft);
    if (offer === null) {
        return false;
    }

    return offer.code !== draft.slice.current.provider?.code
        || endpointChanged(draft, offer)
        || typedKey(draft) !== null
        || draft.models !== null
        || pricesToSend(draft).size > 0;
}

/** The models as they stand: the ones chosen, else the stored ones of the stored provider, else none. */
export function chosenModels(draft: ConnectionDraft): ModelChoice {
    if (draft.models !== null) {
        return draft.models;
    }
    const stored = draft.slice.current;

    return stored.provider !== null && stored.provider.code === draft.provider
        ? { model: stored.model, strongModel: stored.strongModel }
        : { model: '', strongModel: '' };
}

/** The models the last test listed for the key; null when no test this session listed any. */
export function listedModels(draft: ConnectionDraft): readonly string[] | null {
    const test = draft.test;

    return test.kind === 'connected' && test.report.listed && test.report.models.length > 0
        ? test.report.models
        : null;
}

/** The price a model is counted at, with the prices typed in this session. */
export function modelPrice(draft: ConnectionDraft, model: string): EffectivePrice {
    return effectivePrice(catalogueFor(draft.slice, draft.provider), model, draft.prices.get(model));
}

/** Whether the step offers the price fields for a model: the catalogue does not price it. */
export function takesManualPrice(draft: ConnectionDraft, model: string): boolean {
    return model !== '' && !cataloguePrices(catalogueFor(draft.slice, draft.provider), model);
}

/** What is wrong with the prices typed for a model; null when nothing is typed or they read as prices. */
export function priceProblem(draft: ConnectionDraft, model: string): PriceRefusal | null {
    const typed = draft.prices.get(model);
    if (typed === undefined || !takesManualPrice(draft, model)) {
        return null;
    }
    const reading = parseManualPrice(typed);

    return reading.ok ? null : reading.error;
}

/** The chosen models that are set, each once. */
function setModels(draft: ConnectionDraft): readonly string[] {
    const chosen = chosenModels(draft);

    return [...new Set([chosen.model.trim(), chosen.strongModel.trim()])].filter((model) => model !== '');
}

/** The prices a save sends, by model id: typed for a chosen model, readable, and different from what is stored. */
export function pricesToSend(draft: ConnectionDraft): ReadonlyMap<string, PriceText> {
    const catalogue = catalogueFor(draft.slice, draft.provider);
    const send = new Map<string, PriceText>();
    for (const model of setModels(draft)) {
        const typed = draft.prices.get(model);
        if (typed === undefined || !takesManualPrice(draft, model)) {
            continue;
        }
        const reading = parseManualPrice(typed);
        const stored = storedManualPrice(catalogue, model);
        if (reading.ok && !samePrice(stored, reading.value)) {
            send.set(model, { in: typed.in.trim(), out: typed.out.trim() });
        }
    }

    return send;
}

/** What holds the models step's Continue back, in field order. */
function modelIssues(draft: ConnectionDraft, offer: ProviderOffer): readonly ConnectionIssue[] {
    const chosen = chosenModels(draft);
    const issues: ConnectionIssue[] = [];
    if (chosen.model.trim() === '' && offer.requiresEndpoint) {
        issues.push('enter_model');
    }
    if (setModels(draft).some((model) => !MODEL_PATTERN.test(model))) {
        issues.push('model_format');
    }
    if (chosen.strongModel.trim() !== '' && chosen.strongModel.trim() === chosen.model.trim()) {
        issues.push('same_models');
    }
    if (setModels(draft).some((model) => priceProblem(draft, model) !== null)) {
        issues.push('price_invalid');
    }

    return issues;
}

/** Whether the connection passes the connect step. */
export function connectionPasses(draft: ConnectionDraft): boolean {
    const offer = chosenOffer(draft);
    if (offer === null) {
        return false;
    }
    const test = draft.test;
    if (test.kind === 'connected' || (test.kind === 'listedNone' && offer.requiresEndpoint)) {
        return true;
    }

    return !isPending(draft) && offer.stored.usable && !needsLook(test) && test.kind !== 'testing';
}

/** What holds Continue back, in step order. */
export function connectionIssues(draft: ConnectionDraft): readonly ConnectionIssue[] {
    const offer = chosenOffer(draft);
    if (offer === null) {
        return ['pick_provider', 'test_connection'];
    }

    return [...(connectionPasses(draft) ? [] : ['test_connection' as const]), ...modelIssues(draft, offer)];
}

/** Whether a typed key is too short to test for the chosen provider. */
export function keyTooShort(draft: ConnectionDraft): boolean {
    const offer = chosenOffer(draft);
    const key = typedKey(draft);

    return offer !== null && key !== null && !offer.requiresEndpoint && key.trim().length < KEY_HINT_LENGTH;
}

/** Whether the endpoint the test would go to is missing: the field is shown, may be typed, and is empty. */
function endpointMissing(draft: ConnectionDraft, offer: ProviderOffer): boolean {
    return offer.requiresEndpoint && !offer.stored.endpointLocked && draft.endpoint.trim() === '';
}

/**
 * What a test of the draft sends; null when it cannot be sent: no provider, a test running, an endpoint to type, or
 * no key to test with (none typed, none stored, and the provider needs one), or a key too short.
 */
export function testRequestOf(draft: ConnectionDraft): TestRequest | null {
    const offer = chosenOffer(draft);
    if (offer === null || draft.test.kind === 'testing' || endpointMissing(draft, offer) || keyTooShort(draft)) {
        return null;
    }
    const key = offer.stored.credentialLocked ? null : typedKey(draft);
    if (key === null && offer.requiresCredential && !offer.stored.credentialSet) {
        return null;
    }
    const sendsEndpoint = offer.requiresEndpoint && !offer.stored.endpointLocked;

    return {
        provider: offer.code,
        ...(sendsEndpoint ? { endpoint: draft.endpoint.trim() } : {}),
        ...(key === null ? {} : { credential: key }),
    };
}

/** What a save of the draft sends; null without a provider. */
export function saveRequestOf(draft: ConnectionDraft): SaveRequest | null {
    const offer = chosenOffer(draft);
    if (offer === null) {
        return null;
    }
    const key = offer.stored.credentialLocked ? null : typedKey(draft);
    const endpoint = draft.endpoint.trim();
    const sendsEndpoint = offer.requiresEndpoint && !offer.stored.endpointLocked && endpoint !== '';
    const prices = pricesToSend(draft);

    return {
        provider: offer.code,
        ...(sendsEndpoint ? { endpoint } : {}),
        ...(key === null ? {} : { credential: key }),
        ...(draft.models === null
            ? {}
            : { model: draft.models.model.trim(), strongModel: draft.models.strongModel.trim() }),
        ...(prices.size === 0 ? {} : { prices: Object.fromEntries(prices) }),
    };
}
