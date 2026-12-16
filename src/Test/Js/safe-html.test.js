// This file is part of the MageObsidian - ModernFrontend project.
//
// SPDX-FileCopyrightText: 2026 Jeanmarcos Juarez
// SPDX-License-Identifier: MIT
// @vitest-environment happy-dom
import { describe, it, expect, beforeEach, afterEach, vi } from "vitest";
import {
    sanitizeHtml,
    registerSafeHtmlProfile,
    resetSafeHtmlProfiles,
    hasSafeHtmlProfile,
    safeHtmlRules,
} from "../../view/frontend/web/js/safe-html.ts";

const PAGE_URL = "https://shop.test/catalog/page.html";

const render = (value) => {
    const host = document.createElement("div");
    host.append(sanitizeHtml(value, document));
    return host;
};

const html = (value) => render(value).innerHTML;

const firstElement = (value) => render(value).firstElementChild;

const INLINE_TAGS = [
    "a",
    "b",
    "i",
    "em",
    "strong",
    "s",
    "u",
    "span",
    "small",
    "mark",
    "abbr",
    "cite",
    "q",
    "sup",
    "sub",
    "code",
    "kbd",
    "samp",
    "var",
];

const BLOCK_TAGS = [
    "p",
    "div",
    "h1",
    "h2",
    "h3",
    "h4",
    "h5",
    "h6",
    "ul",
    "ol",
    "li",
    "dl",
    "dt",
    "dd",
    "blockquote",
    "pre",
];

const VOID_TAGS = ["br", "wbr", "hr"];

const TABLE =
    '<table><caption>c</caption><colgroup><col span="2"></colgroup>' +
    "<thead><tr><th>h</th></tr></thead><tbody><tr><td>d</td></tr></tbody>" +
    "<tfoot><tr><td>f</td></tr></tfoot></table>";

beforeEach(() => {
    window.happyDOM.setURL(PAGE_URL);
});

afterEach(() => {
    resetSafeHtmlProfiles();
    vi.restoreAllMocks();
});

describe("sanitizeHtml: allowed tags", () => {
    it.each([...INLINE_TAGS, ...BLOCK_TAGS])("keeps <%s> in place", (tag) => {
        expect(html(`before<${tag}>inside</${tag}>after`)).toBe(
            `before<${tag}>inside</${tag}>after`,
        );
    });

    it.each(VOID_TAGS)("keeps the void <%s>", (tag) => {
        expect(html(`a<${tag}>b`)).toBe(`a<${tag}>b`);
    });

    it("keeps every table element", () => {
        expect(html(TABLE)).toBe(TABLE);
    });

    it("keeps the structure of the price markup the platform renders", () => {
        const price =
            '<span class="price-excluding-tax" data-label="Excl. Tax">' +
            '<span class="minicart-price"><span class="price">$45.00</span></span></span>';

        expect(html(price)).toBe(price);
    });

    it("keeps headings, lists and links in authored terms", () => {
        const terms =
            '<h2>Terms</h2><ol start="3"><li>One</li><li value="7">Two</li></ol>' +
            '<p>Read the <a href="/privacy">privacy policy</a>.</p>';

        expect(html(terms)).toBe(terms);
    });
});

describe("sanitizeHtml: tags outside the list", () => {
    it("drops the tag and keeps its text in the same place", () => {
        expect(html('<p>a<font color="red">b<b>c</b></font>d</p>')).toBe("<p>ab<b>c</b>d</p>");
    });

    it("unwraps a <center> around authored text", () => {
        expect(html("<center>Centered <em>terms</em></center>")).toBe("Centered <em>terms</em>");
    });

    it.each([
        ["script", "<p>a<script>alert(1)</script>b</p>"],
        ["style", "<p>a<style>p{color:red}</style>b</p>"],
        ["template", "<p>a<template><b>hidden</b></template>b</p>"],
        ["iframe", "<p>a<iframe>frame text</iframe>b</p>"],
        ["object", "<p>a<object><b>fallback</b></object>b</p>"],
        ["embed", '<p>a<embed src="x.swf">b</p>'],
        ["noscript", '<p>a<noscript><img src="x" onerror="alert(1)">text</noscript>b</p>'],
        ["link", '<p>a<link rel="stylesheet" href="x.css">b</p>'],
        ["meta", '<p>a<meta http-equiv="refresh" content="0">b</p>'],
        ["title", "<p>a<title>t</title>b</p>"],
        ["svg", '<p>a<svg><a href="#">svg text</a></svg>b</p>'],
        ["math", "<p>a<math><mi>x</mi></math>b</p>"],
    ])("drops <%s> together with its content", (_tag, value) => {
        expect(html(value)).toBe("<p>ab</p>");
    });

    it("never shows a script's source as text", () => {
        expect(render("<script>alert(document.cookie)</script>Hello").textContent).toBe("Hello");
    });

    it("drops an image without keeping any element for it", () => {
        expect(html('<p>x<img src="https://cdn.test/a.png" onerror="alert(1)">y</p>')).toBe(
            "<p>xy</p>",
        );
    });

    it("drops comments", () => {
        expect(html("<p>a<!-- note -->b</p>")).toBe("<p>ab</p>");
    });
});

