// This file is part of the MageObsidian - ModernFrontend project.
//
// SPDX-FileCopyrightText: 2026 Jeanmarcos Juarez
// SPDX-License-Identifier: MIT
// @vitest-environment happy-dom
import { describe, it, expect, beforeEach, afterEach, vi } from "vitest";
import { createSectionData } from "../../view/frontend/web/js/section-data.ts";
import events from "../../view/frontend/web/js/events.ts";
import { LifecycleEvent } from "mage-obsidian/runtime/lifecycleEvents.ts";
import { STORE_KEYS, createBrowserEnvironment, seedSections, settle } from "./support/section-env.js";
import { runtimeClosure, staticSpecifiers } from "./support/import-graph.js";

const environment = createBrowserEnvironment();

const respondWith = (payload) => {
    globalThis.fetch = vi.fn(async () => ({ ok: true, json: async () => payload }));
};

describe("neutral section data", () => {
    beforeEach(() => {
        environment.setup();
        document.cookie = "private_content_version=v1; path=/";
    });

    afterEach(() => environment.teardown());

    it("reads, patches, snapshots and restores in memory", () => {
        seedSections({ cart: { summary_count: 1 } });
        const data = createSectionData({ ...STORE_KEYS });

        const before = data.snapshot(["cart"]);
        data.patch("cart", { summary_count: 2 });
        expect(data.section("cart")).toEqual({ summary_count: 2 });

        data.restore(before);
        expect(data.section("cart")).toEqual({ summary_count: 1 });
        expect(data.sections()).toEqual({ cart: { summary_count: 1 } });
    });

    it("notifies subscribers synchronously on patch and stops after unsubscribe", () => {
        const data = createSectionData({ ...STORE_KEYS });
        const seen = [];
        const stop = data.subscribe((sections) => seen.push(sections.cart?.summary_count));

        data.patch("cart", { summary_count: 3 });
        stop();
        data.patch("cart", { summary_count: 4 });

        expect(seen).toEqual([3]);
    });

    it("updates state, then notifies subscribers, then emits SectionReloadAfter", async () => {
        respondWith({ cart: { summary_count: 5 } });
        const data = createSectionData({ ...STORE_KEYS });
        const order = [];

        data.subscribe((sections) => order.push(`subscriber:${sections.cart?.summary_count}`));
        const stop = events.observe(LifecycleEvent.SectionReloadAfter, () => {
            order.push(`after:${data.section("cart")?.summary_count}`);
        });

        try {
            await data.reload(["cart"]);
        } finally {
            stop();
        }

        expect(order).toEqual(["subscriber:5", "after:5"]);
    });

    it("keeps delivering a change when one of three subscribers throws", async () => {
        respondWith({ cart: { summary_count: 6 } });
        const failure = vi.spyOn(console, "error").mockImplementation(() => {});
        const data = createSectionData({ ...STORE_KEYS });
        const received = [];
        let after = 0;

        data.subscribe((sections) => received.push(["first", sections.cart.summary_count]));
        data.subscribe(() => {
            throw new Error("subscriber failure");
        });
        data.subscribe((sections) => received.push(["third", sections.cart.summary_count]));
        const stop = events.observe(LifecycleEvent.SectionReloadAfter, () => {
            after += 1;
        });

        try {
            await data.reload(["cart"]);
        } finally {
            stop();
        }

        expect(received).toEqual([
            ["first", 6],
            ["third", 6],
        ]);
        expect(after).toBe(1);
        expect(failure).toHaveBeenCalled();
    });

    it("lets a subscriber unsubscribe itself while being notified", () => {
        const data = createSectionData({ ...STORE_KEYS });
        const calls = [];
        const stop = data.subscribe(() => {
            calls.push("self");
            stop();
        });
        data.subscribe(() => calls.push("other"));

        data.patch("cart", { summary_count: 1 });
        data.patch("cart", { summary_count: 2 });

        expect(calls).toEqual(["self", "other", "other"]);
    });

    it("watchSections calls once on registration with the current values", () => {
        seedSections({ cart: { summary_count: 1 } });
        const data = createSectionData({ ...STORE_KEYS });
        const calls = [];

        data.watchSections(["cart", "wishlist"], (selection) => calls.push(selection));

        expect(calls).toEqual([{ cart: { summary_count: 1 }, wishlist: null }]);
    });

    it("watchSections ignores changes to sections it was not asked about", () => {
        const data = createSectionData({ ...STORE_KEYS });
        const calls = [];
        data.watchSections(["cart"], (selection) => calls.push(selection.cart));
        calls.length = 0;

        data.patch("wishlist", { counter: "2 items" });
        expect(calls).toEqual([]);

        data.patch("cart", { summary_count: 1 });
        expect(calls).toEqual([{ summary_count: 1 }]);
    });

    it("watchSections stays quiet when a reload returns identical data", async () => {
        seedSections({ cart: { summary_count: 1 } });
        respondWith({ cart: { summary_count: 1 } });
        const data = createSectionData({ ...STORE_KEYS });
        const calls = [];
        data.watchSections(["cart"], (selection) => calls.push(selection.cart));
        calls.length = 0;

        await data.reload(["cart"]);
        expect(calls).toEqual([]);

        respondWith({ cart: { summary_count: 2 } });
        await data.reload(["cart"]);
        expect(calls).toEqual([{ summary_count: 2 }]);
    });

    it("watchSections stops after unsubscribe", () => {
        const data = createSectionData({ ...STORE_KEYS });
        const calls = [];
        const stop = data.watchSections(["cart"], (selection) => calls.push(selection.cart));
        calls.length = 0;
        stop();

        data.patch("cart", { summary_count: 9 });

        expect(calls).toEqual([]);
    });

    it("a failing watcher does not break the initial registration", () => {
        const failure = vi.spyOn(console, "error").mockImplementation(() => {});
        const data = createSectionData({ ...STORE_KEYS });

        expect(() =>
            data.watchSections(["cart"], () => {
                throw new Error("watcher failure");
            }),
        ).not.toThrow();
        expect(failure).toHaveBeenCalled();
    });

    it("sync notifies subscribers with the persisted state", () => {
        const data = createSectionData({ ...STORE_KEYS });
        const seen = [];
        data.subscribe((sections) => seen.push(sections.cart?.summary_count));

        localStorage.setItem("mage-cache-storage", JSON.stringify({ cart: { summary_count: 8 } }));
        data.sync();

        expect(seen).toEqual([8]);
    });

    it("hydrates once from the idle queue", async () => {
        respondWith({ cart: { summary_count: 1 } });
        createSectionData({ ...STORE_KEYS, requiredSections: ["cart"] });

        environment.drainIdle();
        await settle();

        expect(globalThis.fetch).toHaveBeenCalledTimes(1);
    });
});

describe("the runtime closure of the neutral modules", () => {
    for (const entry of ["section-data.ts", "customer-sections.ts", "derived.ts", "activity.ts", "events.ts"]) {
        it(`${entry} does not import vue or pinia at runtime`, () => {
            const { external, chains } = runtimeClosure(entry);
            const offenders = [...external].filter((specifier) => /^(vue|pinia)(\/|$)/.test(specifier));

            expect(offenders.map((specifier) => chains.get(specifier).join(" -> "))).toEqual([]);
        });
    }

    it("detects a runtime import of vue and ignores a type-only one", () => {
        const specifiers = staticSpecifiers(
            "import type { Ref } from 'vue';\nimport { ref } from 'vue';\nimport {\n    a,\n} from './a.ts';\nimport './side-effect.ts';\nexport { b } from './b.ts';",
        );

        expect(specifiers).toEqual(["vue", "./a.ts", "./side-effect.ts", "./b.ts"]);
    });

    it("the adapter and the bridge are the only modules that import vue", () => {
        for (const entry of ["section-store.ts", "section-reactivity.ts"]) {
            expect([...runtimeClosure(entry).external]).toContain("vue");
        }
    });
});
