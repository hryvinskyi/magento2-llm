/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

/**
 * The limits step: the monthly budget in US dollars with what happens when it is used up and the warning at 80 %,
 * the longest answer and how long a request waits, each a setting the server declares; a closed "Daily limit per
 * feature" under them; and beside them what the budget buys.
 *
 * The budget applies only when the default model has a price, from the catalogue or entered: without one its three
 * controls are disabled, a notice says why and leads back to the models step, and a budget already stored stays
 * stored. Without a budget the two controls that depend on it are disabled and a warning says that only the daily
 * limits stop the spending. A daily limit is never emptied to "no limit" here.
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
    Switch,
    TextInput,
} from '@hryvinskyi/admin-ui';
import {
    flagOf,
    SettingField,
    textOf,
    useDraftItem,
    useSetting,
    useStepNavigation,
    useT,
    type DraftItemBinding,
    type RegisteredDraftItem,
} from '@hryvinskyi/admin-setup-wizard';
import { parseBudget } from '../domain/budget.ts';
import type { ConnectionDraft, ConnectionEdit } from '../domain/draft.ts';
import { budgetStanding, whatBudgetBuys } from '../domain/estimates.ts';
import { choiceOf, limitProblem, type FeatureEdit, type FeaturesDraft } from '../domain/features.ts';
import { chosenModels, modelPrice } from '../domain/rules.ts';
import { budgetNote, buysView } from './price-words.ts';
import { LIMIT_SETTINGS, LIMITS_STEP, MODELS_STEP } from './step-ids.ts';
import { StepIssues } from './StepIssues.tsx';

/** What each choice of "When the budget is used up" means, by the setting's option value. */
const AT_LIMIT_HELP: Readonly<Record<string, string>> = {
    pause: 'llm.wizard.limits.at_limit.pause',
    warn: 'llm.wizard.limits.at_limit.warn',
};

function DailyLimits({ features }: { features: DraftItemBinding<FeaturesDraft, FeatureEdit> }): JSX.Element {
    const translator = useT();
    const { t } = translator;
    const [open, setOpen] = useState(false);
    const region = 'llm-wizard-daily-limits';

    return (
        <div>
            <DisclosureButton expanded={open} onToggle={() => setOpen(!open)} controls={region}>
                {t('llm.wizard.limits.daily.toggle')}
            </DisclosureButton>
            {open
                ? (
                    <div id={region}>
                        <p>{t('llm.wizard.limits.daily.help')}</p>
                        {features.state.slice.features.map((entry) => {
                            const id = `llm-wizard-limit-${entry.feature.key}`;
                            const choice = choiceOf(features.state, entry);
                            const problems = limitProblem(entry, choice)
                                ? [t('llm.wizard.issue.daily_limit', entry.feature.label)]
                                : [];
                            const none = entry.stored.dailyLimit === 0 && choice.limitText.trim() === '';

                            return (
                                <FieldRow
                                    key={entry.feature.key}
                                    controlId={id}
                                    label={entry.feature.label}
                                    help={none ? t('llm.wizard.limits.daily.none') : undefined}
                                    problems={problems}
                                >
                                    <TextInput
                                        id={id}
                                        value={choice.limitText}
                                        width="short"
                                        suffix={t('llm.wizard.limits.daily.unit')}
                                        invalid={problems.length > 0}
                                        describedBy={describedBy(id, { help: none, error: problems.length > 0 })}
                                        onInput={(text) => features.edit({ type: 'typeLimit', key: entry.feature.key, text })}
                                    />
                                </FieldRow>
                            );
                        })}
                    </div>
                )
                : null}
        </div>
    );
}

