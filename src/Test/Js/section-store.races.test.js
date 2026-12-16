// This file is part of the MageObsidian - ModernFrontend project.
//
// SPDX-FileCopyrightText: 2026 Jeanmarcos Juarez
// SPDX-License-Identifier: MIT
// @vitest-environment happy-dom
import { describe, it, expect, beforeEach, afterEach, vi } from "vitest";
import { ref, watchEffect, nextTick } from "vue";
import { setActivePinia, createPinia } from "pinia";
import {
    createSectionStore,
    registerRequestDecorator,
    clearRequestDecorators,
} from "../../view/frontend/web/js/section-store.ts";
import events from "../../view/frontend/web/js/events.ts";
import { LifecycleEvent } from "mage-obsidian/runtime/lifecycleEvents.ts";
import { parseSectionStorage, readCookie } from "mage-obsidian/runtime/sectionStoreCore.ts";
import { SITE_CONFIG_ELEMENT_ID, resetSiteConfig } from "mage-obsidian/runtime/cookies.ts";

let storeSeq = 0;

function nextStoreId() {
    storeSeq += 1;
    return `raceTestStore_${storeSeq}`;
}

function clearAllCookies() {
    for (const part of document.cookie.split(";")) {
        const eq = part.indexOf("=");
        const name = (eq === -1 ? part : part.slice(0, eq)).trim();
        if (name) {
            document.cookie = `${name}=; max-age=0; path=/`;
            document.cookie = `${name}=; max-age=0; path=/; domain=.shop.test`;
        }
    }
}

function installSiteConfig(overrides = {}) {
    const { cookie: cookieOverrides, ...restOverrides } = overrides;
    const existing = document.getElementById(SITE_CONFIG_ELEMENT_ID);
    existing?.remove();
    const el = document.createElement("script");
    el.id = SITE_CONFIG_ELEMENT_ID;
    el.type = "application/json";
    el.textContent = JSON.stringify({
        version: 2,
        cookie: {
            domain: ".shop.test",
            path: "/",
            lifetime: 3600,
            secure: true,
            sameSite: "lax",
            ...(cookieOverrides ?? {}),
        },
        websiteId: 1,
        storeId: 1,
        storeCode: "default",
        baseUrl: "https://shop.test/",
        locale: "en_US",
        currency: {
            code: "USD",
            precision: 2,
            decimalSymbol: ".",
            groupSymbol: ",",
            groupLength: 3,
            pattern: "$%s",
        },
        noCookiesUrl: "",
        ...restOverrides,
    });
    document.head.appendChild(el);
    resetSiteConfig();
}

