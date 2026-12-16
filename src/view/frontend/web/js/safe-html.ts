// This file is part of the MageObsidian - ModernFrontend project.
//
// SPDX-FileCopyrightText: 2026 Jeanmarcos Juarez
// SPDX-License-Identifier: MIT
import type { App, DirectiveBinding, ObjectDirective } from "vue";

export type AttributeRule = (value: string, context: LinkContext) => string | null;

export interface LinkContext {
    base: string;
    origin: string;
    crossOrigin: boolean;
}

export interface SafeHtmlProfileExtension {
    allowedTags?: Iterable<string>;
    globalAttributes?: Iterable<string>;
    allowedClasses?: Iterable<string>;
    sharedAttributes?: Record<string, AttributeRule>;
    tagAttributes?: Record<string, Record<string, AttributeRule>>;
}

export interface SanitizeHtmlOptions {
    profile?: string;
}

interface CompiledSafeHtmlPolicy {
    allowedTags: Set<string>;
    globalAttributes: Set<string>;
    sharedAttributes: Record<string, AttributeRule>;
    tagAttributes: Record<string, Record<string, AttributeRule>>;
}

const HTML_NAMESPACE = "http://www.w3.org/1999/xhtml";

export const SAFE_HTML_DIRECTIVE = "html-safe";

const DEFAULT_PROFILE_NAME = "default";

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

const FORBIDDEN_PROFILE_TAGS = new Set([...DROPPED_WITH_CONTENT, "svg", "base", "form"]);

const URL_ATTRIBUTES = new Set([
    "href",
    "src",
    "cite",
    "action",
    "formaction",
    "xlink:href",
    "poster",
    "background",
]);

const GLOBAL_ATTRIBUTES = new Set([
    "title",
    "aria-label",
    "aria-live",
    "aria-hidden",
    "aria-atomic",
    "aria-current",
    "aria-sort",
    "aria-describedby",
    "aria-labelledby",
    "hidden",
    "role",
    "lang",
    "dir",
]);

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

const TABLE_HEADER_SCOPES = new Set(["row", "col", "rowgroup", "colgroup"]);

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

const createClassAllowlistRule =
    (allowedSet: ReadonlySet<string>): AttributeRule =>
    (value) => {
        const classes = new Set(value.split(/\s+/).filter((token) => allowedSet.has(token)));
        return classes.size > 0 ? Array.from(classes).join(" ") : null;
    };

const asPlatformClasses: AttributeRule = createClassAllowlistRule(PLATFORM_CLASSES);

const asEnum =
    (allowedValues: ReadonlySet<string>): AttributeRule =>
    (value) => {
        const normalized = value.trim().toLowerCase();
        return allowedValues.has(normalized) ? normalized : null;
    };

const asLinkTarget: AttributeRule = asEnum(LINK_TARGETS);

const asTableHeaderScope: AttributeRule = asEnum(TABLE_HEADER_SCOPES);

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

export const safeHtmlRules = {
    asAuthored,
    asFlag,
    asInteger,
    asIntegerWithin,
    asDecimal,
    asUrl,
    asEnum,
} as const;

const SHARED_ATTRIBUTES: Record<string, AttributeRule> = {
    class: asPlatformClasses,
    "data-label": asAuthored,
    "data-price-amount": asDecimal,
    "data-price-type": asAuthored,
};

const TAG_ATTRIBUTES: Record<string, Record<string, AttributeRule>> = {
    a: { href: asUrl, target: asLinkTarget, rel: asAuthored },
    blockquote: { cite: asUrl },
    q: { cite: asUrl },
    li: { value: asInteger },
    ol: { start: asInteger, reversed: asFlag },
    td: { colspan: asIntegerWithin(1, 1000), rowspan: asIntegerWithin(1, 65534) },
    th: {
        colspan: asIntegerWithin(1, 1000),
        rowspan: asIntegerWithin(1, 65534),
        scope: asTableHeaderScope,
        headers: asAuthored,
    },
    colgroup: { span: asIntegerWithin(1, 1000) },
    col: { span: asIntegerWithin(1, 1000) },
};