export function createLimitsStep(
    connectionItem: RegisteredDraftItem<ConnectionDraft, ConnectionEdit>,
    featuresItem: RegisteredDraftItem<FeaturesDraft, FeatureEdit>,
): ComponentType {
    return function LimitsStep(): JSX.Element {
        const connection = useDraftItem(connectionItem);
        const features = useDraftItem(featuresItem);
        const navigation = useStepNavigation();
        const translator = useT();
        const { t } = translator;
        const budget = useSetting(LIMIT_SETTINGS.budget);
        const atLimit = useSetting(LIMIT_SETTINGS.atLimit);
        const warn80 = useSetting(LIMIT_SETTINGS.warn80);
        const maxOutput = useSetting(LIMIT_SETTINGS.maxOutput);
        const timeout = useSetting(LIMIT_SETTINGS.timeout);
        const draft = connection.state;
        const models = chosenModels(draft);
        const defaultModel = models.model.trim();
        const priceOf = (model: string) => modelPrice(draft, model);
        const standing = budgetStanding(features.state, models, priceOf);
        const budgetText = textOf(budget.value);
        const reading = parseBudget(budgetText);
        const noBudget = reading.ok && reading.value === null;
        const dependsOff = !standing.applies || noBudget;
        const buys = buysView(translator, whatBudgetBuys(budgetText, features.state, models, priceOf));

        return (
            <Columns
                aside={(
                    <Panel icon="calculate" title={t('llm.wizard.buys.title')} live>
                        <p><strong>{buys.count}</strong></p>
                        {buys.unit === '' ? null : <p>{buys.unit}</p>}
                        {buys.note === '' ? null : <p>{buys.note}</p>}
                    </Panel>
                )}
            >
                <Card icon="speed" title={t('llm.wizard.limits.card')}>
                    <p>{t('llm.wizard.limits.subtitle')}</p>
                    {standing.applies
                        ? null
                        : (
                            <Notice
                                tone="info"
                                muted
                                action={{ label: t('llm.wizard.limits.to_models'), onClick: () => navigation.visit(MODELS_STEP) }}
                            >
                                {t('llm.wizard.limits.no_price', defaultModel === '' ? t('llm.wizard.value.default_model') : defaultModel)}
                                {noBudget ? null : ` ${t('llm.wizard.limits.budget_kept', budgetText.trim())}`}
                            </Notice>
                        )}
                    <SettingField setting={budget} label={t('llm.wizard.limits.budget.label')} help={budgetNote(translator, priceOf(defaultModel))}>
                        {(control) => (
                            <TextInput
                                id={control.id}
                                value={budgetText}
                                width="short"
                                disabled={control.disabled || !standing.applies}
                                invalid={control.invalid}
                                describedBy={control.describedBy}
                                onBlur={control.onBlur}
                                onInput={(text) => budget.set(text)}
                            />
                        )}
                    </SettingField>
                    {standing.applies && noBudget
                        ? <Notice tone="warning">{t('llm.wizard.limits.no_budget')}</Notice>
                        : null}
                    {standing.applies && standing.strongUnpriced
                        ? <Notice tone="info" muted>{t('llm.wizard.limits.strong_unpriced', models.strongModel.trim())}</Notice>
                        : null}
                    <SettingField setting={atLimit} label={t('llm.wizard.limits.at_limit.label')} labelFor={false}>
                        {(control) => (
                            <RadioCards
                                name={control.id}
                                label={t('llm.wizard.limits.at_limit.label')}
                                variant="plain"
                                direction="column"
                                value={textOf(atLimit.value)}
                                disabled={control.disabled || dependsOff}
                                describedBy={control.describedBy}
                                options={atLimit.definition.options.map((option) => {
                                    const help = AT_LIMIT_HELP[option.value];

                                    return {
                                        value: option.value,
                                        label: option.label,
                                        description: help === undefined ? undefined : t(help),
                                    };
                                })}
                                onChange={(value) => atLimit.set(value)}
                            />
                        )}
                    </SettingField>
                    <SettingField setting={warn80} label={t('llm.wizard.limits.warn_80.label')} help={t('llm.wizard.limits.warn_80.help')}>
                        {(control) => (
                            <Switch
                                id={control.id}
                                checked={flagOf(warn80.value) && !dependsOff}
                                disabled={control.disabled || dependsOff}
                                describedBy={control.describedBy}
                                onChange={(checked) => warn80.set(checked)}
                            />
                        )}
                    </SettingField>
                    <SettingField setting={maxOutput} label={t('llm.wizard.limits.max_output.label')} help={t('llm.wizard.limits.max_output.help')}>
                        {(control) => (
                            <SelectInput
                                id={control.id}
                                value={textOf(maxOutput.value)}
                                width="medium"
                                disabled={control.disabled}
                                describedBy={control.describedBy}
                                options={maxOutput.definition.options}
                                onChange={(value) => maxOutput.set(value)}
                            />
                        )}
                    </SettingField>
                    <SettingField setting={timeout} label={t('llm.wizard.limits.timeout.label')} help={t('llm.wizard.limits.timeout.help')}>
                        {(control) => (
                            <SelectInput
                                id={control.id}
                                value={textOf(timeout.value)}
                                width="medium"
                                disabled={control.disabled}
                                describedBy={control.describedBy}
                                options={timeout.definition.options}
                                onChange={(value) => timeout.set(value)}
                            />
                        )}
                    </SettingField>
                </Card>
                <DailyLimits features={features} />
                <StepIssues issues={features.issues} step={LIMITS_STEP} />
            </Columns>
        );
    };
}
