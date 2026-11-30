import { ADMIN_TAG, evidence, expect, test } from '@hryvinskyi/magento2-e2e';
import { AiModelsPages, SETUP_STEPS } from './ai-models-pages';

// A trace would keep the admin's session cookie. Nothing here is saved and no model is called.
test.use({ trace: 'off' });

test('every step of the AI Models setup renders, without anything being saved or sent', {
    tag: ADMIN_TAG,
}, async ({ admin }) => {
    const pages = new AiModelsPages(admin);
    const sent: string[] = [];
    admin.page.on('request', request => {
        if (request.method() === 'POST') {
            sent.push(new URL(request.url()).pathname);
        }
    });

    await pages.openSetup();
    const provider = await pages.step('Provider');
    await expect(provider.getByRole('radiogroup', { name: 'Provider' }).getByRole('radio')).not.toHaveCount(0);

    for (const name of SETUP_STEPS.slice(1)) {
        const step = await pages.step(name);
        await expect(step.getByText(new RegExp(`^Step \\d of ${SETUP_STEPS.length}$`))).toBeVisible();
    }

    await expect(admin.page.getByRole('status').filter({ hasText: 'No unsaved changes' })).toBeVisible();
    expect(sent.filter(path => !/\/mui\/index\/render|\/notification\//.test(path)), 'nothing is posted').toEqual([]);
    await evidence('The last step of the AI Models setup', admin.page);

    await expect(admin.page.getByText('AI Models › Setup', { exact: true })).toBeVisible();
    await admin.page.getByRole('button', { name: 'Close', exact: true }).click();
    await admin.settled();
    expect(admin.route(), 'Close leads back to Usage').toBe('hryvinskyi_llm/usage/index');
});

test('Usage of an AI Models that is not connected says so and leads to the setup', {
    tag: ADMIN_TAG,
}, async ({ admin }) => {
    const pages = new AiModelsPages(admin);

    await pages.openUsage();
    await expect(admin.page.getByText('Not connected', { exact: true })).toBeVisible();
    await expect(admin.page.getByRole('heading', { name: 'AI Models is not connected', level: 2 })).toBeVisible();

    const months = admin.page.getByRole('combobox', { name: 'Month' });
    const previous = await months.locator('option').nth(1).getAttribute('value');
    if (previous !== null) {
        await months.selectOption(previous);
        await admin.settled();
        await expect(admin.page.getByRole('heading', { name: 'AI Models is not connected', level: 2 })).toBeVisible();
    }

    await admin.follow(admin.page.getByRole('link', { name: 'Start setup' }));
    await admin.settled();
    expect(admin.route()).toBe('hryvinskyi_setup_wizard/wizard/index/id/ai_models');
    await expect(admin.page.getByRole('heading', { name: 'Set up AI Models', level: 1 })).toBeVisible();
});
