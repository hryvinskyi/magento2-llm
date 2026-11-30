/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

/**
 * The features step: one row per registered feature, as its module presents it — the icon, the name with the
 * module's name, what it does, where it is used, when it runs — with its switch, the model it asks for, and "What it
 * sends", the feature's own example request shown as text. The tier cannot be chosen while the feature is off, while
 * there is no stronger model, or when the configuration page pinned the feature to a provider (the row says which).
 */
import { useState } from 'preact/hooks';
import type { ComponentType, JSX } from 'preact';
import { Badge, Card, DisclosureButton, Icon, Notice, SelectInput, Switch } from '@hryvinskyi/admin-ui';
import {
    useDraftItem,
    useT,
    type DraftItemBinding,
    type RegisteredDraftItem,
} from '@hryvinskyi/admin-setup-wizard';
import type { ConnectionDraft, ConnectionEdit } from '../domain/draft.ts';
import {
    choiceOf,
    tierLock,
    type FeatureEdit,
    type FeatureEntry,
    type FeaturesDraft,
    type Tier,
} from '../domain/features.ts';
import { chosenModels } from '../domain/rules.ts';
import { TIER_LOCK_HELP, TIER_PHRASES, TRIGGER_PHRASES } from './features-wording.ts';

const TIERS: readonly Tier[] = ['default', 'stronger'];

interface FeatureRowProps {
    readonly features: DraftItemBinding<FeaturesDraft, FeatureEdit>;
    readonly entry: FeatureEntry;
    readonly hasStronger: boolean;
}

function FeatureRow({ features, entry, hasStronger }: FeatureRowProps): JSX.Element {
    const translator = useT();
    const { t } = translator;
    const [sendsOpen, setSendsOpen] = useState(false);
    const feature = entry.feature;
    const choice = choiceOf(features.state, entry);
    const lock = tierLock(entry, choice, hasStronger);
    const lockHelp = lock === null ? null : TIER_LOCK_HELP[lock](translator, entry.stored.pinnedTo?.label ?? '');
    const sendsId = `llm-wizard-sends-${feature.key}`;

    return (
        <section aria-label={feature.label}>
            <Icon name={feature.icon} />
            <h4>{feature.label}</h4>
            <Badge>{feature.moduleLabel}</Badge>
            <p>{feature.description}</p>
            {feature.places.length > 0 ? <p>{t('llm.wizard.features.places', translator.list(feature.places))}</p> : null}
            <p>{t(TRIGGER_PHRASES[feature.trigger])}</p>
            <SelectInput
                value={choice.tier}
                compact
                label={t('llm.wizard.features.tier.label', feature.label)}
                disabled={lock !== null}
                options={TIERS.map((tier) => ({ value: tier, label: t(TIER_PHRASES[tier]) }))}
                onChange={(tier) => {
                    const chosen = TIERS.find((candidate) => candidate === tier);
                    if (chosen !== undefined) {
                        features.edit({ type: 'chooseTier', key: feature.key, tier: chosen });
                    }
                }}
            />
            {lockHelp === null ? null : <p>{lockHelp}</p>}
            <Switch
                checked={choice.enabled}
                size="small"
                label={feature.label}
                onChange={(enabled) => features.edit({ type: 'switchFeature', key: feature.key, enabled })}
            />
            <DisclosureButton expanded={sendsOpen} onToggle={() => setSendsOpen(!sendsOpen)} controls={sendsId}>
                {t('llm.wizard.features.sends')}
            </DisclosureButton>
            {sendsOpen
                ? (
                    <div id={sendsId} class="hui-code">
                        {feature.sampleInput === ''
                            ? <p>{t('llm.wizard.features.sends_none')}</p>
                            : <pre class="hui-code__block"><code>{feature.sampleInput}</code></pre>}
                    </div>
                )
                : null}
        </section>
    );
}

export function createFeaturesStep(
    connectionItem: RegisteredDraftItem<ConnectionDraft, ConnectionEdit>,
    featuresItem: RegisteredDraftItem<FeaturesDraft, FeatureEdit>,
): ComponentType {
    return function FeaturesStep(): JSX.Element {
        const connection = useDraftItem(connectionItem);
        const features = useDraftItem(featuresItem);
        const { t } = useT();
        const hasStronger = chosenModels(connection.state).strongModel.trim() !== '';
        const entries = features.state.slice.features;

        return (
            <Card icon="extension" title={t('llm.wizard.features.card')}>
                <p>{t('llm.wizard.features.subtitle')}</p>
                {entries.length === 0
                    ? <Notice tone="info" muted>{t('llm.wizard.features.none')}</Notice>
                    : entries.map((entry) => (
                        <FeatureRow key={entry.feature.key} features={features} entry={entry} hasStronger={hasStronger} />
                    ))}
            </Card>
        );
    };
}
