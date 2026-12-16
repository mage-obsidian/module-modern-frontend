// This file is part of the MageObsidian - ModernFrontend project.
//
// SPDX-FileCopyrightText: 2026 Jeanmarcos Juarez
// SPDX-License-Identifier: MIT
// @vitest-environment happy-dom
import { describe, it, expect, beforeEach, afterEach, vi } from "vitest";
import { createApp, defineComponent, h, nextTick } from "vue";
import obsidianI18n, {
    i18n,
    useTranslate,
    _resetI18nStore,
} from "../../view/frontend/web/js/i18n.ts";

describe("reactive i18n store and Vue binding", () => {
    let originalFetch;

    beforeEach(() => {
        window.happyDOM.setURL("https://shop.test/");
        document.head.innerHTML = "";
        document.body.innerHTML = "";
        delete window.__MAGE_OBSIDIAN_I18N__;
        _resetI18nStore();
        originalFetch = globalThis.fetch;
    });

    afterEach(() => {
        _resetI18nStore();
        globalThis.fetch = originalFetch;
        vi.restoreAllMocks();
    });

    it("shares one reactive i18n.ready store across Vue islands and updates rendered output once hydrated", async () => {
        let resolvePrimary;
        let resolveFallback;

        window.__MAGE_OBSIDIAN_I18N__ = {
            locale: "es_CL",
            dictionaryUrl: "/static/es_CL/js-translation.json",
            fallbackLocales: ["es_ES"],
            fallbackDictionaryUrls: ["/static/es_ES/js-translation.json"],
        };

        globalThis.fetch = vi.fn((url) => {
            if (url === "/static/es_CL/js-translation.json") {
                return new Promise((resolve) => {
                    resolvePrimary = () =>
                        resolve({
                            ok: true,
                            json: async () => ({ "Add to Cart": "Agregar al carro" }),
                        });
                });
            }
            return new Promise((resolve) => {
                resolveFallback = () =>
                    resolve({
                        ok: true,
                        json: async () => ({
                            "Add to Cart": "Añadir al carrito",
                            "Order Summary": "Resumen del pedido",
                        }),
                    });
            });
        });

        const host = document.createElement("div");
        document.body.appendChild(host);

        const Island = defineComponent({
            setup() {
                const { t, ready, locale } = useTranslate();
                return () =>
                    h("div", { "data-ready": String(i18n.ready), "data-ref": String(ready.value), "data-locale": locale }, [
                        h("span", { class: "add" }, t("Add to Cart")),
                        h("span", { class: "summary" }, i18n.$t("Order Summary")),
                    ]);
            },
        });

        const app = createApp(Island);
        app.use(obsidianI18n);
        app.mount(host);

        expect(i18n.ready).toBe(false);
        expect(host.querySelector("[data-ready]")?.getAttribute("data-ready")).toBe("false");
        expect(host.querySelector(".add")?.textContent).toBe("Add to Cart");
        expect(host.querySelector(".summary")?.textContent).toBe("Order Summary");

        resolveFallback();
        resolvePrimary();
        await i18n.whenReady();
        await nextTick();

        expect(i18n.ready).toBe(true);
        expect(host.querySelector("[data-ready]")?.getAttribute("data-ready")).toBe("true");
        expect(host.querySelector("[data-ref]")?.getAttribute("data-ref")).toBe("true");
        expect(host.querySelector("[data-locale]")?.getAttribute("data-locale")).toBe("es_CL");
        expect(host.querySelector(".add")?.textContent).toBe("Agregar al carro");
        expect(host.querySelector(".summary")?.textContent).toBe("Resumen del pedido");

        app.unmount();
    });
});