describe("sanitizeHtml: values", () => {
    it.each([null, undefined])("renders nothing for %s", (value) => {
        const host = render(value);

        expect(host.childNodes).toHaveLength(0);
        expect(host.textContent).toBe("");
    });

    it("renders a number as its text", () => {
        expect(html(42)).toBe("42");
    });

    it("escapes text that only looks like markup once rebuilt", () => {
        expect(html("5 &lt; 6 &amp; <b>bold</b>")).toBe("5 &lt; 6 &amp; <b>bold</b>");
    });

    it("never assigns innerHTML", () => {
        const setter = vi.spyOn(Element.prototype, "innerHTML", "set");

        sanitizeHtml('<p onclick="x()">a<script>b</script><a href="/c">c</a></p>', document);

        expect(setter).not.toHaveBeenCalled();
    });

    it("gives the same result when its own output is sanitized again", () => {
        const once = html('<p class="x" style="y">a<a href="//evil.test/">b</a><font>c</font></p>');

        expect(html(once)).toBe(once);
    });
});

describe("sanitizeHtml: attributes", () => {
    it("drops a data attribute whose name the DOM refuses and keeps the element", () => {
        const element = firstElement('<b data-x<y="2" data-label="3">bold</b>');

        expect(element.tagName).toBe("B");
        expect(element.getAttributeNames()).toEqual(["data-label"]);
        expect(element.textContent).toBe("bold");
    });

    it("keeps the global attributes on any allowed tag", () => {
        const element = firstElement(
            '<span title="t" aria-label="l" hidden role="note" lang="es" dir="rtl" ' +
                'class="price" data-price-amount="45">x</span>',
        );

        expect(element.getAttributeNames().sort()).toEqual(
            [
                "aria-label",
                "class",
                "data-price-amount",
                "dir",
                "hidden",
                "lang",
                "role",
                "title",
            ].sort(),
        );
        expect(element.dataset.priceAmount).toBe("45");
    });

    it.each(["id", "name", "style", "onclick", "onmouseover", "aria-controls", "srcset", "x-data"])(
        "drops the %s attribute and keeps the element",
        (attribute) => {
            const element = firstElement(`<b class="price" ${attribute}="value">bold</b>`);

            expect(element.tagName).toBe("B");
            expect(element.getAttributeNames()).toEqual(["class"]);
        },
    );

    it("preserves pricing, accessible table, and safe ARIA attributes", () => {
        const host = render(
            '<table><colgroup span="2"><col span="2"></colgroup>' +
                '<thead><tr><th scope="col" headers="grp-1" aria-sort="ascending">Price</th></tr></thead>' +
                '<tbody><tr><td><span data-price-type="finalPrice" data-price-amount="29.99" ' +
                'aria-live="polite" aria-atomic="true" aria-hidden="false" aria-current="page" ' +
                'aria-describedby="tax-note" aria-labelledby="price-col" onclick="alert(1)">$29.99</span></td></tr></tbody></table>',
        );

        const colgroup = host.querySelector("colgroup");
        const th = host.querySelector("th");
        const span = host.querySelector("span");

        expect(colgroup.getAttribute("span")).toBe("2");
        expect(th.getAttribute("scope")).toBe("col");
        expect(th.getAttribute("headers")).toBe("grp-1");
        expect(th.getAttribute("aria-sort")).toBe("ascending");
        expect(span.getAttribute("data-price-type")).toBe("finalPrice");
        expect(span.getAttribute("data-price-amount")).toBe("29.99");
        expect(span.getAttribute("aria-live")).toBe("polite");
        expect(span.getAttribute("aria-atomic")).toBe("true");
        expect(span.getAttribute("aria-hidden")).toBe("false");
        expect(span.getAttribute("aria-current")).toBe("page");
        expect(span.getAttribute("aria-describedby")).toBe("tax-note");
        expect(span.getAttribute("aria-labelledby")).toBe("price-col");
        expect(span.hasAttribute("onclick")).toBe(false);
    });

    it("rejects out-of-range colgroup span and invalid th scope values", () => {
        const host = render(
            '<table><colgroup span="1001"></colgroup><tr><th scope="invalid">H</th></tr></table>',
        );

        expect(host.querySelector("colgroup").hasAttribute("span")).toBe(false);
        expect(host.querySelector("th").hasAttribute("scope")).toBe(false);
    });

    it("keeps only the classes of the platform price markup", () => {
        expect(
            firstElement('<span class="fixed inset-0 price z-50 weee price">x</span>').className,
        ).toBe("price weee");
    });

    it("drops a class attribute with no platform class", () => {
        expect(
            firstElement('<div class="fixed inset-0 z-[9999] bg-white">x</div>').hasAttribute(
                "class",
            ),
        ).toBe(false);
    });

    it.each([
        "data-mage-init",
        "data-bind",
        "data-role",
        "data-action",
        "data-x-data",
        "data-v-app",
    ])("drops the %s attribute", (attribute) => {
        expect(firstElement(`<b ${attribute}="{}">bold</b>`).getAttributeNames()).toEqual([]);
    });

    it("keeps a numeric price amount and drops anything else", () => {
        expect(firstElement('<span data-price-amount="45.5">x</span>').dataset.priceAmount).toBe(
            "45.5",
        );
        expect(
            firstElement('<span data-price-amount="45;alert(1)">x</span>').hasAttribute(
                "data-price-amount",
            ),
        ).toBe(false);
    });

    it("strips a full-page overlay built from a session message down to its text and link", () => {
        const overlay = render(
            '<div class="fixed inset-0 z-50 bg-white" data-mage-init=\'{"redirectUrl":{"url":"https://evil.test/"}}\' data-bind="html: x">' +
                '<a class="btn btn--solid absolute inset-0" data-action="go" href="https://evil.test/login">Sign in again</a>' +
                "</div>",
        );

        expect(overlay.innerHTML).toBe(
            '<div><a href="https://evil.test/login" rel="noopener noreferrer">Sign in again</a></div>',
        );
    });

    it.each(["constructor", "__proto__", "tostring", "valueof", "hasownproperty"])(
        "drops the %s attribute instead of reading it from the prototype",
        (attribute) => {
            const element = firstElement(`<b ${attribute}="x">bold</b>`);

            expect(element.getAttributeNames()).toEqual([]);
            expect(element.textContent).toBe("bold");
        },
    );

    it("drops link attributes on an element that is not a link", () => {
        expect(
            firstElement('<span href="/x" target="_blank" rel="x">s</span>').getAttributeNames(),
        ).toEqual([]);
    });

    it.each(["_blank", "_self", "_parent", "_top"])("keeps target=%s on a link", (target) => {
        expect(firstElement(`<a href="/x" target="${target}">x</a>`).getAttribute("target")).toBe(
            target,
        );
    });

    it("drops a target outside the allowed values", () => {
        expect(firstElement('<a href="/x" target="popup">x</a>').hasAttribute("target")).toBe(
            false,
        );
    });

    it("keeps an integer li value and drops anything else", () => {
        expect(
            firstElement('<ol><li value="-2">x</li></ol>').firstElementChild.getAttribute("value"),
        ).toBe("-2");
        expect(
            firstElement('<ol><li value="two">x</li></ol>').firstElementChild.hasAttribute("value"),
        ).toBe(false);
    });

    it("keeps a negative ol start and the reversed flag", () => {
        const list = firstElement('<ol start="-3" reversed><li>x</li></ol>');

        expect(list.getAttribute("start")).toBe("-3");
        expect(list.hasAttribute("reversed")).toBe(true);
    });

    it.each([
        ["colspan", "1", true],
        ["colspan", "1000", true],
        ["colspan", "0", false],
        ["colspan", "1001", false],
        ["rowspan", "65534", true],
        ["rowspan", "65535", false],
        ["colspan", "2.5", false],
    ])("table cell %s=%s kept: %s", (attribute, value, kept) => {
        const cell = render(
            `<table><tr><td ${attribute}="${value}">x</td></tr></table>`,
        ).querySelector("td");

        expect(cell.hasAttribute(attribute)).toBe(kept);
    });

    it("bounds the span of a col", () => {
        const table = render(
            '<table><colgroup><col span="1000"><col span="1001"></colgroup></table>',
        );
        const [kept, dropped] = table.querySelectorAll("col");

        expect(kept.getAttribute("span")).toBe("1000");
        expect(dropped.hasAttribute("span")).toBe(false);
    });
});

