/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

/**
 * The island's composition root: from the page part of the island's document it builds what the page runs on — one
 * gateway over the page's endpoints, the page's wording in the admin user's locale — and returns the page to draw.
 *
 * The page part is read strictly: one that cannot be read throws a contract error naming its path, and the island
 * start shows the root's failure text in place of the page. Everything outside the browser's own objects arrives as
 * a dependency, so a test mounts the page with fakes.
 */
import type { ComponentChildren, JSX } from 'preact';
import { useMemo } from 'preact/hooks';
import { createTranslator, useKit, type Fetch } from '@hryvinskyi/admin-ui';
import type { Clock } from './application/ports.ts';
import type { Report } from './application/use-cases.ts';
import { createUsageGateway } from './adapters/gateway.ts';
import { parsePageConfig, type PageConfig } from './domain/page-config.ts';
import { createFormat } from './ui/format.ts';
import { UsagePage } from './ui/UsagePage.tsx';
import { UsageProvider, type Usage, type UsagePorts } from './ui/usage-context.tsx';

/** The island's name: the root's `data-role`, and the prefix of its loading line's and its document's. */
export const ISLAND_NAME = 'ai-usage';

export interface UsageDependencies {
    readonly fetch: Fetch;
    /** The admin form key valid now. */
    readonly formKey: () => string;
    readonly clock: Clock;
    readonly report: Report;
    readonly navigate: (url: string) => void;
}

interface UsageRootProps {
    readonly config: PageConfig;
    readonly ports: UsagePorts;
    readonly pageUrl: string;
    readonly children?: ComponentChildren;
}

/** Builds the page's wording in the kit's locale, once, and provides it with the ports. */
function UsageRoot({ config, ports, pageUrl }: UsageRootProps): JSX.Element {
    const { locale } = useKit();
    const usage = useMemo((): Usage => ({
        config,
        ports,
        pageUrl,
        words: createTranslator({
            locale,
            phrases: config.phrases,
            onMissing: (key) => ports.report(`The Usage page has no phrase ${key}`, key),
        }),
        format: createFormat(locale),
    }), [config, ports, pageUrl, locale]);

    return <UsageProvider usage={usage}><UsagePage /></UsageProvider>;
}

/** What the island draws into its root, from the page part of its document. */
export function mountUsage(root: HTMLElement, page: unknown, dependencies: UsageDependencies): ComponentChildren {
    const config = parsePageConfig(page);
    const document = root.ownerDocument;
    const ports: UsagePorts = {
        gateway: createUsageGateway(config.endpoints, {
            fetch: dependencies.fetch,
            formKey: dependencies.formKey,
            baseUrl: document.baseURI,
        }),
        clock: dependencies.clock,
        report: dependencies.report,
        navigate: dependencies.navigate,
    };

    return <UsageRoot config={config} ports={ports} pageUrl={document.location.href} />;
}
