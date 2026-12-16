// This file is part of the MageObsidian - ModernFrontend project.
//
// SPDX-FileCopyrightText: 2026 Jeanmarcos Juarez
// SPDX-License-Identifier: MIT
// @vitest-environment happy-dom
import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";

const settle = () => new Promise((resolve) => setTimeout(resolve, 10));

describe("loadIslandRuntime", () => {
    let vueLoads;

    beforeEach(() => {
        vi.resetModules();
        vueLoads = 0;
        vi.doMock("vue", async (importOriginal) => {
            vueLoads += 1;
            return {
                ...(await importOriginal()),
                createApp: (component, props) => ({ kind: "client", component, props, use: vi.fn(), mount: vi.fn() }),
                createSSRApp: (component, props) => ({ kind: "ssr", component, props, use: vi.fn(), mount: vi.fn() }),
            };
        });
        window.happyDOM.setURL("https://shop.test/");
        globalThis.IntersectionObserver = class {
            observe() {}
            unobserve() {}
        };
    });

    afterEach(() => {
        vi.doUnmock("vue");
        vi.restoreAllMocks();
        delete window.__MAGE_OBSIDIAN_PINIA__;
    });

    it("loads Vue once however many islands ask for it", async () => {
        const { loadIslandRuntime } = await import("../../view/frontend/web/js/island-runtime.ts");

        const [first, second] = await Promise.all([loadIslandRuntime(), loadIslandRuntime()]);
        const third = await loadIslandRuntime();

        expect(first).toBe(second);
        expect(first).toBe(third);
        expect(vueLoads).toBe(1);
    });

    it("does not touch Vue when the module is merely imported", async () => {
        await import("../../view/frontend/web/js/island-runtime.ts");

        expect(vueLoads).toBe(0);
    });

    it("creates an SSR app only when asked to adopt markup", async () => {
        const { loadIslandRuntime } = await import("../../view/frontend/web/js/island-runtime.ts");
        const runtime = await loadIslandRuntime();

        expect(runtime.createApp({}, {}, true).kind).toBe("ssr");
        expect(runtime.createApp({}, {}, false).kind).toBe("client");
    });

    it("installs the shared Pinia when a store published one", async () => {
        const { loadIslandRuntime } = await import("../../view/frontend/web/js/island-runtime.ts");
        const runtime = await loadIslandRuntime();
        const pinia = { install: vi.fn() };
        window.__MAGE_OBSIDIAN_PINIA__ = pinia;
        const app = runtime.createApp({}, {}, false);

        runtime.configureApp(app);

        expect(app.use).toHaveBeenCalledWith(pinia);
    });

    it("tries again after a failed load instead of caching the failure", async () => {
        let attempts = 0;
        vi.doMock("MageObsidian_ModernFrontend::js/safe-html", () => {
            attempts += 1;
            if (attempts === 1) {
                throw new Error("chunk failed");
            }
            return { default: { install: vi.fn() } };
        });
        const { loadIslandRuntime } = await import("../../view/frontend/web/js/island-runtime.ts");

        await expect(loadIslandRuntime()).rejects.toThrow();
        await settle();
        await expect(loadIslandRuntime()).resolves.toBeDefined();
        vi.doUnmock("MageObsidian_ModernFrontend::js/safe-html");
    });

    it("downloads Vue for a page whose only island is below the fold only when it mounts", async () => {
        const { createIslandDeps } = await import("../../view/frontend/web/js/island-runtime.ts");
        const { hydrateAll } = await import("mage-obsidian/runtime/islands.ts");
        const { default: islandComponents } = await import("mage-obsidian/runtime/islandComponents.ts");
        islandComponents["Vendor_Mod/components/Late"] = async () => ({ default: { render: () => null } });
        let reveal;
        const element = document.createElement("div");
        element.dataset.component = "https://shop.test/static/generated/Vendor_Mod/components/Late.js";
        element.dataset.strategy = "visible";
        document.body.append(element);

        hydrateAll([element], createIslandDeps({ observe: (_el, onVisible) => (reveal = onVisible) }));
        await settle();
        expect(vueLoads).toBe(0);

        reveal();
        await settle();
        expect(vueLoads).toBe(1);
    });

    it("prefetches the runtime and the component without mounting", async () => {
        const { createIslandDeps } = await import("../../view/frontend/web/js/island-runtime.ts");
        const { default: islandComponents } = await import("mage-obsidian/runtime/islandComponents.ts");
        const load = vi.fn(async () => ({ default: { render: () => null } }));
        islandComponents["Vendor_Mod/components/Panel"] = load;
        const element = document.createElement("div");
        element.dataset.component = "https://shop.test/static/generated/Vendor_Mod/components/Panel.js";

        createIslandDeps().prefetch(element);
        await settle();

        expect(vueLoads).toBe(1);
        expect(load).toHaveBeenCalledTimes(1);
        expect(element.dataset.mageIslandMounted).toBeUndefined();
    });

    it("mounts an island on demand, once, whatever its declared strategy", async () => {
        const { mountIslandNow } = await import("../../view/frontend/web/js/island-runtime.ts");
        const { default: islandComponents } = await import("mage-obsidian/runtime/islandComponents.ts");
        const load = vi.fn(async () => ({ default: { render: () => null } }));
        islandComponents["Vendor_Mod/components/Panel"] = load;
        const element = document.createElement("div");
        element.dataset.component = "https://shop.test/static/generated/Vendor_Mod/components/Panel.js";
        element.dataset.strategy = "interaction";

        await Promise.all([mountIslandNow(element), mountIslandNow(element)]);
        await mountIslandNow(element);

        expect(load).toHaveBeenCalledTimes(1);
        expect(element.dataset.mageIslandReady).toBe("1");
    });

    it("rejects when the component cannot be loaded and lets a later call try again", async () => {
        const { mountIslandNow } = await import("../../view/frontend/web/js/island-runtime.ts");
        const { default: islandComponents } = await import("mage-obsidian/runtime/islandComponents.ts");
        let attempts = 0;
        islandComponents["Vendor_Mod/components/Flaky"] = async () => {
            attempts += 1;
            if (attempts === 1) {
                throw new Error("network");
            }
            return { default: { render: () => null } };
        };
        const element = document.createElement("div");
        element.dataset.component = "https://shop.test/static/generated/Vendor_Mod/components/Flaky.js";

        await expect(mountIslandNow(element)).rejects.toThrow("network");
        await mountIslandNow(element);

        expect(attempts).toBe(2);
        expect(element.dataset.mageIslandReady).toBe("1");
    });

    it("rejects for a component the build never produced", async () => {
        const { mountIslandNow } = await import("../../view/frontend/web/js/island-runtime.ts");
        const element = document.createElement("div");
        element.dataset.component = "https://shop.test/static/generated/Vendor_Mod/components/Nope.js";

        await expect(mountIslandNow(element)).rejects.toThrow(/did not mount/);
    });

    it("prefetches by element through the exported helper", async () => {
        const { prefetchIsland } = await import("../../view/frontend/web/js/island-runtime.ts");
        const { default: islandComponents } = await import("mage-obsidian/runtime/islandComponents.ts");
        const load = vi.fn(async () => ({ default: { render: () => null } }));
        islandComponents["Vendor_Mod/components/Prefetched"] = load;
        const element = document.createElement("div");
        element.dataset.component = "https://shop.test/static/generated/Vendor_Mod/components/Prefetched.js";

        prefetchIsland(element);
        await settle();

        expect(load).toHaveBeenCalledTimes(1);
        expect(element.dataset.mageIslandMounted).toBeUndefined();
    });
});
