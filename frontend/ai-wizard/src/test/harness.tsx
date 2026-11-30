/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

/**
 * The AI wizard's page for tests: a page configuration around the connection's and the features' slices as the server
 * prints them (`Test/_contract/connection-slice.json` and `features-slice.json`, the fixtures the server's own tests
 * are held to), the limits settings as the server declares them, every phrase this module's
 * wizard contribution sends (`Test/_contract/ai-wizard-phrases.json`) worded as its own key, the plug-in registered
 * the way the page registers it, and a fake network. A phrase of this module the steps ask for that the contribution
 * does not send fails the test.
 */
import { readFileSync } from 'node:fs';
import type { JSX } from 'preact';
import { createTranslator, KitProvider, type Fetch, type HttpResponse, type Kit } from '@hryvinskyi/admin-ui';
import {
    applyPlugin,
    createWizardRuntime,
    parsePageConfig,
    useStepNavigation,
    WizardProvider,
    type StepId,
    type WizardRuntime,
} from '@hryvinskyi/admin-setup-wizard';
import register from '../index.ts';

const CONTRACT = new URL('../../../../Test/_contract/', import.meta.url);

function readJson(name: string): unknown {
    const value: unknown = JSON.parse(readFileSync(new URL(name, CONTRACT), 'utf8'));
    return value;
}

/** The connection's slice as the server prints it, read fresh for each call. */
export const contractSlice = (): unknown => readJson('connection-slice.json');

/** The features' slice as the server prints it, read fresh for each call. */
export const contractFeatures = (): unknown => readJson('features-slice.json');

/** Every phrase key the wizard contribution sends. */
export function phraseKeys(): readonly string[] {
    const value = readJson('ai-wizard-phrases.json');
    const keys: unknown = typeof value === 'object' && value !== null ? Reflect.get(value, 'keys') : undefined;
    if (!Array.isArray(keys) || !keys.every((key: unknown): key is string => typeof key === 'string')) {
        throw new Error('Test/_contract/ai-wizard-phrases.json: expected {"keys": [string, ...]}');
    }
    return keys;
}

export const TEST_ENDPOINT = 'https://admin.test/admin/hryvinskyi_llm/wizard/test/key/0a1b2c/';
export const SAVE_ENDPOINT = 'https://admin.test/admin/hryvinskyi_llm/wizard/saveConnection/key/0a1b2c/';
export const FEATURES_ENDPOINT = 'https://admin.test/admin/hryvinskyi_llm/wizard/saveFeatures/key/0a1b2c/';
export const SETTINGS_ENDPOINT = 'https://admin.test/admin/hryvinskyi_setup_wizard/wizard/save/id/ai_models/';

/** The stored values of the limits settings at the default scope, by setting key. */
export type LimitValues = Readonly<Record<string, boolean | string>>;

const option = (value: string, label: string): Record<string, string> => ({ value, label });

/** The limits settings as the server declares them, with the stored values given over the module's defaults. */
function limitSettings(values: LimitValues): readonly Record<string, unknown>[] {
    const setting = (
        key: string,
        kind: string,
        label: string,
        builtIn: boolean | string,
        extra: Record<string, unknown> = {},
    ): Record<string, unknown> => ({
        key,
        path: `hryvinskyi_llm/limits/${key}`,
        kind,
        step: 'limits',
        label,
        reach: 'default',
        builtIn,
        options: [],
        values: key in values ? { default: values[key] } : {},
        locks: {},
        ...extra,
    });

    return [
        setting('monthly_budget', 'text', 'Monthly budget (US dollars)', '', {
            pattern: { source: '^\\d{1,7}(\\.\\d{1,2})?$', flags: '' },
        }),
        setting('at_limit', 'choice', 'When the budget is used up', 'pause', {
            options: [option('pause', 'Pause the AI features'), option('warn', 'Keep working and warn')],
        }),
        setting('warn_80', 'flag', 'Warn at 80% of the budget', true),
        setting('max_output_tokens', 'choice', 'Longest answer', '400', {
            options: [option('200', '200 tokens'), option('400', '400 tokens'), option('800', '800 tokens')],
        }),
        setting('timeout', 'choice', 'Give up after', '20', {
            options: [option('10', '10 seconds'), option('20', '20 seconds'), option('60', '60 seconds')],
        }),
    ];
}

/** What a test page holds besides the connection's slice. */
export interface PageOptions {
    readonly features?: unknown;
    readonly limits?: LimitValues;
    /** Wording of some phrases, over each phrase worded as its own key. */
    readonly phrases?: Readonly<Record<string, string>>;
}

