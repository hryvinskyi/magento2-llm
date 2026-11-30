/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

/**
 * The features' wording: their review rows, the tiers, the triggers and why a tier cannot be chosen. A feature's
 * own words — its name, its description, its places — come translated from the server and are never assembled here.
 */
import type { Translator } from '@hryvinskyi/admin-setup-wizard';
import type {
    FeatureChange,
    FeatureChangeField,
    FeatureChangeValue,
    FeatureTrigger,
    FeatureView,
    Tier,
    TierLock,
} from '../domain/features.ts';

export const TIER_PHRASES = {
    default: 'llm.wizard.features.tier.default',
    stronger: 'llm.wizard.features.tier.stronger',
} as const satisfies Record<Tier, string>;

export const TRIGGER_PHRASES = {
    button: 'llm.wizard.features.trigger.button',
    background: 'llm.wizard.features.trigger.background',
} as const satisfies Record<FeatureTrigger, string>;

/** What the tier select says when it cannot be used; the off state says nothing more than the switch does. */
export const TIER_LOCK_HELP: { readonly [L in TierLock]: (t: Translator, pinnedTo: string) => string | null } = {
    pinned: (t, pinnedTo) => t.t('llm.wizard.features.tier.pinned', pinnedTo),
    off: () => null,
    no_stronger: (t) => t.t('llm.wizard.features.tier.no_stronger'),
};

const CHANGE_LABELS: { readonly [F in FeatureChangeField]: (t: Translator, feature: FeatureView) => string } = {
    switch: (_t, feature) => feature.label,
    tier: (t, feature) => t.t('llm.wizard.review.feature_tier', feature.label),
    limit: (t, feature) => t.t('llm.wizard.review.feature_limit', feature.label),
};

type ValueOf<K extends FeatureChangeValue['kind']> = Extract<FeatureChangeValue, { readonly kind: K }>;

const VALUE_WORDS: { readonly [K in FeatureChangeValue['kind']]: (t: Translator, value: ValueOf<K>) => string } = {
    on: (t) => t.t('llm.wizard.value.on'),
    off: (t) => t.t('llm.wizard.value.off'),
    tier: (t, value) => t.t(TIER_PHRASES[value.tier]),
    limit: (t, value) => t.t('llm.wizard.value.per_day', t.n(value.limit)),
    noLimit: (t) => t.t('llm.wizard.value.no_limit'),
};

function wordValue<K extends FeatureChangeValue['kind']>(t: Translator, value: ValueOf<K>): string {
    const word: (t: Translator, value: ValueOf<K>) => string = VALUE_WORDS[value.kind];

    return word(t, value);
}

export function wordFeatureChange(
    t: Translator,
    change: FeatureChange,
): { readonly label: string; readonly current: string; readonly next: string } {
    return {
        label: CHANGE_LABELS[change.field](t, change.feature),
        current: wordValue(t, change.current),
        next: wordValue(t, change.next),
    };
}
