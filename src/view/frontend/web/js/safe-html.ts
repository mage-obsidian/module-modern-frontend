// This file is part of the MageObsidian - ModernFrontend project.
//
// SPDX-FileCopyrightText: 2026 Jeanmarcos Juarez
// SPDX-License-Identifier: MIT
import type { App, ObjectDirective } from "vue";

type AttributeRule = (value: string, context: LinkContext) => string | null;

interface LinkContext {
    base: string;
    origin: string;
    crossOrigin: boolean;
}

const HTML_NAMESPACE = "http://www.w3.org/1999/xhtml";

export const SAFE_HTML_DIRECTIVE = "html-safe";

const ALLOWED_TAGS = new Set([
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
    "br",
    "code",
    "kbd",
    "samp",
    "var",
    "wbr",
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
    "hr",
    "table",
    "thead",
    "tbody",
    "tfoot",
    "tr",
    "th",
    "td",
    "caption",
    "colgroup",
    "col",
]);

const DROPPED_WITH_CONTENT = new Set([
    "script",
    "style",
    "template",
    "iframe",
    "frame",
    "frameset",
    "object",
    "embed",
    "noscript",
    "link",
    "meta",
    "title",
    "math",
]);

const GLOBAL_ATTRIBUTES = new Set(["title", "aria-label", "hidden", "role", "lang", "dir"]);

const PLATFORM_CLASSES = new Set([
    "price",
    "price-box",
    "price-container",
    "price-wrapper",
    "price-label",
    "price-final_price",
    "price-configured_price",
    "price-including-tax",
    "price-excluding-tax",
    "special-price",
    "old-price",
    "minicart-price",
    "minicart-tax-info",
    "tax",
    "weee",
]);

const LINK_TARGETS = new Set(["_blank", "_self", "_parent", "_top"]);

const SAFE_PROTOCOLS = new Set(["https:", "http:", "mailto:", "tel:"]);

const WEB_PROTOCOLS = new Set(["https:", "http:"]);

const INTEGER = /^-?\d+$/;

const DECIMAL = /^-?\d+(\.\d+)?$/;

const asAuthored: AttributeRule = (value) => value;

const asFlag: AttributeRule = () => "";

function integerOf(value: string): string | null {
    const trimmed = value.trim();
    return INTEGER.test(trimmed) ? trimmed : null;
}

const asInteger: AttributeRule = (value) => integerOf(value);

const asIntegerWithin =
    (min: number, max: number): AttributeRule =>
    (value) => {
        const integer = integerOf(value);
        return integer !== null && Number(integer) >= min && Number(integer) <= max
            ? integer
            : null;
    };

const asDecimal: AttributeRule = (value) => {
    const trimmed = value.trim();
    return DECIMAL.test(trimmed) ? trimmed : null;
};

const asPlatformClasses: AttributeRule = (value) => {
    const classes = new Set(value.split(/\s+/).filter((token) => PLATFORM_CLASSES.has(token)));
    return classes.size > 0 ? Array.from(classes).join(" ") : null;
};

const asLinkTarget: AttributeRule = (value) => {
    const target = value.trim().toLowerCase();
    return LINK_TARGETS.has(target) ? target : null;
};

function resolve(value: string, base: string): URL | null {
    try {
        return new URL(value, base);
    } catch {
        return null;
    }
}

const asUrl: AttributeRule = (value, context) => {
    const url = resolve(value, context.base);
    if (url === null || !SAFE_PROTOCOLS.has(url.protocol)) {
        return null;
    }
    if (WEB_PROTOCOLS.has(url.protocol) && url.origin !== context.origin) {
        context.crossOrigin = true;
    }
    return value;
};

const SHARED_ATTRIBUTES: Record<string, AttributeRule> = {
    class: asPlatformClasses,
    "data-label": asAuthored,
    "data-price-amount": asDecimal,
};

