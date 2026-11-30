/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */
// @ts-check

/*
 * The type check, against the published declarations of the wizard's SDK and the admin UI kit.
 *
 *   node scripts/check.mjs                 the UI library's version against the kit's, then every project here
 *   node scripts/check.mjs <tsconfig> ...  the projects named
 *
 * The plug-in maps both bare specifiers in its own tsconfig.json, one candidate location per layout the packages may
 * be installed in, and is checked exactly as written: as a plug-in of another package is. Before anything is
 * compiled, each mapped specifier must resolve to a declaration file that exists; otherwise the check stops with a
 * message naming the specifier and every place tried, rather than the compiler's "cannot find module". The domain is
 * checked on its own, without the DOM and without any mapping: it imports nothing.
 *
 * The page loads one UI library, the kit's, so this workspace builds and tests against the same version: the check
 * fails when the kit pins another one. Exits non-zero when a package is missing, the versions differ, or a project
 * does not check clean.
 */
import { spawnSync } from 'node:child_process';
import { existsSync, readFileSync } from 'node:fs';
import { dirname, join, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';
import { kitManifest } from './packages.mjs';

const WORKSPACE = resolve(dirname(fileURLToPath(import.meta.url)), '..');
const TSC = join(WORKSPACE, 'node_modules', 'typescript', 'bin', 'tsc');

/** Every project of this workspace, in the order they are checked. */
export const PROJECTS = Object.freeze(['tsconfig.json', 'tsconfig.domain.json', 'tsconfig.scripts.json']);

/** The specifiers the plug-in's tsconfig maps to another package's published declarations. */
const PUBLISHED = Object.freeze(['@hryvinskyi/admin-setup-wizard', '@hryvinskyi/admin-ui']);

/**
 * A parsed JSON object, or an empty one for anything else
 *
 * @param {unknown} value
 * @returns {Record<string, unknown>}
 */
function objectOf(value) {
    return typeof value === 'object' && value !== null && !Array.isArray(value) ? { ...value } : {};
}

/**
 * The places the plug-in's tsconfig maps a specifier to, made absolute
 *
 * @param {string} specifier
 * @returns {string[]}
 */
function mappedPlaces(specifier) {
    /** @type {unknown} */
    const parsed = JSON.parse(readFileSync(join(WORKSPACE, 'tsconfig.json'), 'utf8'));
    const paths = objectOf(objectOf(objectOf(parsed)['compilerOptions'])['paths']);
    const targets = paths[specifier];

    return (Array.isArray(targets) ? targets : [])
        .filter(function (/** @type {unknown} */ target) {
            return typeof target === 'string';
        })
        .map(function (/** @type {string} */ target) {
            return resolve(WORKSPACE, target);
        });
}

/**
 * Whether every published specifier resolves to declarations that exist; says which does not
 *
 * @returns {boolean}
 */
function publishedTypesResolve() {
    let resolved = true;
    for (const specifier of PUBLISHED) {
        const places = mappedPlaces(specifier);
        const found = places.find(function (place) {
            return existsSync(place);
        });
        if (found === undefined) {
            process.stderr.write(`${specifier} resolves to no declaration file: install the package that publishes `
                + `it, or check it out beside this module. Tried:\n  ${places.join('\n  ')}\n`);
            resolved = false;
        } else {
            process.stdout.write(`${specifier}: ${found}\n`);
        }
    }

    return resolved;
}

/**
 * The version a manifest pins the UI library at
 *
 * @param {string} manifest
 * @returns {string}
 */
function uiLibraryVersion(manifest) {
    /** @type {unknown} */
    const parsed = JSON.parse(readFileSync(manifest, 'utf8'));
    const config = objectOf(parsed);
    const pinned = objectOf(config['devDependencies'])['preact'] ?? objectOf(config['dependencies'])['preact'];

    return typeof pinned === 'string' ? pinned : '(none)';
}

/**
 * Whether this workspace pins the UI library at the kit's version
 *
 * @returns {boolean}
 */
function sameUiLibrary() {
    const own = uiLibraryVersion(join(WORKSPACE, 'package.json'));
    const kits = uiLibraryVersion(kitManifest());
    if (own === kits) {
        process.stdout.write(`The UI library is ${own}, as the kit's.\n`);

        return true;
    }
    process.stderr.write(`This workspace pins the UI library (preact) at ${own}, the kit at ${kits} `
        + `(${kitManifest()}); the page loads the kit's, so pin the same version here.\n`);

    return false;
}

/**
 * Checks one project
 *
 * @param {string} project an absolute path
 * @returns {boolean} whether it checked clean
 */
function checkProject(project) {
    const run = spawnSync(process.execPath, [TSC, '--noEmit', '-p', project], { cwd: WORKSPACE, stdio: 'inherit' });
    process.stdout.write(`${project}: ${run.status === 0 ? 'clean' : 'failed'}\n`);

    return run.status === 0;
}

/**
 * @param {string[]} named the projects asked for; every project of this workspace when none
 * @returns {number} the exit code
 */
function main(named) {
    const all = named.length === 0;
    try {
        let clean = publishedTypesResolve();
        if (!clean) {
            return 1;
        }
        clean = (all ? sameUiLibrary() : true) && clean;
        const projects = (all ? [...PROJECTS] : named).map(function (project) {
            return resolve(all ? WORKSPACE : process.cwd(), project);
        });
        for (const project of projects) {
            clean = checkProject(project) && clean;
        }

        return clean ? 0 : 1;
    } catch (error) {
        process.stderr.write(`${error instanceof Error ? error.message : String(error)}\n`);

        return 1;
    }
}

if (process.argv[1] !== undefined && resolve(process.argv[1]) === fileURLToPath(import.meta.url)) {
    process.exitCode = main(process.argv.slice(2));
}
