/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

/**
 * One request in the kit's drawer: what was sent, what came back, what it cost, and why it failed when it did.
 *
 * - The heading names the feature, the moment and who asked, as the server words them.
 * - A request that was not answered opens with the server's explanation.
 * - The facts: what it was about, the model, the tokens (or that none were reported), the cost with its notes (an
 *   estimate from what was sent, the prices the admin entered, or no price at all), how long it took, the result.
 * - The texts — sent, the instructions, came back — are printed as text, whatever they hold; texts the journal no
 *   longer keeps are said to be gone.
 * - The footer says how long the log keeps a request, and the feature's own sentence on what it sends.
 *
 * The drawer is a modal dialog: focus moves into it, stays in it, Escape and Close leave it, and focus returns to the
 * row it was opened from.
 */
import type { ComponentChildren, JSX } from 'preact';
import { Drawer, Notice, rowOpenerId } from '@hryvinskyi/admin-ui';
import { isAnswered, type CallDetail } from '../domain/calls.ts';
import type { DrawnState, DrawnStates } from '../domain/page-state.ts';
import type { Journal } from '../domain/summary.ts';
import { LOG_TABLE_ID } from './RequestLog.tsx';
import { useUsage, type Usage } from './usage-context.tsx';

const SECTION_LABEL = {
    fontSize: '11px',
    fontWeight: 700,
    letterSpacing: '.05em',
    textTransform: 'uppercase',
    color: 'var(--hui-muted)',
} as const;

const MUTED_BOX = {
    padding: '10px 12px',
    border: '1px dashed var(--hui-line-strong)',
    borderRadius: 'var(--hui-radius-box)',
    fontSize: '13px',
    color: 'var(--hui-muted)',
} as const;

function TextSection({ label, children }: { readonly label: string; readonly children: ComponentChildren }): JSX.Element {
    return (
        <div style={{ display: 'flex', flexDirection: 'column', gap: '6px' }}>
            <span style={SECTION_LABEL}>{label}</span>
            {children}
        </div>
    );
}

function Code({ text }: { readonly text: string }): JSX.Element {
    return (
        <div class="hui-code">
            <pre class="hui-code__block" style={{ whiteSpace: 'pre-wrap', overflowWrap: 'anywhere' }}><code>{text}</code></pre>
        </div>
    );
}

function costText(detail: CallDetail, { format }: Usage): string {
    const amount = detail.line.costNano === null ? [] : [format.money(detail.line.costNano)];

    return [...amount, ...detail.costNotes].join(' · ');
}

function factsOf(detail: CallDetail, usage: Usage): readonly { readonly label: string; readonly value: string }[] {
    const { words, format } = usage;
    const { line } = detail;

    return [
        { label: words.t('usage.call.about'), value: line.subject },
        { label: words.t('usage.call.model'), value: detail.model.text },
        {
            label: words.t('usage.call.tokens'),
            value: line.tokensReported
                ? words.t('usage.call.tokens_value', format.count(line.inputTokens), format.count(line.outputTokens))
                : words.t('usage.log.not_reported'),
        },
        { label: words.t('usage.call.cost'), value: costText(detail, usage) },
        { label: words.t('usage.call.took'), value: format.duration(line.durationMs) },
        { label: words.t('usage.call.result'), value: detail.result },
    ];
}

function Texts({ detail, journal }: { readonly detail: CallDetail; readonly journal: Journal }): JSX.Element {
    const { words } = useUsage();
    if (detail.textsPurged) {
        return <div style={MUTED_BOX}>{words.t('usage.call.purged', journal.textDays)}</div>;
    }
    if (detail.sent === null && detail.cameBack === null && detail.instructions === null) {
        return <div style={MUTED_BOX}>{words.t('usage.call.not_kept')}</div>;
    }

    return (
        <>
            <TextSection label={words.t('usage.call.sent')}>
                {detail.sent === null ? <div style={MUTED_BOX}>{words.t('usage.call.nothing')}</div> : <Code text={detail.sent} />}
            </TextSection>
            {detail.instructions === null ? null : (
                <TextSection label={words.t('usage.call.instructions')}><Code text={detail.instructions} /></TextSection>
            )}
            <TextSection label={words.t('usage.call.came_back')}>
                {detail.cameBack === null || !isAnswered(detail.line)
                    ? <div style={MUTED_BOX}>{words.t('usage.call.nothing')}</div>
                    : <Code text={detail.cameBack} />}
            </TextSection>
        </>
    );
}