const TAG_ATTRIBUTES: Record<string, Record<string, AttributeRule>> = {
    a: { href: asUrl, target: asLinkTarget, rel: asAuthored },
    blockquote: { cite: asUrl },
    q: { cite: asUrl },
    li: { value: asInteger },
    ol: { start: asInteger, reversed: asFlag },
    td: { colspan: asIntegerWithin(1, 1000), rowspan: asIntegerWithin(1, 65534) },
    th: { colspan: asIntegerWithin(1, 1000), rowspan: asIntegerWithin(1, 65534) },
    col: { span: asIntegerWithin(1, 1000) },
};

function ruleFor(rules: Record<string, AttributeRule>, name: string): AttributeRule | null {
    return Object.hasOwn(rules, name) ? rules[name] : null;
}

function withIsolation(rel: string | null): string {
    const tokens = (rel ?? "").split(/\s+/).filter(Boolean);
    for (const token of ["noopener", "noreferrer"]) {
        if (!tokens.includes(token)) {
            tokens.push(token);
        }
    }
    return tokens.join(" ");
}

function copyAttributes(source: Element, target: Element, base: string, origin: string): void {
    const rules = TAG_ATTRIBUTES[target.localName] ?? {};
    const context: LinkContext = { base, origin, crossOrigin: false };
    for (const attribute of Array.from(source.attributes)) {
        const name = attribute.name.toLowerCase();
        if (GLOBAL_ATTRIBUTES.has(name)) {
            target.setAttribute(name, attribute.value);
            continue;
        }
        const rule = ruleFor(SHARED_ATTRIBUTES, name) ?? ruleFor(rules, name);
        const value = rule ? rule(attribute.value, context) : null;
        if (value !== null) {
            target.setAttribute(name, value);
        }
    }
    if (context.crossOrigin) {
        target.setAttribute("rel", withIsolation(target.getAttribute("rel")));
    }
}

function copyChildren(
    source: Node,
    target: Node,
    document: Document,
    base: string,
    origin: string,
): void {
    for (const child of Array.from(source.childNodes)) {
        if (child.nodeType === Node.TEXT_NODE) {
            target.appendChild(document.createTextNode((child as Text).data));
        } else if (child.nodeType === Node.ELEMENT_NODE) {
            copyElement(child as Element, target, document, base, origin);
        }
    }
}

function copyElement(
    source: Element,
    target: Node,
    document: Document,
    base: string,
    origin: string,
): void {
    const name = source.localName;
    if (source.namespaceURI !== HTML_NAMESPACE || DROPPED_WITH_CONTENT.has(name)) {
        return;
    }
    if (!ALLOWED_TAGS.has(name)) {
        copyChildren(source, target, document, base, origin);
        return;
    }
    const element = document.createElement(name);
    copyAttributes(source, element, base, origin);
    copyChildren(source, element, document, base, origin);
    target.appendChild(element);
}

function originOf(base: string): string {
    return resolve(base, base)?.origin ?? "null";
}

export function sanitizeHtml(
    value: unknown,
    document: Document = globalThis.document,
): DocumentFragment {
    const fragment = document.createDocumentFragment();
    if (value === null || value === undefined) {
        return fragment;
    }
    const parsed = new DOMParser().parseFromString(String(value), "text/html");
    const base = document.baseURI;
    copyChildren(parsed.body, fragment, document, base, originOf(base));
    return fragment;
}

function paint(element: HTMLElement, value: unknown): void {
    element.replaceChildren(sanitizeHtml(value, element.ownerDocument));
}

export const vHtmlSafe: ObjectDirective<HTMLElement, unknown> = {
    mounted(element, binding) {
        paint(element, binding.value);
    },
    updated(element, binding) {
        if (binding.value !== binding.oldValue) {
            paint(element, binding.value);
        }
    },
};

export default {
    install(app: App): void {
        app.directive(SAFE_HTML_DIRECTIVE, vHtmlSafe);
    },
};
