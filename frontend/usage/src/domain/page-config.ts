/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

/**
 * The page part of the island's document: what the page needs before it loads any figure.
 *
 * - `endpoints`: the four addresses the page calls, already signed for the session;
 * - `canSwitchFeatures`: whether the signed-in user may switch features on and off (else the table shows states);
 * - `wizard`: where the page leads into the setup wizard, or `null` for a user who may not open it;
 * - `phrases`: every fixed word of the page, translated, by key.
 */
import { boolOf, field, filledTextOf, nullable, objectAt, textOf, type Fields } from './contract.ts';

export interface Endpoints {
    readonly summary: string;
    readonly calls: string;
    readonly call: string;
    readonly feature: string;
}

export interface WizardLinks {
    readonly setup: string;
    readonly connect: string;
    readonly models: string;
    readonly limits: string;
}

export interface PageConfig {
    readonly endpoints: Endpoints;
    readonly canSwitchFeatures: boolean;
    readonly wizard: WizardLinks | null;
    readonly phrases: ReadonlyMap<string, string>;
}

function endpointsOf(value: unknown, path: string): Endpoints {
    const fields = objectAt(value, path);

    return {
        summary: field(fields, 'summary', path, filledTextOf),
        calls: field(fields, 'calls', path, filledTextOf),
        call: field(fields, 'call', path, filledTextOf),
        feature: field(fields, 'feature', path, filledTextOf),
    };
}

function wizardOf(value: unknown, path: string): WizardLinks {
    const fields = objectAt(value, path);

    return {
        setup: field(fields, 'setup', path, filledTextOf),
        connect: field(fields, 'connect', path, filledTextOf),
        models: field(fields, 'models', path, filledTextOf),
        limits: field(fields, 'limits', path, filledTextOf),
    };
}

function phrasesOf(value: unknown, path: string): ReadonlyMap<string, string> {
    const fields: Fields = objectAt(value, path);

    return new Map(Object.keys(fields).map((key) => [key, field(fields, key, path, textOf)]));
}

export function parsePageConfig(value: unknown, path = '$.page'): PageConfig {
    const fields = objectAt(value, path);

    return {
        endpoints: field(fields, 'endpoints', path, endpointsOf),
        canSwitchFeatures: field(fields, 'canSwitchFeatures', path, boolOf),
        wizard: nullable(fields, 'wizard', path, wizardOf),
        phrases: field(fields, 'phrases', path, phrasesOf),
    };
}
