// This file is part of the MageObsidian - ModernFrontend project.
//
// SPDX-FileCopyrightText: 2024 Jeanmarcos Juarez
// SPDX-License-Identifier: MIT
import { readonly, ref, shallowRef, type App, type DeepReadonly, type Ref } from 'vue';
import * as i18nCore from 'mage-obsidian/runtime/i18nCore.ts';
import {
    translatePhrase,
    readI18nConfig,
    loadDictionary,
    _resetDictionaryCache,
    _resetI18nFacade,
    type Dictionary,
} from 'mage-obsidian/runtime/i18nCore.ts';

interface ExtendedI18nBlock {
    locale?: string;
    dictionaryUrl?: string;
    fallbackDictionaryUrls?: unknown;
}

const dictionary = shallowRef<Dictionary>({});
const ready = ref<boolean>(false);

let localLoadPromise: Promise<Dictionary> | null = null;
let localGeneration = 0;

function readFallbackUrls(): string[] {
    if (typeof window !== 'undefined' && Array.isArray(window.__MAGE_OBSIDIAN_I18N__?.fallbackDictionaryUrls)) {
        return window.__MAGE_OBSIDIAN_I18N__.fallbackDictionaryUrls.filter(
            (u): u is string => typeof u === 'string' && u.trim() !== '',
        );
    }
    if (typeof document !== 'undefined' && typeof document.querySelector === 'function') {
        const block = document.querySelector(
            'script[type="application/json"][data-mage-obsidian-config="i18n"]',
        );
        if (block?.textContent) {
            try {
                const parsed = JSON.parse(block.textContent) as ExtendedI18nBlock;
                if (Array.isArray(parsed.fallbackDictionaryUrls)) {
                    return parsed.fallbackDictionaryUrls.filter(
                        (u): u is string => typeof u === 'string' && u.trim() !== '',
                    );
                }
            } catch {
                return [];
            }
        }
    }
    return [];
}

async function resolveMergedDictionary(
    primaryUrl: string | null,
    fallbackUrls: string[],
): Promise<Dictionary> {
    const uniqueFallbacks = fallbackUrls.filter(
        (url, idx) => Boolean(url) && url !== primaryUrl && fallbackUrls.indexOf(url) === idx,
    );
    const [primary, ...fallbacks] = await Promise.all([
        loadDictionary(primaryUrl),
        ...uniqueFallbacks.map((url) => loadDictionary(url)),
    ]);
    const merged: Dictionary = {};
    for (let index = fallbacks.length - 1; index >= 0; index--) {
        Object.assign(merged, fallbacks[index]);
    }
    Object.assign(merged, primary);
    return merged;
}

const hasCoreAdapter = typeof i18nCore.bindI18nStateAdapter === 'function';

if (hasCoreAdapter) {
    i18nCore.bindI18nStateAdapter({
        getDictionary: () => dictionary.value,
        setDictionary: (next) => {
            dictionary.value = next;
        },
        getReady: () => ready.value,
        setReady: (next) => {
            ready.value = next;
        },
    });
}

export function ensureI18nStoreLoaded(): Promise<Dictionary> {
    if (hasCoreAdapter && typeof i18nCore.ensureI18nStoreLoaded === 'function') {
        return i18nCore.ensureI18nStoreLoaded();
    }
    if (localLoadPromise !== null) {
        return localLoadPromise;
    }
    const generation = ++localGeneration;
    const { dictionaryUrl } = readI18nConfig();
    const fallbacks = readFallbackUrls();
    if (!dictionaryUrl && fallbacks.length === 0) {
        dictionary.value = {};
        ready.value = true;
        localLoadPromise = Promise.resolve({});
        return localLoadPromise;
    }
    ready.value = false;
    localLoadPromise = resolveMergedDictionary(dictionaryUrl, fallbacks).then((loaded) => {
        if (generation === localGeneration) {
            dictionary.value = loaded;
            ready.value = true;
        }
        return loaded;
    });
    return localLoadPromise;
}

export const i18n = {
    get ready(): boolean {
        void ensureI18nStoreLoaded();
        return ready.value;
    },
    get locale(): string {
        return readI18nConfig().locale;
    },
    get dictionary(): Dictionary {
        void ensureI18nStoreLoaded();
        return dictionary.value;
    },
    whenReady(): Promise<Dictionary> {
        return ensureI18nStoreLoaded();
    },
    $t(phrase: string, ...args: unknown[]): string {
        void ensureI18nStoreLoaded();
        return translatePhrase(dictionary.value, phrase, args);
    },
};

function hasEarlyI18nConfig(): boolean {
    if (typeof window === 'undefined') {
        return false;
    }
    if (window.__MAGE_OBSIDIAN_I18N__) {
        return true;
    }
    return (
        typeof document !== 'undefined' &&
        typeof document.querySelector === 'function' &&
        document.querySelector('script[type="application/json"][data-mage-obsidian-config="i18n"]') !==
            null
    );
}

if (hasEarlyI18nConfig()) {
    void ensureI18nStoreLoaded();
}

export function translate(phrase: string, ...args: unknown[]): string {
    return i18n.$t(phrase, ...args);
}

export function useTranslate(): {
    t: typeof translate;
    locale: string;
    ready: DeepReadonly<Ref<boolean>>;
    i18n: typeof i18n;
} {
    void ensureI18nStoreLoaded();
    return {
        t: translate,
        locale: readI18nConfig().locale,
        ready: readonly(ready),
        i18n,
    };
}

export function _resetI18nStore(): void {
    localGeneration += 1;
    localLoadPromise = null;
    dictionary.value = {};
    ready.value = false;
    _resetDictionaryCache();
    _resetI18nFacade();
}

export const obsidianI18n = {
    install(app: App): void {
        void ensureI18nStoreLoaded();
        app.config.globalProperties.$t = translate;
        app.config.globalProperties.$i18n = i18n;
        app.provide('obsidianTranslate', translate);
        app.provide('obsidianI18n', i18n);
    },
};

export default obsidianI18n;
