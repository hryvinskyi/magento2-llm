/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

/**
 * The models step: the default and the stronger model, and beside them what one request of each feature costs.
 *
 * When the last test listed models, the ones the catalogue knows are cards (recommended first, with their context
 * size and price) and the others a select; the stronger model is any other listed id. Otherwise the model id is
 * typed, and a stronger one only once "Add a stronger model" opens its field. A chosen model the catalogue does not
 * price offers "Enter its prices". Continue waits for the connection's model rules.
 */
import { useState } from 'preact/hooks';
import type { ComponentType, JSX } from 'preact';
import {
    Card,
    Columns,
    describedBy,
    DisclosureButton,
    FieldRow,
    Notice,
    Panel,
    RadioCards,
    SelectInput,
    TextInput,
} from '@hryvinskyi/admin-ui';
import {
    useDraftItem,
    useT,
    type DraftItemBinding,
    type RegisteredDraftItem,
    type Translator,
} from '@hryvinskyi/admin-setup-wizard';
import { modelList, type KnownModel } from '../domain/catalogue.ts';
import type { ConnectionDraft, ConnectionEdit, ModelChoice } from '../domain/draft.ts';
import { featureEstimate, hasTypicalTokens } from '../domain/estimates.ts';
import { choiceOf, type FeatureEdit, type FeaturesDraft } from '../domain/features.ts';
import { chosenModels, chosenOffer, listedModels, modelPrice } from '../domain/rules.ts';
import { catalogueFor } from '../domain/slice.ts';
import { usd } from './money-text.ts';
import { costNote, priceLine } from './price-words.ts';
import { PriceFields } from './PriceFields.tsx';
import { MODELS_STEP } from './step-ids.ts';
import { StepIssues } from './StepIssues.tsx';

type Connection = DraftItemBinding<ConnectionDraft, ConnectionEdit>;

const DEFAULT_ID = 'llm-wizard-model';
const OTHER_ID = 'llm-wizard-model-other';
const STRONG_ID = 'llm-wizard-strong-model';

/** One card's line under the description: the context size and the price. */
function cardMeta(translator: Translator, draft: ConnectionDraft, known: KnownModel): string {
    const parts = known.model.contextTokens > 0
        ? [translator.t('llm.wizard.models.context', translator.n(known.model.contextTokens))]
        : [];

    return [...parts, priceLine(translator, modelPrice(draft, known.id), known.id)].join(' · ');
}

function ListedModels({ connection, listed }: { connection: Connection; listed: readonly string[] }): JSX.Element {
    const translator = useT();
    const { t } = translator;
    const draft = connection.state;
    const chosen = chosenModels(draft);
    const list = modelList(listed, catalogueFor(draft.slice, draft.provider));
    const choose = (patch: Partial<ModelChoice>): void => {
        connection.edit({ type: 'chooseModels', models: { ...chosen, ...patch } });
    };
    const isKnown = list.known.some((known) => known.id === chosen.model);

    return (
        <>
            <FieldRow controlId={DEFAULT_ID} label={t('llm.wizard.models.default.label')} help={t('llm.wizard.models.default.help')} labelFor={false}>
                <RadioCards
                    name={DEFAULT_ID}
                    label={t('llm.wizard.models.default.label')}
                    value={isKnown ? chosen.model : ''}
                    options={list.known.map((known) => ({
                        value: known.id,
                        label: known.id,
                        description: [known.model.description, cardMeta(translator, draft, known)]
                            .filter((part) => part !== '')
                            .join(' · '),
                        badge: known.model.recommended ? t('llm.wizard.models.recommended') : undefined,
                    }))}
                    onChange={(model) => choose({ model, strongModel: chosen.strongModel === model ? '' : chosen.strongModel })}
                />
            </FieldRow>
            {list.others.length > 0
                ? (
                    <FieldRow
                        controlId={OTHER_ID}
                        label={t('llm.wizard.models.other.label')}
                        help={list.others.includes(chosen.model) ? t('llm.wizard.models.price_unknown') : undefined}
                    >
                        <SelectInput
                            id={OTHER_ID}
                            value={list.others.includes(chosen.model) ? chosen.model : ''}
                            width="long"
                            options={[
                                { value: '', label: t('llm.wizard.models.other.none') },
                                ...list.others.map((id) => ({ value: id, label: id })),
                            ]}
                            onChange={(model) => (model === '' ? undefined : choose({ model }))}
                        />
                    </FieldRow>
                )
                : null}
            <PriceFields connection={connection} model={chosen.model.trim()} idPrefix={DEFAULT_ID} />
            <FieldRow controlId={STRONG_ID} label={t('llm.wizard.models.strong.label')} help={t('llm.wizard.models.strong.help')}>
                <SelectInput
                    id={STRONG_ID}
                    value={chosen.strongModel}
                    width="long"
                    options={[
                        { value: '', label: t('llm.wizard.models.strong.none') },
                        ...listed.filter((id) => id !== chosen.model).map((id) => ({ value: id, label: id })),
                    ]}
                    onChange={(strongModel) => choose({ strongModel })}
                />
            </FieldRow>
            <PriceFields connection={connection} model={chosen.strongModel.trim()} idPrefix={STRONG_ID} />
        </>
    );
}

