/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

/**
 * The top card answers three questions at a glance: is it connected, how much of the month's budget is gone, how many
 * requests failed.
 *
 * - The status: the provider and where it stands — its last request, the moment it refused the key, an incomplete
 *   connection, the module switched off.
 * - The month: spent against the budget with its bar, the day it starts again and where the month heads at this pace;
 *   or spent with no budget set; or, when the model has no price, the month's tokens — each without a bar, with a link
 *   to where it is set. Under it, where the prices come from.
 * - The facts: requests, failed ones with their share, tokens both ways, and the requests that had no price.
 *
 * The three parts sit side by side and wrap under one another when the page is narrow.
 */
import type { JSX } from 'preact';
import { Icon, ProgressBar } from '@hryvinskyi/admin-ui';
import {
    budgetViewOf,
    paceOf,
    priceNoteOf,
    type BudgetView,
    type BudgetViews,
    type PriceNote,
    type PriceNotes,
} from '../domain/budget-view.ts';
import { standingOf, type Standing } from '../domain/standing.ts';
import type { Summary } from '../domain/summary.ts';
import { timeSpanSince } from '../domain/time-span.ts';
import { LinkButton } from './parts.tsx';
import { useUsage, type Usage } from './usage-context.tsx';

interface StatusLook {
    readonly state: 'ok' | 'invalid' | 'idle' | 'attention';
    readonly icon: string;
    readonly word: string;
    readonly note: (summary: Summary, usage: Usage) => string;
}

function lastCallNote(summary: Summary, { words, format, ports }: Usage): string {
    const label = summary.connection.provider?.label ?? '';
    const last = summary.connection.lastCall;

    return last === null
        ? words.t('usage.connection.no_call', label)
        : words.t('usage.connection.last_call', label, format.ago(timeSpanSince(last.at, ports.clock.now())));
}

const STATUSES = {
    connected: { state: 'ok', icon: 'check_circle', word: 'usage.connection.connected', note: lastCallNote },
    off: { state: 'idle', icon: 'pause_circle', word: 'usage.connection.off', note: lastCallNote },
    key_refused: {
        state: 'invalid',
        icon: 'error',
        word: 'usage.connection.key_refused',
        note: (summary, { words, format }) => words.t(
            'usage.connection.refused',
            summary.connection.provider?.label ?? '',
            summary.connection.refusedSince === null ? '' : format.moment(summary.connection.refusedSince),
        ),
    },
    not_usable: {
        state: 'attention',
        icon: 'warning',
        word: 'usage.connection.not_connected',
        note: (summary, { words }) => words.t('usage.connection.not_usable', summary.connection.provider?.label ?? ''),
    },
    not_connected: {
        state: 'idle',
        icon: 'pause_circle',
        word: 'usage.connection.not_connected',
        note: () => '',
    },
} as const satisfies Record<Standing, StatusLook>;

function ConnectionStatus({ summary }: { readonly summary: Summary }): JSX.Element {
    const usage = useUsage();
    const look: StatusLook = STATUSES[standingOf(summary)];

    return (
        <div class="hui-status" data-state={look.state} style={{ flex: '1 1 250px', minWidth: 0 }}>
            <div class="hui-status__summary">
                <span class="hui-status__tile"><Icon name={look.icon} size={24} filled /></span>
                <div class="hui-status__words">
                    <span class="hui-status__word">{usage.words.t(look.word)}</span>
                    <span class="hui-status__note">{look.note(summary, usage)}</span>
                </div>
            </div>
        </div>
    );
}

const MUTED = { fontSize: '12px', lineHeight: 1.45, color: 'var(--hui-muted)' } as const;
const FIGURE = { fontSize: '28px', fontWeight: 700, lineHeight: 1.1 } as const;
const LABEL = { fontSize: '13px', color: 'var(--hui-ink-soft)' } as const;

type BudgetBlock<K extends keyof BudgetViews> = (view: BudgetView<K>, summary: Summary, usage: Usage) => JSX.Element;