describe("section-store race conditions (G9)", () => {
    let idleQueue = [];
    let originalFetch;
    let originalRequestIdleCallback;

    beforeEach(() => {
        window.happyDOM.setURL("https://shop.test/checkout/");
        localStorage.clear();
        sessionStorage.clear();
        clearAllCookies();
        document.head.innerHTML = "";
        document.body.innerHTML = "";
        resetSiteConfig();
        const pinia = createPinia();
        setActivePinia(pinia);
        window.__MAGE_OBSIDIAN_PINIA__ = pinia;
        idleQueue = [];
        originalRequestIdleCallback = window.requestIdleCallback;
        window.requestIdleCallback = (cb) => {
            idleQueue.push(cb);
            return idleQueue.length;
        };
        originalFetch = globalThis.fetch;
    });

    afterEach(() => {
        clearRequestDecorators();
        globalThis.fetch = originalFetch;
        window.requestIdleCallback = originalRequestIdleCallback;
        vi.restoreAllMocks();
    });

    it("(a) re-arms mage-cache-sessid strictly BEFORE writeStorage and SectionReloadAfter", async () => {
        document.cookie = "private_content_version=v1; path=/";

        let cookieDuringWriteStorage = null;
        const originalSetItem = localStorage.setItem.bind(localStorage);
        vi.spyOn(localStorage, "setItem").mockImplementation((key, value) => {
            if (key === "mage-cache-storage") {
                cookieDuringWriteStorage = readCookie(document.cookie, "mage-cache-sessid");
            }
            return originalSetItem(key, value);
        });

        globalThis.fetch = vi.fn(async () => {
            document.cookie = "mage-cache-sessid=; max-age=0; path=/";
            return {
                ok: true,
                json: async () => ({ cart: { summary_count: 2 } }),
            };
        });

        const useStore = createSectionStore({
            id: nextStoreId(),
            endpoint: "customer/section/load/",
            storageKey: "mage-cache-storage",
            versionKey: "mage-cache-storage-section-version",
            versionCookie: "private_content_version",
            sessionCookie: "mage-cache-sessid",
        });
        const store = useStore();

        let cookieDuringReloadAfter = null;
        const unsubscribe = events.observe(LifecycleEvent.SectionReloadAfter, () => {
            cookieDuringReloadAfter = readCookie(document.cookie, "mage-cache-sessid");
            store.sync();
        });

        try {
            while (idleQueue.length > 0) {
                idleQueue.shift()();
            }
            await new Promise((resolve) => setTimeout(resolve, 20));

            const expectedMarker = localStorage.getItem("mage-cache-storage-session");
            expect(expectedMarker).toBeTruthy();
            expect(cookieDuringWriteStorage).toBe(expectedMarker);
            expect(cookieDuringReloadAfter).toBe(expectedMarker);
            expect(store.section("cart")).toEqual({ summary_count: 2 });
        } finally {
            unsubscribe();
        }
    });

    it("(b) direct reload(names) re-arms mage-cache-sessid when cleared by server response", async () => {
        localStorage.setItem("mage-cache-storage", JSON.stringify({ cart: { summary_count: 1 } }));
        localStorage.setItem("mage-cache-storage-section-version", "v1");
        localStorage.setItem("mage-cache-storage-session", "marker-initial");
        document.cookie = "private_content_version=v1; path=/";
        document.cookie = "mage-cache-sessid=marker-initial; path=/";

        globalThis.fetch = vi.fn(async () => {
            document.cookie = "mage-cache-sessid=; max-age=0; path=/";
            return {
                ok: true,
                json: async () => ({ "obsidian-checkout": { quote: { items_qty: 1 } } }),
            };
        });

        const useStore = createSectionStore({
            id: nextStoreId(),
            endpoint: "customer/section/load/",
            storageKey: "mage-cache-storage",
            versionKey: "mage-cache-storage-section-version",
            versionCookie: "private_content_version",
            sessionCookie: "mage-cache-sessid",
            sessionSections: ["obsidian-checkout"],
        });
        const store = useStore();

        await store.reload(["obsidian-checkout"]);

        const markerAfterReload = localStorage.getItem("mage-cache-storage-session");
        expect(markerAfterReload).toBeTruthy();
        expect(readCookie(document.cookie, "mage-cache-sessid")).toBe(markerAfterReload);

        store.sync();
        expect(store.section("obsidian-checkout")).toEqual({ quote: { items_qty: 1 } });
        expect(store.section("cart")).toEqual({ summary_count: 1 });
    });

    it("(c) armSessionCookie honors web/cookie/cookie_domain from siteConfig() instead of domain: ''", async () => {
        installSiteConfig({ cookie: { domain: ".shop.test" } });
        document.cookie = "private_content_version=v1; path=/";

        const cookieWrites = [];
        const descriptor =
            Object.getOwnPropertyDescriptor(Document.prototype, "cookie") ??
            Object.getOwnPropertyDescriptor(Object.getPrototypeOf(document), "cookie");
        vi.spyOn(document, "cookie", "set").mockImplementation((value) => {
            cookieWrites.push(String(value));
            descriptor?.set?.call(document, value);
        });

        const useStore = createSectionStore({
            id: nextStoreId(),
            endpoint: "customer/section/load/",
            storageKey: "mage-cache-storage",
            versionKey: "mage-cache-storage-section-version",
            versionCookie: "private_content_version",
            sessionCookie: "mage-cache-sessid",
        });
        useStore();

        const sessionWrites = cookieWrites.filter((entry) =>
            entry.startsWith("mage-cache-sessid="),
        );
        expect(sessionWrites.length).toBeGreaterThan(0);
        for (const entry of sessionWrites) {
            expect(entry).toContain("domain=.shop.test");
        }
    });

    it("(d) cold-start direct reload(['obsidian-checkout']) does not deadlock behind isStale()", async () => {
        document.cookie = "private_content_version=v1; path=/";

        globalThis.fetch = vi.fn(async () => ({
            ok: true,
            json: async () => ({
                "obsidian-checkout": { quote: { items_qty: 2, subtotal: "$48.00" } },
            }),
        }));

        const useStore = createSectionStore({
            id: nextStoreId(),
            endpoint: "customer/section/load/",
            storageKey: "mage-cache-storage",
            versionKey: "mage-cache-storage-section-version",
            versionCookie: "private_content_version",
            sessionCookie: "mage-cache-sessid",
            sessionSections: ["obsidian-checkout"],
        });
        const store = useStore();

        let appliedPrivate = null;
        const privateIsFresh = ref(false);
        const stop = watchEffect(() => {
            const section = store.section("obsidian-checkout");
            if (!section || !privateIsFresh.value) {
                return;
            }
            if (store.isStale()) {
                return;
            }
            appliedPrivate = section;
        });

        try {
            await store.reload(["obsidian-checkout"]);
            privateIsFresh.value = true;
            await nextTick();

            expect(store.isStale()).toBe(false);
            expect(appliedPrivate).toEqual({ quote: { items_qty: 2, subtotal: "$48.00" } });
        } finally {
            stop();
        }
    });

    it("(e) cross-tab storage version bump and session renewal invalidate stale sessionStorage sections", async () => {
        installSiteConfig();
        document.cookie = "private_content_version=v1; path=/; domain=.shop.test";

        globalThis.fetch = vi.fn(async () => ({
            ok: true,
            json: async () => ({
                cart: { summary_count: 1 },
                "obsidian-checkout": { quote: { items_qty: 1 } },
            }),
        }));

        const useStore = createSectionStore({
            id: nextStoreId(),
            endpoint: "customer/section/load/",
            storageKey: "mage-cache-storage",
            versionKey: "mage-cache-storage-section-version",
            versionCookie: "private_content_version",
            sessionCookie: "mage-cache-sessid",
            sessionSections: ["obsidian-checkout"],
        });
        const store = useStore();

        await store.reload([]);
        expect(store.section("obsidian-checkout")).toEqual({ quote: { items_qty: 1 } });

        const oldVersion = localStorage.getItem("mage-cache-storage-section-version");
        document.cookie = "private_content_version=v2; path=/; domain=.shop.test";
        localStorage.setItem("mage-cache-storage-section-version", "v2");
        window.dispatchEvent(
            new StorageEvent("storage", {
                key: "mage-cache-storage-section-version",
                oldValue: oldVersion,
                newValue: "v2",
            }),
        );

        expect(store.section("obsidian-checkout")).toBeNull();
        expect(parseSectionStorage(sessionStorage.getItem("mage-cache-storage"))).toEqual({});

        globalThis.fetch = vi.fn(async () => ({
            ok: true,
            json: async () => ({
                "obsidian-checkout": { quote: { items_qty: 3 } },
            }),
        }));
        await store.reload(["obsidian-checkout"]);
        expect(store.section("obsidian-checkout")).toEqual({ quote: { items_qty: 3 } });

        const oldMarker = localStorage.getItem("mage-cache-storage-session");
        const rotatedMarker = "rotated-session-marker-from-tab-b";
        document.cookie = `mage-cache-sessid=${rotatedMarker}; path=/; domain=.shop.test`;
        localStorage.setItem("mage-cache-storage-session", rotatedMarker);
        window.dispatchEvent(
            new StorageEvent("storage", {
                key: "mage-cache-storage-session",
                oldValue: oldMarker,
                newValue: rotatedMarker,
            }),
        );

        expect(store.section("obsidian-checkout")).toBeNull();
        expect(parseSectionStorage(sessionStorage.getItem("mage-cache-storage"))).toEqual({});
    });

    it("skips cold hydrate without private_content_version unless requiredSections demands a fetch", async () => {
        globalThis.fetch = vi.fn(async () => ({
            ok: true,
            json: async () => ({ cart: { summary_count: 0 } }),
        }));

        const useColdStore = createSectionStore({
            id: nextStoreId(),
            endpoint: "customer/section/load/",
            storageKey: "mage-cache-storage",
            versionKey: "mage-cache-storage-section-version",
            versionCookie: "private_content_version",
            sessionCookie: "mage-cache-sessid",
        });
        useColdStore();

        while (idleQueue.length > 0) {
            idleQueue.shift()();
        }
        await new Promise((resolve) => setTimeout(resolve, 10));

        expect(globalThis.fetch).not.toHaveBeenCalled();

        globalThis.fetch = vi.fn(async () => ({
            ok: true,
            json: async () => ({ "obsidian-checkout": { quote: { items_qty: 1 } } }),
        }));

        const useRequiredStore = createSectionStore({
            id: nextStoreId(),
            endpoint: "customer/section/load/",
            storageKey: "mage-cache-storage-req",
            versionKey: "mage-cache-storage-req-version",
            versionCookie: "private_content_version",
            sessionCookie: "mage-cache-sessid",
            requiredSections: ["obsidian-checkout"],
            sessionSections: ["obsidian-checkout"],
        });
        const requiredStore = useRequiredStore();

        while (idleQueue.length > 0) {
            idleQueue.shift()();
        }
        await new Promise((resolve) => setTimeout(resolve, 10));

        expect(globalThis.fetch).toHaveBeenCalledTimes(1);
        expect(globalThis.fetch.mock.calls[0][0]).toContain("sections=obsidian-checkout");
        expect(requiredStore.section("obsidian-checkout")).toEqual({ quote: { items_qty: 1 } });
    });

    it("resolves section-load URLs against store().baseUrl and invokes registerRequestDecorator without patching window.fetch", async () => {
        installSiteConfig({ baseUrl: "/es/" });
        document.cookie = "private_content_version=v1; path=/; domain=.shop.test";

        const fetchSpy = vi.fn(async () => ({
            ok: true,
            json: async () => ({ cart: { summary_count: 4 } }),
        }));
        globalThis.fetch = fetchSpy;
        window.fetch = fetchSpy;

        const unregister = registerRequestDecorator((init, url) => ({
            ...init,
            headers: {
                "X-Custom-Tenant": "es-store",
                "X-Target-Url": url,
            },
        }));

        const useStore = createSectionStore({
            id: nextStoreId(),
            endpoint: "customer/section/load/",
            storageKey: "mage-cache-storage",
            versionKey: "mage-cache-storage-section-version",
            versionCookie: "private_content_version",
            sessionCookie: "mage-cache-sessid",
        });
        const store = useStore();

        await store.reload(["cart"]);

        expect(window.fetch).toBe(fetchSpy);
        expect(fetchSpy).toHaveBeenCalledTimes(1);
        const [calledUrl, calledInit] = fetchSpy.mock.calls[0];
        expect(calledUrl).toBe(
            "/es/customer/section/load/?sections=cart&force_new_section_timestamp=true",
        );
        expect(calledInit.credentials).toBe("same-origin");
        expect(calledInit.headers["X-Requested-With"]).toBe("XMLHttpRequest");
        expect(calledInit.headers["X-Custom-Tenant"]).toBe("es-store");
        expect(calledInit.headers["X-Target-Url"]).toBe(calledUrl);

        unregister();
        await store.reload(["cart"]);
        expect(fetchSpy.mock.calls[1][1].headers["X-Custom-Tenant"]).toBeUndefined();
    });
});
