// This file is part of the MageObsidian - ModernFrontend project.
//
// SPDX-FileCopyrightText: 2024 Jeanmarcos Juarez
// SPDX-License-Identifier: MIT
import { describe, it, expect } from "vitest";
import { readFileSync } from "node:fs";
import { fileURLToPath } from "node:url";
import { takeSectionPrefetch } from "mage-obsidian/runtime/sectionStoreCore.ts";

const SOURCE = readFileSync(
    fileURLToPath(new URL("../../view/frontend/runtime/section-prefetch.head.js", import.meta.url)),
    "utf8",
);

const URL_CHECKOUT = "/customer/section/load/?sections=obsidian-checkout&force_new_section_timestamp=true";
const PAYLOAD = { "obsidian-checkout": { quote: { subtotal: "$38.00" } } };

const BLOCK = 'script[type="application/json"][data-mage-obsidian-config="section-prefetch-config"]';
const SITE_BLOCK = "#mage-obsidian-site-config";

function documentWith(text, { cookie = "private_content_version=v1", siteConfig } = {}) {
    const siteNode = siteConfig === undefined ? null : { textContent: JSON.stringify(siteConfig) };
    return {
        cookie,
        getElementById: (id) => (id === "mage-obsidian-site-config" ? siteNode : null),
        querySelector: (selector) => {
            if (selector === BLOCK && text !== undefined) {
                return { textContent: text };
            }
            if (selector === SITE_BLOCK) {
                return siteNode;
            }
            return null;
        },
    };
}

function run({
    config,
    text = config === undefined ? undefined : JSON.stringify(config),
    cookie = "private_content_version=v1",
    siteConfig,
    decorators,
    response = { ok: true, json: async () => PAYLOAD },
} = {}) {
    const calls = [];
    const scope = {
        document: documentWith(text, { cookie, siteConfig }),
        ...(decorators ? { __MAGE_OBSIDIAN_REQUEST_DECORATORS__: decorators } : {}),
        fetch: (url, options) => {
            calls.push({ url, options });

            return response instanceof Error ? Promise.reject(response) : Promise.resolve(response);
        },
    };
    new Function("window", SOURCE)(scope);

    return { scope, calls };
}

describe("section-prefetch.head.js", () => {
    it("puts the section request in flight before any module loads", () => {
        const { calls } = run({
            config: { url: URL_CHECKOUT, sections: ["obsidian-checkout"] },
        });

        expect(calls).toHaveLength(1);
        expect(calls[0].url).toBe(URL_CHECKOUT);
        expect(calls[0].options.credentials).toBe("same-origin");
        expect(calls[0].options.headers["X-Requested-With"]).toBe("XMLHttpRequest");
    });

    it("hands the parsed payload to the section store", async () => {
        const { scope } = run({ config: { url: URL_CHECKOUT, sections: ["obsidian-checkout"] } });

        await expect(takeSectionPrefetch(["obsidian-checkout"], scope)).resolves.toEqual(PAYLOAD);
    });

    it("resolves to null on an error response so the store falls back to the network", async () => {
        const { scope } = run({
            config: { url: URL_CHECKOUT, sections: ["obsidian-checkout"] },
            response: { ok: false, json: async () => PAYLOAD },
        });

        await expect(takeSectionPrefetch(["obsidian-checkout"], scope)).resolves.toBeNull();
    });

    it("swallows a rejected request instead of leaving an unhandled rejection", async () => {
        const { scope } = run({
            config: { url: URL_CHECKOUT, sections: ["obsidian-checkout"] },
            response: new Error("offline"),
        });

        await expect(takeSectionPrefetch(["obsidian-checkout"], scope)).resolves.toBeNull();
    });

    it("does nothing without a config, without sections or without a url", () => {
        expect(run({ config: undefined }).calls).toHaveLength(0);
        expect(run({ config: { url: URL_CHECKOUT, sections: [] } }).calls).toHaveLength(0);
        expect(run({ config: { sections: ["obsidian-checkout"] } }).calls).toHaveLength(0);
        expect(run({ config: { url: "", sections: ["obsidian-checkout"] } }).calls).toHaveLength(0);
    });

    it("leaves no global behind when it does not run", () => {
        const { scope } = run({ config: { url: URL_CHECKOUT, sections: [] } });

        expect(scope.__MAGE_OBSIDIAN_SECTION_PREFETCH__).toBeUndefined();
    });

    it("does not throw where fetch is unavailable", () => {
        const scope = { document: documentWith(JSON.stringify({ url: URL_CHECKOUT, sections: ["a"] })) };

        expect(() => new Function("window", SOURCE)(scope)).not.toThrow();
        expect(scope.__MAGE_OBSIDIAN_SECTION_PREFETCH__).toBeUndefined();
    });

    it("reads its config from the data block, not from a global", () => {
        const calls = [];
        const scope = {
            document: documentWith(undefined),
            __MAGE_OBSIDIAN_SECTION_PREFETCH_CONFIG__: { url: URL_CHECKOUT, sections: ["a"] },
            fetch: (url) => {
                calls.push(url);

                return Promise.resolve({ ok: true, json: async () => PAYLOAD });
            },
        };
        new Function("window", SOURCE)(scope);

        expect(calls).toEqual([]);
    });

    it("does nothing with a data block that is not JSON", () => {
        const { calls, scope } = run({ text: "{url:" });

        expect(calls).toEqual([]);
        expect(scope.__MAGE_OBSIDIAN_SECTION_PREFETCH__).toBeUndefined();
    });

    it("skips prefetch when private_content_version cookie is absent and requiredSections is empty", () => {
        const { calls, scope } = run({
            config: { url: URL_CHECKOUT, sections: ["cart"] },
            cookie: "form_key=abc",
        });

        expect(calls).toEqual([]);
        expect(scope.__MAGE_OBSIDIAN_SECTION_PREFETCH__).toBeUndefined();
    });

    it("fetches only requiredSections when private_content_version cookie is absent", async () => {
        const { calls, scope } = run({
            config: {
                url: "/customer/section/load/?sections=cart,obsidian-checkout&force_new_section_timestamp=true",
                sections: ["cart", "obsidian-checkout"],
                requiredSections: ["obsidian-checkout"],
            },
            cookie: "",
        });

        expect(calls).toHaveLength(1);
        expect(calls[0].url).toBe(URL_CHECKOUT);
        await expect(takeSectionPrefetch(["obsidian-checkout"], scope)).resolves.toEqual(PAYLOAD);
    });

    it("resolves relative or root paths against store baseUrl and runs request decorators", () => {
        const { calls } = run({
            config: { url: URL_CHECKOUT, sections: ["obsidian-checkout"] },
            siteConfig: { baseUrl: "/es/" },
            decorators: [
                (init) => ({
                    ...init,
                    headers: { "X-Store-Code": "es" },
                }),
            ],
        });

        expect(calls).toHaveLength(1);
        expect(calls[0].url).toBe(
            "/es/customer/section/load/?sections=obsidian-checkout&force_new_section_timestamp=true",
        );
        expect(calls[0].options.headers["X-Requested-With"]).toBe("XMLHttpRequest");
        expect(calls[0].options.headers["X-Store-Code"]).toBe("es");
    });
});
