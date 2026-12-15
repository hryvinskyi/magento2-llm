/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

/**
 * The models, features and limits steps on the wizard's page, each rendered from the slices and settings the server
 * prints: what one request costs, the price fields of a model the catalogue does not price, the features with what
 * each sends, and the budget that applies only to a priced model.
 */
import assert from 'node:assert/strict';
import { afterEach, describe, it } from 'node:test';
import { cleanup, fireEvent, render, screen } from '@testing-library/preact';
import { contractSlice, createRuntime, fakeNetwork, StepPage, type PageOptions } from '../test/harness.tsx';
import { FEATURES_STEP, LIMITS_STEP, MODELS_STEP, PROVIDER_STEP } from '../ui/step-ids.ts';

afterEach(() => cleanup());

const WORDED: PageOptions['phrases'] = {
    'llm.wizard.models.price': '$%1 in, $%2 out',
    'llm.wizard.prices.entered': '$%1 in, $%2 out · entered by you',
    'llm.wizard.buys.count': 'about %1',
    'llm.wizard.buys.unit': 'requests of %1 a month',
    'llm.wizard.cost.tokens': 'about %1 tokens in, %2 out',
    'llm.wizard.cost.note.catalogue': 'With %1. Prices as of %2.',
    'llm.wizard.cost.note.manual': 'With %1. Prices you entered.',
    'llm.wizard.limits.no_price': 'No monthly budget: the price of %1 is not known.',
    'llm.wizard.features.tier.pinned': 'Served by %1',
    'llm.wizard.issue.daily_limit': 'Enter a daily limit of %1.',
    'llm.wizard.status.none': '—',
};

/** The contract slice with the stored default model replaced. */
function sliceWithModel(model: string): unknown {
    const slice = contractSlice();
    assert.ok(typeof slice === 'object' && slice !== null && 'current' in slice);
    const current = slice.current;
    assert.ok(typeof current === 'object' && current !== null);
    return { ...slice, current: { ...current, model } };
}

const input = (id: string): HTMLInputElement => {
    const element = document.getElementById(id);
    assert.ok(element instanceof HTMLInputElement, `no input #${id}`);
    return element;
};

describe('the models step', () => {
    it('counts what one request costs with a catalogue model, and offers no price fields for it', () => {
        render(<StepPage runtime={createRuntime(fakeNetwork(), undefined, { phrases: WORDED })} step={MODELS_STEP} />);

        assert.ok(screen.getByText('$0.00065'));
        assert.ok(screen.getByText('With hosted-small. Prices as of 2026-11-14.'));
        assert.equal(screen.queryByText('llm.wizard.prices.enter'), null);
        assert.ok(screen.getByText('llm.wizard.models.manual.notice_untested'));
    });

    it('marks a request cost as unavailable when the feature has no typical token counts', () => {
        render(<StepPage runtime={createRuntime(fakeNetwork(), undefined, { phrases: WORDED })} step={MODELS_STEP} />);

        assert.equal(screen.getByText('Write a digest').closest('li')?.textContent?.trim(), 'Write a digest —');
    });

    it('says a model’s price is not known, and counts the cost once its prices are entered', () => {
        const runtime = createRuntime(fakeNetwork(), sliceWithModel('hosted-preview'), { phrases: WORDED });
        render(<StepPage runtime={runtime} step={MODELS_STEP} />);

        assert.ok(screen.getByText('llm.wizard.models.price_unknown'));
        assert.equal(screen.queryByText('$0.00065'), null);
        assert.ok(screen.getByText('llm.wizard.cost.note.none'));

        fireEvent.click(screen.getByRole('button', { name: /llm\.wizard\.prices\.enter/ }));
        fireEvent.input(input('llm-wizard-model-price-in'), { target: { value: '1' } });
        fireEvent.input(input('llm-wizard-model-price-out'), { target: { value: '5' } });

        assert.ok(screen.getByText('$0.00065'));
        assert.ok(screen.getByText('$1.00 in, $5.00 out · entered by you'));
        assert.ok(screen.getByText('With hosted-preview. Prices you entered.'));
    });

    it('holds Continue while the prices typed do not read as prices', () => {
        render(<StepPage runtime={createRuntime(fakeNetwork(), sliceWithModel('hosted-preview'))} step={MODELS_STEP} />);

        fireEvent.click(screen.getByRole('button', { name: /llm\.wizard\.prices\.enter/ }));
        fireEvent.input(input('llm-wizard-model-price-in'), { target: { value: '1,5' } });
        fireEvent.input(input('llm-wizard-model-price-out'), { target: { value: '5' } });

        assert.match(screen.getByTestId('held').textContent ?? '', /llm\.wizard\.issue\.price_invalid/);
        assert.ok(screen.getByText('llm.wizard.prices.error.format'));
    });
});