/** Why the model id is typed: the endpoint listed nothing, the provider does not list, or no test listed yet. */
function manualNotice(draft: ConnectionDraft): string {
    if (draft.test.kind === 'listedNone') {
        return 'llm.wizard.models.manual.notice_none';
    }

    return chosenOffer(draft)?.lists === false
        ? 'llm.wizard.models.manual.notice_probe'
        : 'llm.wizard.models.manual.notice_untested';
}

function TypedModels({ connection }: { connection: Connection }): JSX.Element {
    const { t } = useT();
    const draft = connection.state;
    const chosen = chosenModels(draft);
    const [strongOpen, setStrongOpen] = useState(chosen.strongModel !== '');
    const choose = (patch: Partial<ModelChoice>): void => {
        connection.edit({ type: 'chooseModels', models: { ...chosen, ...patch } });
    };
    const needsId = chosenOffer(draft)?.requiresEndpoint === true;

    return (
        <>
            <Notice tone="info" muted>{t(manualNotice(draft))}</Notice>
            <FieldRow
                controlId={DEFAULT_ID}
                label={t('llm.wizard.models.manual.default.label')}
                help={needsId ? undefined : t('llm.wizard.models.manual.default.help')}
            >
                <TextInput
                    id={DEFAULT_ID}
                    value={chosen.model}
                    mono
                    width="long"
                    describedBy={describedBy(DEFAULT_ID, { help: !needsId, error: false })}
                    onInput={(model) => choose({ model })}
                />
            </FieldRow>
            <PriceFields connection={connection} model={chosen.model.trim()} idPrefix={DEFAULT_ID} />
            <DisclosureButton expanded={strongOpen} onToggle={() => setStrongOpen(!strongOpen)} controls={`${STRONG_ID}-region`}>
                {t('llm.wizard.models.manual.strong.add')}
            </DisclosureButton>
            {strongOpen
                ? (
                    <div id={`${STRONG_ID}-region`}>
                        <FieldRow controlId={STRONG_ID} label={t('llm.wizard.models.manual.strong.label')} help={t('llm.wizard.models.strong.help')}>
                            <TextInput
                                id={STRONG_ID}
                                value={chosen.strongModel}
                                mono
                                width="long"
                                onInput={(strongModel) => choose({ strongModel })}
                            />
                        </FieldRow>
                        <PriceFields connection={connection} model={chosen.strongModel.trim()} idPrefix={STRONG_ID} />
                    </div>
                )
                : null}
        </>
    );
}

/** "What one request costs": each feature with its typical tokens and the cost with the model it asks. */
function CostPanel({ draft, features }: { draft: ConnectionDraft; features: FeaturesDraft }): JSX.Element {
    const translator = useT();
    const { t } = translator;
    const models = chosenModels(draft);
    const priceOf = (model: string) => modelPrice(draft, model);

    return (
        <Panel icon="payments" title={t('llm.wizard.cost.title')} live>
            <ul>
                {features.slice.features.map((entry) => {
                    const estimate = featureEstimate(entry, choiceOf(features, entry), models, priceOf);
                    const { key, label, typicalInputTokens, typicalOutputTokens } = entry.feature;

                    return (
                        <li key={key}>
                            <strong>{label}</strong>
                            {hasTypicalTokens(entry.feature) ? (
                                <>
                                    {' '}
                                    <span>{t('llm.wizard.cost.tokens', translator.n(typicalInputTokens), translator.n(typicalOutputTokens))}</span>
                                </>
                            ) : null}
                            {' '}
                            <strong>{estimate === null || estimate.cost === null ? t('llm.wizard.status.none') : usd(estimate.cost)}</strong>
                        </li>
                    );
                })}
            </ul>
            <p>{costNote(translator, priceOf(models.model.trim()), models.model.trim())}</p>
        </Panel>
    );
}

export function createModelsStep(
    connectionItem: RegisteredDraftItem<ConnectionDraft, ConnectionEdit>,
    featuresItem: RegisteredDraftItem<FeaturesDraft, FeatureEdit>,
): ComponentType {
    return function ModelsStep(): JSX.Element {
        const connection = useDraftItem(connectionItem);
        const features = useDraftItem(featuresItem);
        const { t } = useT();
        const draft = connection.state;
        if (chosenOffer(draft) === null) {
            return <Notice tone="info">{t('llm.wizard.connect.pick_first')}</Notice>;
        }
        const listed = listedModels(draft);

        return (
            <Columns aside={<CostPanel draft={draft} features={features.state} />}>
                <Card icon="neurology" title={t('llm.wizard.models.card')}>
                    <p>
                        {listed === null
                            ? t('llm.wizard.models.card.manual')
                            : t('llm.wizard.models.card.listed', listed.length)}
                    </p>
                    {listed === null
                        ? <TypedModels connection={connection} />
                        : <ListedModels connection={connection} listed={listed} />}
                    <StepIssues issues={connection.issues} step={MODELS_STEP} />
                </Card>
            </Columns>
        );
    };
}
