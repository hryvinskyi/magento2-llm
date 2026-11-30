/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

/**
 * The strip under the heading: the one reason the server says needs attention now, worded with what happens next and
 * a link to where it is changed — the budget used up (paused until it starts again, or going on as Setup allows), a
 * key the provider refuses, 80 % of the budget used with the day it runs out at this pace. A module switched off says
 * so in a plain note. The links lead into the setup wizard and are left out for a user who may not open it.
 */
import type { JSX } from 'preact';
import type { WizardLinks } from '../domain/page-config.ts';
import type { Attention, Summary } from '../domain/summary.ts';
import { LinkStrip } from './parts.tsx';
import { useUsage, type Usage } from './usage-context.tsx';

type StripView = (summary: Summary, usage: Usage) => JSX.Element | null;

const link = (wizard: WizardLinks | null, step: keyof WizardLinks, label: string) =>
    (wizard === null ? undefined : { href: wizard[step], label });

const POLICY_TEXTS = {
    pause: (summary: Summary, { words, format }: Usage) =>
        words.t('usage.attention.budget_used_up.pause', format.day(summary.budget.resetsAt)),
    warn: (_summary: Summary, { words }: Usage) => words.t('usage.attention.budget_used_up.warn'),
} as const;

const STRIPS = {
    budget_used_up: (summary, usage) => (
        <LinkStrip
            tone="error"
            link={link(usage.config.wizard, 'limits', usage.words.t('usage.attention.budget_used_up.action'))}
        >
            {POLICY_TEXTS[summary.budget.policy](summary, usage)}
        </LinkStrip>
    ),
    key_refused: (summary, { config, words, format }) => (
        <LinkStrip tone="error" link={link(config.wizard, 'connect', words.t('usage.attention.key_refused.action'))}>
            {words.t(
                'usage.attention.key_refused',
                summary.connection.refusedSince === null ? '' : format.moment(summary.connection.refusedSince),
            )}
        </LinkStrip>
    ),
    budget_80: (summary, { config, words, format }) => {
        const share = format.percent(summary.budget.shareUsed ?? 0);
        const runsOut = summary.budget.runsOutOn;

        return (
            <LinkStrip tone="warning" link={link(config.wizard, 'limits', words.t('usage.attention.budget_80.action'))}>
                {runsOut === null
                    ? words.t('usage.attention.budget_80.no_date', share)
                    : words.t('usage.attention.budget_80', share, format.day(runsOut))}
            </LinkStrip>
        );
    },
    none: () => null,
} as const satisfies Record<Attention, StripView>;

export function AttentionStrip({ summary }: { readonly summary: Summary }): JSX.Element {
    const usage = useUsage();

    return (
        <>
            {summary.connection.enabled ? null : (
                <LinkStrip tone="info" link={link(usage.config.wizard, 'setup', usage.words.t('usage.tab.setup'))}>
                    {usage.words.t('usage.off.text')}
                </LinkStrip>
            )}
            {STRIPS[summary.attention](summary, usage)}
        </>
    );
}
