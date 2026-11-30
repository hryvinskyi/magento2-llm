/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

/**
 * The connection item's endpoints over the wizard's transport: `test` and `save`, by the names the item's provider
 * gave them on the server.
 *
 * A test has a deadline of its own besides the caller's signal, and a test that runs out of it fails as a timeout.
 * Each answer is parsed, never cast: an answer of the wrong shape is a contract error naming its path.
 */
import { RequestError } from '@hryvinskyi/admin-setup-wizard';
import type { ConnectionGateway } from '../application/ports.ts';
import type { SaveRequest, TestRequest } from '../domain/rules.ts';
import type { ConnectionSlice } from '../domain/slice.ts';
import type { TestReport } from '../domain/test-state.ts';
import { parseSlice, parseTestReport } from './answers.ts';

/** How long a test may take: longer than the server's own wait for the provider, with room for one retry. */
export const TEST_DEADLINE_MS = 30_000;

/** Posts a JSON body to one of the item's endpoints and answers the decoded answer. */
export type ItemPost = (endpoint: string, body: unknown, signal: AbortSignal) => Promise<unknown>;

export function createConnectionGateway(post: ItemPost, testDeadlineMs = TEST_DEADLINE_MS): ConnectionGateway {
    return {
        async test(request: TestRequest, signal: AbortSignal): Promise<TestReport> {
            const deadline = AbortSignal.timeout(testDeadlineMs);
            try {
                return parseTestReport(await post('test', request, AbortSignal.any([signal, deadline])), '$');
            } catch (error) {
                if (deadline.aborted && !signal.aborted) {
                    throw new RequestError('timeout', null, { cause: error });
                }
                throw error;
            }
        },
        async save(request: SaveRequest, signal: AbortSignal): Promise<ConnectionSlice> {
            return parseSlice(await post('save', request, signal), '$');
        },
    };
}
