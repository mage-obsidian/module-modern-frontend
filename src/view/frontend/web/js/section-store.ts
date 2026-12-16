// This file is part of the MageObsidian - ModernFrontend project.
//
// SPDX-FileCopyrightText: 2024 Jeanmarcos Juarez
// SPDX-License-Identifier: MIT
import { ref } from 'vue';
import { defineStore } from 'pinia';
import * as sectionCore from 'mage-obsidian/runtime/sectionStoreCore.ts';
import {
    selectSection,
    mergeSections,
    patchSection,
    isSectionStale,
    buildSectionLoadUrl,
    readCookie,
    needsHydration,
    expiredSectionNames,
    takeSectionPrefetch,
    readScopedSections,
    sectionScope,
    writeScopedSections,
    sectionSessionEnded,
    clearSectionStorage,
    stampSectionSession,
    extendSectionSession,
    createSessionMarker,
    parseSectionStorage,
    partitionSections,
    type SectionData,
    type SectionMap,
    type SectionStorage,
    type TransientSections,
} from 'mage-obsidian/runtime/sectionStoreCore.ts';
import { SITE_CONFIG_ELEMENT_ID, siteConfig, writeCookie } from 'mage-obsidian/runtime/cookies.ts';
import { ensureSharedPinia } from 'MageObsidian_ModernFrontend::js/store';
import {
    bindRehydrateOnRestore,
    bindRehydrateOnActivate,
} from 'MageObsidian_ModernFrontend::js/bfcache';
import events from 'MageObsidian_ModernFrontend::js/events';
import { LifecycleEvent, type SectionEvent } from 'mage-obsidian/runtime/lifecycleEvents.ts';

export type RequestDecorator = (init: RequestInit, url: string) => RequestInit | void;

type SectionVersionMap = Record<string, string>;

interface ExtendedStorageKeys {
    sections: string;
    version: string;
    website: string;
    session: string;
    expires: string;
    sectionVersions: string;
}

interface DecoratorScope {
    __MAGE_OBSIDIAN_REQUEST_DECORATORS__?: RequestDecorator[];
}

function decoratorRegistry(
    scope: DecoratorScope = globalThis as unknown as DecoratorScope,
): RequestDecorator[] {
    if (!Array.isArray(scope.__MAGE_OBSIDIAN_REQUEST_DECORATORS__)) {
        scope.__MAGE_OBSIDIAN_REQUEST_DECORATORS__ = [];
    }
    return scope.__MAGE_OBSIDIAN_REQUEST_DECORATORS__;
}

function normalizeHeaders(headers: HeadersInit | undefined): Record<string, string> {
    const out: Record<string, string> = {};
    if (!headers) {
        return out;
    }
    if (typeof Headers !== 'undefined' && headers instanceof Headers) {
        headers.forEach((value, key) => {
            out[key] = value;
        });
        return out;
    }
    if (Array.isArray(headers)) {
        for (const [key, value] of headers) {
            out[key] = value;
        }
        return out;
    }
    for (const [key, value] of Object.entries(headers)) {
        if (value !== undefined) {
            out[key] = String(value);
        }
    }
    return out;
}

export function registerRequestDecorator(decorator: RequestDecorator): () => void {
    if (typeof sectionCore.registerRequestDecorator === 'function') {
        return sectionCore.registerRequestDecorator(decorator);
    }
    const list = decoratorRegistry();
    list.push(decorator);
    return () => {
        const index = list.indexOf(decorator);
        if (index !== -1) {
            list.splice(index, 1);
        }
    };
}

export function clearRequestDecorators(): void {
    if (typeof sectionCore.clearRequestDecorators === 'function') {
        sectionCore.clearRequestDecorators();
        return;
    }
    decoratorRegistry().length = 0;
}

function decorateRequestInit(baseInit: RequestInit, url: string): RequestInit {
    if (typeof sectionCore.applyRequestDecorators === 'function') {
        return sectionCore.applyRequestDecorators(baseInit, url);
    }
    let current: RequestInit = {
        ...baseInit,
        headers: normalizeHeaders(baseInit.headers),
    };
    const snapshot = Array.from(decoratorRegistry());
    for (const decorator of snapshot) {
        const next = decorator(current, url);
        if (next && typeof next === 'object') {
            current = {
                ...current,
                ...next,
                headers:
                    next.headers !== undefined
                        ? {
                              ...normalizeHeaders(current.headers),
                              ...normalizeHeaders(next.headers),
                          }
                        : current.headers,
            };
        }
    }
    return current;
}

