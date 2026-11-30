/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

/**
 * Where the connection stands, in a word the page words: for the status in the top card, and for the badge in the
 * page's header, which also says when the budget has paused every feature.
 *
 * Each is chosen by one ordered list of small rules, the first that holds wins: no provider chosen means not set up,
 * whatever else is true; a module switched off says so before a refused key; a refused key before an incomplete
 * connection.
 */
import type { Summary } from './summary.ts';

export type Standing = 'not_connected' | 'off' | 'key_refused' | 'not_usable' | 'connected';

export type HeaderBadge = Standing | 'budget_paused';

interface Rule<T> {
    readonly holds: (summary: Summary) => boolean;
    readonly is: T;
}

const STANDING_RULES: readonly Rule<Standing>[] = [
    { holds: (summary) => summary.connection.provider === null, is: 'not_connected' },
    { holds: (summary) => !summary.connection.enabled, is: 'off' },
    { holds: (summary) => summary.connection.refusedSince !== null, is: 'key_refused' },
    { holds: (summary) => !summary.connection.usable, is: 'not_usable' },
];

/** Whether the budget is used up and its policy pauses every feature until it starts again. */
export const budgetPaused = (summary: Summary): boolean =>
    summary.attention === 'budget_used_up' && summary.budget.policy === 'pause';

function firstHolding<T>(rules: readonly Rule<T>[], summary: Summary, otherwise: T): T {
    return rules.find((rule) => rule.holds(summary))?.is ?? otherwise;
}

export const standingOf = (summary: Summary): Standing => firstHolding(STANDING_RULES, summary, 'connected');

const BADGE_RULES: readonly Rule<HeaderBadge>[] = [
    ...STANDING_RULES,
    { holds: budgetPaused, is: 'budget_paused' },
];

export const headerBadgeOf = (summary: Summary): HeaderBadge => firstHolding(BADGE_RULES, summary, 'connected');

/** Whether the page has a connection to show figures for: a writing provider is chosen. */
export const isSetUp = (summary: Summary): boolean => summary.connection.provider !== null;
