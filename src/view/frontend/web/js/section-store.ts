// This file is part of the MageObsidian - ModernFrontend project.
//
// SPDX-FileCopyrightText: 2024 Jeanmarcos Juarez
// SPDX-License-Identifier: MIT
/**
 * `createSectionStore` — a generic factory that mirrors a set of server-pushed,
 * versioned "sections" into a reactive Pinia store backed by localStorage.
 *
 * This is the domain-agnostic mechanism: parse/select/merge sections, persist
 * them, and (re)load from a server endpoint, re-hydrating when a version cookie
 * moves. It knows nothing about WHICH endpoint/cookie/storage key an integration
 * uses — a binding passes those in. The Magento customer-data adapter is one
 * such binding (see `customer-data.ts`), but anyone can create their own.
 *
 * Read-mostly by design: when a native producer already owns the canonical
 * localStorage store and broadcasts updates, this only mirrors it (Full Page
 * Cache stays safe — section data lives in localStorage, refreshed from a
 * never-cached endpoint, never baked into cached HTML). When there is no native
 * producer, this store owns persistence itself.
 *
 * Opt-in: importing a store built with this factory loads Pinia and activates
 * the shared instance; components that never import it pay nothing.
 */
import { ref } from 'vue';
import { defineStore } from 'pinia';
import {
    selectSection,
    mergeSections,
    patchSection,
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
    type SectionData,
    type SectionMap,
    type SectionStorage,
    type TransientSections,
} from 'mage-obsidian/runtime/sectionStoreCore.ts';
import { siteConfig, writeCookie } from 'mage-obsidian/runtime/cookies.ts';
import { ensureSharedPinia } from 'MageObsidian_ModernFrontend::js/store';
import {
    bindRehydrateOnRestore,
    bindRehydrateOnActivate,
} from 'MageObsidian_ModernFrontend::js/bfcache';
import events from 'MageObsidian_ModernFrontend::js/events';
import { LifecycleEvent, type SectionEvent } from 'mage-obsidian/runtime/lifecycleEvents.ts';

export interface SectionStoreConfig {
    /** Unique Pinia store id. */
    id: string;
    /** Section-load endpoint (e.g. 'customer/section/load/'). */
    endpoint: string;
    /** localStorage key holding the sections JSON. */
    storageKey: string;
    /** localStorage key holding the last synced version. */
    versionKey: string;
    /** Cookie name advertising the current version. */
    versionCookie: string;
    /** Space-separated jQuery document events that signal an update. */
    reloadEvents?: string;
    /** Session marker cookie (e.g. 'mage-cache-sessid'); its absence invalidates
     *  all sections on login/logout. Omit to disable. */
    sessionCookie?: string;
    /** Per-section freshness window; 0 disables the time-based backstop. */
    lifetimeSeconds?: number;
    /** Sections eligible for time-based expiry (the rest never age out). */
    expirableSections?: string[];
    sessionLifetimeSeconds?: number;
    sessionSections?: string[];
}

// Minimal shape of the global jQuery used only for Magento's document events;
// the legacy library is not a typed dependency of this stack.
type JQueryLike = (target: unknown) => { on(events: string, handler: () => void): void };