describe('the features step', () => {
    it('shows each feature as its module presents it, with when it runs and what it sends as text', () => {
        render(<StepPage runtime={createRuntime()} step={FEATURES_STEP} />);

        assert.ok(screen.getByText('Suggest a text'));
        assert.ok(screen.getByText('Writes a test text.'));
        assert.ok(screen.getByText('llm.wizard.features.trigger.button'));
        assert.ok(screen.getByText('llm.wizard.features.trigger.background'));
        assert.ok(screen.getAllByText('llm.wizard.features.tier.no_stronger').length > 0);

        fireEvent.click(screen.getAllByRole('button', { name: /llm\.wizard\.features\.sends/ })[0] ?? document.body);

        assert.ok(screen.getByText('{"name": "<b>_test</b>"}'));
        assert.equal(document.querySelector('pre b'), null);
    });

    it('switches a feature off', () => {
        render(<StepPage runtime={createRuntime()} step={FEATURES_STEP} />);
        const toggle = screen.getByRole('switch', { name: 'Suggest a text' });

        fireEvent.click(toggle);

        assert.equal(screen.getByRole('switch', { name: 'Suggest a text' }).getAttribute('aria-checked'), 'false');
    });
});

describe('the limits step', () => {
    it('warns without a budget that only the daily limits stop the spending, and locks what depends on it', () => {
        render(<StepPage runtime={createRuntime(fakeNetwork(), undefined, { phrases: WORDED })} step={LIMITS_STEP} />);

        assert.ok(screen.getByText('llm.wizard.limits.no_budget'));
        assert.ok(screen.getByText('llm.wizard.buys.no_budget'));
        assert.equal(screen.getByRole('switch').hasAttribute('disabled'), true);
    });

    it('shows what a budget buys with a priced model', () => {
        const runtime = createRuntime(fakeNetwork(), undefined, { phrases: WORDED, limits: { monthly_budget: '5' } });
        render(<StepPage runtime={runtime} step={LIMITS_STEP} />);

        assert.ok(screen.getByText('about 7,700'));
        assert.ok(screen.getByText('requests of Suggest a text a month'));
        assert.equal(screen.queryByText('llm.wizard.limits.no_budget'), null);
    });

    it('disables the budget for a model without a price, and keeps a stored budget', () => {
        const runtime = createRuntime(fakeNetwork(), sliceWithModel('hosted-preview'), {
            phrases: WORDED,
            limits: { monthly_budget: '5' },
        });
        render(<StepPage runtime={runtime} step={LIMITS_STEP} />);

        assert.ok(screen.getByText(/No monthly budget: the price of hosted-preview is not known\./));
        assert.ok(screen.getByText(/llm\.wizard\.limits\.budget_kept/));
        assert.ok(screen.getByText('llm.wizard.buys.no_price'));
        const budget = document.querySelector('input[disabled]');
        assert.ok(budget instanceof HTMLInputElement);
        assert.equal(budget.value, '5');
    });

    it('opens the daily limits, never offers no limit, and holds Continue for a limit that is not one', () => {
        render(<StepPage runtime={createRuntime(fakeNetwork(), undefined, { phrases: WORDED })} step={LIMITS_STEP} />);

        fireEvent.click(screen.getByRole('button', { name: /llm\.wizard\.limits\.daily\.toggle/ }));
        assert.equal(input('llm-wizard-limit-test_suggest').value, '200');
        assert.ok(screen.getByText('llm.wizard.limits.daily.none'));

        fireEvent.input(input('llm-wizard-limit-test_suggest'), { target: { value: '0' } });

        assert.match(screen.getByTestId('held').textContent ?? '', /Enter a daily limit of Suggest a text\./);
    });
});

describe('the provider step', () => {
    it('lists what each feature sends beside the providers', () => {
        render(<StepPage runtime={createRuntime()} step={PROVIDER_STEP} />);

        assert.ok(screen.getByText('The name of a test item.'));
    });
});
