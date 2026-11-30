/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

/**
 * The readers the page's parsers are built from. A reader takes an `unknown` and the path it sits at, and returns the
 * typed value or throws a `ContractError` naming that path: the first wrong field stops the parse, so a half-read
 * answer never reaches the screen.
 *
 * They are stricter than a plain shape check where the answers make promises:
 *
 * - every field the answer lists is present; a field that may be empty is present as `null`, never left out;
 * - an object that carries its own `__proto__` key is refused, wherever it sits;
 * - a count is a whole number, 0 or more, that a number holds exactly;
 * - an amount of money is a whole number of billionths of a US dollar, read as a `bigint`.
 *
 * The error is the one the admin UI kit recognises by name and shape (`name`, `path`, `expected`), so the island start
 * logs its path. Nothing here imports the kit: the domain runs without the page.
 */

/** The answer does not have the agreed shape: a bug between the two sides, never a person's mistake. */
export class ContractError extends Error {
    readonly path: string;
    readonly expected: string;

    constructor(path: string, expected: string) {
        super(`${path}: expected ${expected}`);
        this.name = 'ContractError';
        this.path = path;
        this.expected = expected;
    }
}

export type Fields = Readonly<Record<string, unknown>>;

/** A key no answer may carry: one that would reach an object's prototype if it were ever copied naively. */
const PROTOTYPE_KEY = '__proto__';

/** The path of a key below `path`. */
export const at = (path: string, key: string): string => `${path}.${key}`;

/** An object (not an array, not null) without an own `__proto__` key. */
export function objectAt(value: unknown, path: string): Fields {
    if (typeof value !== 'object' || value === null || Array.isArray(value)) {
        throw new ContractError(path, 'an object');
    }
    if (Object.hasOwn(value, PROTOTYPE_KEY)) {
        throw new ContractError(at(path, PROTOTYPE_KEY), 'no such key');
    }
    const fields: Fields = Object.fromEntries(Object.entries(value));

    return fields;
}

/** A field the answer always carries, as it came. */
export function present(fields: Fields, key: string, path: string): unknown {
    if (!Object.hasOwn(fields, key)) {
        throw new ContractError(at(path, key), 'present');
    }

    return fields[key];
}

/** A field read by `read`. */
export function field<T>(fields: Fields, key: string, path: string, read: (value: unknown, path: string) => T): T {
    return read(present(fields, key, path), at(path, key));
}

/** A field that is present and either `null` or read by `read`. */
export function nullable<T>(
    fields: Fields,
    key: string,
    path: string,
    read: (value: unknown, path: string) => T,
): T | null {
    const value = present(fields, key, path);

    return value === null ? null : read(value, at(path, key));
}

export function textOf(value: unknown, path: string): string {
    if (typeof value !== 'string') {
        throw new ContractError(path, 'a string');
    }

    return value;
}

export function filledTextOf(value: unknown, path: string): string {
    const text = textOf(value, path);
    if (text.trim() === '') {
        throw new ContractError(path, 'a non-empty string');
    }

    return text;
}

export function boolOf(value: unknown, path: string): boolean {
    if (typeof value !== 'boolean') {
        throw new ContractError(path, 'a boolean');
    }

    return value;
}

/** A whole number, 0 or more, that a number holds exactly (a count of calls or tokens, a number of days). */
export function countOf(value: unknown, path: string): number {
    if (typeof value !== 'number' || !Number.isSafeInteger(value) || value < 0) {
        throw new ContractError(path, 'a whole number, 0 or more');
    }

    return value;
}

/** An id: a whole number above 0. */
export function idOf(value: unknown, path: string): number {
    const id = countOf(value, path);
    if (id === 0) {
        throw new ContractError(path, 'a whole number above 0');
    }

    return id;
}

/** A finite number, 0 or more (a share of a whole). */
export function ratioOf(value: unknown, path: string): number {
    if (typeof value !== 'number' || !Number.isFinite(value) || value < 0) {
        throw new ContractError(path, 'a number, 0 or more');
    }

    return value;
}

const DIGITS = /^(0|[1-9][0-9]*)$/;

/**
 * An amount of money, in billionths of a US dollar, as a `bigint`.
 *
 * The server writes it as a JSON integer. Up to 2^53 a number holds it exactly; beyond, the number the browser parsed
 * is the nearest one it can hold (off by a few billionths of a dollar past nine million dollars), and it is read as
 * that integer. A string of digits is read exactly, for a server that sends large amounts as text.
 */
export function nanoOf(value: unknown, path: string): bigint {
    if (typeof value === 'string' && DIGITS.test(value)) {
        return BigInt(value);
    }
    if (typeof value !== 'number' || !Number.isInteger(value) || value < 0) {
        throw new ContractError(path, 'a whole number of billionths of a dollar, 0 or more');
    }

    return BigInt(value);
}

export function listOf<T>(value: unknown, path: string, read: (item: unknown, path: string) => T): readonly T[] {
    if (!Array.isArray(value)) {
        throw new ContractError(path, 'an array');
    }
    const items: readonly unknown[] = value;

    return items.map((item, index) => read(item, `${path}[${String(index)}]`));
}

/** One of a closed set of words. */
export function oneOf<T extends string>(words: readonly T[], value: unknown, path: string): T {
    const word = words.find((candidate) => candidate === value);
    if (word === undefined) {
        throw new ContractError(path, `one of ${words.join(', ')}`);
    }

    return word;
}

const MOMENT = /^[0-9]{4}-[0-9]{2}-[0-9]{2}T[0-9]{2}:[0-9]{2}:[0-9]{2}Z$/;
const DAY = /^[0-9]{4}-[0-9]{2}-[0-9]{2}$/;
const MONTH = /^[0-9]{4}-(0[1-9]|1[0-2])$/;

/** A moment in UTC, `YYYY-MM-DDTHH:MM:SSZ`, as its milliseconds since the epoch. */
export function momentOf(value: unknown, path: string): number {
    const text = textOf(value, path);
    const time = MOMENT.test(text) ? Date.parse(text) : Number.NaN;
    if (Number.isNaN(time)) {
        throw new ContractError(path, 'a UTC moment such as 2026-11-14T13:58:40Z');
    }

    return time;
}

/** A day, `YYYY-MM-DD`, as the milliseconds of its start in UTC. */
export function dayOf(value: unknown, path: string): number {
    const text = textOf(value, path);
    const time = DAY.test(text) ? Date.parse(`${text}T00:00:00Z`) : Number.NaN;
    if (Number.isNaN(time)) {
        throw new ContractError(path, 'a day such as 2026-11-14');
    }

    return time;
}

declare const monthBrand: unique symbol;

/** A month, `YYYY-MM`. */
export type Month = string & { readonly [monthBrand]: 'Month' };

const isMonth = (text: string): text is Month => MONTH.test(text);

export function monthOf(value: unknown, path: string): Month {
    const text = textOf(value, path);
    if (!isMonth(text)) {
        throw new ContractError(path, 'a month such as 2026-11');
    }

    return text;
}

/** The milliseconds of a month's first moment in UTC. */
export const monthStart = (month: Month): number => Date.parse(`${month}-01T00:00:00Z`);
