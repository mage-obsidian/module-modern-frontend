// This file is part of the MageObsidian - ModernFrontend project.
//
// SPDX-FileCopyrightText: 2026 Jeanmarcos Juarez
// SPDX-License-Identifier: MIT
import { vi } from "vitest";
import { SITE_CONFIG_ELEMENT_ID, resetSiteConfig } from "mage-obsidian/runtime/cookies.ts";

export const STORE_KEYS = {
    endpoint: "customer/section/load/",
    storageKey: "mage-cache-storage",
    versionKey: "mage-cache-storage-section-version",
    versionCookie: "private_content_version",
    sessionCookie: "mage-cache-sessid",
};

export function clearAllCookies() {
    for (const part of document.cookie.split(";")) {
        const eq = part.indexOf("=");
        const name = (eq === -1 ? part : part.slice(0, eq)).trim();
        if (name) {
            document.cookie = `${name}=; max-age=0; path=/`;
            document.cookie = `${name}=; max-age=0; path=/; domain=.shop.test`;
        }
    }
}

export function installSiteConfig(overrides = {}) {
    const { cookie: cookieOverrides, ...restOverrides } = overrides;
    document.getElementById(SITE_CONFIG_ELEMENT_ID)?.remove();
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

export function createBrowserEnvironment() {
    const state = { idleQueue: [], originalFetch: undefined, originalIdle: undefined };

    return {
        state,
        setup() {
            window.happyDOM.setURL("https://shop.test/checkout/");
            localStorage.clear();
            sessionStorage.clear();
            clearAllCookies();
            document.head.innerHTML = "";
            document.body.innerHTML = "";
            resetSiteConfig();
            state.idleQueue = [];
            state.originalIdle = window.requestIdleCallback;
            window.requestIdleCallback = (cb) => {
                state.idleQueue.push(cb);
                return state.idleQueue.length;
            };
            state.originalFetch = globalThis.fetch;
        },
        teardown() {
            globalThis.fetch = state.originalFetch;
            window.requestIdleCallback = state.originalIdle;
            vi.restoreAllMocks();
        },
        drainIdle() {
            while (state.idleQueue.length > 0) {
                state.idleQueue.shift()();
            }
        },
    };
}

export const settle = (ms = 20) => new Promise((resolve) => setTimeout(resolve, ms));

export function seedSections(sections, version = "v1") {
    localStorage.setItem("mage-cache-storage", JSON.stringify(sections));
    localStorage.setItem("mage-cache-storage-section-version", version);
    localStorage.setItem("mage-cache-storage-session", "marker-initial");
    document.cookie = `private_content_version=${version}; path=/`;
    document.cookie = "mage-cache-sessid=marker-initial; path=/";
}
