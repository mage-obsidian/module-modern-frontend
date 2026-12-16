// This file is part of the MageObsidian - ModernFrontend project.
//
// SPDX-FileCopyrightText: 2026 Jeanmarcos Juarez
// SPDX-License-Identifier: MIT
// @vitest-environment happy-dom
import { describe, it, expect, beforeEach, afterEach, vi } from "vitest";
import { createSectionData } from "../../view/frontend/web/js/section-data.ts";
import { registerRequestDecorator, clearRequestDecorators } from "../../view/frontend/web/js/section-data.ts";
import events from "../../view/frontend/web/js/events.ts";
import { LifecycleEvent } from "mage-obsidian/runtime/lifecycleEvents.ts";
import { parseSectionStorage, readCookie } from "mage-obsidian/runtime/sectionStoreCore.ts";
import {
    STORE_KEYS,
    createBrowserEnvironment,
    installSiteConfig,
    settle,
} from "./support/section-env.js";

const environment = createBrowserEnvironment();

describe("neutral section data: race conditions", () => {
    beforeEach(() => environment.setup());

    afterEach(() => {
        clearRequestDecorators();
        environment.teardown();
    });

    it("re-arms mage-cache-sessid strictly before the storage write and SectionReloadAfter", async () => {
        document.cookie = "private_content_version=v1; path=/";

        let cookieDuringWrite = null;
        const originalSetItem = localStorage.setItem.bind(localStorage);
        vi.spyOn(localStorage, "setItem").mockImplementation((key, value) => {
            if (key === "mage-cache-storage") {
                cookieDuringWrite = readCookie(document.cookie, "mage-cache-sessid");
            }
            return originalSetItem(key, value);
        });

        globalThis.fetch = vi.fn(async () => {
            document.cookie = "mage-cache-sessid=; max-age=0; path=/";
            return { ok: true, json: async () => ({ cart: { summary_count: 2 } }) };
        });

        const data = createSectionData({ ...STORE_KEYS });

        let cookieDuringReloadAfter = null;
        let subscriberSawCookie = null;
        data.subscribe(() => {
            subscriberSawCookie = readCookie(document.cookie, "mage-cache-sessid");
        });
        const unobserve = events.observe(LifecycleEvent.SectionReloadAfter, () => {
            cookieDuringReloadAfter = readCookie(document.cookie, "mage-cache-sessid");
            data.sync();
        });

        try {
            environment.drainIdle();
            await settle();

            const expectedMarker = localStorage.getItem("mage-cache-storage-session");
            expect(expectedMarker).toBeTruthy();
            expect(cookieDuringWrite).toBe(expectedMarker);
            expect(subscriberSawCookie).toBe(expectedMarker);
            expect(cookieDuringReloadAfter).toBe(expectedMarker);
            expect(data.section("cart")).toEqual({ summary_count: 2 });
        } finally {
            unobserve();
        }
    });

    it("a direct reload(names) re-arms mage-cache-sessid when the response cleared it", async () => {
        localStorage.setItem("mage-cache-storage", JSON.stringify({ cart: { summary_count: 1 } }));
        localStorage.setItem("mage-cache-storage-section-version", "v1");
        localStorage.setItem("mage-cache-storage-session", "marker-initial");
        document.cookie = "private_content_version=v1; path=/";
        document.cookie = "mage-cache-sessid=marker-initial; path=/";

        globalThis.fetch = vi.fn(async () => {
            document.cookie = "mage-cache-sessid=; max-age=0; path=/";
            return { ok: true, json: async () => ({ "obsidian-checkout": { quote: { items_qty: 1 } } }) };
        });

        const data = createSectionData({ ...STORE_KEYS, sessionSections: ["obsidian-checkout"] });

        await data.reload(["obsidian-checkout"]);

        const marker = localStorage.getItem("mage-cache-storage-session");
        expect(marker).toBeTruthy();
        expect(readCookie(document.cookie, "mage-cache-sessid")).toBe(marker);

        data.sync();
        expect(data.section("obsidian-checkout")).toEqual({ quote: { items_qty: 1 } });
        expect(data.section("cart")).toEqual({ summary_count: 1 });
    });

    it("honors web/cookie/cookie_domain when arming the session cookie", () => {
        installSiteConfig({ cookie: { domain: ".shop.test" } });
        document.cookie = "private_content_version=v1; path=/";

        const writes = [];
        const descriptor =
            Object.getOwnPropertyDescriptor(Document.prototype, "cookie") ??
            Object.getOwnPropertyDescriptor(Object.getPrototypeOf(document), "cookie");
        vi.spyOn(document, "cookie", "set").mockImplementation((value) => {
            writes.push(String(value));
            descriptor?.set?.call(document, value);
        });

        createSectionData({ ...STORE_KEYS });

        const sessionWrites = writes.filter((entry) => entry.startsWith("mage-cache-sessid="));
        expect(sessionWrites.length).toBeGreaterThan(0);
        for (const entry of sessionWrites) {
            expect(entry).toContain("domain=.shop.test");
        }
    });

    it("a cold-start reload of a session section does not deadlock behind isStale()", async () => {
        document.cookie = "private_content_version=v1; path=/";

        globalThis.fetch = vi.fn(async () => ({
            ok: true,
            json: async () => ({ "obsidian-checkout": { quote: { items_qty: 2, subtotal: "$48.00" } } }),
        }));

        const data = createSectionData({ ...STORE_KEYS, sessionSections: ["obsidian-checkout"] });

        let applied = null;
        data.subscribe(() => {
            const section = data.section("obsidian-checkout");
            if (section && !data.isStale()) {
                applied = section;
            }
        });

        await data.reload(["obsidian-checkout"]);

        expect(data.isStale()).toBe(false);
        expect(applied).toEqual({ quote: { items_qty: 2, subtotal: "$48.00" } });
    });

    it("cross-tab version bumps and session renewals invalidate stale sessionStorage sections", async () => {
        installSiteConfig();
        document.cookie = "private_content_version=v1; path=/; domain=.shop.test";

        globalThis.fetch = vi.fn(async () => ({
            ok: true,
            json: async () => ({
                cart: { summary_count: 1 },
                "obsidian-checkout": { quote: { items_qty: 1 } },
            }),
        }));

        const data = createSectionData({ ...STORE_KEYS, sessionSections: ["obsidian-checkout"] });

        await data.reload([]);
        expect(data.section("obsidian-checkout")).toEqual({ quote: { items_qty: 1 } });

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

        expect(data.section("obsidian-checkout")).toBeNull();
        expect(parseSectionStorage(sessionStorage.getItem("mage-cache-storage"))).toEqual({});

        globalThis.fetch = vi.fn(async () => ({
            ok: true,
            json: async () => ({ "obsidian-checkout": { quote: { items_qty: 3 } } }),
        }));
        await data.reload(["obsidian-checkout"]);
        expect(data.section("obsidian-checkout")).toEqual({ quote: { items_qty: 3 } });

        const oldMarker = localStorage.getItem("mage-cache-storage-session");
        const rotated = "rotated-session-marker-from-tab-b";
        document.cookie = `mage-cache-sessid=${rotated}; path=/; domain=.shop.test`;
        localStorage.setItem("mage-cache-storage-session", rotated);
        window.dispatchEvent(
            new StorageEvent("storage", {
                key: "mage-cache-storage-session",
                oldValue: oldMarker,
                newValue: rotated,
            }),
        );

        expect(data.section("obsidian-checkout")).toBeNull();
        expect(parseSectionStorage(sessionStorage.getItem("mage-cache-storage"))).toEqual({});
    });

    it("skips a cold hydrate without private_content_version unless requiredSections demands a fetch", async () => {
        globalThis.fetch = vi.fn(async () => ({ ok: true, json: async () => ({ cart: { summary_count: 0 } }) }));

        createSectionData({ ...STORE_KEYS });
        environment.drainIdle();
        await settle(10);
        expect(globalThis.fetch).not.toHaveBeenCalled();

        globalThis.fetch = vi.fn(async () => ({
            ok: true,
            json: async () => ({ "obsidian-checkout": { quote: { items_qty: 1 } } }),
        }));

        const required = createSectionData({
            ...STORE_KEYS,
            storageKey: "mage-cache-storage-req",
            versionKey: "mage-cache-storage-req-version",
            requiredSections: ["obsidian-checkout"],
            sessionSections: ["obsidian-checkout"],
        });
        environment.drainIdle();
        await settle(10);

        expect(globalThis.fetch).toHaveBeenCalledTimes(1);
        expect(globalThis.fetch.mock.calls[0][0]).toContain("sections=obsidian-checkout");
        expect(required.section("obsidian-checkout")).toEqual({ quote: { items_qty: 1 } });
    });

    it("resolves section-load URLs against the store base URL and applies request decorators", async () => {
        installSiteConfig({ baseUrl: "/es/" });
        document.cookie = "private_content_version=v1; path=/; domain=.shop.test";

        const fetchSpy = vi.fn(async () => ({ ok: true, json: async () => ({ cart: { summary_count: 4 } }) }));
        globalThis.fetch = fetchSpy;
        window.fetch = fetchSpy;

        const unregister = registerRequestDecorator((init, url) => ({
            ...init,
            headers: { "X-Custom-Tenant": "es-store", "X-Target-Url": url },
        }));

        const data = createSectionData({ ...STORE_KEYS });
        await data.reload(["cart"]);

        expect(window.fetch).toBe(fetchSpy);
        expect(fetchSpy).toHaveBeenCalledTimes(1);
        const [calledUrl, calledInit] = fetchSpy.mock.calls[0];
        expect(calledUrl).toBe("/es/customer/section/load/?sections=cart&force_new_section_timestamp=true");
        expect(calledInit.credentials).toBe("same-origin");
        expect(calledInit.headers["X-Requested-With"]).toBe("XMLHttpRequest");
        expect(calledInit.headers["X-Custom-Tenant"]).toBe("es-store");
        expect(calledInit.headers["X-Target-Url"]).toBe(calledUrl);

        unregister();
        await data.reload(["cart"]);
        expect(fetchSpy.mock.calls[1][1].headers["X-Custom-Tenant"]).toBeUndefined();
    });
});