/**
 * Build a reactive, server-synced section store.
 */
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
    } = config;

    // Activate the shared Pinia before any component calls the store.
    ensureSharedPinia();

    const storageKeys = {
        sections: storageKey,
        version: versionKey,
        website: `${storageKey}-website`,
        session: `${storageKey}-session`,
        expires: `${storageKey}-expires`,
    };
    const discarded: SectionStorage = { getItem: () => null, setItem: () => {}, removeItem: () => {} };
    let sessionRenewed = false;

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
        clearSectionStorage(localStorage, storageKeys, tabSections());
        stampSectionSession(localStorage, storageKeys, createSessionMarker());
        extendSectionSession(localStorage, storageKeys, sessionLifetimeSeconds, nowSeconds());
        armSessionCookie();
        sessionRenewed = true;
    }

    function currentScope(): string | null {
        return sectionScope(siteConfig());
    }

    function readStorage(): SectionMap {
        if (typeof localStorage === 'undefined') {
            return {};
        }
        try {
            if (sessionEnded()) {
                renewSession();
                return {};
            }
            return readScopedSections(localStorage, storageKeys, currentScope(), tabSections());
        } catch {
            return {};
        }
    }

    /** The current version the producer advertises via cookie. */
    function cookieVersion(): string {
        return readCookie(typeof document !== 'undefined' ? document.cookie : '', versionCookie);
    }

    // Session-scoped; Magento deletes it on login/logout, and its absence next
    // load is what triggers invalidation.
    function armSessionCookie(): void {
        if (!sessionCookie || typeof document === 'undefined' || typeof localStorage === 'undefined') {
            return;
        }
        const marker = localStorage.getItem(storageKeys.session) ?? '';
        if (marker === '') {
            return;
        }
        const https = typeof location !== 'undefined' && location.protocol === 'https:';
        writeCookie(sessionCookie, marker, { secure: siteConfig() ? undefined : https, domain: '' });
    }

    function readSyncedVersion(): string {
        if (typeof localStorage === 'undefined') {
            return '';
        }
        return localStorage.getItem(versionKey) ?? '';
    }

    /**
     * Persist the mirrored sections so the next page load starts warm. Only a
     * full reload (all sections) stamps the version as fully-synced; a partial
     * reload leaves the marker behind so other invalidated sections still
     * re-hydrate next load.
     */
    function writeStorage(sections: SectionMap, syncedVersion?: string): void {
        if (typeof localStorage === 'undefined') {
            return;
        }
        try {
            writeScopedSections(localStorage, storageKeys, sections, currentScope(), syncedVersion, tabSections());
            extendSectionSession(localStorage, storageKeys, sessionLifetimeSeconds, nowSeconds());
        } catch {
            // Storage may be full or unavailable (private mode); the in-memory
            // snapshot still works for this page.
        }
    }

    return defineStore(id, () => {
        const sections = ref<SectionMap>(readStorage());
        let subscribed = false;

        /** Re-read the canonical store after the producer updates it. */
        function sync(): void {
            sections.value = readStorage();
        }

        /** A single section (e.g. 'cart', 'customer', 'wishlist'), or null. */
        function section(name: string): SectionData | null {
            return selectSection(sections.value, name);
        }

        function isSectionMap(value: unknown): value is SectionMap {
            return !!value && typeof value === 'object' && !Array.isArray(value);
        }

        async function fetchSections(url: string): Promise<unknown> {
            const response = await fetch(url, {
                credentials: 'same-origin',
                headers: { 'X-Requested-With': 'XMLHttpRequest' },
            });

            return response.ok ? await response.json() : null;
        }

        /**
         * Explicitly (re)load sections from the never-cached endpoint and merge
         * the result. An empty `names` reloads all sections. A response the page
         * already put in flight for exactly these sections is used instead of a
         * second request.
         */
        async function reload(names: string[] = [], options: { force?: boolean } = {}): Promise<void> {
            const url = buildSectionLoadUrl(endpoint, names, { forceNewTimestamp: options.force ?? true });
            const prefetched = takeSectionPrefetch(names);
            await events.dispatch(LifecycleEvent.SectionReloadBefore, { names } satisfies SectionEvent);
            try {
                const incoming = await (prefetched ?? fetchSections(url));
                if (!isSectionMap(incoming)) {
                    await events.dispatch(LifecycleEvent.SectionReloadFailed, { names } satisfies SectionEvent);
                    return;
                }
                sections.value = mergeSections(sections.value, incoming);
                writeStorage(sections.value, names.length === 0 ? cookieVersion() : undefined);
                await events.dispatch(LifecycleEvent.SectionReloadAfter, {
                    names,
                    changed: Object.keys(incoming),
                } satisfies SectionEvent);
            } catch {
                // Keep the current snapshot; section data is never page-critical.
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

        // Merges rather than replaces, so a rollback owns the sections it captured
        // and nothing else: one failed mutation cannot undo another's result.

        function restore(previous: SectionMap): void {
            sections.value = mergeSections(sections.value, previous);
        }

        /**
         * Whether the stored snapshot predates the version the server advertises.
         * A partial reload refreshes the sections it names and leaves the marker
         * behind, so the rest stay readable but out of date — a consumer that acts
         * on their contents (rather than just displaying them) has to know.
         */
        function isStale(): boolean {
            return needsHydration(sections.value, readSyncedVersion(), cookieVersion(), sessionSections);
        }

        /**
         * Hydrate from the server on first use when the cache is empty or the
         * version has moved. A no-op on steady-state loads, so warm pages stay
         * request-free. As a backstop, expirable sections that have aged past
         * their lifetime are reloaded too — this catches server-side changes the
         * version cookie misses (it only moves on POST), e.g. a cart section that
         * outlived its quote after the PHP session expired.
         */
        function hydrate(): void {
            if (sessionRenewed) {
                sessionRenewed = false;
                // Armed again once the response has landed: a section load that
                // opens a fresh PHP session answers with a deletion of this very
                // marker, so arming only beforehand leaves it gone. The next page
                // would then read a flipped session, empty the store a second
                // time, and blank every island fed by it until the refetch
                // returned.
                void reload([]).then(armSessionCookie);
                return;
            }
            if (isStale()) {
                reload([]);
                return;
            }
            const expired = expiredSectionNames(
                sections.value,
                lifetimeSeconds,
                expirableSections,
                Math.floor(Date.now() / 1000),
            );
            if (expired.length) {
                reload(expired);
            }
        }

        /**
         * Subscribe once to the producer's update broadcasts. Magento dispatches
         * jQuery document events (not native DOM events), so we hook them through
         * the global jQuery when present; otherwise we fall back to cross-tab
         * `storage` events.
         */
        function subscribe(): void {
            if (subscribed || typeof window === 'undefined') {
                return;
            }
            subscribed = true;

            // Storage first: the staleness check compares the *stored* version,
            // so a restored page would otherwise judge its frozen copy up to date.
            const refresh = (): void => {
                sync();
                scheduleHydrate();
            };
            bindRehydrateOnRestore(window, refresh);
            bindRehydrateOnActivate(window.document, refresh);

            const jq = (window as unknown as { jQuery?: JQueryLike }).jQuery;
            if (typeof jq === 'function') {
                jq(window.document).on(reloadEvents, sync);
                return;
            }

            window.addEventListener('storage', (event) => {
                if (event.key === storageKey) {
                    sync();
                }
            });
        }

        /**
         * Hydrate off the critical path. Section data (cart/customer/wishlist
         * counts) is never needed for first paint, so deferring the cold-load
         * fetch to browser idle keeps the `section/load` request out of the
         * initial critical chain; warm loads are a no-op regardless. Falls back to
         * a synchronous hydrate without a window (SSR/tests).
         */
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