const DEFAULT_POLICY: CompiledSafeHtmlPolicy = {
    allowedTags: ALLOWED_TAGS,
    globalAttributes: GLOBAL_ATTRIBUTES,
    sharedAttributes: SHARED_ATTRIBUTES,
    tagAttributes: TAG_ATTRIBUTES,
};

const registeredProfiles = new Map<string, CompiledSafeHtmlPolicy>();

function isSafeAttributeName(name: string): boolean {
    if (name === "" || name.startsWith("on") || name === "srcdoc" || name === "style") {
        return false;
    }
    return !Object.prototype.hasOwnProperty.call(Object.prototype, name);
}

function wrapAttributeRule(name: string, rule: AttributeRule): AttributeRule {
    if (!URL_ATTRIBUTES.has(name)) {
        return rule;
    }
    return (value, context) => {
        const safeUrl = asUrl(value, context);
        if (safeUrl === null) {
            return null;
        }
        return rule(safeUrl, context);
    };
}

function compileProfilePolicy(extension: SafeHtmlProfileExtension): CompiledSafeHtmlPolicy {
    const allowedTags = new Set(ALLOWED_TAGS);
    for (const rawTag of extension.allowedTags ?? []) {
        const tag = rawTag.trim().toLowerCase();
        if (tag !== "" && !FORBIDDEN_PROFILE_TAGS.has(tag)) {
            allowedTags.add(tag);
        }
    }

    const globalAttributes = new Set(GLOBAL_ATTRIBUTES);
    for (const rawAttr of extension.globalAttributes ?? []) {
        const attr = rawAttr.trim().toLowerCase();
        if (isSafeAttributeName(attr) && !URL_ATTRIBUTES.has(attr)) {
            globalAttributes.add(attr);
        }
    }

    const allowedClasses = new Set(PLATFORM_CLASSES);
    let hasCustomClasses = false;
    for (const rawClass of extension.allowedClasses ?? []) {
        const token = rawClass.trim();
        if (token !== "") {
            allowedClasses.add(token);
            hasCustomClasses = true;
        }
    }

    const sharedAttributes: Record<string, AttributeRule> = {
        ...SHARED_ATTRIBUTES,
        ...(hasCustomClasses ? { class: createClassAllowlistRule(allowedClasses) } : {}),
    };
    for (const [rawName, rule] of Object.entries(extension.sharedAttributes ?? {})) {
        const attr = rawName.trim().toLowerCase();
        if (isSafeAttributeName(attr) && typeof rule === "function") {
            sharedAttributes[attr] = wrapAttributeRule(attr, rule);
        }
    }

    const tagAttributes: Record<string, Record<string, AttributeRule>> = {};
    for (const [tag, rules] of Object.entries(TAG_ATTRIBUTES)) {
        tagAttributes[tag] = { ...rules };
    }
    for (const [rawTag, rules] of Object.entries(extension.tagAttributes ?? {})) {
        const tag = rawTag.trim().toLowerCase();
        if (tag === "" || FORBIDDEN_PROFILE_TAGS.has(tag) || !rules) {
            continue;
        }
        const merged = { ...(tagAttributes[tag] ?? {}) };
        for (const [rawAttr, rule] of Object.entries(rules)) {
            const attr = rawAttr.trim().toLowerCase();
            if (isSafeAttributeName(attr) && typeof rule === "function") {
                merged[attr] = wrapAttributeRule(attr, rule);
            }
        }
        tagAttributes[tag] = merged;
    }

    return {
        allowedTags,
        globalAttributes,
        sharedAttributes,
        tagAttributes,
    };
}

export function registerSafeHtmlProfile(
    name: string,
    extension: SafeHtmlProfileExtension,
): () => void {
    const normalized = typeof name === "string" ? name.trim() : "";
    if (normalized === "" || normalized === DEFAULT_PROFILE_NAME) {
        throw new Error(`Safe HTML profile name "${name}" is reserved or empty.`);
    }
    registeredProfiles.set(normalized, compileProfilePolicy(extension));
    return () => {
        registeredProfiles.delete(normalized);
    };
}

