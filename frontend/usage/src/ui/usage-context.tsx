/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

/**
 * What the page's components read from the composition root: the page's configuration, its ports (the gateway, the
 * clock, where failures are reported, how the page leaves for another address), and its wording — the page's phrases
 * and the locale's formats.
 *
 * Read through `useUsage()`, which fails loudly outside the provider: a part of the page drawn without its ports is
 * a wiring fault. Tests provide the same context with fakes.
 */
import { createContext, type ComponentChildren, type JSX } from 'preact';
import { useContext } from 'preact/hooks';
import type { Translator } from '@hryvinskyi/admin-ui';
import type { Report } from '../application/use-cases.ts';
import type { Clock, UsageGateway } from '../application/ports.ts';
import type { PageConfig } from '../domain/page-config.ts';
import type { Format } from './format.ts';

export interface UsagePorts {
    readonly gateway: UsageGateway;
    readonly clock: Clock;
    readonly report: Report;
    /** Leaves the page for an address (another admin page). */
    readonly navigate: (url: string) => void;
}

export interface Usage {
    readonly config: PageConfig;
    readonly ports: UsagePorts;
    /** Words the page's phrases. */
    readonly words: Translator;
    readonly format: Format;
    /** The address of this page, for the module's navigation. */
    readonly pageUrl: string;
}

const UsageContext = createContext<Usage | null>(null);

export function UsageProvider({ usage, children }: { readonly usage: Usage; readonly children?: ComponentChildren }): JSX.Element {
    return <UsageContext.Provider value={usage}>{children}</UsageContext.Provider>;
}

/** A part of the page was drawn outside a `UsageProvider`. */
export class MissingUsageError extends Error {
    constructor() {
        super('A part of the Usage page was drawn outside its UsageProvider');
        this.name = 'MissingUsageError';
    }
}

export function useUsage(): Usage {
    const usage = useContext(UsageContext);
    if (usage === null) {
        throw new MissingUsageError();
    }

    return usage;
}
