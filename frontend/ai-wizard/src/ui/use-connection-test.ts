/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

/**
 * Binds the connection test to the connect step: the item's `test` endpoint behind the gateway, a runner in which the
 * newest test wins, and the draft's two edits that frame a test — started for a revision, settled for it.
 *
 * Leaving the step cancels the test still running: its answer, and any answer for fields changed since, is dropped,
 * and a test left running for the draft as it stands is abandoned, so the step can test again when it is back.
 * A failed request is worded by its kind; one whose answer could not be read is also logged for developers.
 */
import { useEffect, useMemo } from 'preact/hooks';
import {
    failureOf,
    isRequestError,
    useItemEndpoints,
    useLogger,
    type DraftItemBinding,
    type RegisteredDraftItem,
} from '@hryvinskyi/admin-setup-wizard';
import { createConnectionGateway } from '../adapters/gateway.ts';
import { createTestRunner } from '../application/test-runner.ts';
import type { ConnectionDraft, ConnectionEdit } from '../domain/draft.ts';
import { testRequestOf } from '../domain/rules.ts';

export interface ConnectionTest {
    /** Whether a test can be sent now. */
    readonly ready: boolean;
    readonly start: () => void;
}

export function useConnectionTest(
    item: RegisteredDraftItem<ConnectionDraft, ConnectionEdit>,
    connection: DraftItemBinding<ConnectionDraft, ConnectionEdit>,
): ConnectionTest {
    const endpoints = useItemEndpoints(item);
    const logger = useLogger();
    const runner = useMemo(
        () => createTestRunner(createConnectionGateway(
            (endpoint, body, signal) => endpoints.post(endpoint, body, { signal }),
        )),
        [endpoints],
    );
    useEffect(() => () => runner.cancel(), [runner]);

    const draft = connection.state;
    const request = testRequestOf(draft);

    const start = (): void => {
        if (request === null) {
            return;
        }
        const revision = draft.revision;
        if (connection.edit({ type: 'testStarted', revision }).status !== 'applied') {
            return;
        }
        void runner.run(request).then((run) => {
            if (run.status === 'superseded') {
                connection.edit({ type: 'testAbandoned', revision });
                return;
            }
            if (run.status === 'failed' && !isRequestError(run.error)) {
                logger.error('The connection test answered something that could not be read', run.error);
            }
            connection.edit({
                type: 'tested',
                revision,
                outcome: run.status === 'answered'
                    ? { kind: 'answered', report: run.report }
                    : { kind: 'failed', failure: failureOf(run.error).kind },
            });
        });
    };

    return { ready: request !== null, start };
}
