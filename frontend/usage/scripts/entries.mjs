/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */
// @ts-check

/*
 * What the build produces from this workspace: one ES module, `usage.js`, the entry module the admin page host loads
 * for the island `ai-usage` (this module's island names it `Hryvinskyi_Llm::js/usage/usage.js`).
 *
 * Every specifier the page's import map resolves for every island stays out of the bundle: the UI library's three
 * entry points and the admin UI kit. The sources of both are refused: an output that would carry either fails the
 * build, naming it, since the page would then hold two copies with state no one shares.
 */
import { createRequire } from 'node:module';
import { dirname, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';
import { KIT, packageRoot } from './packages.mjs';

/** The UI library's three entry points. */
export const UI_LIBRARY = ['preact', 'preact/hooks', 'preact/jsx-runtime'];

/** Every specifier the page's import map resolves for this island. */
export const SHARED = [...UI_LIBRARY, '@hryvinskyi/admin-ui'];

const root = resolve(dirname(fileURLToPath(import.meta.url)), '..');

export default {
    root,
    tsconfig: 'tsconfig.json',
    shared: SHARED.map((specifier) => ({ specifier })),
    refused: [
        {
            label: 'the UI library',
            directory: dirname(createRequire(resolve(root, 'package.json')).resolve('preact/package.json')),
        },
        { label: 'the admin UI kit', directory: packageRoot(KIT) },
    ],
    outputs: [{ file: 'usage.js', entry: 'src/index.ts', external: SHARED }],
};
