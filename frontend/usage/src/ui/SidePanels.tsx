/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

/**
 * The two panels beside the tables (under them when the page is narrow):
 *
 * - "Cost per day": a bar per day, the costliest in the accent colour and named under the chart; the kit draws the
 *   same numbers as a table for screen readers. A month with nothing spent says so.
 * - "About the numbers": what a cost is computed from (the provider's price list, the prices the admin entered, or —
 *   with no price — tokens only), and how long the log keeps a request and its texts, as the journal is set.
 */
import type { JSX } from 'preact';
import { DayBars, Panel, type ChartDay } from '@hryvinskyi/admin-ui';
import { dayChartOf } from '../domain/day-chart.ts';
import type { PriceSource, Summary } from '../domain/summary.ts';
import { useUsage } from './usage-context.tsx';

const NOTE = { fontSize: '12px', lineHeight: 1.45, color: 'var(--hui-muted)' } as const;

export function DayCostPanel({ summary }: { readonly summary: Summary }): JSX.Element {
    const { words, format } = useUsage();
    const chart = dayChartOf(summary.days);

    return (
        <Panel title={words.t('usage.days.title')} icon="schedule">
            {chart === null ? (
                <div style={{ fontSize: '13px', lineHeight: 1.5, color: 'var(--hui-muted)' }}>{words.t('usage.days.nothing')}</div>
            ) : (
                <>
                    <DayBars
                        title={words.t('usage.days.title')}
                        summary={words.t('usage.days.label', format.day(chart.first), format.day(chart.last))}
                        periodLabel={words.t('usage.days.day')}
                        series={[words.t('usage.days.cost')]}
                        format={(value) => format.money(BigInt(Math.round(value)))}
                        days={chart.bars.map((bar): ChartDay => ({
                            label: bar.labelled ? format.shortDay(bar.day) : '',
                            name: format.shortDay(bar.day),
                            title: `${format.shortDay(bar.day)} · ${format.money(bar.costNano)}`,
                            values: [Number(bar.costNano)],
                            highlight: bar.highest,
                        }))}
                    />
                    <div style={NOTE}>{words.t('usage.days.most', format.day(chart.highestDay))}</div>
                </>
            )}
        </Panel>
    );
}

const COST_LINES = {
    catalogue: 'usage.about.cost.catalogue',
    manual: 'usage.about.cost.manual',
    none: 'usage.about.cost.none',
} as const satisfies Record<PriceSource, string>;

export function AboutPanel({ summary }: { readonly summary: Summary }): JSX.Element {
    const { words } = useUsage();
    const { journal } = summary;

    return (
        <Panel title={words.t('usage.about.title')} icon="info">
            <div style={{ display: 'flex', flexDirection: 'column', gap: '8px', fontSize: '13px', lineHeight: 1.5, color: 'var(--hui-ink-soft)' }}>
                <div>{words.t(COST_LINES[summary.budget.priceSource])}</div>
                <div>
                    {journal.keepsTexts
                        ? words.t('usage.about.kept', journal.retentionDays, journal.textDays)
                        : words.t('usage.about.kept_no_texts', journal.retentionDays)}
                </div>
            </div>
        </Panel>
    );
}
