import { expect } from '@hryvinskyi/magento2-e2e';
import type { Admin, Locator } from '@hryvinskyi/magento2-e2e';

/** The steps of the AI Models setup, in order, as its navigation names them. */
export const SETUP_STEPS = ['Provider', 'Connect', 'Models', 'Features', 'Limits', 'Review and save'] as const;

/** The AI Models admin: its setup wizard and its Usage page. */
export class AiModelsPages {
    readonly admin: Admin;

    constructor(admin: Admin) {
        this.admin = admin;
    }

    /** Opens the setup wizard from the admin menu. */
    async openSetup(): Promise<void> {
        await this.admin.openMenuItem('menu-hryvinskyi-llm-setup');
        await this.admin.settled();
        await expect(this.admin.page.getByRole('heading', { name: 'Set up AI Models', level: 1 })).toBeVisible();
    }

    /** Moves to a step through the wizard's navigation and answers the step's region. */
    async step(name: (typeof SETUP_STEPS)[number]): Promise<Locator> {
        const page = this.admin.page;

        await page.getByRole('navigation', { name: 'Setup steps' })
            .getByRole('button', { name: new RegExp(`^${name}( |$)`) }).click();
        const region = page.getByRole('region', { name, exact: true });
        await expect(region.getByRole('heading', { name, level: 2 })).toBeVisible();

        return region;
    }

    /** Opens Usage from the admin menu. */
    async openUsage(): Promise<void> {
        await this.admin.openMenuItem('menu-hryvinskyi-llm-usage');
        await this.admin.settled();
        await expect(this.admin.page.getByRole('heading', { name: 'Usage', level: 1 })).toBeVisible();
    }
}
