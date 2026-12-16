// This file is part of the MageObsidian - ModernFrontend project.
//
// SPDX-FileCopyrightText: 2026 Jeanmarcos Juarez
// SPDX-License-Identifier: MIT
// @vitest-environment happy-dom
import { describe, it, expect, beforeEach, afterEach, vi } from "vitest";
import { defineComponent, h } from "vue";
import islandComponents from "mage-obsidian/runtime/islandComponents.ts";
import {
    mountIslands,
    swapRegion,
    createFragmentStyleAdopter,
} from "../../view/frontend/web/js/fragments.ts";

describe("fragment lifecycle: mountIslands & swapRegion", () => {
    let mountCount = 0;

    beforeEach(() => {
        window.happyDOM.setURL("https://shop.test/catalog/");
        document.head.innerHTML = "";
        document.body.innerHTML = "";
        document.adoptedStyleSheets = [];
        mountCount = 0;
        islandComponents["Vendor_Catalog/components/Badge"] = async () => ({
            default: defineComponent({
                props: { label: { type: String, default: "" } },
                setup(props) {
                    mountCount += 1;
                    return () => h("span", { class: "mounted-badge" }, props.label);
                },
            }),
        });
    });

    afterEach(() => {
        delete islandComponents["Vendor_Catalog/components/Badge"];
        vi.restoreAllMocks();
    });

    it("mounts islands idempotently when mountIslands(region) is called repeatedly", async () => {
        const region = document.createElement("section");
        region.innerHTML =
            '<div data-mage-island data-component="/static/vite_generated/Vendor_Catalog/components/Badge.js" ' +
            'data-props=\'{"label":"New"}\' data-strategy="eager"></div>';
        document.body.appendChild(region);

        await mountIslands(region);
        await mountIslands(region);
        await mountIslands(document);
        await new Promise((resolve) => setTimeout(resolve, 15));

        expect(mountCount).toBe(1);
        expect(region.querySelector(".mounted-badge")?.textContent).toBe("New");
    });

    it("parses HTML in an inert document, strips <script> and on* handlers, adopts CSSOM styles, and mounts islands once", async () => {
        window.__FRAGMENT_XSS__ = false;
        const target = document.createElement("div");
        target.innerHTML = "<p>old content</p>";
        document.body.appendChild(target);

        const adopter = createFragmentStyleAdopter(document);
        const fragmentHtml =
            '<template data-mage-obsidian-style=".primary-nav{display:flex;gap:12px}"></template>' +
            "<script>window.__FRAGMENT_XSS__ = true;</script>" +
            '<a href="javascript:alert(1)" onclick="window.__FRAGMENT_XSS__=true" class="frag-link">Unsafe Link</a>' +
            '<div onmouseover="evil()" data-mage-island ' +
            'data-component="/static/vite_generated/Vendor_Catalog/components/Badge.js" ' +
            'data-props=\'{"label":"Swapped"}\' data-strategy="eager"></div>';

        await swapRegion(target, fragmentHtml, { styleAdopter: adopter });
        await mountIslands(target);
        await new Promise((resolve) => setTimeout(resolve, 15));

        expect(window.__FRAGMENT_XSS__).toBe(false);
        expect(target.querySelectorAll("script")).toHaveLength(0);
        expect(target.querySelectorAll("template[data-mage-obsidian-style]")).toHaveLength(0);

        const link = target.querySelector(".frag-link");
        expect(link.hasAttribute("onclick")).toBe(false);
        expect(link.hasAttribute("href")).toBe(false);

        const islandHost = target.querySelector("[data-mage-island]");
        expect(islandHost.hasAttribute("onmouseover")).toBe(false);
        expect(mountCount).toBe(1);
        expect(target.querySelector(".mounted-badge")?.textContent).toBe("Swapped");
        expect(adopter.hasAdopted(".primary-nav{display:flex;gap:12px}")).toBe(true);
    });
});
