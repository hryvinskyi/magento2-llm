/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

/**
 * The connection's wording: the phrase keys the steps, the review rows, the issues and the status panel read, all
 * translated by the server and sent with the wizard's page (this module's wizard contribution lists each key).
 *
 * Texts that come from the server already worded — a provider's name and description, a test's word, note and line —
 * are shown as they arrive and never assembled here.
 */
import type { RequestErrorKind, Translator } from '@hryvinskyi/admin-setup-wizard';
import type { ChangeField, ChangeValue, ConnectionChange } from '../domain/review.ts';
import type { ConnectionIssue } from '../domain/rules.ts';
import { perMillion } from './money-text.ts';

/** The label of each review row. */
const CHANGE_LABELS = {
    provider: 'llm.wizard.review.provider',
    endpoint: 'llm.wizard.review.endpoint',
    credential: 'llm.wizard.review.credential',
    model: 'llm.wizard.review.model',
    strongModel: 'llm.wizard.review.strong_model',
    prices: 'llm.wizard.review.prices',
    decisionProvider: 'llm.wizard.review.decision_provider',
    enabled: 'llm.wizard.review.enabled',
} as const satisfies Record<ChangeField, string>;

type ValueOf<K extends ChangeValue['kind']> = Extract<ChangeValue, { readonly kind: K }>;

/** How each kind of value reads; a key reads as a fact, never as text. */
const VALUE_WORDS: { readonly [K in ChangeValue['kind']]: (t: Translator, value: ValueOf<K>) => string } = {
    text: (_t, value) => value.text,
    notSet: (t) => t.t('llm.wizard.value.not_set'),
    keyStored: (t) => t.t('llm.wizard.value.key_stored'),
    keySet: (t) => t.t('llm.wizard.value.key_set'),
    keyReplaced: (t) => t.t('llm.wizard.value.key_replaced'),
    defaultModel: (t) => t.t('llm.wizard.value.default_model'),
    on: (t) => t.t('llm.wizard.value.on'),
    off: (t) => t.t('llm.wizard.value.off'),
    price: (t, value) => t.t('llm.wizard.prices.entered', perMillion(value.price.inNano), perMillion(value.price.outNano)),
    removed: (t) => t.t('llm.wizard.value.removed'),
};

function wordValue<K extends ChangeValue['kind']>(t: Translator, value: ValueOf<K>): string {
    const word: (t: Translator, value: ValueOf<K>) => string = VALUE_WORDS[value.kind];

    return word(t, value);
}

/** A review row's three texts. */
export interface WordedChange {
    readonly label: string;
    readonly current: string;
    readonly next: string;
}

export function wordChange(t: Translator, change: ConnectionChange): WordedChange {
    return {
        label: t.t(CHANGE_LABELS[change.field], change.subject),
        current: wordValue(t, change.current),
        next: wordValue(t, change.next),
    };
}

/** What each issue tells the person. */
export const ISSUE_PHRASES = {
    pick_provider: 'llm.wizard.issue.pick_provider',
    test_connection: 'llm.wizard.issue.test_connection',
    enter_model: 'llm.wizard.issue.enter_model',
    model_format: 'llm.wizard.issue.model_format',
    same_models: 'llm.wizard.issue.same_models',
    price_invalid: 'llm.wizard.issue.price_invalid',
} as const satisfies Record<ConnectionIssue, string>;

/** What the status panel says when the test request to the store itself failed, by how it failed. */
export const FAILURE_NOTES = {
    network: 'llm.wizard.status.failed.network',
    timeout: 'llm.wizard.status.failed.timeout',
    rejected: 'llm.wizard.status.failed.rejected',
    forbidden: 'llm.wizard.status.failed.forbidden',
    expired: 'llm.wizard.status.failed.expired',
    server: 'llm.wizard.status.failed.server',
} as const satisfies Record<RequestErrorKind, string>;

const isFailureKind = (raw: string): raw is RequestErrorKind => Object.hasOwn(FAILURE_NOTES, raw);

/** The note of a failed test request; a kind this page does not know reads as the server's failure. */
export const failureNote = (t: Translator, failure: string): string =>
    t.t(FAILURE_NOTES[isFailureKind(failure) ? failure : 'server']);
