/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

/**
 * The Usage page for tests: the page drawn inside the kit's provider and its own, from the page part of the document
 * (`answers.ts`) and the English phrases, over a scripted gateway whose every call waits until the test answers it
 * (`scripted-gateway.ts`). Every phrase the page asks for that the document lacks, and every failure the page
 * reports, is recorded.
 */
import { act, render, type RenderResult } from '@testing-library/preact';
import { createTranslator, KitProvider, type Kit } from '@hryvinskyi/admin-ui';
import { parsePageConfig } from '../domain/page-config.ts';
import { createFormat } from '../ui/format.ts';
import { UsagePage } from '../ui/UsagePage.tsx';
import { UsageProvider, type Usage } from '../ui/usage-context.tsx';
import { NOW, pageConfig } from './answers.ts';
import { PHRASES } from './phrases.ts';
import { scriptedGateway, type ScriptedGateway } from './scripted-gateway.ts';

/** The kit's phrases the page's parts read. */
export const KIT_PHRASES: ReadonlyMap<string, string> = new Map([
    ['kit.chart.share', '%1%'],
    ['kit.chart.values', 'Values of the chart: %1'],
    ['kit.drawer.close', 'Close'],
    ['kit.select.row', 'Select %1'],
    ['kit.state.clear', 'Clear filters'],
    ['kit.state.retry', 'Try again'],
    ['kit.switch.no', 'No'],
    ['kit.switch.yes', 'Yes'],
    ['kit.table.loading', 'Loading'],
]);

/** Lets the page draw what a settled promise changed. */
export const settle = (): Promise<void> => act(async () => {
    await new Promise((resolve) => {
        setTimeout(resolve, 0);
    });
});

export interface PageOptions {
    readonly canSwitchFeatures?: boolean;
    readonly wizard?: boolean;
    /** The gateway answers even a call the page gave up, as a late answer would arrive. */
    readonly lateAnswers?: boolean;
}

export interface DrawnPage {
    readonly view: RenderResult;
    readonly gateway: ScriptedGateway;
    /** The phrase keys the page asked for that the document lacks. */
    readonly missing: string[];
    /** The failures the page reported. */
    readonly reported: unknown[];
    /** The addresses the page left for. */
    readonly visited: string[];
}

export function drawPage(options: PageOptions = {}): DrawnPage {
    const gateway = scriptedGateway(settle, options.lateAnswers ?? false);
    const missing: string[] = [];
    const reported: unknown[] = [];
    const visited: string[] = [];
    const config = parsePageConfig(pageConfig(PHRASES, options.canSwitchFeatures ?? true, options.wizard ?? true));
    const kit: Kit = {
        locale: 'en_US',
        translator: createTranslator({ locale: 'en_US', phrases: KIT_PHRASES, onMissing: (key) => missing.push(key) }),
    };
    const usage: Usage = {
        config,
        ports: {
            gateway,
            clock: { now: () => NOW },
            report: (_message, detail) => reported.push(detail),
            navigate: (url) => visited.push(url),
        },
        words: createTranslator({ locale: 'en_US', phrases: config.phrases, onMissing: (key) => missing.push(key) }),
        format: createFormat('en_US'),
        pageUrl: 'https://admin.test/admin/hryvinskyi_llm/usage/index/key/0a1b2c/',
    };
    const view = render(
        <KitProvider kit={kit}>
            <UsageProvider usage={usage}>
                <UsagePage />
            </UsageProvider>
        </KitProvider>,
    );

    return { view, gateway, missing, reported, visited };
}

/** The page's text as a person reads it: the text of each element apart from the next, whitespace folded. */
export function textOf(element: Element): string {
    const walker = element.ownerDocument.createTreeWalker(element, 4);
    const parts: string[] = [];
    for (let node = walker.nextNode(); node !== null; node = walker.nextNode()) {
        parts.push(node.textContent ?? '');
    }

    return parts.join(' ').replace(/\s+/g, ' ').trim();
}
