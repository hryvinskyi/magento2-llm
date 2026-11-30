/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

/**
 * The pieces of the page the kit draws in its stylesheet but has no component for, drawn in the kit's classes:
 *
 * - a card whose heading carries a line under the title and controls at its far end;
 * - a badge in the warning tone, for something that runs with a reservation (paused, not available);
 * - a link drawn as one of the kit's buttons, for an action that leads to another page — a real link, so it opens in
 *   a new tab like any other;
 * - a message strip whose action is such a link (the kit's strip takes a button).
 */
import type { ComponentChildren, JSX } from 'preact';
import { Icon, type Tone } from '@hryvinskyi/admin-ui';

export interface SectionCardProps {
    readonly icon: string;
    /** Translated. */
    readonly title: string;
    /** Translated. */
    readonly subtitle: string;
    readonly aside?: ComponentChildren | undefined;
    readonly children: ComponentChildren;
}

export function SectionCard({ icon, title, subtitle, aside, children }: SectionCardProps): JSX.Element {
    return (
        <section class="hui-card">
            <div class="hui-card__head" style={{ flexWrap: 'wrap', borderBottom: 0 }}>
                <span class="hui-card__tile"><Icon name={icon} size={20} /></span>
                <div class="hui-card__heading">
                    <h3 class="hui-card__title">{title}</h3>
                    <p class="hui-card__subtitle">{subtitle}</p>
                </div>
                {aside === undefined ? null : <div class="hui-card__aside">{aside}</div>}
            </div>
            {children}
        </section>
    );
}

export function WarnBadge({ children }: { readonly children: ComponentChildren }): JSX.Element {
    return (
        <span class="hui-badge hui-badge--warn">
            <span class="hui-badge__dot" aria-hidden="true" />
            {children}
        </span>
    );
}

export interface LinkButtonProps {
    readonly href: string;
    readonly variant: 'primary' | 'tertiary' | 'link';
    readonly iconEnd?: string | undefined;
    readonly children: ComponentChildren;
}

export function LinkButton({ href, variant, iconEnd, children }: LinkButtonProps): JSX.Element {
    return (
        <a class={`hui-button hui-button--${variant} hui-button--anchor`} href={href}>
            {children}
            {iconEnd === undefined ? null : <Icon name={iconEnd} size={16} />}
        </a>
    );
}

/** The glyph and the role of each tone, as the kit's own strip has them. */
const STRIP_TONES = {
    info: { icon: 'info', role: undefined },
    success: { icon: 'check_circle', role: 'status' },
    warning: { icon: 'warning', role: 'status' },
    error: { icon: 'error', role: 'alert' },
} as const satisfies Record<Tone, { readonly icon: string; readonly role: 'alert' | 'status' | undefined }>;

export interface LinkStripProps {
    readonly tone: Tone;
    /** The action as a link; none for a user who may not go there. */
    readonly link?: { readonly href: string; readonly label: string } | undefined;
    readonly children: ComponentChildren;
}

export function LinkStrip({ tone, link, children }: LinkStripProps): JSX.Element {
    const look = STRIP_TONES[tone];

    return (
        <div class="hui-strip" data-tone={tone} role={look.role}>
            <Icon name={look.icon} size={22} filled class="hui-strip__icon" />
            <div class="hui-strip__text">{children}</div>
            {link === undefined ? null : (
                <LinkButton href={link.href} variant="tertiary" iconEnd="arrow_forward">{link.label}</LinkButton>
            )}
        </div>
    );
}
