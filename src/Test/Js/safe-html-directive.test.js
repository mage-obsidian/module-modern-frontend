// This file is part of the MageObsidian - ModernFrontend project.
//
// SPDX-FileCopyrightText: 2026 Jeanmarcos Juarez
// SPDX-License-Identifier: MIT
// @vitest-environment happy-dom
import { describe, it, expect, beforeEach, vi } from "vitest";
import safeHtml, { SAFE_HTML_DIRECTIVE, vHtmlSafe } from "../../view/frontend/web/js/safe-html.ts";

const host = () => document.createElement("div");

const mount = (element, value) => vHtmlSafe.mounted(element, { value, oldValue: undefined });

const update = (element, value, oldValue) => vHtmlSafe.updated(element, { value, oldValue });

beforeEach(() => {
    window.happyDOM.setURL("https://shop.test/");
});

describe("vHtmlSafe", () => {
    it("paints the sanitized value when the element mounts", () => {
        const element = host();

        mount(element, '<b onclick="x()">bold</b><script>alert(1)</script>');

        expect(element.innerHTML).toBe("<b>bold</b>");
    });

    it("replaces whatever the element held before", () => {
        const element = host();
        element.append(document.createTextNode("stale"));

        mount(element, "<em>fresh</em>");

        expect(element.innerHTML).toBe("<em>fresh</em>");
    });

    it("repaints when the value changes", () => {
        const element = host();
        mount(element, '<span class="price">$10.00</span>');

        update(element, '<span class="price">$12.00</span>', '<span class="price">$10.00</span>');

        expect(element.innerHTML).toBe('<span class="price">$12.00</span>');
    });

    it("keeps the same nodes when the value repeats", () => {
        const element = host();
        mount(element, "<b>same</b>");
        const painted = element.firstChild;

        update(element, "<b>same</b>", "<b>same</b>");

        expect(element.firstChild).toBe(painted);
    });

    it.each([null, undefined])("empties the element for %s", (value) => {
        const element = host();
        mount(element, "<b>before</b>");

        update(element, value, "<b>before</b>");

        expect(element.childNodes).toHaveLength(0);
    });

    it("paints a number as its text", () => {
        const element = host();

        mount(element, 1250);

        expect(element.textContent).toBe("1250");
    });

    it("never assigns innerHTML", () => {
        const setter = vi.spyOn(Element.prototype, "innerHTML", "set");
        const element = host();

        mount(element, "<p>a</p>");
        update(element, "<p>b</p>", "<p>a</p>");

        expect(setter).not.toHaveBeenCalled();
        setter.mockRestore();
    });
});

describe("safe-html plugin", () => {
    it("registers the directive under the name templates use as v-html-safe", () => {
        const app = { directive: vi.fn() };

        safeHtml.install(app);

        expect(SAFE_HTML_DIRECTIVE).toBe("html-safe");
        expect(app.directive).toHaveBeenCalledWith("html-safe", vHtmlSafe);
    });
});
