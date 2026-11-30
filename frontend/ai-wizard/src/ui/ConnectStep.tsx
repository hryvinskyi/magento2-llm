/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

/**
 * The connect step: the endpoint (for a provider whose endpoint the merchant sets), the key, the test, and the status
 * panel with the test's answer.
 *
 * The key field never shows a stored key: it says only that one is saved, and starts empty for a new one. A key the
 * deployment fixes cannot be typed, and the test still runs with it. The status panel shows the server's word, note
 * and line exactly as they arrive. Continue waits for a passing connection (the draft's rule).
 */
import type { ComponentType, JSX } from 'preact';
import {
    Button,
    Card,
    Columns,
    describedBy,
    FieldRow,
    Notice,
    SecretInput,
    StatusPanel,
    TextInput,
} from '@hryvinskyi/admin-ui';
import { useDraftItem, useT, type RegisteredDraftItem, type Translator } from '@hryvinskyi/admin-setup-wizard';
import type { ConnectionDraft, ConnectionEdit } from '../domain/draft.ts';
import { chosenOffer, KEY_HINT_LENGTH, keyTooShort, takesEndpoint } from '../domain/rules.ts';
import type { ProviderOffer } from '../domain/slice.ts';
import { ScopeLine } from './ScopeLine.tsx';
import { statusView } from './status.ts';
import { CONNECT_STEP } from './step-ids.ts';
import { StepIssues } from './StepIssues.tsx';
import { useConnectionTest } from './use-connection-test.ts';

const ENDPOINT_ID = 'llm-wizard-endpoint';
const KEY_ID = 'llm-wizard-key';

/** The key field's help: how a key is kept, that one is saved, and what a key of the provider looks like. */
function keyHelp(t: Translator, offer: ProviderOffer, draft: ConnectionDraft): string {
    const parts = [t.t('llm.wizard.connect.key.help')];
    if (offer.stored.credentialSet && draft.key === null) {
        parts.push(t.t('llm.wizard.connect.key.saved'));
    }
    if (offer.keyHint !== '') {
        parts.push(t.t('llm.wizard.connect.key.hint', offer.keyHint));
    }

    return parts.join(' ');
}

/** What is wrong with the key, as the test or the length hint found it. */
function keyProblems(t: Translator, draft: ConnectionDraft): readonly string[] {
    const test = draft.test;
    if (test.kind === 'rejected') {
        return [test.report.note];
    }
    if (test.kind === 'refused' && test.report.reason === 'credential_required') {
        return [t.t('llm.wizard.connect.key.again')];
    }

    return keyTooShort(draft) ? [t.t('llm.wizard.connect.key.short', KEY_HINT_LENGTH)] : [];
}

/** The label of the test button: before any test, while one runs, and after one. */
function testLabel(t: Translator, draft: ConnectionDraft): string {
    if (draft.test.kind === 'testing') {
        return t.t('llm.wizard.connect.test.running');
    }

    return t.t(draft.test.kind === 'idle' ? 'llm.wizard.connect.test.start' : 'llm.wizard.connect.test.again');
}

export function createConnectStep(item: RegisteredDraftItem<ConnectionDraft, ConnectionEdit>): ComponentType {
    return function ConnectStep(): JSX.Element {
        const connection = useDraftItem(item);
        const translator = useT();
        const test = useConnectionTest(item, connection);
        const { t } = translator;
        const draft = connection.state;
        const offer = chosenOffer(draft);
        if (offer === null) {
            return <Notice tone="info">{t('llm.wizard.connect.pick_first')}</Notice>;
        }
        const status = statusView(translator, draft);
        const problems = keyProblems(translator, draft);
        const locked = offer.stored.credentialLocked;

        return (
            <Columns
                aside={(
                    <StatusPanel
                        title={t('llm.wizard.status.title')}
                        state={status.state}
                        word={status.word}
                        note={status.note}
                        lines={[{
                            label: t('llm.wizard.status.line'),
                            text: status.line ?? t('llm.wizard.status.none'),
                            tone: status.line === null ? 'muted' : 'normal',
                        }]}
                    />
                )}
            >
                <ScopeLine />
                <Card icon="lock" title={t('llm.wizard.connect.card', offer.label)}>
                    <p>{offer.consoleHint === '' ? t('llm.wizard.connect.console') : offer.consoleHint}</p>
                    {locked
                        ? <Notice tone="info" muted icon="lock">{t('llm.wizard.connect.key.locked')}</Notice>
                        : null}
                    {takesEndpoint(offer)
                        ? (
                            <FieldRow
                                controlId={ENDPOINT_ID}
                                label={t('llm.wizard.connect.endpoint.label')}
                                help={t(offer.stored.endpointLocked
                                    ? 'llm.wizard.connect.endpoint.locked'
                                    : 'llm.wizard.connect.endpoint.help')}
                            >
                                <TextInput
                                    id={ENDPOINT_ID}
                                    value={draft.endpoint}
                                    mono
                                    width="full"
                                    placeholder={offer.defaultEndpoint === '' ? undefined : offer.defaultEndpoint}
                                    disabled={offer.stored.endpointLocked}
                                    describedBy={describedBy(ENDPOINT_ID, { help: true, error: false })}
                                    onInput={(endpoint) => connection.edit({ type: 'typeEndpoint', endpoint })}
                                />
                            </FieldRow>
                        )
                        : null}
                    <FieldRow
                        controlId={KEY_ID}
                        label={t('llm.wizard.connect.key.label')}
                        help={keyHelp(translator, offer, draft)}
                        problems={problems}
                    >
                        <SecretInput
                            id={KEY_ID}
                            stored={offer.stored.credentialSet}
                            replacement={draft.key}
                            width="full"
                            disabled={locked}
                            invalid={problems.length > 0}
                            describedBy={describedBy(KEY_ID, { help: true, error: problems.length > 0 })}
                            onReplace={(key) => connection.edit({ type: 'typeKey', key })}
                            onKeep={() => connection.edit({ type: 'keepKey' })}
                        />
                    </FieldRow>
                    <Button
                        variant="secondary"
                        icon="bolt"
                        busy={draft.test.kind === 'testing'}
                        disabled={!test.ready && draft.test.kind !== 'testing'}
                        onClick={test.start}
                    >
                        {testLabel(translator, draft)}
                    </Button>
                    <p>{t(offer.lists ? 'llm.wizard.connect.test.note_lists' : 'llm.wizard.connect.test.note_probe')}</p>
                    <StepIssues issues={connection.issues} step={CONNECT_STEP} />
                </Card>
            </Columns>
        );
    };
}
