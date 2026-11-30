/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

/**
 * The provider step: one card per provider the wizard offers, as the server presented it, and beside it what leaves
 * the shop — each registered feature's own disclosure, in its module's words. Picking another provider starts its
 * connection afresh (the draft's rule); Continue waits for a pick.
 */
import type { ComponentType, JSX } from 'preact';
import { Card, Columns, Notice, Panel, RadioCards } from '@hryvinskyi/admin-ui';
import { useDraftItem, useT, type RegisteredDraftItem } from '@hryvinskyi/admin-setup-wizard';
import type { ConnectionDraft, ConnectionEdit } from '../domain/draft.ts';
import type { FeatureEdit, FeaturesDraft } from '../domain/features.ts';
import { ScopeLine } from './ScopeLine.tsx';
import { PROVIDER_STEP } from './step-ids.ts';
import { StepIssues } from './StepIssues.tsx';

export function createProviderStep(
    item: RegisteredDraftItem<ConnectionDraft, ConnectionEdit>,
    featuresItem: RegisteredDraftItem<FeaturesDraft, FeatureEdit>,
): ComponentType {
    return function ProviderStep(): JSX.Element {
        const connection = useDraftItem(item);
        const features = useDraftItem(featuresItem).state.slice.features;
        const { t } = useT();
        const draft = connection.state;
        const offers = draft.slice.offers;

        return (
            <Columns
                aside={(
                    <Panel icon="info" title={t('llm.wizard.leaves.title')}>
                        <p>{t('llm.wizard.leaves.needed')}</p>
                        {features.length === 0
                            ? null
                            : (
                                <ul>
                                    {features.map((entry) => (
                                        <li key={entry.feature.key}>
                                            <strong>{entry.feature.label}</strong>
                                            {' '}
                                            {entry.feature.disclosure}
                                        </li>
                                    ))}
                                </ul>
                            )}
                        <p>{t('llm.wizard.leaves.usage')}</p>
                    </Panel>
                )}
            >
                <ScopeLine />
                <Card icon="cloud_done" title={t('llm.wizard.provider.card')}>
                    <p>{t('llm.wizard.provider.card_note')}</p>
                    {offers.length === 0
                        ? <Notice tone="warning">{t('llm.wizard.provider.none')}</Notice>
                        : (
                            <RadioCards
                                name="llm-wizard-provider"
                                label={t('llm.wizard.provider.card')}
                                value={draft.provider ?? ''}
                                options={offers.map((offer) => ({
                                    value: offer.code,
                                    label: offer.label,
                                    description: offer.description === '' ? undefined : offer.description,
                                    icon: offer.icon,
                                }))}
                                onChange={(provider) => connection.edit({ type: 'pickProvider', provider })}
                            />
                        )}
                    <StepIssues issues={connection.issues} step={PROVIDER_STEP} />
                </Card>
            </Columns>
        );
    };
}
