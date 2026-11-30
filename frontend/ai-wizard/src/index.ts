/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

/**
 * The AI models wizard's step plug-in, loaded by the page as `@hryvinskyi/llm-ai-wizard`: its default export registers
 * the connection and the features draft items (saved in that order, after the settings), the provider, connect,
 * models, features and limits steps, the header's badge and the saved panel. Importing it does nothing else.
 */
import type { PluginRegister } from '@hryvinskyi/admin-setup-wizard';
import { needsLook } from './domain/test-state.ts';
import { createConnectionItem } from './plugin/connection-item.ts';
import { createFeaturesItem } from './plugin/features-item.ts';
import {
    connectionBadge,
    connectSummary,
    featuresSummary,
    limitsSummary,
    modelsSummary,
    providerSummary,
    savedPanel,
} from './plugin/slots.ts';
import { createConnectStep } from './ui/ConnectStep.tsx';
import { createFeaturesStep } from './ui/FeaturesStep.tsx';
import { createLimitsStep } from './ui/LimitsStep.tsx';
import { createModelsStep } from './ui/ModelsStep.tsx';
import { createProviderStep } from './ui/ProviderStep.tsx';
import { CONNECT_STEP, FEATURES_STEP, LIMITS_STEP, MODELS_STEP, PROVIDER_STEP } from './ui/step-ids.ts';

const register: PluginRegister = (sdk) => {
    const item = createConnectionItem(sdk.translator);
    const features = createFeaturesItem(sdk.translator);
    sdk.registerDraftItem(item);
    sdk.registerDraftItem(features);
    sdk.registerStep({
        id: PROVIDER_STEP,
        icon: 'cloud_done',
        title: 'llm.wizard.step.provider.title',
        intro: 'llm.wizard.step.provider.intro',
        component: createProviderStep(item, features),
        summary: providerSummary(item),
    });
    sdk.registerStep({
        id: CONNECT_STEP,
        after: PROVIDER_STEP,
        icon: 'lock',
        title: 'llm.wizard.step.connect.title',
        intro: 'llm.wizard.step.connect.intro',
        component: createConnectStep(item),
        summary: connectSummary(item),
        attention: (context) => needsLook(context.itemState(item).test),
    });
    sdk.registerStep({
        id: MODELS_STEP,
        after: CONNECT_STEP,
        icon: 'neurology',
        title: 'llm.wizard.step.models.title',
        intro: 'llm.wizard.step.models.intro',
        component: createModelsStep(item, features),
        summary: modelsSummary(item),
    });
    sdk.registerStep({
        id: FEATURES_STEP,
        after: MODELS_STEP,
        icon: 'extension',
        title: 'llm.wizard.step.features.title',
        intro: 'llm.wizard.step.features.intro',
        component: createFeaturesStep(item, features),
        summary: featuresSummary(features),
    });
    sdk.registerStep({
        id: LIMITS_STEP,
        after: FEATURES_STEP,
        icon: 'speed',
        title: 'llm.wizard.step.limits.title',
        intro: 'llm.wizard.step.limits.intro',
        component: createLimitsStep(item, features),
        summary: limitsSummary,
    });
    sdk.registerHeaderBadge(connectionBadge(item));
    sdk.registerSavedPanel(savedPanel(item));
};

export default register;
