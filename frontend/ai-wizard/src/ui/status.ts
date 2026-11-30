/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

/**
 * What the connect step's status panel shows for each state of the test. An answered test shows the server's word,
 * note and line exactly as they arrived; the states before an answer, and a test request that failed on the way to
 * the store, are worded here.
 */
import type { PanelState, Translator } from '@hryvinskyi/admin-setup-wizard';
import type { ConnectionDraft } from '../domain/draft.ts';
import { chosenOffer, connectionPasses } from '../domain/rules.ts';
import type { TestReport, TestState } from '../domain/test-state.ts';
import { failureNote } from './wording.ts';

export interface StatusView {
    readonly state: PanelState;
    readonly word: string;
    readonly note: string;
    /** The last answer's line; null before any. */
    readonly line: string | null;
}

type StateOf<K extends TestState['kind']> = Extract<TestState, { readonly kind: K }>;

const answered = (state: PanelState, report: TestReport): StatusView =>
    ({ state, word: report.word, note: report.note, line: report.line });

/** Words a state the server has not answered for. */
const worded = (t: Translator, state: PanelState, phrase: string): StatusView =>
    ({ state, word: t.t(`${phrase}.word`), note: t.t(`${phrase}.note`), line: null });

type Views = { readonly [K in TestState['kind']]: (t: Translator, draft: ConnectionDraft, test: StateOf<K>) => StatusView };

const VIEWS: Views = {
    idle: (t, draft) => (connectionPasses(draft)
        ? worded(t, 'good', 'llm.wizard.status.stored')
        : worded(t, 'idle', 'llm.wizard.status.idle')),
    testing: (t) => worded(t, 'working', 'llm.wizard.status.testing'),
    connected: (_t, _draft, test) => answered('good', test.report),
    listedNone: (_t, draft, test) =>
        answered(chosenOffer(draft)?.requiresEndpoint === true ? 'good' : 'attention', test.report),
    rejected: (_t, _draft, test) => answered('failed', test.report),
    unreachable: (_t, _draft, test) => answered('failed', test.report),
    refused: (_t, _draft, test) => answered('attention', test.report),
    failed: (t, _draft, test) => ({
        state: 'failed',
        word: t.t('llm.wizard.status.failed.word'),
        note: failureNote(t, test.failure),
        line: null,
    }),
};

function viewOf<K extends TestState['kind']>(t: Translator, draft: ConnectionDraft, test: StateOf<K>): StatusView {
    const view: (t: Translator, draft: ConnectionDraft, test: StateOf<K>) => StatusView = VIEWS[test.kind];

    return view(t, draft, test);
}

export function statusView(t: Translator, draft: ConnectionDraft): StatusView {
    return viewOf(t, draft, draft.test);
}
