/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

/**
 * The prices of a model the catalogue does not price: its price line ("Price not known", or the prices entered), and
 * "Enter its prices", which opens the input and output fields under it. A model the catalogue prices shows nothing
 * here. The values typed are part of the connection's draft: reviewed and saved with it.
 */
import { useState } from 'preact/hooks';
import type { JSX } from 'preact';
import { Button, describedBy, FieldRow, TextInput } from '@hryvinskyi/admin-ui';
import { useT, type DraftItemBinding } from '@hryvinskyi/admin-setup-wizard';
import type { ConnectionDraft, ConnectionEdit } from '../domain/draft.ts';
import { priceProblem, modelPrice, takesManualPrice } from '../domain/rules.ts';
import { catalogueFor } from '../domain/slice.ts';
import { priceLine, PRICE_PROBLEMS } from './price-words.ts';

export interface PriceFieldsProps {
    readonly connection: DraftItemBinding<ConnectionDraft, ConnectionEdit>;
    readonly model: string;
    /** Names the fields' ids apart from another model's. */
    readonly idPrefix: string;
}

export function PriceFields({ connection, model, idPrefix }: PriceFieldsProps): JSX.Element | null {
    const translator = useT();
    const { t } = translator;
    const draft = connection.state;
    const typed = draft.prices.get(model);
    const [open, setOpen] = useState(typed !== undefined);
    if (!takesManualPrice(draft, model)) {
        return null;
    }
    const stored = catalogueFor(draft.slice, draft.provider).manualPrices.find((manual) => manual.model === model);
    const text = typed ?? { in: stored?.inText ?? '', out: stored?.outText ?? '' };
    const problem = priceProblem(draft, model);
    const problems = problem === null ? [] : [t(PRICE_PROBLEMS[problem])];
    const inId = `${idPrefix}-price-in`;
    const outId = `${idPrefix}-price-out`;
    const type = (patch: Partial<{ in: string; out: string }>): void => {
        connection.edit({ type: 'typePrices', model, prices: { ...text, ...patch } });
    };

    return (
        <div>
            <p>{priceLine(translator, modelPrice(draft, model), model)}</p>
            {open
                ? (
                    <>
                        <FieldRow controlId={inId} label={t('llm.wizard.prices.in')} help={t('llm.wizard.prices.help')} problems={problems}>
                            <TextInput
                                id={inId}
                                value={text.in}
                                width="short"
                                invalid={problems.length > 0}
                                describedBy={describedBy(inId, { help: true, error: problems.length > 0 })}
                                onInput={(value) => type({ in: value })}
                            />
                        </FieldRow>
                        <FieldRow controlId={outId} label={t('llm.wizard.prices.out')}>
                            <TextInput
                                id={outId}
                                value={text.out}
                                width="short"
                                invalid={problems.length > 0}
                                onInput={(value) => type({ out: value })}
                            />
                        </FieldRow>
                    </>
                )
                : (
                    <Button variant="tertiary" icon="edit" onClick={() => setOpen(true)}>
                        {t('llm.wizard.prices.enter')}
                    </Button>
                )}
        </div>
    );
}