function readConfiguredStoreBaseUrl(): string {
    if (typeof document === 'undefined' || typeof document.getElementById !== 'function') {
        return '';
    }
    const raw = document.getElementById(SITE_CONFIG_ELEMENT_ID)?.textContent;
    if (typeof raw !== 'string' || raw === '') {
        return '';
    }
    try {
        const parsed: unknown = JSON.parse(raw);
        if (
            parsed &&
            typeof parsed === 'object' &&
            !Array.isArray(parsed) &&
            (parsed as { version?: unknown }).version === 2 &&
            typeof (parsed as { baseUrl?: unknown }).baseUrl === 'string'
        ) {
            return (parsed as { baseUrl: string }).baseUrl;
        }
        return '';
    } catch {
        return '';
    }
}

function parseVersionRecord(raw: string | null): SectionVersionMap {
    if (typeof raw !== 'string' || raw === '') {
        return {};
    }
    try {
        const parsed: unknown = JSON.parse(raw);
        if (!parsed || typeof parsed !== 'object' || Array.isArray(parsed)) {
            return {};
        }
        const out: SectionVersionMap = {};
        for (const [k, v] of Object.entries(parsed)) {
            if (typeof v === 'string') {
                out[k] = v;
            }
        }
        return out;
    } catch {
        return {};
    }
}

function clearTransientTabStorage(keys: ExtendedStorageKeys, transient: TransientSections | null): void {
    if (!transient) {
        return;
    }
    for (const key of [keys.sections, keys.version, keys.session, keys.sectionVersions]) {
        transient.storage.removeItem(key);
    }
}

function checkTransientDesynced(
    storage: SectionStorage,
    keys: ExtendedStorageKeys,
    transient: TransientSections,
    currentVer: string,
): boolean {
    const raw = transient.storage.getItem(keys.sections);
    if (raw === null || Object.keys(parseSectionStorage(raw)).length === 0) {
        return false;
    }
    const sharedMarker = storage.getItem(keys.session) ?? '';
    const tabMarker = transient.storage.getItem(keys.session) ?? '';
    if (
        (sharedMarker !== '' && tabMarker !== sharedMarker) ||
        (sharedMarker === '' && tabMarker !== '')
    ) {
        return true;
    }
    const sharedVer = storage.getItem(keys.version) ?? '';
    const tabVer = transient.storage.getItem(keys.version) ?? '';
    if (sharedVer !== '' && tabVer !== sharedVer) {
        return true;
    }
    if (currentVer !== '' && tabVer !== '' && tabVer !== currentVer) {
        return true;
    }
    return false;
}

export interface SectionStoreConfig {
    id: string;
    endpoint: string;
    storageKey: string;
    versionKey: string;
    versionCookie: string;
    reloadEvents?: string;
    sessionCookie?: string;
    lifetimeSeconds?: number;
    expirableSections?: string[];
    sessionLifetimeSeconds?: number;
    sessionSections?: string[];
    requiredSections?: string[];
    baseUrl?: string;
}

type JQueryLike = (target: unknown) => { on(events: string, handler: () => void): void };