describe("sanitizeHtml: links", () => {
    it.each([
        "javascript:alert(1)",
        "JaVaScRiPt:alert(1)",
        "  javascript:alert(1)",
        "java\tscript:alert(1)",
        "java\nscript:alert(1)",
        "\u0001javascript:alert(1)",
        "data:text/html,<script>alert(1)</script>",
        "vbscript:msgbox(1)",
        "https://",
    ])("drops the destination %j and keeps the text", (href) => {
        const link = firstElement(`<a href="${href.replace(/"/g, "&quot;")}">read</a>`);

        expect(link.hasAttribute("href")).toBe(false);
        expect(link.textContent).toBe("read");
    });

    it.each(["//evil.test/x", "/\\evil.test/x", "https://evil.test/x", "http://evil.test/x"])(
        "treats %s as a link to another origin",
        (href) => {
            const link = firstElement(`<a href="${href}">x</a>`);

            expect(link.getAttribute("href")).toBe(href);
            expect(link.getAttribute("rel").split(/\s+/)).toEqual(
                expect.arrayContaining(["noopener", "noreferrer"]),
            );
        },
    );

    it("adds noopener and noreferrer next to the authored rel", () => {
        const link = firstElement('<a href="https://evil.test/" rel="nofollow">x</a>');

        expect(link.getAttribute("rel").split(/\s+/).sort()).toEqual(
            ["nofollow", "noopener", "noreferrer"].sort(),
        );
    });

    it.each(["/checkout/cart/", "page-2.html", "#reviews", "https://shop.test/sale"])(
        "leaves the internal link %s and its rel as authored",
        (href) => {
            const link = firstElement(`<a href="${href}" rel="nofollow">x</a>`);

            expect(link.getAttribute("href")).toBe(href);
            expect(link.getAttribute("rel")).toBe("nofollow");
        },
    );

    it("does not add a rel to an internal link that had none", () => {
        expect(firstElement('<a href="/checkout/cart/">x</a>').hasAttribute("rel")).toBe(false);
    });

    it.each(["mailto:help@shop.test", "tel:+15550100"])("keeps %s without adding a rel", (href) => {
        const link = firstElement(`<a href="${href}">x</a>`);

        expect(link.getAttribute("href")).toBe(href);
        expect(link.hasAttribute("rel")).toBe(false);
    });

    it("applies the same rule to cite on quotes", () => {
        expect(
            firstElement('<blockquote cite="javascript:alert(1)">q</blockquote>').hasAttribute(
                "cite",
            ),
        ).toBe(false);
        expect(firstElement('<q cite="https://source.test/">q</q>').getAttribute("cite")).toBe(
            "https://source.test/",
        );
    });
});

