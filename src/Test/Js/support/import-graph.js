// This file is part of the MageObsidian - ModernFrontend project.
//
// SPDX-FileCopyrightText: 2026 Jeanmarcos Juarez
// SPDX-License-Identifier: MIT
import { existsSync, readFileSync } from "node:fs";
import { dirname, resolve } from "node:path";
import { fileURLToPath } from "node:url";

const here = dirname(fileURLToPath(import.meta.url));
const JS_ROOT = resolve(here, "../../../view/frontend/web/js");
const RUNTIME_ROOT = resolve(here, "../../../../../js-package-utils/src/runtime");

const STATIC_IMPORT = /^\s*(?:import|export)\s+(type\s+)?(?:[^;]*?\sfrom\s+)?['"]([^'"]+)['"]/gm;

export function staticSpecifiers(source) {
    const specifiers = [];
    for (const match of source.matchAll(STATIC_IMPORT)) {
        if (match[1] === undefined) {
            specifiers.push(match[2]);
        }
    }
    return specifiers;
}

function resolveSpecifier(specifier, importer) {
    const module = specifier.match(/^MageObsidian_ModernFrontend::js\/(.+)$/);
    if (module) {
        return resolve(JS_ROOT, `${module[1]}.ts`);
    }
    const runtime = specifier.match(/^mage-obsidian\/runtime\/(.+)$/);
    if (runtime) {
        return resolve(RUNTIME_ROOT, runtime[1]);
    }
    if (specifier.startsWith(".")) {
        const target = resolve(dirname(importer), specifier);
        return existsSync(target) ? target : `${target}.ts`;
    }
    return null;
}

export function runtimeClosure(entry) {
    const files = new Set();
    const external = new Set();
    const chains = new Map();
    const walk = (file, chain) => {
        if (files.has(file)) {
            return;
        }
        files.add(file);
        for (const specifier of staticSpecifiers(readFileSync(file, "utf8"))) {
            const next = resolveSpecifier(specifier, file);
            if (next === null) {
                external.add(specifier);
                chains.set(specifier, [...chain, file, specifier]);
            } else {
                walk(next, [...chain, file]);
            }
        }
    };
    walk(resolve(JS_ROOT, entry), []);
    return { files, external, chains };
}
