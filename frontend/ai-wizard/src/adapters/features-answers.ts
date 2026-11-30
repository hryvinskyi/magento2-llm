/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

/**
 * The parser of the features item's slice, in the page's state and as its save endpoint's answer. Everything arrives
 * as `unknown`; a field of the wrong shape stops the parse with a contract error naming its path.
 */
import { at, bool, branded, filledText, items, optional, record, text } from '@hryvinskyi/admin-setup-wizard';
import type {
    FeatureEntry,
    FeatureSetting,
    FeaturesSlice,
    FeatureTrigger,
    FeatureView,
    ProviderPin,
    Tier,
} from '../domain/features.ts';
import { wholeNumber } from './numbers.ts';

const TRIGGERS: ReadonlySet<string> = new Set(['button', 'background'] satisfies FeatureTrigger[]);
const TIERS: ReadonlySet<string> = new Set(['default', 'stronger'] satisfies Tier[]);

const isTrigger = (raw: string): raw is FeatureTrigger => TRIGGERS.has(raw);
const isTier = (raw: string): raw is Tier => TIERS.has(raw);

function pin(value: unknown, path: string): ProviderPin {
    const fields = record(value, path);

    return { code: filledText(fields['code'], at(path, 'code')), label: filledText(fields['label'], at(path, 'label')) };
}

function setting(value: unknown, path: string): FeatureSetting {
    const fields = record(value, path);

    return {
        enabled: bool(fields['enabled'], at(path, 'enabled')),
        tier: branded(isTier, fields['tier'], at(path, 'tier'), 'a tier'),
        dailyLimit: wholeNumber(fields['dailyLimit'], at(path, 'dailyLimit')),
        pinnedTo: optional(fields, 'pinnedTo', path, pin) ?? null,
    };
}

function feature(value: unknown, path: string): FeatureView {
    const fields = record(value, path);

    return {
        key: filledText(fields['key'], at(path, 'key')),
        label: filledText(fields['label'], at(path, 'label')),
        moduleLabel: filledText(fields['moduleLabel'], at(path, 'moduleLabel')),
        icon: filledText(fields['icon'], at(path, 'icon')),
        description: text(fields['description'], at(path, 'description')),
        places: items(fields['places'], at(path, 'places'), filledText),
        trigger: branded(isTrigger, fields['trigger'], at(path, 'trigger'), 'a trigger'),
        typicalInputTokens: wholeNumber(fields['typicalInputTokens'], at(path, 'typicalInputTokens')),
        typicalOutputTokens: wholeNumber(fields['typicalOutputTokens'], at(path, 'typicalOutputTokens')),
        sampleInput: text(fields['sampleInput'], at(path, 'sampleInput')),
        resultNote: text(fields['resultNote'], at(path, 'resultNote')),
        disclosure: filledText(fields['disclosure'], at(path, 'disclosure')),
    };
}

function entry(value: unknown, path: string): FeatureEntry {
    return { feature: feature(value, path), stored: setting(record(value, path)['setting'], at(path, 'setting')) };
}

/** The features item's slice. */
export function parseFeaturesSlice(value: unknown, path: string): FeaturesSlice {
    return { features: items(record(value, path)['features'], at(path, 'features'), entry) };
}
