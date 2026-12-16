// This file is part of the MageObsidian - ModernFrontend project.
//
// SPDX-FileCopyrightText: 2026 Jeanmarcos Juarez
// SPDX-License-Identifier: MIT
// @vitest-environment happy-dom
import { describe, it, expect, beforeEach, afterEach, vi } from "vitest";
import { createPinia, setActivePinia } from "pinia";
import { nextTick, watchEffect } from "vue";
import { customerSections } from "../../view/frontend/web/js/customer-sections.ts";
import { useCustomerData } from "../../view/frontend/web/js/customer-data.ts";
import { createBrowserEnvironment, seedSections, settle } from "./support/section-env.js";

const environment = createBrowserEnvironment();
const SCOPE_KEY = "__MAGE_OBSIDIAN_CUSTOMER_SECTIONS__";

describe("customer sections: one source of truth for both accesses", () => {
    beforeEach(() => {
        environment.setup();
        delete globalThis[SCOPE_KEY];
        const pinia = createPinia();
        setActivePinia(pinia);
        window.__MAGE_OBSIDIAN_PINIA__ = pinia;
    });

    afterEach(() => environment.teardown());

    it("returns the same instance on every call", () => {
        expect(customerSections()).toBe(customerSections());
    });

    it("shows a projection made by a script in the Pinia store in the same turn", () => {
        seedSections({ cart: { summary_count: 1 } });
        const store = useCustomerData();

        customerSections().patch("cart", { summary_count: 4 });

        expect(store.section("cart")).toEqual({ summary_count: 4 });
    });

    it("shows a projection made through the Pinia store in the neutral access", () => {
        seedSections({ cart: { summary_count: 1 } });
        const store = useCustomerData();

        store.patch("cart", { summary_count: 7 });

        expect(customerSections().section("cart")).toEqual({ summary_count: 7 });
    });

    it("restores a snapshot on both sides", () => {
        seedSections({ cart: { summary_count: 1 } });
        const store = useCustomerData();
        const snapshot = customerSections().snapshot(["cart"]);

        customerSections().patch("cart", { summary_count: 9 });
        expect(store.section("cart")).toEqual({ summary_count: 9 });

        customerSections().restore(snapshot);
        expect(store.section("cart")).toEqual({ summary_count: 1 });
        expect(customerSections().section("cart")).toEqual({ summary_count: 1 });
    });

    it("re-runs a Vue effect when the neutral access changes a section", async () => {
        seedSections({ cart: { summary_count: 1 } });
        const store = useCustomerData();
        const seen = [];
        const stop = watchEffect(() => seen.push(store.section("cart")?.summary_count));

        customerSections().patch("cart", { summary_count: 2 });
        await nextTick();
        stop();

        expect(seen).toEqual([1, 2]);
    });

    it("makes a single section request when a script and an island start on the same page", async () => {
        document.cookie = "private_content_version=v1; path=/";
        globalThis.fetch = vi.fn(async () => ({ ok: true, json: async () => ({ cart: { summary_count: 3 } }) }));

        customerSections();
        useCustomerData();
        environment.drainIdle();
        await settle();

        expect(globalThis.fetch).toHaveBeenCalledTimes(1);
        expect(useCustomerData().section("cart")).toEqual({ summary_count: 3 });
        expect(customerSections().section("cart")).toEqual({ summary_count: 3 });
    });

    it("registers its page listeners once however many accesses are used", () => {
        const added = vi.spyOn(window, "addEventListener");

        customerSections();
        customerSections();
        useCustomerData();
        useCustomerData();

        const storageListeners = added.mock.calls.filter(([type]) => type === "storage");
        expect(storageListeners).toHaveLength(1);
    });
});
