/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

/**
 * The connection as the store holds it, the providers the wizard offers and each one's catalogue and manual prices:
 * what the server sends as the item's slice, once parsed. Every text in it comes translated from the server.
 *
 * Of a key the slice knows only whether one is set: no type here can hold a character of a stored key.
 */
import { NO_CATALOGUE, type ProviderCatalogue } from './catalogue.ts';

declare const providerCode: unique symbol;

/** A provider code as the server declared it. */
export type ProviderCode = string & { readonly [providerCode]: true };

/** What a provider grammar allows: a lower-case letter, then up to 31 lower-case letters, digits or underscores. */
const PROVIDER_CODE_PATTERN = /^[a-z][a-z0-9_]{0,31}$/;

export const isProviderCode = (raw: string): raw is ProviderCode => PROVIDER_CODE_PATTERN.test(raw);

/** Where a provider's stored settings stand. */
export interface StoredStanding {
    /** The endpoint setting; empty for the provider's default. Not a secret. */
    readonly endpoint: string;
    readonly credentialSet: boolean;
    /** The deployment configuration fixes the key: it cannot be typed here. */
    readonly credentialLocked: boolean;
    /** The deployment configuration fixes the endpoint. */
    readonly endpointLocked: boolean;
    /** A call can be built with the stored settings. */
    readonly usable: boolean;
    /** Why a call cannot be built (the server's code); null when one can. */
    readonly refusal: string | null;
}

/** A provider the wizard offers. */
export interface ProviderOffer {
    readonly code: ProviderCode;
    readonly label: string;
    readonly description: string;
    /** The name of a glyph. */
    readonly icon: string;
    /** A placeholder for the key, such as its usual prefix; never a real key. Empty for none. */
    readonly keyHint: string;
    /** Where a key is made; empty for none. */
    readonly consoleHint: string;
    /** The merchant sets the endpoint: the step asks for it. */
    readonly requiresEndpoint: boolean;
    readonly requiresCredential: boolean;
    readonly defaultEndpoint: string;
    /** The provider's protocol lists the models a key can use. */
    readonly lists: boolean;
    readonly stored: StoredStanding;
}

/** A stored provider with its name; a code no module declares any more is named by its code. */
export interface NamedProvider {
    readonly code: string;
    readonly label: string;
}

export interface StoredConnection {
    /** The default writing provider; null when none is chosen. */
    readonly provider: NamedProvider | null;
    /** The writing provider's endpoint setting, model and stronger model; empty for its defaults. */
    readonly endpoint: string;
    readonly model: string;
    readonly strongModel: string;
    /** The default decision provider, when it is another one than the writing provider. */
    readonly decisionProvider: NamedProvider | null;
    /** Whether the module sends anything at all. */
    readonly enabled: boolean;
}

/** A feature's place to try it, as its module declared it. */
export interface TryLink {
    readonly feature: string;
    readonly label: string;
    readonly url: string;
}

export interface ConnectionLinks {
    readonly usage: string;
    readonly tryIt: TryLink | null;
}

export interface ConnectionSlice {
    readonly offers: readonly ProviderOffer[];
    readonly current: StoredConnection;
    /** One per provider offered. */
    readonly catalogues: readonly ProviderCatalogue[];
    readonly links: ConnectionLinks;
}

/** A provider's catalogue and manual prices; an empty one when the server sent none for it. */
export function catalogueFor(slice: ConnectionSlice, code: string | null): ProviderCatalogue {
    return slice.catalogues.find((catalogue) => catalogue.provider === code) ?? NO_CATALOGUE;
}

/** The offer of a provider code; null when the wizard does not offer it. */
export function offerFor(slice: ConnectionSlice, code: string | null): ProviderOffer | null {
    return code === null ? null : slice.offers.find((offer) => offer.code === code) ?? null;
}

/** Whether the stored writing provider can be called: what the header says as "connected". */
export function isConnected(slice: ConnectionSlice): boolean {
    return offerFor(slice, slice.current.provider?.code ?? null)?.stored.usable === true;
}
