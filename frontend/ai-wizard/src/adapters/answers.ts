/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

/**
 * The parsers of what the server sends about the connection: the item's slice (in the page's state and as the save
 * endpoint's answer) and the test endpoint's answer. Everything arrives as `unknown`; a field of the wrong shape stops
 * the parse with a contract error naming its path, so a half-read answer never reaches the steps.
 */
import {
    at,
    bool,
    branded,
    filledText,
    items,
    optional,
    record,
    text,
    type Fields,
} from '@hryvinskyi/admin-setup-wizard';
import type { CatalogueModel, ProviderCatalogue, StoredManualPrice } from '../domain/catalogue.ts';
import type { TokenPrice } from '../domain/money.ts';
import { wholeNumber } from './numbers.ts';
import {
    isProviderCode,
    type ConnectionLinks,
    type ConnectionSlice,
    type NamedProvider,
    type ProviderOffer,
    type StoredConnection,
    type StoredStanding,
    type TryLink,
} from '../domain/slice.ts';
import { isTestReason, type TestReport } from '../domain/test-state.ts';

const nullableText = (fields: Fields, key: string, path: string): string | null =>
    optional(fields, key, path, text) ?? null;

function standing(value: unknown, path: string): StoredStanding {
    const fields = record(value, path);

    return {
        endpoint: text(fields['endpoint'], at(path, 'endpoint')),
        credentialSet: bool(fields['credentialSet'], at(path, 'credentialSet')),
        credentialLocked: bool(fields['credentialLocked'], at(path, 'credentialLocked')),
        endpointLocked: bool(fields['endpointLocked'], at(path, 'endpointLocked')),
        usable: bool(fields['usable'], at(path, 'usable')),
        refusal: nullableText(fields, 'refusal', path),
    };
}

function offer(value: unknown, path: string): ProviderOffer {
    const fields = record(value, path);

    return {
        code: branded(isProviderCode, fields['code'], at(path, 'code'), 'a provider code'),
        label: filledText(fields['label'], at(path, 'label')),
        description: text(fields['description'], at(path, 'description')),
        icon: filledText(fields['icon'], at(path, 'icon')),
        keyHint: text(fields['keyHint'], at(path, 'keyHint')),
        consoleHint: text(fields['consoleHint'], at(path, 'consoleHint')),
        requiresEndpoint: bool(fields['requiresEndpoint'], at(path, 'requiresEndpoint')),
        requiresCredential: bool(fields['requiresCredential'], at(path, 'requiresCredential')),
        defaultEndpoint: text(fields['defaultEndpoint'], at(path, 'defaultEndpoint')),
        lists: bool(fields['lists'], at(path, 'lists')),
        stored: standing(fields['stored'], at(path, 'stored')),
    };
}

function named(value: unknown, path: string): NamedProvider {
    const fields = record(value, path);

    return { code: filledText(fields['code'], at(path, 'code')), label: filledText(fields['label'], at(path, 'label')) };
}

function current(value: unknown, path: string): StoredConnection {
    const fields = record(value, path);

    return {
        provider: optional(fields, 'provider', path, named) ?? null,
        endpoint: text(fields['endpoint'], at(path, 'endpoint')),
        model: text(fields['model'], at(path, 'model')),
        strongModel: text(fields['strongModel'], at(path, 'strongModel')),
        decisionProvider: optional(fields, 'decisionProvider', path, named) ?? null,
        enabled: bool(fields['enabled'], at(path, 'enabled')),
    };
}

function tryLink(value: unknown, path: string): TryLink {
    const fields = record(value, path);

    return {
        feature: filledText(fields['feature'], at(path, 'feature')),
        label: filledText(fields['label'], at(path, 'label')),
        url: filledText(fields['url'], at(path, 'url')),
    };
}

function links(value: unknown, path: string): ConnectionLinks {
    const fields = record(value, path);

    return {
        usage: filledText(fields['usage'], at(path, 'usage')),
        tryIt: optional(fields, 'tryIt', path, tryLink) ?? null,
    };
}

/** A price in whole billionths of a US dollar per token; the decimal texts beside them are for fields. */
function tokenPrice(fields: Fields, path: string): TokenPrice {
    return {
        inNano: BigInt(wholeNumber(fields['inNano'], at(path, 'inNano'))),
        outNano: BigInt(wholeNumber(fields['outNano'], at(path, 'outNano'))),
    };
}

function price(value: unknown, path: string): TokenPrice {
    return tokenPrice(record(value, path), path);
}

function catalogueModel(value: unknown, path: string): CatalogueModel {
    const fields = record(value, path);

    return {
        id: filledText(fields['id'], at(path, 'id')),
        aliases: items(fields['aliases'], at(path, 'aliases'), filledText),
        description: text(fields['description'], at(path, 'description')),
        contextTokens: wholeNumber(fields['contextTokens'], at(path, 'contextTokens')),
        price: optional(fields, 'price', path, price) ?? null,
        recommended: bool(fields['recommended'], at(path, 'recommended')),
    };
}

function manualPrice(value: unknown, path: string): StoredManualPrice {
    const fields = record(value, path);

    return {
        model: filledText(fields['model'], at(path, 'model')),
        price: tokenPrice(fields, path),
        inText: filledText(fields['in'], at(path, 'in')),
        outText: filledText(fields['out'], at(path, 'out')),
    };
}

function catalogue(value: unknown, path: string): ProviderCatalogue {
    const fields = record(value, path);

    return {
        provider: filledText(fields['provider'], at(path, 'provider')),
        models: items(fields['models'], at(path, 'models'), catalogueModel),
        pricesAsOf: text(fields['pricesAsOf'], at(path, 'pricesAsOf')),
        manualPrices: items(fields['manualPrices'], at(path, 'manualPrices'), manualPrice),
    };
}

/** The connection item's slice. */
export function parseSlice(value: unknown, path: string): ConnectionSlice {
    const fields = record(value, path);

    return {
        offers: items(fields['providers'], at(path, 'providers'), offer),
        current: current(fields['current'], at(path, 'current')),
        catalogues: items(fields['catalogues'], at(path, 'catalogues'), catalogue),
        links: links(fields['links'], at(path, 'links')),
    };
}

/** The test endpoint's answer. */
export function parseTestReport(value: unknown, path: string): TestReport {
    const fields = record(value, path);

    return {
        successful: bool(fields['successful'], at(path, 'successful')),
        reason: branded(isTestReason, fields['reason'], at(path, 'reason'), 'a test reason'),
        refusal: nullableText(fields, 'refusal', path),
        origin: text(fields['origin'], at(path, 'origin')),
        listed: bool(fields['listed'], at(path, 'listed')),
        models: items(fields['models'], at(path, 'models'), filledText),
        word: filledText(fields['word'], at(path, 'word')),
        note: filledText(fields['note'], at(path, 'note')),
        line: filledText(fields['line'], at(path, 'line')),
    };
}
