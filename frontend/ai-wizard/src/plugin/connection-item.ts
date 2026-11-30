/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

/**
 * The `connection` draft item as the wizard drives it: read from its slice, edited by the draft's rules, listed in the
 * review in this module's words, and saved through the item's own `save` endpoint, which writes the whole connection
 * at once and answers the slice after the save. The item is saved after the wizard's settings, in the normal order.
 */
import {
    defineDraftItem,
    type ItemIssue,
    type ItemReviewRow,
    type RegisteredDraftItem,
    type Translator,
} from '@hryvinskyi/admin-setup-wizard';
import { parseSlice } from '../adapters/answers.ts';
import { createConnectionGateway } from '../adapters/gateway.ts';
import {
    applyEdit,
    discardDraft,
    rebaseDraft,
    startDraft,
    type ConnectionDraft,
    type ConnectionEdit,
} from '../domain/draft.ts';
import { changeKey, connectionChanges, discardChange } from '../domain/review.ts';
import { connectionIssues, isPending, saveRequestOf } from '../domain/rules.ts';
import type { ConnectionSlice } from '../domain/slice.ts';
import { CHANGE_STEPS, CONNECTION_ITEM, ISSUE_STEPS } from '../ui/step-ids.ts';
import { ISSUE_PHRASES, wordChange } from '../ui/wording.ts';

/** The connection's review rows, worded; no row carries a character of a key. */
function reviewRows(translator: Translator, draft: ConnectionDraft): readonly ItemReviewRow[] {
    return connectionChanges(draft).map((change) => ({
        key: changeKey(change),
        step: CHANGE_STEPS[change.field],
        ...wordChange(translator, change),
    }));
}

function issues(translator: Translator, draft: ConnectionDraft): readonly ItemIssue[] {
    return connectionIssues(draft).map((issue) => ({
        step: ISSUE_STEPS[issue],
        row: null,
        message: translator.t(ISSUE_PHRASES[issue]),
    }));
}

export function createConnectionItem(translator: Translator): RegisteredDraftItem<ConnectionDraft, ConnectionEdit> {
    return defineDraftItem<ConnectionDraft, ConnectionEdit, ConnectionSlice>({
        id: CONNECTION_ITEM,
        read: (slice, path) => startDraft(parseSlice(slice, path)),
        edit: (draft, edit) => applyEdit(draft, edit),
        isPending,
        reviewRows: (draft) => reviewRows(translator, draft),
        discard: discardDraft,
        discardRow: discardChange,
        issues: (draft) => issues(translator, draft),
        save: async (draft, transport, signal) => {
            const request = saveRequestOf(draft);
            if (request === null) {
                throw new Error('The connection is saved only once a provider is chosen');
            }

            return createConnectionGateway((endpoint, body, sent) => transport.post(endpoint, body, sent))
                .save(request, signal);
        },
        rebase: (current, sent, slice) => ({ state: rebaseDraft(current, sent, slice), refused: new Map() }),
    });
}
