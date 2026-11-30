/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

/**
 * The `features` draft item as the wizard drives it: read from its slice, edited by the features draft's rules,
 * listed in the review in this module's words, and saved through the item's own `save` endpoint after the settings
 * and the connection, which answers the slice after the save.
 */
import {
    defineDraftItem,
    type ItemIssue,
    type ItemReviewRow,
    type RegisteredDraftItem,
    type Translator,
} from '@hryvinskyi/admin-setup-wizard';
import { parseFeaturesSlice } from '../adapters/features-answers.ts';
import {
    applyFeatureEdit,
    discardFeatureChange,
    discardFeatures,
    featureChangeKey,
    featureChanges,
    featuresPending,
    featuresSaveRequest,
    limitIssues,
    rebaseFeatures,
    startFeatures,
    type FeatureEdit,
    type FeaturesDraft,
    type FeaturesSlice,
} from '../domain/features.ts';
import { wordFeatureChange } from '../ui/features-wording.ts';
import { FEATURE_CHANGE_STEPS, FEATURES_ITEM, LIMITS_STEP } from '../ui/step-ids.ts';

function reviewRows(translator: Translator, draft: FeaturesDraft): readonly ItemReviewRow[] {
    return featureChanges(draft).map((change) => ({
        key: featureChangeKey(change),
        step: FEATURE_CHANGE_STEPS[change.field],
        ...wordFeatureChange(translator, change),
    }));
}

function issues(translator: Translator, draft: FeaturesDraft): readonly ItemIssue[] {
    return limitIssues(draft).map((feature) => ({
        step: LIMITS_STEP,
        row: null,
        message: translator.t('llm.wizard.issue.daily_limit', feature.label),
    }));
}

export function createFeaturesItem(translator: Translator): RegisteredDraftItem<FeaturesDraft, FeatureEdit> {
    return defineDraftItem<FeaturesDraft, FeatureEdit, FeaturesSlice>({
        id: FEATURES_ITEM,
        read: (slice, path) => startFeatures(parseFeaturesSlice(slice, path)),
        edit: (draft, edit) => applyFeatureEdit(draft, edit),
        isPending: featuresPending,
        reviewRows: (draft) => reviewRows(translator, draft),
        discard: discardFeatures,
        discardRow: discardFeatureChange,
        issues: (draft) => issues(translator, draft),
        save: async (draft, transport, signal) =>
            parseFeaturesSlice(await transport.post('save', featuresSaveRequest(draft), signal), '$'),
        rebase: (current, sent, slice) => ({ state: rebaseFeatures(current, sent, slice), refused: new Map() }),
    });
}
