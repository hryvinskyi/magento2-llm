/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

/**
 * The features draft: every registered feature as its module presents it, its stored setting, and what the person
 * chose for it — on or off, the tier, the daily limit as typed.
 *
 * - The wizard never sets "no limit": a daily limit is a whole number from 1 to 1 000 000. A feature stored without a
 *   limit keeps it while its field stays empty; a feature stored with one cannot be emptied.
 * - A feature the configuration page pinned to a provider asks that provider's model, so its tier cannot be chosen
 *   here; nor can it while the feature is off, or while there is no stronger model to choose.
 * - A save sends every feature with a change, its limit only when the limit changed; the server keeps a pinned
 *   provider and the stored limit otherwise.
 *
 * Every edit answers the new draft, or a refusal code that changes nothing.
 */

export type FeatureTrigger = 'button' | 'background';
export type Tier = 'default' | 'stronger';

/** The provider the configuration page pinned a feature to. */
export interface ProviderPin {
    readonly code: string;
    readonly label: string;
}

/** A feature as its module presents it; every text translated by the server. */
export interface FeatureView {
    readonly key: string;
    readonly label: string;
    readonly moduleLabel: string;
    /** The name of a glyph. */
    readonly icon: string;
    readonly description: string;
    readonly places: readonly string[];
    readonly trigger: FeatureTrigger;
    /** About how many tokens one request sends and one answer uses; 0 when not known. */
    readonly typicalInputTokens: number;
    readonly typicalOutputTokens: number;
    /** An example of what one request sends, as text; empty for none. */
    readonly sampleInput: string;
    readonly resultNote: string;
    /** What leaves the shop when the feature runs. */
    readonly disclosure: string;
}

export interface FeatureSetting {
    readonly enabled: boolean;
    readonly tier: Tier;
    /** Attempts per UTC day that apply now; 0 for no limit. */
    readonly dailyLimit: number;
    readonly pinnedTo: ProviderPin | null;
}

export interface FeatureEntry {
    readonly feature: FeatureView;
    readonly stored: FeatureSetting;
}

export interface FeaturesSlice {
    readonly features: readonly FeatureEntry[];
}

/** What the person chose for one feature. */
export interface FeatureChoice {
    readonly enabled: boolean;
    readonly tier: Tier;
    /** The daily limit as typed. */
    readonly limitText: string;
}

export interface FeaturesDraft {
    readonly slice: FeaturesSlice;
    /** By feature key, one per feature of the slice. */
    readonly choices: ReadonlyMap<string, FeatureChoice>;
}

export type FeatureEdit =
    | { readonly type: 'switchFeature'; readonly key: string; readonly enabled: boolean }
    | { readonly type: 'chooseTier'; readonly key: string; readonly tier: Tier }
    | { readonly type: 'typeLimit'; readonly key: string; readonly text: string };

export type FeatureEditResult =
    | { readonly ok: true; readonly value: FeaturesDraft }
    | { readonly ok: false; readonly error: 'unknown_feature' };

/** The highest daily limit the settings take. */
export const MAX_DAILY_LIMIT = 1_000_000;

const LIMIT = /^\d{1,7}$/;

export type LimitReading =
    | { readonly ok: true; readonly value: number | null }
    | { readonly ok: false; readonly error: 'daily_limit' };

/** A daily limit as typed: empty for none typed, a whole number from 1 to MAX_DAILY_LIMIT, nothing else. */
export function parseLimit(text: string): LimitReading {
    const trimmed = text.trim();
    if (trimmed === '') {
        return { ok: true, value: null };
    }
    const value = LIMIT.test(trimmed) ? Number(trimmed) : 0;

    return value >= 1 && value <= MAX_DAILY_LIMIT ? { ok: true, value } : { ok: false, error: 'daily_limit' };
}

const storedChoice = (stored: FeatureSetting): FeatureChoice => ({
    enabled: stored.enabled,
    tier: stored.tier,
    limitText: stored.dailyLimit > 0 ? String(stored.dailyLimit) : '',
});

export function startFeatures(slice: FeaturesSlice): FeaturesDraft {
    return {
        slice,
        choices: new Map(slice.features.map((entry) => [entry.feature.key, storedChoice(entry.stored)])),
    };
}