export function createSectionStore(config: SectionStoreConfig) {
    const {
        id,
        endpoint,
        storageKey,
        versionKey,
        versionCookie,
        reloadEvents = 'customer-data-reload customer-data-invalidate',
        lifetimeSeconds = 0,
        expirableSections = [],
        sessionCookie = '',
        sessionLifetimeSeconds = 0,
        sessionSections = [],
        requiredSections = [],
        baseUrl,
    } = config;

    ensureSharedPinia();

    const storageKeys: ExtendedStorageKeys = {
        sections: storageKey,
        version: versionKey,
        website: `${storageKey}-website`,
        session: `${storageKey}-session`,
        expires: `${storageKey}-expires`,
        sectionVersions: `${versionKey}-map`,
    };
    const discarded: SectionStorage = { getItem: () => null, setItem: () => {}, removeItem: () => {} };
    let sessionRenewed = false;
    let sectionVersions: SectionVersionMap = {};

    function documentCookies(): string {
        return typeof document !== 'undefined' ? document.cookie : '';
    }

    function nowSeconds(): number {
        return Math.floor(Date.now() / 1000);
    }

    function tabStorage(): SectionStorage {
        try {
            return typeof sessionStorage !== 'undefined' ? sessionStorage : discarded;
        } catch {
            return discarded;
        }
    }

    function tabSections(): TransientSections | null {
        return sessionSections.length === 0 ? null : { storage: tabStorage(), names: sessionSections };
    }

    function sessionEnded(): boolean {
        return sectionSessionEnded(localStorage, storageKeys, {
            cookies: documentCookies(),
            sessionCookie,
            versionCookie,
            lifetimeSeconds: sessionLifetimeSeconds,
            nowSeconds: nowSeconds(),
        });
    }

    function renewSession(): void {
        const transient = tabSections();
        clearSectionStorage(localStorage, storageKeys, transient);
        localStorage.removeItem(storageKeys.sectionVersions);
        clearTransientTabStorage(storageKeys, transient);
        sectionVersions = {};
        stampSectionSession(localStorage, storageKeys, createSessionMarker());
        extendSectionSession(localStorage, storageKeys, sessionLifetimeSeconds, nowSeconds());
        armSessionCookie();
        sessionRenewed = true;
    }

    function currentScope(): string | null {
        return sectionScope(siteConfig());
    }

    function resolvedBaseUrl(): string {
        if (typeof baseUrl === 'string' && baseUrl !== '') {
            return baseUrl;
        }
        const configured = readConfiguredStoreBaseUrl();
        return configured !== '' ? configured : '/';
    }

    function cookieVersion(): string {
        return readCookie(typeof document !== 'undefined' ? document.cookie : '', versionCookie);
    }

    function loadVersionMap(loaded: SectionMap, transient: TransientSections | null): SectionVersionMap {
        if (typeof sectionCore.readSectionVersions === 'function') {
            return sectionCore.readSectionVersions(localStorage, storageKeys, loaded, transient);
        }
        const sharedFallback = localStorage.getItem(storageKeys.version) ?? '';
        const storedShared = parseVersionRecord(localStorage.getItem(storageKeys.sectionVersions));
        const storedTab = transient
            ? parseVersionRecord(transient.storage.getItem(storageKeys.sectionVersions))
            : {};
        const tabFallback = transient ? (transient.storage.getItem(storageKeys.version) ?? '') : '';
        const tabNames = transient?.names ?? [];
        const out: SectionVersionMap = {};
        for (const name of Object.keys(loaded)) {
            if (tabNames.includes(name)) {
                if (Object.prototype.hasOwnProperty.call(storedTab, name)) {
                    out[name] = storedTab[name];
                } else if (tabFallback !== '') {
                    out[name] = tabFallback;
                }
            } else if (Object.prototype.hasOwnProperty.call(storedShared, name)) {
                out[name] = storedShared[name];
            } else if (sharedFallback !== '') {
                out[name] = sharedFallback;
            }
        }
        return out;
    }

    function readStorage(): SectionMap {
        if (typeof localStorage === 'undefined') {
            sectionVersions = {};
            return {};
        }
        try {
            if (sessionEnded()) {
                renewSession();
                return {};
            }
            const transient = tabSections();
            const currentVer = cookieVersion();
            if (transient && checkTransientDesynced(localStorage, storageKeys, transient, currentVer)) {
                clearTransientTabStorage(storageKeys, transient);
            }
            const loaded = readScopedSections(localStorage, storageKeys, currentScope(), transient);
            sectionVersions = loadVersionMap(loaded, transient);
            return loaded;
        } catch {
            sectionVersions = {};
            return {};
        }
    }

    function armSessionCookie(): void {
        if (!sessionCookie || typeof document === 'undefined' || typeof localStorage === 'undefined') {
            return;
        }
        const marker = localStorage.getItem(storageKeys.session) ?? '';
        if (marker === '') {
            return;
        }
        const https = typeof location !== 'undefined' && location.protocol === 'https:';
        writeCookie(sessionCookie, marker, { secure: siteConfig() ? undefined : https });
    }

    function ensureSessionCookieArmed(): void {
        if (!sessionCookie || typeof document === 'undefined' || typeof localStorage === 'undefined') {
            return;
        }
        let marker = localStorage.getItem(storageKeys.session) ?? '';
        if (marker === '') {
            marker = createSessionMarker();
            stampSectionSession(localStorage, storageKeys, marker);
        }
        if (sessionRenewed || readCookie(documentCookies(), sessionCookie) !== marker) {
            armSessionCookie();
        }
    }

    function readSyncedVersion(): string {
        if (typeof localStorage === 'undefined') {
            return '';
        }
        return localStorage.getItem(versionKey) ?? '';
    }

    function writeStorage(sections: SectionMap, syncedVersion?: string, currentVer?: string): void {
        if (typeof localStorage === 'undefined') {
            return;
        }
        try {
            const transient = tabSections();
            writeScopedSections(localStorage, storageKeys, sections, currentScope(), syncedVersion, transient);
            const sharedVers: SectionVersionMap = {};
            const tabVers: SectionVersionMap = {};
            const tabNames = transient?.names ?? [];
            for (const [name, ver] of Object.entries(sectionVersions)) {
                (tabNames.includes(name) ? tabVers : sharedVers)[name] = ver;
            }
            localStorage.setItem(storageKeys.sectionVersions, JSON.stringify(sharedVers));
            if (transient) {
                const [, sessionOnly] = partitionSections(sections, tabNames);
                if (Object.keys(sessionOnly).length > 0) {
                    const marker = localStorage.getItem(storageKeys.session) ?? '';
                    if (marker !== '') {
                        transient.storage.setItem(storageKeys.session, marker);
                    }
                    const tabStamp = syncedVersion ?? currentVer;
                    if (tabStamp !== undefined) {
                        transient.storage.setItem(storageKeys.version, tabStamp);
                    }
                    transient.storage.setItem(storageKeys.sectionVersions, JSON.stringify(tabVers));
                } else {
                    for (const key of [storageKeys.version, storageKeys.session, storageKeys.sectionVersions]) {
                        transient.storage.removeItem(key);
                    }
                }
            }
            extendSectionSession(localStorage, storageKeys, sessionLifetimeSeconds, nowSeconds());
        } catch {
            return;
        }
    }

    return defineStore(id, () => {
        const sections = ref<SectionMap>(readStorage());
        let subscribed = false;

        function sync(): void {
            sections.value = readStorage();
        }

        function section(name: string): SectionData | null {
            return selectSection(sections.value, name);
        }

        function isSectionMap(value: unknown): value is SectionMap {
            return !!value && typeof value === 'object' && !Array.isArray(value);
        }

        async function fetchSections(url: string): Promise<unknown> {
            const init = decorateRequestInit(
                {
                    credentials: 'same-origin',
                    headers: { 'X-Requested-With': 'XMLHttpRequest' },
                },
                url,
            );
            const response = await fetch(url, init);

            return response.ok ? await response.json() : null;
        }

        async function reload(names: string[] = [], options: { force?: boolean } = {}): Promise<void> {
            const url = buildSectionLoadUrl(endpoint, names, {
                baseUrl: resolvedBaseUrl(),
                forceNewTimestamp: options.force ?? true,
            });
            const prefetched = takeSectionPrefetch(names);
            await events.dispatch(LifecycleEvent.SectionReloadBefore, { names } satisfies SectionEvent);
            try {
                const incoming = await (prefetched ?? fetchSections(url));
                if (!isSectionMap(incoming)) {
                    await events.dispatch(LifecycleEvent.SectionReloadFailed, { names } satisfies SectionEvent);
                    return;
                }
                const currentVer = cookieVersion();
                const merged = mergeSections(sections.value, incoming);
                if (names.length === 0) {
                    const nextVersions: SectionVersionMap = {};
                    for (const key of Object.keys(merged)) {
                        nextVersions[key] = currentVer;
                    }
                    sectionVersions = nextVersions;
                    sessionRenewed = false;
                } else {
                    const nextVersions: SectionVersionMap = { ...sectionVersions };
                    for (const key of Object.keys(incoming)) {
                        if (selectSection(merged, key)) {
                            nextVersions[key] = currentVer;
                        }
                    }
                    sectionVersions = nextVersions;
                }
                sections.value = merged;
                ensureSessionCookieArmed();
                writeStorage(sections.value, names.length === 0 ? currentVer : undefined, currentVer);
                await events.dispatch(LifecycleEvent.SectionReloadAfter, {
                    names,
                    changed: Object.keys(incoming),
                } satisfies SectionEvent);
            } catch {
                await events.dispatch(LifecycleEvent.SectionReloadFailed, { names } satisfies SectionEvent);
            }
        }

        function patch(name: string, partial: SectionData): void {
            sections.value = patchSection(sections.value, name, partial);
        }

        function snapshot(names?: string[]): SectionMap {
            const current = sections.value ?? {};
            if (!names) {
                return { ...current };
            }

            return names.reduce<SectionMap>((picked, name) => {
                const value = selectSection(current, name);

                return value ? { ...picked, [name]: value } : picked;
            }, {});
        }

        function restore(previous: SectionMap): void {
            sections.value = mergeSections(sections.value, previous);
        }

        function isNamedSectionStale(name: string, current: string = cookieVersion()): boolean {
            const target = selectSection(sections.value, name);
            if (!target) {
                return true;
            }
            if (current !== '' && sectionVersions[name] !== current) {
                return true;
            }
            if (
                lifetimeSeconds > 0 &&
                expirableSections.includes(name) &&
                isSectionStale(target, lifetimeSeconds, nowSeconds())
            ) {
                return true;
            }
            return false;
        }

        function isStale(sectionName?: string): boolean {
            const current = cookieVersion();
            if (typeof sectionName === 'string' && sectionName !== '') {
                return isNamedSectionStale(sectionName, current);
            }
            if (requiredSections.some((name) => isNamedSectionStale(name, current))) {
                return true;
            }
            if (current === '') {
                return false;
            }
            const presentNames = Object.keys(sections.value);
            if (presentNames.length === 0) {
                return true;
            }
            const synced = readSyncedVersion();
            if (synced !== '' && synced !== current) {
                return true;
            }
            return presentNames.some((name) => sectionVersions[name] !== current);
        }

        function missingRequiredSections(current: string): string[] {
            return requiredSections.filter((name) => isNamedSectionStale(name, current));
        }

        function hydrate(): void {
            const current = cookieVersion();
            const missingRequired = missingRequiredSections(current);
            if (current === '') {
                sessionRenewed = false;
                if (missingRequired.length > 0) {
                    void reload(missingRequired);
                }
                return;
            }
            if (sessionRenewed) {
                sessionRenewed = false;
                void reload([]);
                return;
            }
            if (needsHydration(sections.value, readSyncedVersion(), current, sessionSections)) {
                void reload([]);
                return;
            }
            if (missingRequired.length > 0) {
                void reload(missingRequired);
                return;
            }
            const expired = expiredSectionNames(
                sections.value,
                lifetimeSeconds,
                expirableSections,
                nowSeconds(),
            );
            if (expired.length) {
                void reload(expired);
            }
        }

        function subscribe(): void {
            if (subscribed || typeof window === 'undefined') {
                return;
            }
            subscribed = true;

            const refresh = (): void => {
                sync();
                scheduleHydrate();
            };
            bindRehydrateOnRestore(window, refresh);
            bindRehydrateOnActivate(window.document, refresh);

            const jq = (window as unknown as { jQuery?: JQueryLike }).jQuery;
            if (typeof jq === 'function') {
                jq(window.document).on(reloadEvents, sync);
            }

            window.addEventListener('storage', (event) => {
                if (
                    event.key === null ||
                    event.key === storageKey ||
                    event.key === versionKey ||
                    event.key === storageKeys.session ||
                    event.key === storageKeys.website ||
                    event.key === storageKeys.sectionVersions
                ) {
                    sync();
                    scheduleHydrate();
                }
            });
        }

        function scheduleHydrate(): void {
            if (typeof window === 'undefined') {
                hydrate();
                return;
            }
            const idle = (window as Window & {
                requestIdleCallback?: (callback: () => void) => number;
            }).requestIdleCallback;
            if (typeof idle === 'function') {
                idle(() => hydrate());
            } else {
                window.setTimeout(hydrate, 0);
            }
        }

        subscribe();
        scheduleHydrate();

        return { sections, section, isStale, sync, reload, patch, snapshot, restore };
    });
}

export default createSectionStore;