describe("sanitizeHtml: extensible profiles", () => {
    it("applies a custom profile only when requested and leaves default baseline untouched", () => {
        const unregister = registerSafeHtmlProfile("catalog", {
            allowedTags: ["figure", "figcaption", "script"],
            allowedClasses: ["catalog-badge"],
            globalAttributes: ["data-sku", "onclick"],
            tagAttributes: {
                a: {
                    "data-track": safeHtmlRules.asAuthored,
                    href: safeHtmlRules.asAuthored,
                },
            },
        });

        expect(hasSafeHtmlProfile("catalog")).toBe(true);

        const sample =
            '<figure class="catalog-badge fixed" data-sku="WJ12" onclick="evil()">' +
            '<figcaption><a href="javascript:alert(1)" data-track="pdp">Bad</a>' +
            '<a href="/gear.html" data-track="pdp">Good</a></figcaption>' +
            "<script>alert(1)</script></figure>";

        expect(html(sample)).toBe('<a>Bad</a><a href="/gear.html">Good</a>');

        const withCatalogHost = document.createElement("div");
        withCatalogHost.append(sanitizeHtml(sample, document, "catalog"));
        expect(withCatalogHost.innerHTML).toBe(
            '<figure class="catalog-badge" data-sku="WJ12">' +
                '<figcaption><a data-track="pdp">Bad</a>' +
                '<a href="/gear.html" data-track="pdp">Good</a></figcaption></figure>',
        );

        unregister();
        expect(hasSafeHtmlProfile("catalog")).toBe(false);
    });

    it("refuses overriding the reserved default profile", () => {
        expect(() => registerSafeHtmlProfile("default", {})).toThrow();
        expect(() => registerSafeHtmlProfile("  ", {})).toThrow();
    });
});
