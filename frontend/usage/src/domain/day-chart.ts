/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

/**
 * The scale of the "Cost per day" chart: a bar per day the summary lists, the day that cost the most (drawn in the
 * accent colour and named under the chart), and which days carry a label under their bar — the first, every seventh
 * and the last, so the axis stays readable however many days the month has had.
 *
 * A chart of a month in which nothing cost anything has nothing to draw: `null`.
 */
import type { DayFigures } from './summary.ts';

/** Days between two labels under the bars. */
const LABEL_EVERY = 7;

export interface ChartBar {
    readonly day: number;
    readonly costNano: bigint;
    readonly calls: number;
    readonly labelled: boolean;
    readonly highest: boolean;
}

export interface DayChart {
    readonly bars: readonly ChartBar[];
    readonly first: number;
    readonly last: number;
    readonly highestDay: number;
}

/** The day of the month, from 1. */
const dayOfMonth = (day: number): number => new Date(day).getUTCDate();

export function dayChartOf(days: readonly DayFigures[]): DayChart | null {
    const first = days[0];
    const last = days[days.length - 1];
    if (first === undefined || last === undefined) {
        return null;
    }
    const highest = days.reduce((top, day) => (day.costNano > top.costNano ? day : top), first);
    if (highest.costNano <= 0n) {
        return null;
    }

    return {
        bars: days.map((day, index) => ({
            day: day.day,
            costNano: day.costNano,
            calls: day.calls,
            labelled: index === 0 || index === days.length - 1 || dayOfMonth(day.day) % LABEL_EVERY === 0,
            highest: day === highest,
        })),
        first: first.day,
        last: last.day,
        highestDay: highest.day,
    };
}
