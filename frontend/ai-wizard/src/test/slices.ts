/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

/**
 * Connection slices for the domain's tests, built as values (the parsers have their own tests): `test_hosted`, a
 * provider with its own endpoint and a stored key that works, and `test_compatible`, one whose endpoint the merchant
 * sets, with an endpoint stored and no key.
 *
 * Catalogues: `test_hosted` prices `hosted-small` (recommended) at $1 / $5 and `hosted-large` (alias
 * `hosted-large-20261101`) at $3 / $15 per million tokens as of 2026-11-14, and lists `hosted-preview` without a
 * price; `test_compatible` has no catalogue and a stored manual price of `compatible-small` at $0.2 / $0.8.
 */
import type { CatalogueModel, ProviderCatalogue } from '../domain/catalogue.ts';
import type { FeatureEntry, FeatureSetting, FeaturesSlice, FeatureView } from '../domain/features.ts';
import {
    isProviderCode,
    type ConnectionSlice,
    type ProviderCode,
    type ProviderOffer,
    type StoredStanding,
} from '../domain/slice.ts';
import type { TestReason, TestReport } from '../domain/test-state.ts';

function providerCode(raw: string): ProviderCode {
    if (!isProviderCode(raw)) {
        throw new Error(`${raw} is not a provider code`);
    }
    return raw;
}

export const HOSTED = providerCode('test_hosted');
export const COMPATIBLE = providerCode('test_compatible');

const standing = (patch: Partial<StoredStanding> = {}): StoredStanding => ({
    endpoint: '',
    credentialSet: false,
    credentialLocked: false,
    endpointLocked: false,
    usable: false,
    refusal: 'no_credential',
    ...patch,
});

export function hostedOffer(stored: Partial<StoredStanding> = {}): ProviderOffer {
    return {
        code: HOSTED,
        label: 'Test Hosted',
        description: 'A hosted test service.',
        icon: 'cloud',
        keyHint: 'tk-',
        consoleHint: 'Create a key in the test console.',
        requiresEndpoint: false,
        requiresCredential: true,
        defaultEndpoint: 'https://hosted.test.example',
        lists: true,
        stored: standing({ credentialSet: true, usable: true, refusal: null, ...stored }),
    };
}

export function compatibleOffer(stored: Partial<StoredStanding> = {}): ProviderOffer {
    return {
        code: COMPATIBLE,
        label: 'Test Compatible',
        description: '',
        icon: 'cloud',
        keyHint: '',
        consoleHint: '',
        requiresEndpoint: true,
        requiresCredential: true,
        defaultEndpoint: '',
        lists: true,
        stored: standing({ endpoint: 'https://models.test.example/v1', ...stored }),
    };
}

const model = (id: string, patch: Partial<CatalogueModel> = {}): CatalogueModel => ({
    id,
    aliases: [],
    description: '',
    contextTokens: 200_000,
    price: null,
    recommended: false,
    ...patch,
});

export const HOSTED_CATALOGUE: ProviderCatalogue = {
    provider: HOSTED,
    models: [
        model('hosted-small', { recommended: true, price: { inNano: 1000n, outNano: 5000n } }),
        model('hosted-large', { aliases: ['hosted-large-20261101'], price: { inNano: 3000n, outNano: 15000n } }),
        model('hosted-preview'),
    ],
    pricesAsOf: '2026-11-14',
    manualPrices: [],
};

export const COMPATIBLE_CATALOGUE: ProviderCatalogue = {
    provider: COMPATIBLE,
    models: [],
    pricesAsOf: '',
    manualPrices: [{ model: 'compatible-small', price: { inNano: 200n, outNano: 800n }, inText: '0.2', outText: '0.8' }],
};

export interface SliceOptions {
    readonly hosted?: Partial<StoredStanding>;
    readonly compatible?: Partial<StoredStanding>;
    readonly stored?: ProviderCode | null;
    readonly decision?: string | null;
    readonly enabled?: boolean;
}

export function slice(options: SliceOptions = {}): ConnectionSlice {
    const offers = [hostedOffer(options.hosted), compatibleOffer(options.compatible)];
    const stored = options.stored === undefined ? HOSTED : options.stored;
    const label = (code: string): string => offers.find((offer) => offer.code === code)?.label ?? code;
    const decision = options.decision ?? null;

    return {
        offers,
        current: {
            provider: stored === null ? null : { code: stored, label: label(stored) },
            endpoint: '',
            model: 'hosted-small',
            strongModel: '',
            decisionProvider: decision === null ? null : { code: decision, label: label(decision) },
            enabled: options.enabled ?? true,
        },
        catalogues: [HOSTED_CATALOGUE, COMPATIBLE_CATALOGUE],
        links: { usage: 'https://admin.test/usage/', tryIt: null },
    };
}

/** A test answer for a reason, worded as its code. */
export function report(reason: TestReason, patch: Partial<TestReport> = {}): TestReport {
    return {
        successful: reason === 'ok',
        reason,
        refusal: null,
        origin: 'https://hosted.test.example',
        listed: true,
        models: reason === 'ok' ? ['hosted-small', 'hosted-large'] : [],
        word: `word:${reason}`,
        note: `note:${reason}`,
        line: `line:${reason}`,
        ...patch,
    };
}

/** A feature as its module presents it, run from a button unless told otherwise. */
export function featureView(key: string, patch: Partial<FeatureView> = {}): FeatureView {
    return {
        key,
        label: `Label of ${key}`,
        moduleLabel: 'Test Module',
        icon: 'edit_note',
        description: `What ${key} does.`,
        places: [],
        trigger: 'button',
        typicalInputTokens: 350,
        typicalOutputTokens: 60,
        sampleInput: '{"name": "<b>_test</b>"}',
        resultNote: '',
        disclosure: `What ${key} sends.`,
        ...patch,
    };
}

/** A feature with its stored setting: off on the default tier with the default daily limit, unless told otherwise. */
export function featureEntry(
    key: string,
    stored: Partial<FeatureSetting> = {},
    view: Partial<FeatureView> = {},
): FeatureEntry {
    return {
        feature: featureView(key, view),
        stored: { enabled: false, tier: 'default', dailyLimit: 200, pinnedTo: null, ...stored },
    };
}

/** Two features: `suggest`, run from a button and on; `digest`, run on a schedule, off and without a limit. */
export function featuresSlice(...entries: readonly FeatureEntry[]): FeaturesSlice {
    return {
        features: entries.length > 0
            ? entries
            : [
                featureEntry('suggest', { enabled: true }),
                featureEntry('digest', { dailyLimit: 0 }, { trigger: 'background', typicalInputTokens: 900 }),
            ],
    };
}
