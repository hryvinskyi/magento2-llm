/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

/**
 * What the connection puts into the frame's own parts: the header's badge, the steps' one-line summaries and the
 * saved panel.
 *
 * - The badge says "Connected" while the stored writing provider can be called, else "Not connected".
 * - The models step sums up as the default model, the features step as how many features are on, the limits step as
 *   the monthly budget ("No budget", or "Not an amount" while the budget typed is not one).
 * - Once saved with a connection that can be called, the panel says so and offers two ways on: trying the first
 *   feature whose module declares where it is tried (its label and address are that module's; none, no row), and
 *   the Usage page.
 */
import type {
    HeaderBadge,
    RegisteredDraftItem,
    SavedLink,
    SavedPanelContribution,
    StepSummaryContext,
    Translator,
} from '@hryvinskyi/admin-setup-wizard';
import { parseBudget } from '../domain/budget.ts';
import type { ConnectionDraft, ConnectionEdit } from '../domain/draft.ts';
import { featuresOn, type FeatureEdit, type FeaturesDraft } from '../domain/features.ts';
import { chosenModels, chosenOffer, connectionPasses } from '../domain/rules.ts';
import { isConnected } from '../domain/slice.ts';
import { LIMIT_SETTINGS } from '../ui/step-ids.ts';

type ConnectionItem = RegisteredDraftItem<ConnectionDraft, ConnectionEdit>;

export function connectionBadge(item: ConnectionItem): HeaderBadge {
    return {
        badge: (context) => (isConnected(context.itemState(item).slice)
            ? { variant: 'on', text: context.t.t('llm.wizard.badge.connected') }
            : { variant: 'off', text: context.t.t('llm.wizard.badge.not_connected') }),
    };
}

/** The provider step's summary: the provider chosen. */
export function providerSummary(item: ConnectionItem): (context: StepSummaryContext) => string {
    return (context) => chosenOffer(context.itemState(item))?.label ?? '';
}

/** The connect step's summary: the test's word, or that the stored connection works. */
export function connectSummary(item: ConnectionItem): (context: StepSummaryContext) => string {
    return (context) => {
        const draft = context.itemState(item);
        const test = draft.test;
        if (test.kind === 'idle' || test.kind === 'testing') {
            return connectionPasses(draft) ? context.t.t('llm.wizard.status.stored.word') : '';
        }

        return test.kind === 'failed' ? context.t.t('llm.wizard.status.failed.word') : test.report.word;
    };
}

/** The models step's summary: the default model chosen. */
export function modelsSummary(item: ConnectionItem): (context: StepSummaryContext) => string {
    return (context) => chosenModels(context.itemState(item)).model.trim();
}

/** The features step's summary: how many of the features are on. */
export function featuresSummary(
    item: RegisteredDraftItem<FeaturesDraft, FeatureEdit>,
): (context: StepSummaryContext) => string {
    return (context) => {
        const draft = context.itemState(item);

        return context.t.t(
            'llm.wizard.summary.features',
            context.t.n(featuresOn(draft)),
            context.t.n(draft.slice.features.length),
        );
    };
}

/** The limits step's summary: the monthly budget. */
export function limitsSummary(context: StepSummaryContext): string {
    const value = context.view.value(LIMIT_SETTINGS.budget);
    const text = typeof value === 'string' ? value.trim() : '';
    const reading = parseBudget(text);
    if (!reading.ok) {
        return context.t.t('llm.wizard.summary.not_amount');
    }

    return reading.value === null ? context.t.t('llm.wizard.summary.no_budget') : context.t.t('llm.wizard.summary.budget', text);
}

function savedLinks(t: Translator, draft: ConnectionDraft): readonly SavedLink[] {
    const links = draft.slice.links;
    const usage: SavedLink = {
        title: t.t('llm.wizard.saved.usage.title'),
        meta: t.t('llm.wizard.saved.usage.meta'),
        href: links.usage,
        action: t.t('llm.wizard.saved.usage.action'),
    };
    if (links.tryIt === null) {
        return [usage];
    }

    return [
        {
            title: t.t('llm.wizard.saved.try.title'),
            meta: links.tryIt.feature,
            href: links.tryIt.url,
            action: links.tryIt.label,
        },
        usage,
    ];
}

export function savedPanel(item: ConnectionItem): SavedPanelContribution {
    return {
        title: (context) => (isConnected(context.itemState(item).slice)
            ? context.t.t('llm.wizard.saved.title')
            : null),
        links: (context) => {
            const draft = context.itemState(item);

            return isConnected(draft.slice) ? { items: savedLinks(context.t, draft) } : null;
        },
    };
}
