/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

/**
 * The page's heading: the module's name over the page's, the badge that says where the connection stands, the month
 * shown (a choice of the months the server keeps), and the links between the module's pages — Setup only for a user
 * who may open the setup wizard.
 */
import type { JSX } from 'preact';
import { Badge, Icon, ModuleNav, SelectInput, type NavItem } from '@hryvinskyi/admin-ui';
import type { Month } from '../domain/contract.ts';
import type { HeaderBadge } from '../domain/standing.ts';
import { WarnBadge } from './parts.tsx';
import { useUsage } from './usage-context.tsx';

type BadgeLook = { readonly tone: 'on' | 'off' | 'warn'; readonly phrase: string };

const BADGES = {
    not_connected: { tone: 'off', phrase: 'usage.badge.not_connected' },
    off: { tone: 'off', phrase: 'usage.badge.off' },
    key_refused: { tone: 'warn', phrase: 'usage.badge.key_refused' },
    budget_paused: { tone: 'warn', phrase: 'usage.badge.budget_paused' },
    not_usable: { tone: 'warn', phrase: 'usage.not_available' },
    connected: { tone: 'on', phrase: 'usage.badge.connected' },
} as const satisfies Record<HeaderBadge, BadgeLook>;

const BADGE_VIEWS = {
    on: (text: string) => <Badge variant="on">{text}</Badge>,
    off: (text: string) => <Badge variant="off">{text}</Badge>,
    warn: (text: string) => <WarnBadge>{text}</WarnBadge>,
} as const satisfies Record<BadgeLook['tone'], (text: string) => JSX.Element>;

export interface MonthChoice {
    readonly month: Month;
    readonly months: readonly Month[];
    readonly onChoose: (month: Month) => void;
}

export interface PageHeaderProps {
    /** None while the summary is not loaded. */
    readonly badge: HeaderBadge | null;
    readonly monthChoice: MonthChoice | null;
}

export function PageHeader({ badge, monthChoice }: PageHeaderProps): JSX.Element {
    const { config, words, format, ports, pageUrl } = useUsage();
    const look = badge === null ? null : BADGES[badge];
    const nav: NavItem[] = [{ href: pageUrl, label: words.t('usage.tab.usage'), current: true }];
    if (config.wizard !== null) {
        nav.push({ href: config.wizard.setup, label: words.t('usage.tab.setup') });
    }
    const now = ports.clock.now();

    return (
        <div class="ai-usage__top">
            <header class="ai-usage__header" style={HEADER_STYLE}>
                <div style={{ display: 'flex', gap: '14px', alignItems: 'center' }}>
                    <span class="hui-card__tile" style={TILE_STYLE}><Icon name="bolt" size={26} /></span>
                    <div style={{ display: 'flex', flexDirection: 'column', gap: '2px' }}>
                        <div style={{ fontSize: '12px', color: 'var(--hui-muted)' }}>{words.t('usage.module')}</div>
                        <h1 style={{ margin: 0, fontSize: '24px', fontWeight: 600, lineHeight: 1.2 }}>
                            {words.t('usage.title')}
                        </h1>
                    </div>
                </div>
                <div class="hui-actions">
                    {monthChoice === null || monthChoice.months.length < 2 ? null : (
                        <SelectInput
                            value={monthChoice.month}
                            compact
                            label={words.t('usage.month')}
                            options={monthChoice.months.map((month) => ({ value: month, label: format.month(month, now) }))}
                            onChange={(value) => {
                                const chosen = monthChoice.months.find((month) => month === value);
                                if (chosen !== undefined) {
                                    monthChoice.onChoose(chosen);
                                }
                            }}
                        />
                    )}
                    {look === null ? null : BADGE_VIEWS[look.tone](words.t(look.phrase))}
                </div>
            </header>
            <div style={NAV_STYLE}>
                <ModuleNav label={words.t('usage.tabs')} items={nav} />
            </div>
        </div>
    );
}

const HEADER_STYLE = {
    display: 'flex',
    justifyContent: 'space-between',
    alignItems: 'center',
    flexWrap: 'wrap',
    gap: '12px 24px',
    padding: '18px 30px',
    background: 'var(--hui-surface)',
} as const;

const TILE_STYLE = {
    width: '44px',
    height: '44px',
    background: 'var(--hui-accent)',
    color: 'var(--hui-on-accent)',
} as const;

const NAV_STYLE = {
    padding: '0 22px',
    background: 'var(--hui-surface)',
    borderTop: '1px solid var(--hui-line-faint)',
    borderBottom: '1px solid var(--hui-line)',
} as const;
