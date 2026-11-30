/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

/**
 * The wizard's steps and draft items, by the ids the wizard knows them under, and the step each issue and each
 * review row belongs to. The limits step's id is also the step the server declares the limits settings under.
 */
import { requireDraftItemId, requireSettingKey, requireStepId, type StepId } from '@hryvinskyi/admin-setup-wizard';
import type { FeatureChangeField } from '../domain/features.ts';
import type { ChangeField } from '../domain/review.ts';
import type { ConnectionIssue } from '../domain/rules.ts';

/** The items' ids, the names their providers are registered under on the server. */
export const CONNECTION_ITEM = requireDraftItemId('connection');
export const FEATURES_ITEM = requireDraftItemId('features');

export const PROVIDER_STEP = requireStepId('provider');
export const CONNECT_STEP = requireStepId('connect');
export const MODELS_STEP = requireStepId('models');
export const FEATURES_STEP = requireStepId('features');
export const LIMITS_STEP = requireStepId('limits');

/** The limits settings, by the keys the server declares them under for the limits step. */
export const LIMIT_SETTINGS = {
    budget: requireSettingKey('monthly_budget'),
    atLimit: requireSettingKey('at_limit'),
    warn80: requireSettingKey('warn_80'),
    maxOutput: requireSettingKey('max_output_tokens'),
    timeout: requireSettingKey('timeout'),
} as const;

/** The step that holds each issue's Continue back. */
export const ISSUE_STEPS: Readonly<Record<ConnectionIssue, StepId>> = {
    pick_provider: PROVIDER_STEP,
    test_connection: CONNECT_STEP,
    enter_model: MODELS_STEP,
    model_format: MODELS_STEP,
    same_models: MODELS_STEP,
    price_invalid: MODELS_STEP,
};

/** The step each review row of the features is listed under. */
export const FEATURE_CHANGE_STEPS: Readonly<Record<FeatureChangeField, StepId>> = {
    switch: FEATURES_STEP,
    tier: FEATURES_STEP,
    limit: LIMITS_STEP,
};

/** The step each review row is listed under. */
export const CHANGE_STEPS: Readonly<Record<ChangeField, StepId>> = {
    provider: PROVIDER_STEP,
    decisionProvider: PROVIDER_STEP,
    enabled: PROVIDER_STEP,
    endpoint: CONNECT_STEP,
    credential: CONNECT_STEP,
    model: MODELS_STEP,
    strongModel: MODELS_STEP,
    prices: MODELS_STEP,
};
