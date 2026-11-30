/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

/**
 * How long ago a moment was, in the largest whole unit that fits ("2 minutes ago", "3 hours ago", "yesterday"), for
 * the page to word with the locale's relative time. A moment in the future (a clock a little ahead of the server's)
 * reads as now.
 */

export type SpanUnit = 'second' | 'minute' | 'hour' | 'day';

export interface TimeSpan {
    /** 0 or less: how far back. */
    readonly value: number;
    readonly unit: SpanUnit;
}

const UNITS: readonly { readonly unit: SpanUnit; readonly ms: number; readonly below: number }[] = [
    { unit: 'second', ms: 1_000, below: 60_000 },
    { unit: 'minute', ms: 60_000, below: 3_600_000 },
    { unit: 'hour', ms: 3_600_000, below: 86_400_000 },
    { unit: 'day', ms: 86_400_000, below: Number.POSITIVE_INFINITY },
];

export function timeSpanSince(moment: number, now: number): TimeSpan {
    const elapsed = Math.max(0, now - moment);
    const fitting = UNITS.find((candidate) => elapsed < candidate.below) ?? { unit: 'day', ms: 86_400_000 };

    return { value: -Math.floor(elapsed / fitting.ms), unit: fitting.unit };
}
