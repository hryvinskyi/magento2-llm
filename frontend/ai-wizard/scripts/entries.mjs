/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */
// @ts-check

/*
 * What the build produces from this workspace: one ES module, `plugin.js`, the plug-in the wizard's page loads by the
 * bare specifier `@hryvinskyi/llm-ai-wizard` (this module's wizard contribution maps it to the file).
 *
 * Every specifier the page's import map resolves for every wizard stays out of the bundle: the UI library's three
 * entry points and the admin UI kit (the page host's), and the wizard's SDK (the wizard package's). The sources of all
 * three are refused: an output that would carry any of them fails the build, naming it, since the page would then
 * hold two copies with state no one shares.
 */
import { createRequire } from 'node:module';
import { dirname, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';
import { KIT, packageRoot, SDK } from './packages.mjs';

/** The UI library's three entry points. */
export const UI_LIBRARY = ['preact', 'preact/hooks', 'preact/jsx-runtime'];

/** Every specifier the page's import map resolves for this plug-in. */
export const SHARED = [...UI_LIBRARY, '@hryvinskyi/admin-ui', '@hryvinskyi/admin-setup-wizard'];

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
        { label: 'the setup wizard', directory: packageRoot(SDK) },
    ],
    outputs: [{ file: 'plugin.js', entry: 'src/index.ts', external: SHARED }],
};