const BLOCKS: { readonly [K in keyof BudgetViews]: BudgetBlock<K> } = {
    unpriced: (view, summary, { words, format, config, ports }) => (
        <>
            <span style={LABEL}>{words.t('usage.budget.tokens', format.month(summary.month, ports.clock.now()))}</span>
            <span style={FIGURE} data-role="ai-usage-figure">{format.count(view.tokens)}</span>
            <span style={MUTED}>{words.t('usage.budget.unpriced')}</span>
            {config.wizard === null ? null : (
                <span><LinkButton href={config.wizard.models} variant="link">{words.t('usage.budget.unpriced.action')}</LinkButton></span>
            )}
        </>
    ),
    unbudgeted: (view, summary, { words, format, config, ports }) => (
        <>
            <span style={LABEL}>{words.t('usage.budget.spent', format.month(summary.month, ports.clock.now()))}</span>
            <span style={FIGURE} data-role="ai-usage-figure">{format.money(view.spentNano)}</span>
            <span style={MUTED}>{words.t('usage.budget.none')}</span>
            {config.wizard === null ? null : (
                <span><LinkButton href={config.wizard.limits} variant="link">{words.t('usage.budget.none.action')}</LinkButton></span>
            )}
        </>
    ),
    budgeted: (view, summary, { words, format, ports }) => {
        const share = format.percent(view.share);
        const pace = paceOf(summary);

        return (
            <>
                <div style={{ display: 'flex', justifyContent: 'space-between', gap: '12px', flexWrap: 'wrap' }}>
                    <span style={LABEL}>{words.t('usage.budget.spent', format.month(summary.month, ports.clock.now()))}</span>
                    <span style={MUTED}>{words.t('usage.budget.of', format.money(view.budgetNano))}</span>
                </div>
                <div style={{ display: 'flex', alignItems: 'baseline', gap: '8px' }}>
                    <span style={FIGURE} data-role="ai-usage-figure">{format.money(view.spentNano)}</span>
                    <span style={{ fontSize: '13px', fontWeight: 600 }}>{share}</span>
                </div>
                <ProgressBar
                    label={words.t('usage.budget.spent', format.month(summary.month, ports.clock.now()))}
                    value={Number(view.spentNano)}
                    max={Number(view.budgetNano)}
                    tone={view.tone}
                    valueText={words.t('usage.budget.share_label', share)}
                />
                {summary.currentMonth ? (
                    <span style={MUTED}>
                        {words.t('usage.budget.resets', format.day(summary.budget.resetsAt))}
                        {pace === null ? null : ` ${words.t('usage.budget.pace', format.money(pace))}`}
                    </span>
                ) : null}
            </>
        );
    },
};

function budgetBlock<K extends keyof BudgetViews>(view: BudgetView<K>, summary: Summary, usage: Usage): JSX.Element {
    return BLOCKS[view.kind](view, summary, usage);
}

type NoteWords<K extends keyof PriceNotes> = (note: PriceNote<K>, usage: Usage) => string | null;

const PRICE_NOTES: { readonly [K in keyof PriceNotes]: NoteWords<K> } = {
    catalogue: (note, { words, format }) => words.t('usage.budget.source.catalogue', format.day(note.asOf)),
    manual: (_note, { words }) => words.t('usage.budget.source.manual'),
    none: () => null,
};

function priceNote<K extends keyof PriceNotes>(note: PriceNote<K>, usage: Usage): string | null {
    return PRICE_NOTES[note.kind](note, usage);
}

function BudgetPart({ summary }: { readonly summary: Summary }): JSX.Element {
    const usage = useUsage();
    const note = summary.budget.inactiveUnpriced ? null : priceNote(priceNoteOf(summary.budget), usage);

    return (
        <div data-role="ai-usage-budget" style={{ flex: '2 1 280px', display: 'flex', flexDirection: 'column', gap: '8px', minWidth: 0 }}>
            {budgetBlock(budgetViewOf(summary), summary, usage)}
            {note === null ? null : <span style={MUTED} data-role="ai-usage-price-note">{note}</span>}
        </div>
    );
}

function Facts({ summary }: { readonly summary: Summary }): JSX.Element {
    const { words, format } = useUsage();
    const { facts } = summary;
    const items = [
        { label: words.t('usage.facts.requests'), value: format.count(facts.calls) },
        {
            label: words.t('usage.facts.failed'),
            value: facts.calls === 0
                ? format.count(facts.failed)
                : words.t('usage.facts.failed_value', format.count(facts.failed), format.percent(facts.failedShare, 1)),
        },
        { label: words.t('usage.facts.tokens_in'), value: format.count(facts.inputTokens) },
        { label: words.t('usage.facts.tokens_out'), value: format.count(facts.outputTokens) },
        ...(facts.unpricedCalls > 0
            ? [{ label: words.t('usage.facts.unpriced'), value: format.count(facts.unpricedCalls) }]
            : []),
    ];

    return (
        <dl class="hui-facts" style={{ flex: '1 1 300px', gridTemplateColumns: 'repeat(2, minmax(0, 1fr))', minWidth: 0 }}>
            {items.map((item) => (
                <div key={item.label} class="hui-facts__item">
                    <dt class="hui-facts__label">{item.label}</dt>
                    <dd class="hui-facts__value">{item.value}</dd>
                </div>
            ))}
        </dl>
    );
}

export function TopCard({ summary }: { readonly summary: Summary }): JSX.Element {
    return (
        <section class="hui-card" data-role="ai-usage-top">
            <div
                class="hui-card__body"
                style={{ display: 'flex', flexWrap: 'wrap', gap: '20px 32px', alignItems: 'center', padding: '20px 22px' }}
            >
                <ConnectionStatus summary={summary} />
                <BudgetPart summary={summary} />
                <Facts summary={summary} />
            </div>
        </section>
    );
}
