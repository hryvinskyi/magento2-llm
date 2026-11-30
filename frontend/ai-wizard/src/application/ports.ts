/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

/**
 * What the connection's use cases need from the outside world: the item's two endpoints. An adapter implements it
 * over the wizard's transport; tests pass fakes.
 *
 * Each method rejects with the signal's reason once the signal is aborted, and with the transport's error, or a
 * contract error naming the path, when the answer is not the agreed one. Nothing behind the port repeats a request.
 */
import type { TestRequest, SaveRequest } from '../domain/rules.ts';
import type { ConnectionSlice } from '../domain/slice.ts';
import type { TestReport } from '../domain/test-state.ts';

export interface ConnectionGateway {
    /** Tests a connection without saving anything. */
    test(request: TestRequest, signal: AbortSignal): Promise<TestReport>;
    /** Saves the connection; answers the item's slice after the save. */
    save(request: SaveRequest, signal: AbortSignal): Promise<ConnectionSlice>;
}
