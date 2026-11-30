/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

/**
 * The entry module the admin page host loads for the island `ai-usage`: it starts the island through the admin UI
 * kit, with the browser's own objects as the page's dependencies — `fetch`, the clock, the console for failures, and
 * the location for leaving the page.
 *
 * The admin's form key is the one the admin page defines for every script (`FORM_KEY`), read for every request so a
 * renewed key applies to the next one; it is only sent with the switch of a feature.
 */
import { startIsland } from '@hryvinskyi/admin-ui';
import { ISLAND_NAME, mountUsage, type UsageDependencies } from './mount.tsx';

/** The admin page's form key; empty when the page defines none, which the server refuses as an expired session. */
function formKey(): string {
    const key: unknown = Reflect.get(window, 'FORM_KEY');

    return typeof key === 'string' ? key : '';
}

const dependencies: UsageDependencies = {
    fetch: (url, init) => window.fetch(url, init),
    formKey,
    clock: { now: () => Date.now() },
    report: (message, detail) => console.error(message, detail),
    navigate: (url) => window.location.assign(url),
};

startIsland({ name: ISLAND_NAME, mount: (root, page) => mountUsage(root, page, dependencies) });
