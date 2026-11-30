/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

/**
 * Numbers, money, dates and durations in the admin user's locale.
 *
 * - Money is US dollars from the digits the domain rounded (`moneyDigits`): the locale places the sign and the
 *   separators around exactly those digits, so no amount passes through a float.
 * - The month, the day the budget starts again and the days of the chart are calendar values of UTC, as the server
 *   counts them; the moment of a request is shown in the browser's own time zone.
 */
import { moneyDigits } from '../domain/money.ts';
import type { Month } from '../domain/contract.ts';
import type { TimeSpan } from '../domain/time-span.ts';

export interface Format {
    /** `$3.42`, `$0.0007`, `<$0.0001`. */
    money(nano: bigint): string;
    /** `86%`; `digits` decimals. */
    percent(share: number, digits?: number): string;
    count(value: number): string;
    /** `November`, or `November 2025` for a month of another year than `now`'s. */
    month(month: Month, now: number): string;
    /** A day of UTC: `1 December`. */
    day(day: number): string;
    /** A day of UTC, short: `12 Nov`. */
    shortDay(day: number): string;
    /** A moment in the browser's time zone, for a row: `14 Nov, 13:58:40`. */
    moment(moment: number): string;
    /** A moment in the browser's time zone, in full: `14 November 2026 at 13:58:40`. */
    fullMoment(moment: number): string;
    /** `2 minutes ago`, `yesterday`. */
    ago(span: TimeSpan): string;
    /** `1.4s`. */
    duration(ms: number): string;
}

/** `en_US` → `en-US`; a code the runtime does not know falls back to its default locale. */
function localeTag(locale: string): string | undefined {
    try {
        return Intl.getCanonicalLocales(locale.replace('_', '-'))[0];
    } catch {
        return undefined;
    }
}

const LESS_THAN = '<';

export function createFormat(locale: string): Format {
    const tag = localeTag(locale);
    const counts = new Intl.NumberFormat(tag);
    const months = new Intl.DateTimeFormat(tag, { month: 'long', timeZone: 'UTC' });
    const monthsOfYear = new Intl.DateTimeFormat(tag, { month: 'long', year: 'numeric', timeZone: 'UTC' });
    const days = new Intl.DateTimeFormat(tag, { day: 'numeric', month: 'long', timeZone: 'UTC' });
    const shortDays = new Intl.DateTimeFormat(tag, { day: 'numeric', month: 'short', timeZone: 'UTC' });
    const moments = new Intl.DateTimeFormat(tag, {
        day: 'numeric',
        month: 'short',
        hour: '2-digit',
        minute: '2-digit',
        second: '2-digit',
    });
    const fullMoments = new Intl.DateTimeFormat(tag, { dateStyle: 'long', timeStyle: 'medium' });
    const relative = new Intl.RelativeTimeFormat(tag, { numeric: 'auto' });
    const seconds = new Intl.NumberFormat(tag, {
        style: 'unit',
        unit: 'second',
        unitDisplay: 'narrow',
        minimumFractionDigits: 1,
        maximumFractionDigits: 1,
    });

    const money = (nano: bigint): string => {
        const digits = moneyDigits(nano);
        const dollars = new Intl.NumberFormat(tag, {
            style: 'currency',
            currency: 'USD',
            minimumFractionDigits: digits.fraction.length,
            maximumFractionDigits: digits.fraction.length,
        });
        const text = dollars.formatToParts(digits.whole)
            .map((part) => (part.type === 'fraction' ? digits.fraction : part.value))
            .join('');

        return digits.below ? `${LESS_THAN}${text}` : text;
    };

    return {
        money,
        percent: (share, digits = 0) => new Intl.NumberFormat(tag, {
            style: 'percent',
            minimumFractionDigits: digits,
            maximumFractionDigits: digits,
        }).format(share),
        count: (value) => counts.format(value),
        month: (month, now) => {
            const start = Date.parse(`${month}-01T00:00:00Z`);
            const sameYear = new Date(start).getUTCFullYear() === new Date(now).getUTCFullYear();

            return (sameYear ? months : monthsOfYear).format(start);
        },
        day: (day) => days.format(day),
        shortDay: (day) => shortDays.format(day),
        moment: (moment) => moments.format(moment),
        fullMoment: (moment) => fullMoments.format(moment),
        ago: (span) => relative.format(span.value, span.unit),
        duration: (ms) => seconds.format(ms / 1000),
    };
}
