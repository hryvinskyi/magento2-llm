/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

/**
 * A connection test, as the connect step tracks it.
 *
 * The server tests and words: its answer carries reason codes, the model ids and three phrases (a word, a note, a
 * line), shown exactly as they arrive. Nothing the provider wrote reaches the browser, so there is nothing of it to
 * show. Here the answer only decides which state the step is in:
 *
 * - `connected`: the provider answered (and listed models, when it lists);
 * - `listedNone`: the endpoint answered but named no model the key can use — for a provider whose endpoint the
 *   merchant sets, the models step asks for the id;
 * - `rejected`: the provider refused the key;
 * - `unreachable`: no usable answer came (no connection, a timeout, an error status, an answer that is not the
 *   provider's);
 * - `refused`: the server sent nothing, because the settings do not allow a connection (a key bound to another
 *   address, no key, no test request for the protocol);
 * - `failed`: the test request to the store itself did not come back with an answer.
 *
 * Every state after `idle` carries the revision of the draft it was started for, so an answer for fields that have
 * changed since is recognised and dropped.
 */

/** What a test found, by the server's code. */
export type TestReason =
    | 'ok'
    | 'unauthorized'
    | 'not_found'
    | 'rate_limited'
    | 'server_error'
    | 'unexpected'
    | 'refused_address'
    | 'connect'
    | 'timeout'
    | 'too_large'
    | 'protocol'
    | 'not_configured'
    | 'credential_required'
    | 'no_probe'
    | 'unknown_provider';

/** The server's answer to a test. */
export interface TestReport {
    readonly successful: boolean;
    readonly reason: TestReason;
    /** Why the settings refuse a connection (the server's code); null unless the test was not sent for that. */
    readonly refusal: string | null;
    /** Where the test went or would have gone; empty when there is nowhere. */
    readonly origin: string;
    readonly listed: boolean;
    readonly models: readonly string[];
    /** Translated by the server. */
    readonly word: string;
    readonly note: string;
    readonly line: string;
}

/** The states a test's answer leaves the step in. */
export type TestVerdict = 'connected' | 'listedNone' | 'rejected' | 'unreachable' | 'refused';

/** A test the server answered, one member per verdict. */
type AnsweredTest = {
    readonly [K in TestVerdict]: { readonly kind: K; readonly revision: number; readonly report: TestReport };
}[TestVerdict];

export type TestState =
    | { readonly kind: 'idle' }
    | { readonly kind: 'testing'; readonly revision: number }
    | AnsweredTest
    | { readonly kind: 'failed'; readonly revision: number; readonly failure: string };

/** How a test ended: an answer, or the request's own failure (a code the step words). */
export type TestOutcome =
    | { readonly kind: 'answered'; readonly report: TestReport }
    | { readonly kind: 'failed'; readonly failure: string };

/** What the verdict of one reason depends on besides the reason. */
interface VerdictFacts {
    readonly report: TestReport;
    /** The merchant sets the provider's endpoint. */
    readonly requiresEndpoint: boolean;
}

const unreachable = (): TestVerdict => 'unreachable';
const refused = (): TestVerdict => 'refused';

/** The verdict of each reason. */
const VERDICTS: { readonly [R in TestReason]: (facts: VerdictFacts) => TestVerdict } = {
    ok: ({ report }) => (report.listed && report.models.length === 0 ? 'listedNone' : 'connected'),
    unauthorized: () => 'rejected',
    not_found: ({ requiresEndpoint }) => (requiresEndpoint ? 'listedNone' : 'unreachable'),
    rate_limited: unreachable,
    server_error: unreachable,
    unexpected: unreachable,
    refused_address: unreachable,
    connect: unreachable,
    timeout: unreachable,
    too_large: unreachable,
    protocol: unreachable,
    not_configured: refused,
    credential_required: refused,
    no_probe: refused,
    unknown_provider: refused,
};

const REASONS: ReadonlySet<string> = new Set(Object.keys(VERDICTS));

export const isTestReason = (raw: string): raw is TestReason => REASONS.has(raw);

/** The state a test's outcome leaves the step in, for the draft revision it was started for. */
export function settledTest(outcome: TestOutcome, revision: number, requiresEndpoint: boolean): TestState {
    if (outcome.kind === 'failed') {
        return { kind: 'failed', revision, failure: outcome.failure };
    }
    const kind = VERDICTS[outcome.report.reason]({ report: outcome.report, requiresEndpoint });

    return { kind, revision, report: outcome.report };
}

/** Whether a test state asks the person to look again: the key, the address or the request failed. */
export function needsLook(test: TestState): boolean {
    return test.kind === 'rejected' || test.kind === 'unreachable' || test.kind === 'refused'
        || test.kind === 'failed';
}
