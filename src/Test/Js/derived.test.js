// This file is part of the MageObsidian - ModernFrontend project.
//
// SPDX-FileCopyrightText: 2026 Jeanmarcos Juarez
// SPDX-License-Identifier: MIT
// @vitest-environment happy-dom
import { describe, it, expect, beforeEach, afterEach } from "vitest";
import { isRef, nextTick, watch } from "vue";
import { createDependency, derive, installReactivityBridge } from "../../view/frontend/web/js/derived.ts";
import { createSectionData } from "../../view/frontend/web/js/section-data.ts";
import { createBrowserEnvironment, seedSections, STORE_KEYS } from "./support/section-env.js";

const environment = createBrowserEnvironment();

const installVueBridge = async () => {
    const { installVueReactivity } = await import("../../view/frontend/web/js/section-reactivity.ts");
    installVueReactivity();
};

describe("derive without a reactivity bridge", () => {
    beforeEach(() => installReactivityBridge(null));

    it("evaluates the getter on every read", () => {
        let source = 1;
        const doubled = derive(() => source * 2);

        expect(doubled.value).toBe(2);
        source = 5;
        expect(doubled.value).toBe(10);
        expect(isRef(doubled)).toBe(false);
    });

    it("tracks and triggers dependencies as no-ops", () => {
        const dependency = createDependency();

        expect(() => {
            dependency.track();
            dependency.trigger();
        }).not.toThrow();
    });
});

describe("derive with the Vue bridge", () => {
    beforeEach(async () => {
        environment.setup();
        installReactivityBridge(null);
        await installVueBridge();
    });

    afterEach(() => {
        installReactivityBridge(null);
        environment.teardown();
    });

    it("returns a genuine computed ref", () => {
        expect(isRef(derive(() => 1))).toBe(true);
    });

    it("updates a computed over a section when the section changes", async () => {
        seedSections({ cart: { summary_count: 1 } });
        const data = createSectionData({ ...STORE_KEYS });
        const count = derive(() => data.section("cart")?.summary_count ?? 0);
        const seen = [];
        watch(count, (value) => seen.push(value));

        expect(count.value).toBe(1);
        data.patch("cart", { summary_count: 4 });
        await nextTick();

        expect(count.value).toBe(4);
        expect(seen).toEqual([4]);
    });

    it("updates a computed that reads the whole sections map", async () => {
        const data = createSectionData({ ...STORE_KEYS });
        const names = derive(() => Object.keys(data.sections()).sort().join(","));

        expect(names.value).toBe("");
        data.patch("cart", { summary_count: 1 });
        data.patch("wishlist", { counter: "1 item" });
        await nextTick();

        expect(names.value).toBe("cart,wishlist");
    });

    it("updates a computed after a snapshot restore", async () => {
        seedSections({ cart: { summary_count: 2 } });
        const data = createSectionData({ ...STORE_KEYS });
        const count = derive(() => data.section("cart")?.summary_count);
        const before = data.snapshot(["cart"]);

        data.patch("cart", { summary_count: 8 });
        expect(count.value).toBe(8);

        data.restore(before);
        expect(count.value).toBe(2);
    });

    it("binds a dependency created before the bridge was installed", async () => {
        installReactivityBridge(null);
        const early = createDependency();
        let source = 0;
        await installVueBridge();
        const value = derive(() => {
            early.track();
            return source;
        });
        const seen = [];
        watch(value, (next) => seen.push(next));

        source = 3;
        early.trigger();
        await nextTick();

        expect(seen).toEqual([3]);
    });
});