/** What a feature's choice stands at: the person's, else the stored one. */
export function choiceOf(draft: FeaturesDraft, entry: FeatureEntry): FeatureChoice {
    return draft.choices.get(entry.feature.key) ?? storedChoice(entry.stored);
}

/** The daily limit a save sets; null when it keeps the stored one (unchanged, or not readable — an issue then). */
export function limitToSend(entry: FeatureEntry, choice: FeatureChoice): number | null {
    const reading = parseLimit(choice.limitText);

    return reading.ok && reading.value !== null && reading.value !== entry.stored.dailyLimit ? reading.value : null;
}

/** Whether a daily limit as typed holds the save back: not a limit, or emptied over a stored limit. */
export function limitProblem(entry: FeatureEntry, choice: FeatureChoice): boolean {
    const reading = parseLimit(choice.limitText);

    return !reading.ok || (reading.value === null && entry.stored.dailyLimit > 0);
}

/** Whether one feature's choice differs from what is stored. */
export function featureChanged(entry: FeatureEntry, choice: FeatureChoice): boolean {
    return choice.enabled !== entry.stored.enabled || choice.tier !== entry.stored.tier
        || limitToSend(entry, choice) !== null;
}

export function featuresPending(draft: FeaturesDraft): boolean {
    return draft.slice.features.some((entry) => featureChanged(entry, choiceOf(draft, entry)));
}

/** Why a feature's tier cannot be chosen now; null when it can. */
export type TierLock = 'pinned' | 'off' | 'no_stronger';

export function tierLock(entry: FeatureEntry, choice: FeatureChoice, hasStronger: boolean): TierLock | null {
    if (entry.stored.pinnedTo !== null) {
        return 'pinned';
    }
    if (!choice.enabled) {
        return 'off';
    }

    return hasStronger ? null : 'no_stronger';
}

const entryOf = (draft: FeaturesDraft, key: string): FeatureEntry | null =>
    draft.slice.features.find((entry) => entry.feature.key === key) ?? null;

function withChoice(
    draft: FeaturesDraft,
    key: string,
    change: (choice: FeatureChoice) => FeatureChoice,
): FeatureEditResult {
    const entry = entryOf(draft, key);
    if (entry === null) {
        return { ok: false, error: 'unknown_feature' };
    }

    return { ok: true, value: { ...draft, choices: new Map([...draft.choices, [key, change(choiceOf(draft, entry))]]) } };
}

type EditOf<T extends FeatureEdit['type']> = Extract<FeatureEdit, { readonly type: T }>;

const EDITS: { readonly [T in FeatureEdit['type']]: (draft: FeaturesDraft, edit: EditOf<T>) => FeatureEditResult } = {
    switchFeature: (draft, edit) => withChoice(draft, edit.key, (choice) => ({ ...choice, enabled: edit.enabled })),
    chooseTier: (draft, edit) => withChoice(draft, edit.key, (choice) => ({ ...choice, tier: edit.tier })),
    typeLimit: (draft, edit) => withChoice(draft, edit.key, (choice) => ({ ...choice, limitText: edit.text })),
};

export function applyFeatureEdit<T extends FeatureEdit['type']>(
    draft: FeaturesDraft,
    edit: EditOf<T>,
): FeatureEditResult {
    const handle: (draft: FeaturesDraft, edit: EditOf<T>) => FeatureEditResult = EDITS[edit.type];

    return handle(draft, edit);
}

/** One feature as a save sends it. */
export interface FeatureRequest {
    readonly key: string;
    readonly enabled: boolean;
    readonly tier: Tier;
    /** Null keeps the stored limit. */
    readonly dailyLimit: number | null;
}

export interface FeaturesSaveRequest {
    readonly features: readonly FeatureRequest[];
}

/** What a save sends: every feature with a change. */
export function featuresSaveRequest(draft: FeaturesDraft): FeaturesSaveRequest {
    return {
        features: draft.slice.features
            .filter((entry) => featureChanged(entry, choiceOf(draft, entry)))
            .map((entry) => {
                const choice = choiceOf(draft, entry);

                return {
                    key: entry.feature.key,
                    enabled: choice.enabled,
                    tier: choice.tier,
                    dailyLimit: limitToSend(entry, choice),
                };
            }),
    };
}

/**
 * The draft once the server stored what `sent` held and answered `slice`: a feature whose choice is still the one
 * sent starts from the new stored setting; one changed since keeps its change.
 */
