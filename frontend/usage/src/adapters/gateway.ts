/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

/**
 * The usage endpoints over the admin UI kit's JSON client: `summary`, `calls` and `call` read, `feature` switches.
 *
 * - Every call follows the caller's signal and has a deadline; the kit's client adds `isAjax` to every address and
 *   the form key to the switch, and turns a failed request into a `RequestError` of one kind.
 * - Every answer is parsed, never cast: an answer of the wrong shape is a contract error naming its path.
 * - The `call` endpoint answers 404 for a request the log no longer holds. The kit's client treats any status it does
 *   not name as a server failure, so the `call` requests go through a fetch that recognises that status first and
 *   fails with a marker the gateway turns into `CallNotFoundError`. The other endpoints keep the plain fetch: a 404
 *   from them is a failure like any other.
 */
import { createJsonClient, type Fetch, type JsonClient, type JsonClientOptions } from '@hryvinskyi/admin-ui';
import { CallNotFoundError, type CallsQuery, type UsageGateway } from '../application/ports.ts';
import { parseCallDetail, parseCallsPage, parseFeatureSwitched } from '../domain/calls.ts';
import type { Month } from '../domain/contract.ts';
import type { Endpoints } from '../domain/page-config.ts';
import { parseSummary } from '../domain/summary.ts';

/** How long a read of the summary or of one request may take. */
export const READ_DEADLINE_MS = 15_000;

/** How long a page of the log may take. */
export const LOG_DEADLINE_MS = 10_000;

/** How long switching a feature may take. */
export const SWITCH_DEADLINE_MS = 15_000;

const NOT_FOUND_STATUS = 404;
const NOT_FOUND_ANSWER = 'NotFoundAnswer';

/** The endpoint answered that it holds nothing under what was asked for. */
class NotFoundAnswer extends Error {
    constructor() {
        super('The endpoint holds nothing under what was asked for');
        this.name = NOT_FOUND_ANSWER;
    }
}

/** A fetch that fails with `NotFoundAnswer` on a 404 answer, and passes every other answer on unchanged. */
export function notFoundAware(fetch: Fetch): Fetch {
    return async (url, init) => {
        const response = await fetch(url, init);
        if (response.status === NOT_FOUND_STATUS) {
            throw new NotFoundAnswer();
        }

        return response;
    };
}

/** Whether a failure was caused by a 404 answer, however deep the client wrapped it. */
function causedByNotFound(error: unknown): boolean {
    let current: unknown = error;
    while (current instanceof Error) {
        if (current.name === NOT_FOUND_ANSWER) {
            return true;
        }
        current = current.cause;
    }

    return false;
}

function callsParams(query: CallsQuery): Record<string, string> {
    return {
        filter: query.filter,
        ...(query.feature === undefined ? {} : { feature: query.feature }),
        ...(query.before === undefined ? {} : { before: String(query.before) }),
    };
}

export function createUsageGateway(endpoints: Endpoints, options: JsonClientOptions): UsageGateway {
    const client: JsonClient = createJsonClient(options);
    const callClient: JsonClient = createJsonClient({ ...options, fetch: notFoundAware(options.fetch) });

    return {
        async summary(month: Month | null, signal: AbortSignal) {
            const answer = await client.get(endpoints.summary, {
                signal,
                timeoutMs: READ_DEADLINE_MS,
                ...(month === null ? {} : { query: { month } }),
            });

            return parseSummary(answer);
        },
        async calls(query: CallsQuery, signal: AbortSignal) {
            const answer = await client.get(endpoints.calls, {
                signal,
                timeoutMs: LOG_DEADLINE_MS,
                query: callsParams(query),
            });

            return parseCallsPage(answer);
        },
        async call(id: number, signal: AbortSignal) {
            let answer: unknown;
            try {
                answer = await callClient.get(endpoints.call, {
                    signal,
                    timeoutMs: READ_DEADLINE_MS,
                    query: { id: String(id) },
                });
            } catch (error) {
                if (!signal.aborted && causedByNotFound(error)) {
                    throw new CallNotFoundError(id, { cause: error });
                }
                throw error;
            }

            return parseCallDetail(answer);
        },
        async switchFeature(key: string, enabled: boolean, signal: AbortSignal) {
            const answer = await client.post(endpoints.feature, { key, enabled }, {
                signal,
                timeoutMs: SWITCH_DEADLINE_MS,
            });

            return parseFeatureSwitched(answer);
        },
    };
}
