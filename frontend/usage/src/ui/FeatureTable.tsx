/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

/**
 * "By feature": each feature's month — requests, tokens, cost — under the words its own module gives it (its name,
 * the module and the places it is used, the model its calls go to now), and its state: a switch for a user who may
 * switch features while switching decides whether it sends, the reason it is paused while something else stops it,
 * and a quiet state otherwise.
 *
 * A feature whose every request had no price shows no cost, said in words to assistive technology. A switch waits for
 * the server's answer before it shows the new setting; one that could not be made is said above the table.
 */
import type { JSX } from 'preact';
import { DataTable, Notice, StatePill, Switch, type TableColumn } from '@hryvinskyi/admin-ui';
import { featureControlOf, type FeatureControl, type FeatureControls } from '../domain/feature-control.ts';
import type { FeatureLine, FeatureStateCode } from '../domain/summary.ts';
import { SectionCard, WarnBadge } from './parts.tsx';
import type { SwitchBinding } from './use-feature-switch.ts';
import { useUsage, type Usage } from './usage-context.tsx';

/** The phrase of each state, when it is shown as a state rather than a switch. */
const STATE_PHRASES = {
    available: 'usage.state.available',
    module_off: 'usage.state.module_off',
    feature_off: 'usage.state.feature_off',
    not_configured: 'usage.state.not_configured',
    key_refused: 'usage.state.key_refused',
    budget_paused: 'usage.state.budget_paused',
    daily_limit_reached: 'usage.state.daily_limit_reached',
} as const satisfies Record<FeatureStateCode, string>;

interface ControlContext {
    readonly feature: FeatureLine;
    readonly usage: Usage;
    readonly switching: SwitchBinding;
}

type ControlView<K extends keyof FeatureControls> = (control: FeatureControl<K>, context: ControlContext) => JSX.Element;

const CONTROL_VIEWS: { readonly [K in keyof FeatureControls]: ControlView<K> } = {
    switch: (control, { feature, switching }) => (
        <Switch
            checked={control.on}
            size="small"
            label={feature.label}
            disabled={switching.pending.has(feature.key)}
            onChange={(checked) => switching.toggle(feature.key, checked)}
        />
    ),
    pill: (control, { usage }) => <StatePill tone={control.tone}>{usage.words.t(STATE_PHRASES[control.state])}</StatePill>,
    reason: (control, { usage }) => (
        <WarnBadge>
            {usage.words.t(STATE_PHRASES[control.state], control.until === null ? '' : usage.format.day(control.until))}
        </WarnBadge>
    ),
};

function controlView<K extends keyof FeatureControls>(control: FeatureControl<K>, context: ControlContext): JSX.Element {
    return CONTROL_VIEWS[control.kind](control, context);
}

/** The line under a feature's name: its module, where it is used, and the model its calls go to now. */
function featureSub(feature: FeatureLine, usage: Usage): string {
    const parts = [feature.moduleLabel, usage.words.list(feature.places), feature.model ?? ''];

    return parts.filter((part) => part !== '').join(' · ');
}

function CostCell({ feature }: { readonly feature: FeatureLine }): JSX.Element {
    const { words, format } = useUsage();
    if (feature.calls > 0 && feature.unpriced === feature.calls) {
        return (
            <span>
                <span aria-hidden="true">—</span>
                <span class="hui-sr-only">{words.t('usage.log.price_unknown')}</span>
            </span>
        );
    }

    return <span>{format.money(feature.costNano)}</span>;
}

export interface FeatureTableProps {
    readonly features: readonly FeatureLine[];
    readonly switching: SwitchBinding;
}

export function FeatureTable({ features, switching }: FeatureTableProps): JSX.Element {
    const usage = useUsage();
    const { words, format, config } = usage;
    const columns: readonly TableColumn<FeatureLine>[] = [
        {
            key: 'feature',
            header: words.t('usage.features.feature'),
            width: 'minmax(0,1fr)',
            cell: (feature) => (
                <span style={{ display: 'flex', flexDirection: 'column', gap: '1px' }}>
                    <span style={{ fontWeight: 600 }}>{feature.label}</span>
                    <span style={{ fontSize: '12px', color: 'var(--hui-muted)' }}>{featureSub(feature, usage)}</span>
                </span>
            ),
        },
        {
            key: 'requests',
            header: words.t('usage.features.requests'),
            width: '96px',
            narrowWidth: '84px',
            align: 'end',
            cell: (feature) => format.count(feature.calls),
        },
        {
            key: 'tokens',
            header: words.t('usage.features.tokens'),
            width: '110px',
            narrowWidth: '96px',
            align: 'end',
            cell: (feature) => format.count(feature.inputTokens + feature.outputTokens),
        },
        {
            key: 'cost',
            header: words.t('usage.features.cost'),
            width: '84px',
            narrowWidth: '76px',
            align: 'end',
            cell: (feature) => <CostCell feature={feature} />,
        },
        {
            key: 'state',
            header: words.t('usage.features.state'),
            width: '170px',
            narrowWidth: '150px',
            cell: (feature) => controlView(
                featureControlOf(feature.state, config.canSwitchFeatures),
                { feature, usage, switching },
            ),
        },
    ];

    return (
        <SectionCard icon="tune" title={words.t('usage.features.title')} subtitle={words.t('usage.features.subtitle')}>
            {switching.failed ? <Notice tone="error">{words.t('usage.features.switch_failed')}</Notice> : null}
            <DataTable
                id="ai-usage-features"
                label={words.t('usage.features.table')}
                columns={columns}
                items={features.map((feature) => ({ kind: 'row', row: feature }))}
                rowKey={(feature) => feature.key}
                rowName={(feature) => feature.label}
            />
        </SectionCard>
    );
}