/** The page configuration of the AI wizard around a slice. */
export function pageConfig(slice: unknown = contractSlice(), options: PageOptions = {}): unknown {
    const config = {
        wizard: { id: 'ai_models', title: 'Set up AI Models', icon: 'bolt', reach: 'default' },
        formKey: 'form-key-fixture',
        endpoints: {
            save: 'https://admin.test/admin/hryvinskyi_setup_wizard/wizard/save/id/ai_models/',
            session: 'https://admin.test/admin/hryvinskyi_setup_wizard/wizard/session/id/ai_models/',
            items: {
                connection: { save: SAVE_ENDPOINT, test: TEST_ENDPOINT },
                features: { save: FEATURES_ENDPOINT },
            },
        },
        links: {
            advanced: { default: 'https://admin.test/admin/admin/system_config/edit/section/hryvinskyi_llm/' },
            close: { default: 'https://admin.test/admin/hryvinskyi_llm/usage/index/' },
        },
        locale: 'en_US',
        phrases: { ...Object.fromEntries(phraseKeys().map((key) => [key, key])), ...(options.phrases ?? {}) },
        plugins: [{ id: 'ai_models', module: '@hryvinskyi/llm-ai-wizard' }],
        initialScope: 'default',
        state: {
            scopes: [{ id: 'default', type: 'default', name: 'Default Config', code: '', parent: null }],
            settings: limitSettings(options.limits ?? {}),
            items: { connection: slice, features: options.features ?? contractFeatures() },
        },
        extensions: {},
    };
    return config;
}

/** One request the fake network was sent. */
export interface SentRequest {
    readonly url: string;
    readonly body: unknown;
    readonly signal: AbortSignal | null;
}

/** A fake network: records every request and answers each from the script, in order. */
export interface FakeNetwork {
    readonly fetch: Fetch;
    readonly sent: SentRequest[];
}

export type Scripted = (request: SentRequest) => Promise<HttpResponse>;

export const json = (status: number, body: unknown): HttpResponse => ({
    status,
    redirected: false,
    text: async () => JSON.stringify(body),
});

export function fakeNetwork(...answers: readonly Scripted[]): FakeNetwork {
    const sent: SentRequest[] = [];
    const queue = [...answers];
    const fetch: Fetch = (url, init) => {
        const body: unknown = typeof init.body === 'string' ? JSON.parse(init.body) : null;
        const request: SentRequest = { url, body, signal: init.signal ?? null };
        sent.push(request);
        const answer = queue.shift();
        return answer === undefined ? Promise.reject(new Error(`Nothing scripted for ${url}`)) : answer(request);
    };
    return { fetch, sent };
}

/** The wizard's runtime with the plug-in registered. */
export function createRuntime(
    network: FakeNetwork = fakeNetwork(),
    slice?: unknown,
    options: PageOptions = {},
): WizardRuntime {
    const runtime = createWizardRuntime(parsePageConfig(pageConfig(slice, options)), {
        fetch: network.fetch,
        baseUrl: 'https://admin.test/',
        navigator: { go: () => undefined, confirmLeave: () => true },
        logger: { error: () => undefined },
        // The frame's own phrases are the wizard package's to send on the real page; this module's must all be sent.
        onMissingPhrase: (key: string): void => {
            if (key.startsWith('llm.')) {
                throw new Error(`The wizard contribution sends no phrase ${key}`);
            }
        },
    });
    applyPlugin(runtime, register);
    return runtime;
}

/** The kit as a test provides it: its own phrases read as their keys. */
export function testKit(): Kit {
    return {
        locale: 'en_US',
        translator: createTranslator({
            locale: 'en_US',
            phrases: new Map(),
            onMissing: () => undefined,
        }),
    };
}

/** Renders the current step's own component, and what holds its Continue back. */
function CurrentStep(): JSX.Element {
    const navigation = useStepNavigation();
    const Step = navigation.current.step.component;
    return (
        <div>
            <Step />
            <output data-testid="held">{navigation.itemIssues.map((issue) => issue.message).join('|')}</output>
        </div>
    );
}

export interface StepPageProps {
    readonly runtime: WizardRuntime;
    readonly step: StepId;
}

/** One step of the wizard, inside the providers the page gives it. */
export function StepPage({ runtime, step }: StepPageProps): JSX.Element {
    return (
        <KitProvider kit={testKit()}>
            <WizardProvider runtime={runtime} initialStep={step}>
                <CurrentStep />
            </WizardProvider>
        </KitProvider>
    );
}