function OpenBody({ detail, journal }: { readonly detail: CallDetail; readonly journal: Journal }): JSX.Element {
    const usage = useUsage();

    return (
        <div style={{ display: 'flex', flexDirection: 'column', gap: '16px' }}>
            {detail.explanation === null ? null : <Notice tone="error">{detail.explanation}</Notice>}
            <dl style={{ display: 'grid', gridTemplateColumns: 'auto minmax(0,1fr)', gap: '5px 14px', margin: 0, fontSize: '13px', lineHeight: 1.45 }}>
                {factsOf(detail, usage).map((fact) => (
                    <div key={fact.label} style={{ display: 'contents' }}>
                        <dt style={{ margin: 0, color: 'var(--hui-muted)' }}>{fact.label}</dt>
                        <dd style={{ margin: 0, fontWeight: 600, overflowWrap: 'anywhere' }}>{fact.value}</dd>
                    </div>
                ))}
            </dl>
            <Texts detail={detail} journal={journal} />
        </div>
    );
}

interface DrawerContext {
    readonly usage: Usage;
    readonly journal: Journal;
    readonly onRetry: () => void;
}

type DrawnView<K extends keyof DrawnStates> = (state: DrawnState<K>, context: DrawerContext) => JSX.Element;

const BODIES: { readonly [K in keyof DrawnStates]: DrawnView<K> } = {
    loading: (_state, { usage }) => <p role="status" aria-busy="true" style={{ margin: 0 }}>{usage.words.t('usage.call.loading')}</p>,
    open: (state, { journal }) => <OpenBody detail={state.detail} journal={journal} />,
    failed: (state, { usage, onRetry }) => (
        state.failure === 'not_found'
            ? <Notice tone="warning">{usage.words.t('usage.call.not_found')}</Notice>
            : (
                <Notice tone="error" action={{ label: usage.words.t('usage.retry'), onClick: onRetry }}>
                    {usage.words.t('usage.call.failed')}
                </Notice>
            )
    ),
};

function drawerBody<K extends keyof DrawnStates>(state: DrawnState<K>, context: DrawerContext): JSX.Element {
    return BODIES[state.status](state, context);
}

/** The line under the title: when, and who asked once the request is loaded. */
function metaOf(state: DrawnState, { format }: Usage): string {
    const when = format.fullMoment(state.line.at);

    return state.status === 'open' ? `${when} · ${state.detail.actor.text}` : when;
}

export interface CallDrawerProps {
    readonly state: DrawnState;
    readonly journal: Journal;
    readonly onClose: () => void;
    readonly onRetry: () => void;
}

export function CallDrawer({ state, journal, onClose, onRetry }: CallDrawerProps): JSX.Element {
    const usage = useUsage();
    const { words } = usage;
    const privacy = state.status === 'open' ? state.detail.privacyNote : '';
    const footer = [words.t('usage.call.kept_for', journal.retentionDays), privacy].filter((part) => part !== '').join(' ');

    return (
        <Drawer
            title={state.line.feature.label}
            eyebrow={words.t('usage.call.dialog')}
            aside={<span style={{ fontSize: '12px', color: 'var(--hui-muted)' }}>{metaOf(state, usage)}</span>}
            onClose={onClose}
            returnFocusId={rowOpenerId(LOG_TABLE_ID, String(state.line.id))}
            actions={<span style={{ fontSize: '12px', lineHeight: 1.45, color: 'var(--hui-muted)' }}>{footer}</span>}
        >
            {drawerBody(state, { usage, journal, onRetry })}
        </Drawer>
    );
}
