// This file is part of the MageObsidian - ModernFrontend project.
//
// SPDX-FileCopyrightText: 2024 Jeanmarcos Juarez
// SPDX-License-Identifier: MIT
// @vitest-environment happy-dom
import { describe, it, expect, vi, beforeEach, afterEach } from "vitest";
import { h } from "vue";

describe("storefront islands bootstrap", () => {
    beforeEach(() => {
        vi.resetModules();
        window.happyDOM.setURL("https://shop.test/");
        globalThis.IntersectionObserver = class {
            observe() {}
            unobserve() {}
        };
    });

    afterEach(() => {
        vi.restoreAllMocks();
        delete globalThis.__MAGE_OBSIDIAN_DEV__;
    });

    it("mounts .min.js islands with real Vue and logs dev console.warn on broken islands without blocking siblings", async () => {
        globalThis.__MAGE_OBSIDIAN_DEV__ = true;
        const warnSpy = vi.spyOn(console, "warn").mockImplementation(() => {});
        const logSpy = vi.spyOn(console, "log").mockImplementation(() => {});

        document.body.innerHTML = [
            '<div id="broken" data-mage-island data-component="https://shop.test/static/generated/Vendor_Mod/components/Missing.min.js" data-strategy="eager"></div>',
            '<div id="valid" data-mage-island data-component="https://shop.test/static/generated/Vendor_Mod/components/Badge.min.js" data-props="{&quot;text&quot;:&quot;Mounted OK&quot;}" data-strategy="eager"></div>',
        ].join("");

        const { default: islandComponents } = await import("mage-obsidian/runtime/islandComponents.ts");
        islandComponents["Vendor_Mod/components/Badge"] = async () => ({
            default: {
                props: ["text"],
                render() {
                    return h("span", { class: "badge" }, this.text);
                },
            },
        });

        await import("../../view/frontend/web/js/islands.ts");

        await vi.waitFor(() => {
            const validMarker = document.getElementById("valid");
            expect(validMarker.dataset.mageIslandReady).toBe("1");
            expect(validMarker.innerHTML).toBe('<span class="badge">Mounted OK</span>');
        });

        expect(warnSpy).toHaveBeenCalled();
        expect(
            warnSpy.mock.calls.some((call) => String(call[0]).includes("Vendor_Mod/components/Missing")),
        ).toBe(true);
        logSpy.mockRestore();
    });

    it("keeps the island runtime out of the page until an interaction island is touched", async () => {
        document.body.innerHTML =
            '<div id="lazy" data-mage-island data-component="https://shop.test/static/generated/Vendor_Mod/components/Badge.min.js" data-strategy="interaction"><button type="button" id="go">Go</button></div>';

        const { default: islandComponents } = await import("mage-obsidian/runtime/islandComponents.ts");
        const load = vi.fn(async () => ({
            default: {
                render() {
                    return h("span", { class: "badge" }, "Interactive");
                },
            },
        }));
        islandComponents["Vendor_Mod/components/Badge"] = load;

        await import("../../view/frontend/web/js/islands.ts");
        await new Promise((resolve) => setTimeout(resolve, 20));

        expect(load).not.toHaveBeenCalled();
        expect(document.getElementById("lazy").dataset.mageIslandMounted).toBeUndefined();

        document.getElementById("go").click();

        await vi.waitFor(() => {
            expect(document.getElementById("lazy").dataset.mageIslandReady).toBe("1");
        });
        expect(load).toHaveBeenCalled();
    });
});