export function unregisterSafeHtmlProfile(name: string): boolean {
    return registeredProfiles.delete(name.trim());
}

export function hasSafeHtmlProfile(name: string): boolean {
    const normalized = name.trim();
    return normalized === DEFAULT_PROFILE_NAME || registeredProfiles.has(normalized);
}

export function resetSafeHtmlProfiles(): void {
    registeredProfiles.clear();
}

function resolvePolicy(options?: SanitizeHtmlOptions | string): CompiledSafeHtmlPolicy {
    const profileName = typeof options === "string" ? options.trim() : options?.profile?.trim();
    if (!profileName || profileName === DEFAULT_PROFILE_NAME) {
        return DEFAULT_POLICY;
    }
    return registeredProfiles.get(profileName) ?? DEFAULT_POLICY;
}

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

function copyAttributes(
    source: Element,
    target: Element,
    base: string,
    origin: string,
    policy: CompiledSafeHtmlPolicy,
): void {
    const rules = policy.tagAttributes[target.localName] ?? {};
    const context: LinkContext = { base, origin, crossOrigin: false };
    for (const attribute of Array.from(source.attributes)) {
        const name = attribute.name.toLowerCase();
        if (name.startsWith("on")) {
            continue;
        }
        if (policy.globalAttributes.has(name)) {
            target.setAttribute(name, attribute.value);
            continue;
        }
        const rule = ruleFor(policy.sharedAttributes, name) ?? ruleFor(rules, name);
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
    policy: CompiledSafeHtmlPolicy,
): void {
    for (const child of Array.from(source.childNodes)) {
        if (child.nodeType === Node.TEXT_NODE) {
            target.appendChild(document.createTextNode((child as Text).data));
        } else if (child.nodeType === Node.ELEMENT_NODE) {
            copyElement(child as Element, target, document, base, origin, policy);
        }
    }
}

function copyElement(
    source: Element,
    target: Node,
    document: Document,
    base: string,
    origin: string,
    policy: CompiledSafeHtmlPolicy,
): void {
    const name = source.localName;
    if (source.namespaceURI !== HTML_NAMESPACE || DROPPED_WITH_CONTENT.has(name)) {
        return;
    }
    if (!policy.allowedTags.has(name)) {
        copyChildren(source, target, document, base, origin, policy);
        return;
    }
    const element = document.createElement(name);
    copyAttributes(source, element, base, origin, policy);
    copyChildren(source, element, document, base, origin, policy);
    target.appendChild(element);
}

function originOf(base: string): string {
    return resolve(base, base)?.origin ?? "null";
}

export function sanitizeHtml(
    value: unknown,
    document: Document = globalThis.document,
    options?: SanitizeHtmlOptions | string,
): DocumentFragment {
    const fragment = document.createDocumentFragment();
    if (value === null || value === undefined) {
        return fragment;
    }
    const policy = resolvePolicy(options);
    const parsed = new DOMParser().parseFromString(String(value), "text/html");
    const base = document.baseURI;
    copyChildren(parsed.body, fragment, document, base, originOf(base), policy);
    return fragment;
}

const activeProfiles = new WeakMap<HTMLElement, string | undefined>();

function paint(element: HTMLElement, value: unknown, profile?: string): void {
    activeProfiles.set(element, profile);
    element.replaceChildren(sanitizeHtml(value, element.ownerDocument, profile));
}

export const vHtmlSafe: ObjectDirective<HTMLElement, unknown> = {
    mounted(element, binding: DirectiveBinding<unknown>) {
        paint(element, binding.value, binding.arg);
    },
    updated(element, binding: DirectiveBinding<unknown>) {
        if (binding.value !== binding.oldValue || activeProfiles.get(element) !== binding.arg) {
            paint(element, binding.value, binding.arg);
        }
    },
};

export default {
    install(app: App): void {
        app.directive(SAFE_HTML_DIRECTIVE, vHtmlSafe);
    },
};