export function rebaseFeatures(current: FeaturesDraft, sent: FeaturesDraft, slice: FeaturesSlice): FeaturesDraft {
    const choices = new Map<string, FeatureChoice>();
    for (const entry of slice.features) {
        const key = entry.feature.key;
        const now = current.choices.get(key);
        const then = sent.choices.get(key);
        const unchanged = now === undefined || (then !== undefined && now.enabled === then.enabled
            && now.tier === then.tier && now.limitText === then.limitText);
        choices.set(key, unchanged || now === undefined ? storedChoice(entry.stored) : now);
    }

    return { slice, choices };
}

/** The draft without any change. */
export const discardFeatures = (draft: FeaturesDraft): FeaturesDraft => startFeatures(draft.slice);

/** What a review row of the features is about. */
export type FeatureChangeField = 'switch' | 'tier' | 'limit';

export type FeatureChangeValue =
    | { readonly kind: 'on' }
    | { readonly kind: 'off' }
    | { readonly kind: 'tier'; readonly tier: Tier }
    | { readonly kind: 'limit'; readonly limit: number }
    | { readonly kind: 'noLimit' };

export interface FeatureChange {
    readonly field: FeatureChangeField;
    readonly feature: FeatureView;
    readonly current: FeatureChangeValue;
    readonly next: FeatureChangeValue;
}

const switchValue = (enabled: boolean): FeatureChangeValue => (enabled ? { kind: 'on' } : { kind: 'off' });
const limitValue = (limit: number): FeatureChangeValue => (limit > 0 ? { kind: 'limit', limit } : { kind: 'noLimit' });

/** Every change a save makes, feature by feature: the switch, the tier, the limit. */
export function featureChanges(draft: FeaturesDraft): readonly FeatureChange[] {
    const changes: FeatureChange[] = [];
    for (const entry of draft.slice.features) {
        const choice = choiceOf(draft, entry);
        const feature = entry.feature;
        if (choice.enabled !== entry.stored.enabled) {
            changes.push({ field: 'switch', feature, current: switchValue(entry.stored.enabled), next: switchValue(choice.enabled) });
        }
        if (choice.tier !== entry.stored.tier) {
            changes.push({
                field: 'tier',
                feature,
                current: { kind: 'tier', tier: entry.stored.tier },
                next: { kind: 'tier', tier: choice.tier },
            });
        }
        const limit = limitToSend(entry, choice);
        if (limit !== null) {
            changes.push({ field: 'limit', feature, current: limitValue(entry.stored.dailyLimit), next: limitValue(limit) });
        }
    }

    return changes;
}

/** The key of a feature change's review row. */
export const featureChangeKey = (change: FeatureChange): string => `${change.field}:${change.feature.key}`;

const RESETS: { readonly [F in FeatureChangeField]: (choice: FeatureChoice, stored: FeatureSetting) => FeatureChoice } = {
    switch: (choice, stored) => ({ ...choice, enabled: stored.enabled }),
    tier: (choice, stored) => ({ ...choice, tier: stored.tier }),
    limit: (choice, stored) => ({ ...choice, limitText: storedChoice(stored).limitText }),
};

const isChangeField = (raw: string): raw is FeatureChangeField => Object.hasOwn(RESETS, raw);

/** The draft without the change a review row names; an unknown row changes nothing. */
export function discardFeatureChange(draft: FeaturesDraft, row: string): FeaturesDraft {
    const colon = row.indexOf(':');
    const field = row.slice(0, colon);
    const entry = colon === -1 ? null : entryOf(draft, row.slice(colon + 1));
    if (entry === null || !isChangeField(field)) {
        return draft;
    }
    const choice = RESETS[field](choiceOf(draft, entry), entry.stored);

    return { ...draft, choices: new Map([...draft.choices, [entry.feature.key, choice]]) };
}

/** The features whose daily limit as typed holds the save back. */
export function limitIssues(draft: FeaturesDraft): readonly FeatureView[] {
    return draft.slice.features.filter((entry) => limitProblem(entry, choiceOf(draft, entry))).map((entry) => entry.feature);
}

/** How many features are on, as chosen. */
export const featuresOn = (draft: FeaturesDraft): number =>
    draft.slice.features.filter((entry) => choiceOf(draft, entry).enabled).length;
