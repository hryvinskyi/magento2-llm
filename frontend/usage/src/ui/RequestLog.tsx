/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

/**
 * "Requests": the newest requests first, with the two filters (all, failed) and their counts this month, a row per
 * request — when, the feature and what it was about, tokens, cost, the result — and "Show more" while older ones
 * remain. A row opens the request in the drawer.
 *
 * While the first page loads the table shows placeholder rows; when it fails, the card says the log could not be
 * loaded and what still works, with "Try again" — the rest of the page stays. With no request this month the card
 * says where one comes from, and links to the first place a feature can be tried.
 *
 * Every text of a row — the subject a feature gave the request above all — is printed as text.
 */
import type { JSX } from 'preact';
import {
    Button,
    CardState,
    DataTable,
    FilterChip,
    FilterChips,
    Notice,
    StatePill,
    type TableColumn,
} from '@hryvinskyi/admin-ui';
import { isAnswered, type CallLine } from '../domain/calls.ts';
import type { LogFilter, LogState, LogStates } from '../domain/page-state.ts';
import type { TryIt } from '../domain/summary.ts';
import { SectionCard } from './parts.tsx';
import { useUsage, type Usage } from './usage-context.tsx';

/** The id of the log's table: the ids of its rows' buttons, where focus returns from the drawer, derive from it. */
export const LOG_TABLE_ID = 'ai-usage-requests';

/** How many placeholder rows stand in for the first page. */
const PLACEHOLDER_ROWS = 6;

const MONO = { fontFamily: 'var(--hui-mono)', fontSize: '11.5px', color: 'var(--hui-muted)', overflowWrap: 'anywhere' } as const;

function TokensCell({ line }: { readonly line: CallLine }): JSX.Element {
    const { words, format } = useUsage();

    return (
        <span>
            {line.tokensReported
                ? `${format.count(line.inputTokens)} / ${format.count(line.outputTokens)}`
                : words.t('usage.log.not_reported')}
        </span>
    );
}

function CostCell({ line }: { readonly line: CallLine }): JSX.Element {
    const { words, format } = useUsage();
    if (line.costNano === null) {
        return (
            <span>
                <span aria-hidden="true">—</span>
                <span class="hui-sr-only">{words.t('usage.log.price_unknown')}</span>
            </span>
        );
    }

    return <span>{format.money(line.costNano)}</span>;
}

function ResultCell({ line }: { readonly line: CallLine }): JSX.Element {
    const { words, format } = useUsage();

    return isAnswered(line)
        ? <StatePill tone="ok">{format.duration(line.durationMs)}</StatePill>
        : <StatePill tone="error">{line.reasonText ?? words.t('usage.not_available')}</StatePill>;
}

function columnsOf({ words, format }: Usage): readonly TableColumn<CallLine>[] {
    return [
        {
            key: 'when',
            header: words.t('usage.log.when'),
            width: '150px',
            narrowWidth: '128px',
            cell: (line) => <span style={{ whiteSpace: 'nowrap' }}>{format.moment(line.at)}</span>,
        },
        {
            key: 'feature',
            header: words.t('usage.log.feature'),
            width: 'minmax(0,1fr)',
            cell: (line) => (
                <span style={{ display: 'flex', flexDirection: 'column', gap: '1px', minWidth: 0 }}>
                    <span style={{ fontWeight: 600 }}>{line.feature.label}</span>
                    <span style={MONO}>{line.subject}</span>
                </span>
            ),
        },
        {
            key: 'tokens',
            header: words.t('usage.log.tokens'),
            width: '116px',
            narrowWidth: '92px',
            align: 'end',
            cell: (line) => <TokensCell line={line} />,
        },
        {
            key: 'cost',
            header: words.t('usage.log.cost'),
            width: '84px',
            narrowWidth: '70px',
            align: 'end',
            cell: (line) => <CostCell line={line} />,
        },
        {
            key: 'result',
            header: words.t('usage.log.result'),
            width: '170px',
            narrowWidth: '132px',
            cell: (line) => <ResultCell line={line} />,
        },
    ];
}

type LogWords<K extends keyof LogStates> = (state: LogState<K>, usage: Usage) => string;

const SUBTITLES: { readonly [K in keyof LogStates]: LogWords<K> } = {
    loading: (_state, { words }) => words.t('usage.loading'),
    failed: (_state, { words }) => words.t('usage.not_available'),
    empty: (_state, { words }) => words.t('usage.log.subtitle_none'),
    loaded: (state, { words, format }) => (state.filter === 'failed'
        ? words.t('usage.log.subtitle_failed', format.count(state.page.lines.length), format.count(state.page.counts.failed))
        : words.t('usage.log.subtitle', format.count(state.page.counts.all))),
};

