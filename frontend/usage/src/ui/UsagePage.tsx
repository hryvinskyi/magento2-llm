/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

/**
 * The Usage page: the heading, then — once the summary is in — either the one action of a page that is not set up
 * ("Start setup"), or the attention strip, the top card, the "By feature" table and the request log beside the two
 * side panels, and the drawer of the request a row opened.
 *
 * Each part keeps its own state: a log that fails leaves the budget and the switches on the page, a drawer that
 * fails leaves the log. A summary that fails says so with "Try again".
 */
import type { JSX } from 'preact';
import { CardState, Columns } from '@hryvinskyi/admin-ui';
import type { SummaryState, SummaryStates } from '../domain/page-state.ts';
import { headerBadgeOf, isSetUp } from '../domain/standing.ts';
import type { Summary } from '../domain/summary.ts';
import { AttentionStrip } from './AttentionStrip.tsx';
import { CallDrawer } from './CallDrawer.tsx';
import { FeatureTable } from './FeatureTable.tsx';
import { PageHeader, type MonthChoice } from './PageHeader.tsx';
import { LinkButton } from './parts.tsx';
import { RequestLog } from './RequestLog.tsx';
import { AboutPanel, DayCostPanel } from './SidePanels.tsx';
import { TopCard } from './TopCard.tsx';
import { useCallDrawer, type DrawerBinding } from './use-call-drawer.ts';
import { useFeatureSwitch } from './use-feature-switch.ts';
import { useLog } from './use-log.ts';
import { useSummary, type SummaryBinding } from './use-summary.ts';
import { useUsage } from './usage-context.tsx';

const MAIN_STYLE = { display: 'flex', flexDirection: 'column', gap: '18px', padding: '24px 32px 40px' } as const;

function NotSetUp(): JSX.Element {
    const { words, config } = useUsage();

    return (
        <section class="hui-card" data-role="ai-usage-not-set-up">
            <div style={{ display: 'flex', flexDirection: 'column', alignItems: 'flex-start', gap: '10px', padding: '40px 36px' }}>
                <h2 style={{ margin: 0, fontSize: '26px', fontWeight: 600, lineHeight: 1.25 }}>{words.t('usage.none.title')}</h2>
                <p style={{ margin: 0, maxWidth: '520px', fontSize: '15px', lineHeight: 1.6, color: 'var(--hui-ink-soft)' }}>
                    {words.t('usage.none.text')}
                </p>
                {config.wizard === null ? null : (
                    <LinkButton href={config.wizard.setup} variant="primary" iconEnd="arrow_forward">
                        {words.t('usage.none.action')}
                    </LinkButton>
                )}
            </div>
        </section>
    );
}

function LogPart({ summary, drawer }: { readonly summary: Summary; readonly drawer: DrawerBinding }): JSX.Element {
    const log = useLog();
    const openKey = drawer.state.status === 'closed' ? null : String(drawer.state.line.id);

    return (
        <RequestLog
            state={log.state}
            tryIt={summary.tryIt}
            openKey={openKey}
            onFilter={log.filter}
            onRetry={log.retry}
            onMore={log.more}
            onOpen={drawer.open}
        />
    );
}

function SetUpBody({ summary, binding }: { readonly summary: Summary; readonly binding: SummaryBinding }): JSX.Element {
    const switching = useFeatureSwitch(binding.switched);
    const drawer = useCallDrawer();
    const drawn = drawer.state;

    return (
        <>
            <AttentionStrip summary={summary} />
            <TopCard summary={summary} />
            <Columns aside={<><DayCostPanel summary={summary} /><AboutPanel summary={summary} /></>}>
                <FeatureTable features={summary.features} switching={switching} />
                <LogPart summary={summary} drawer={drawer} />
            </Columns>
            {drawn.status === 'closed' ? null : (
                <CallDrawer
                    state={drawn}
                    journal={summary.journal}
                    onClose={drawer.close}
                    onRetry={() => drawer.open(drawn.line)}
                />
            )}
        </>
    );
}

type BodyView<K extends keyof SummaryStates> = (state: SummaryState<K>, binding: SummaryBinding) => JSX.Element;

const BODIES: { readonly [K in keyof SummaryStates]: BodyView<K> } = {
    loading: () => <SummaryLoading />,
    failed: (_state, binding) => <SummaryFailed onRetry={binding.retry} />,
    loaded: (state, binding) => (isSetUp(state.summary)
        ? <SetUpBody summary={state.summary} binding={binding} />
        : <NotSetUp />),
};

function SummaryLoading(): JSX.Element {
    const { words } = useUsage();

    return <p class="hui-island__loading" role="status" aria-busy="true">{words.t('usage.loading')}</p>;
}

function SummaryFailed({ onRetry }: { readonly onRetry: () => void }): JSX.Element {
    const { words } = useUsage();

    return (
        <section class="hui-card">
            <CardState
                kind="failed"
                title={words.t('usage.not_available')}
                action={{ label: words.t('usage.retry'), onClick: onRetry }}
            />
        </section>
    );
}

function body<K extends keyof SummaryStates>(state: SummaryState<K>, binding: SummaryBinding): JSX.Element {
    return BODIES[state.status](state, binding);
}

export function UsagePage(): JSX.Element {
    const binding = useSummary();
    const { state } = binding;
    const loaded = state.status === 'loaded' ? state.summary : null;
    const monthChoice: MonthChoice | null = loaded === null ? null : {
        month: loaded.month,
        months: loaded.months,
        onChoose: binding.showMonth,
    };

    return (
        <div class="ai-usage__page" style={{ display: 'flex', flexDirection: 'column', background: 'var(--hui-canvas)' }}>
            <PageHeader badge={loaded === null ? null : headerBadgeOf(loaded)} monthChoice={monthChoice} />
            <main style={MAIN_STYLE}>{body(state, binding)}</main>
        </div>
    );
}