function subtitleOf<K extends keyof LogStates>(state: LogState<K>, usage: Usage): string {
    return SUBTITLES[state.status](state, usage);
}

export interface RequestLogProps {
    readonly state: LogState;
    readonly tryIt: TryIt | null;
    readonly openKey: string | null;
    readonly onFilter: (filter: LogFilter) => void;
    readonly onRetry: () => void;
    readonly onMore: () => void;
    readonly onOpen: (line: CallLine) => void;
}

export function RequestLog(props: RequestLogProps): JSX.Element {
    const usage = useUsage();
    const { state } = props;
    const counts = state.status === 'loaded' ? state.page.counts : state.status === 'loading' ? state.counts : null;
    const chips = counts !== null ? (
        <FilterChips label={usage.words.t('usage.log.title')}>
            <FilterChip
                label={usage.words.t('usage.log.chip.all')}
                count={counts.all}
                pressed={state.filter === 'all'}
                onToggle={() => props.onFilter('all')}
            />
            <FilterChip
                label={usage.words.t('usage.log.chip.failed')}
                count={counts.failed}
                tone="error"
                pressed={state.filter === 'failed'}
                onToggle={() => props.onFilter('failed')}
            />
        </FilterChips>
    ) : undefined;

    return (
        <SectionCard
            icon="view_list"
            title={usage.words.t('usage.log.title')}
            subtitle={subtitleOf(state, usage)}
            aside={chips}
        >
            <LogBody {...props} usage={usage} />
        </SectionCard>
    );
}

interface BodyContext extends RequestLogProps {
    readonly usage: Usage;
}

type LogBodyView<K extends keyof LogStates> = (state: LogState<K>, context: BodyContext) => JSX.Element;

function logTable(lines: readonly CallLine[], loading: number, { usage, openKey, onOpen }: BodyContext): JSX.Element {
    return (
        <DataTable
            id={LOG_TABLE_ID}
            label={usage.words.t('usage.log.table')}
            columns={columnsOf(usage)}
            items={lines.map((line) => ({ kind: 'row', row: line }))}
            rowKey={(line) => String(line.id)}
            rowName={(line) => `${usage.format.moment(line.at)} · ${line.feature.label}`}
            onOpen={onOpen}
            openKey={openKey}
            flagOf={(line) => (isAnswered(line) ? undefined : 'error')}
            loading={loading}
        />
    );
}

const BODIES: { readonly [K in keyof LogStates]: LogBodyView<K> } = {
    loading: (_state, context) => logTable([], PLACEHOLDER_ROWS, context),
    failed: (_state, { usage, onRetry }) => (
        <CardState
            kind="failed"
            title={usage.words.t('usage.log.error.title')}
            text={usage.words.t('usage.log.error.text')}
            action={{ label: usage.words.t('usage.retry'), onClick: onRetry }}
        />
    ),
    empty: (_state, { usage, tryIt }) => (
        <CardState
            kind="empty"
            icon="view_list"
            title={usage.words.t('usage.log.empty.title')}
            text={usage.words.t('usage.log.empty.text')}
            action={tryIt === null ? undefined : { label: tryIt.label, onClick: () => usage.ports.navigate(tryIt.url) }}
        />
    ),
    loaded: (state, context) => {
        const { words } = context.usage;

        return (
            <>
                {logTable(state.page.lines, 0, context)}
                {state.page.lines.length === 0 ? (
                    <p style={NONE_STYLE}>{words.t('usage.log.no_failed')}</p>
                ) : null}
                {state.more === 'failed' ? (
                    <Notice tone="error" action={{ label: words.t('usage.retry'), onClick: context.onMore }}>
                        {words.t('usage.log.error.title')}
                    </Notice>
                ) : null}
                {state.page.nextBefore === null || state.more === 'failed' ? null : (
                    <div style={{ display: 'flex', justifyContent: 'center', padding: '14px 22px' }}>
                        <Button variant="secondary" busy={state.more === 'loading'} onClick={context.onMore}>
                            {words.t('usage.log.more')}
                        </Button>
                    </div>
                )}
            </>
        );
    },
};

const NONE_STYLE = {
    margin: 0,
    padding: '32px 22px',
    textAlign: 'center',
    fontSize: '14px',
    color: 'var(--hui-muted)',
} as const;

function logBody<K extends keyof LogStates>(state: LogState<K>, context: BodyContext): JSX.Element {
    return BODIES[state.status](state, context);
}

function LogBody(context: BodyContext): JSX.Element {
    return logBody(context.state, context);
}
