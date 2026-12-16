// This file is part of the MageObsidian - ModernFrontend project.
//
// SPDX-FileCopyrightText: 2026 Jeanmarcos Juarez
// SPDX-License-Identifier: MIT
import type { App } from 'vue';
import {
    hydrateAll,
    type IslandAnnouncement,
    type IslandElement,
} from 'mage-obsidian/runtime/islands.ts';
import islandComponents from 'mage-obsidian/runtime/islandComponents.ts';
import { LifecycleEvent, type IslandEvent } from 'mage-obsidian/runtime/lifecycleEvents.ts';
import { MutationPhase } from 'mage-obsidian/runtime/mutationEvent.ts';
import events from 'MageObsidian_ModernFrontend::js/events';

export const DATA_MAGE_OBSIDIAN_STYLE = 'data-mage-obsidian-style';

const ISLAND_SELECTOR = '[data-mage-island]';
const MOUNTED_SENTINEL_ATTR = 'data-mo-mounted';
const URL_BEARING_ATTRS = new Set([
    'href',
    'src',
    'action',
    'formaction',
    'xlink:href',
    'poster',
    'background',
]);
const UNSAFE_SCHEME_PATTERN = /^(?:javascript|vbscript|data:text\/html):/i;

type IslandDiscoverDeps = Parameters<typeof hydrateAll>[1];

interface ConstructableStyleSheet {
    replaceSync(text: string): void;
}

type StyleSheetConstructor = new () => ConstructableStyleSheet;

interface AdoptableDocument {
    adoptedStyleSheets?: ConstructableStyleSheet[];
    defaultView?: { CSSStyleSheet?: StyleSheetConstructor } | null;
    head?: { appendChild(node: unknown): unknown } | null;
    documentElement?: { appendChild(node: unknown): unknown } | null;
    createElement?(tagName: string): {
        setAttribute(name: string, value: string): void;
        appendChild(node: unknown): unknown;
        textContent: string | null;
    };
    createTextNode?(data: string): unknown;
}

export interface FragmentStyleCarrier {
    getAttribute(name: string): string | null;
    removeAttribute?(name: string): void;
    tagName?: string;
    remove?(): void;
}

export interface FragmentStyleRoot {
    querySelectorAll?(selector: string): Iterable<FragmentStyleCarrier>;
}

export interface FragmentStyleAdopter {
    adoptCss(css: string, attributes?: Record<string, string>): boolean;
    adoptFromRoot(root: FragmentStyleRoot | null | undefined): number;
    hasAdopted(css: string): boolean;
}

export interface SwapRegionOptions {
    styleAdopter?: FragmentStyleAdopter;
    mount?: (region: ParentNode) => Promise<void> | void;
}

const adoptedPerDocument = new WeakMap<object, Set<string>>();
const claimedIslands = new WeakSet<object>();

const ISLAND_EVENT: Record<MutationPhase, LifecycleEvent> = {
    [MutationPhase.Before]: LifecycleEvent.IslandMountBefore,
    [MutationPhase.After]: LifecycleEvent.IslandMountAfter,
    [MutationPhase.Failed]: LifecycleEvent.IslandMountFailed,
};

function hashStyleContent(css: string): string {
    let hash = 0x811c9dc5;
    for (let index = 0; index < css.length; index++) {
        hash ^= css.charCodeAt(index);
        hash = Math.imul(hash, 0x01000193);
    }
    return (hash >>> 0).toString(16).padStart(8, '0');
}

function getAdoptedSet(targetDoc: object): Set<string> {
    let set = adoptedPerDocument.get(targetDoc);
    if (!set) {
        set = new Set<string>();
        adoptedPerDocument.set(targetDoc, set);
    }
    return set;
}

function resolveStyleSheetCtor(doc: AdoptableDocument): StyleSheetConstructor | undefined {
    const viewCtor = doc.defaultView?.CSSStyleSheet;
    if (typeof viewCtor === 'function') {
        return viewCtor;
    }
    const globalCtor = (globalThis as unknown as { CSSStyleSheet?: StyleSheetConstructor })
        .CSSStyleSheet;
    return typeof globalCtor === 'function' ? globalCtor : undefined;
}

function applyViaCssom(doc: AdoptableDocument, css: string): boolean {
    const SheetCtor = resolveStyleSheetCtor(doc);
    if (!SheetCtor || !('adoptedStyleSheets' in doc) || !Array.isArray(doc.adoptedStyleSheets)) {
        return false;
    }
    try {
        const sheet = new SheetCtor();
        if (typeof sheet.replaceSync !== 'function') {
            return false;
        }
        sheet.replaceSync(css);
        doc.adoptedStyleSheets = [...doc.adoptedStyleSheets, sheet];
        return true;
    } catch {
        return false;
    }
}

function applyViaFallbackStyleElement(
    doc: AdoptableDocument,
    css: string,
    hash: string,
    attributes: Record<string, string>,
): boolean {
    const host = doc.head ?? doc.documentElement;
    if (!host || typeof doc.createElement !== 'function') {
        return false;
    }
    const styleEl = doc.createElement('style');
    for (const [key, value] of Object.entries(attributes)) {
        if (!key.toLowerCase().startsWith('on')) {
            styleEl.setAttribute(key, value);
        }
    }
    styleEl.setAttribute('data-mo-adopted-hash', hash);
    if (typeof doc.createTextNode === 'function') {
        styleEl.appendChild(doc.createTextNode(css));
    } else {
        styleEl.textContent = css;
    }
    host.appendChild(styleEl);
    return true;
}

export function createFragmentStyleAdopter(
    targetDocument: Document | undefined = typeof document !== 'undefined' ? document : undefined,
): FragmentStyleAdopter {
    const doc = targetDocument as unknown as AdoptableDocument | undefined;
    const localHashes = new Set<string>();
    const hashes = doc && typeof doc === 'object' ? getAdoptedSet(doc) : localHashes;

    function adoptCss(css: string, attributes: Record<string, string> = {}): boolean {
        const normalized = typeof css === 'string' ? css.trim() : '';
        if (normalized === '' || !doc) {
            return false;
        }
        const key = `${hashStyleContent(normalized)}:${normalized.length}`;
        if (hashes.has(key)) {
            return false;
        }
        const applied =
            applyViaCssom(doc, normalized) ||
            applyViaFallbackStyleElement(doc, normalized, key, attributes);
        if (applied) {
            hashes.add(key);
        }
        return applied;
    }

    function hasAdopted(css: string): boolean {
        const normalized = typeof css === 'string' ? css.trim() : '';
        if (normalized === '') {
            return false;
        }
        return hashes.has(`${hashStyleContent(normalized)}:${normalized.length}`);
    }

    function adoptFromRoot(root: FragmentStyleRoot | null | undefined): number {
        if (!root) {
            return 0;
        }
        const carriers: FragmentStyleCarrier[] = [];
        const maybeSelf = root as unknown as Partial<FragmentStyleCarrier>;
        if (typeof maybeSelf.getAttribute === 'function') {
            const own = maybeSelf.getAttribute(DATA_MAGE_OBSIDIAN_STYLE);
            if (own !== null) {
                carriers.push(maybeSelf as FragmentStyleCarrier);
            }
        }
        if (typeof root.querySelectorAll === 'function') {
            for (const item of root.querySelectorAll(`[${DATA_MAGE_OBSIDIAN_STYLE}]`)) {
                carriers.push(item);
            }
        }
        let count = 0;
        for (const carrier of carriers) {
            const payload = carrier.getAttribute(DATA_MAGE_OBSIDIAN_STYLE);
            if (payload !== null && adoptCss(payload)) {
                count += 1;
            }
            if (
                carrier.tagName?.toUpperCase() === 'TEMPLATE' &&
                typeof carrier.remove === 'function'
            ) {
                carrier.remove();
            } else {
                carrier.removeAttribute?.(DATA_MAGE_OBSIDIAN_STYLE);
            }
        }
        return count;
    }

    return { adoptCss, adoptFromRoot, hasAdopted };
}

function stripControlAndSpace(raw: string): string {
    let out = '';
    for (let i = 0; i < raw.length; i++) {
        if (raw.charCodeAt(i) > 0x20) {
            out += raw[i];
        }
    }
    return out;
}

function isUnsafeExecutableUrl(value: string): boolean {
    return UNSAFE_SCHEME_PATTERN.test(stripControlAndSpace(value));
}

function sanitizeFragmentRoot(root: ParentNode): void {
    for (const script of Array.from(root.querySelectorAll('script'))) {
        script.remove();
    }

    const elements: Element[] = [];
    if ('attributes' in root && (root as unknown as Element).nodeType === 1) {
        elements.push(root as unknown as Element);
    }
    for (const el of Array.from(root.querySelectorAll('*'))) {
        elements.push(el);
    }

    for (const el of elements) {
        for (const attr of Array.from(el.attributes)) {
            const lower = attr.name.toLowerCase();
            if (lower.startsWith('on')) {
                el.removeAttribute(attr.name);
                continue;
            }
            if (URL_BEARING_ATTRS.has(lower) && isUnsafeExecutableUrl(attr.value)) {
                el.removeAttribute(attr.name);
            }
        }
        if (el.tagName.toUpperCase() === 'TEMPLATE') {
            const tpl = el as HTMLTemplateElement;
            if (tpl.content) {
                sanitizeFragmentRoot(tpl.content);
            }
        }
    }
}

function collectUnmountedIslands(region: ParentNode): (Element & IslandElement)[] {
    const candidates: Element[] = [];
    if ('hasAttribute' in region && (region as unknown as Element).nodeType === 1) {
        const asEl = region as unknown as Element;
        if (asEl.hasAttribute('data-mage-island')) {
            candidates.push(asEl);
        }
    }
    if (typeof region.querySelectorAll === 'function') {
        for (const found of Array.from(region.querySelectorAll(ISLAND_SELECTOR))) {
            candidates.push(found);
        }
    }

    const fresh: (Element & IslandElement)[] = [];
    for (const candidate of candidates) {
        const island = candidate as unknown as Element & IslandElement;
        if (
            claimedIslands.has(candidate) ||
            candidate.hasAttribute(MOUNTED_SENTINEL_ATTR) ||
            island.dataset?.mageIslandMounted === '1'
        ) {
            continue;
        }
        claimedIslands.add(candidate);
        candidate.setAttribute(MOUNTED_SENTINEL_ATTR, '1');
        fresh.push(island);
    }
    return fresh;
}

function observeOnce(element: HTMLElement, onVisible: () => void): void {
    if (typeof IntersectionObserver !== 'function') {
        onVisible();
        return;
    }
    const observer = new IntersectionObserver((entries) => {
        for (const entry of entries) {
            if (entry.isIntersecting) {
                observer.unobserve(entry.target);
                onVisible();
            }
        }
    });
    observer.observe(element);
}

function announce(phase: MutationPhase, detail: IslandAnnouncement): void {
    void events.dispatch(ISLAND_EVENT[phase], {
        component: detail.component,
        strategy: detail.strategy,
        element: detail.element,
        durationMs: detail.durationMs,
        error: detail.error,
    } satisfies IslandEvent);
}

let cachedDepsPromise: Promise<IslandDiscoverDeps> | null = null;

function loadBrowserIslandDeps(): Promise<IslandDiscoverDeps> {
    if (!cachedDepsPromise) {
        cachedDepsPromise = Promise.all([
            import('vue'),
            import('MageObsidian_ModernFrontend::js/i18n'),
            import('MageObsidian_ModernFrontend::js/safe-html'),
        ]).then(([{ createApp, createSSRApp }, { default: obsidianI18n }, { default: safeHtml }]) => ({
            resolveComponent: (name: string) => islandComponents[name],
            createApp: (component: unknown, props: Record<string, unknown>, hydrate: boolean) =>
                (hydrate ? createSSRApp : createApp)(
                    component as Parameters<typeof createApp>[0],
                    props,
                ),
            clearContainer: (element) => {
                (element as unknown as HTMLElement).innerHTML = '';
            },
            announce,
            configureApp: (app) => {
                const vueApp = app as unknown as App;
                vueApp.use(obsidianI18n);
                vueApp.use(safeHtml);
                const sharedPinia =
                    typeof window !== 'undefined' ? window.__MAGE_OBSIDIAN_PINIA__ : undefined;
                if (sharedPinia) {
                    vueApp.use(sharedPinia);
                }
            },
            observe: (element, onVisible) => observeOnce(element as unknown as HTMLElement, onVisible),
        }));
    }
    return cachedDepsPromise;
}

export function adoptFragmentStyles(root: ParentNode = document): number {
    const doc =
        (root as Node).ownerDocument ??
        (typeof (root as Document).createElement === 'function'
            ? (root as Document)
            : typeof document !== 'undefined'
              ? document
              : undefined);
    return createFragmentStyleAdopter(doc).adoptFromRoot(root);
}

export async function mountIslands(region: ParentNode = document): Promise<void> {
    adoptFragmentStyles(region);
    const markers = collectUnmountedIslands(region);
    if (markers.length === 0) {
        return;
    }
    const resolvedDeps = await loadBrowserIslandDeps();
    hydrateAll(markers, resolvedDeps);
}

export async function swapRegion(
    target: Element,
    source: string | DocumentFragment | Node,
    options: SwapRegionOptions = {},
): Promise<void> {
    const ownerDoc = target.ownerDocument ?? document;
    const adopter = options.styleAdopter ?? createFragmentStyleAdopter(ownerDoc);

    let prepared: DocumentFragment;
    if (typeof source === 'string') {
        const inertDoc = ownerDoc.implementation.createHTMLDocument('');
        const template = inertDoc.createElement('template');
        template.innerHTML = source;
        sanitizeFragmentRoot(template.content);
        adopter.adoptFromRoot(template.content);
        prepared = ownerDoc.importNode(template.content, true);
    } else {
        const container = ownerDoc.createDocumentFragment();
        if (source.nodeType === 11) {
            container.appendChild(source.cloneNode(true));
        } else {
            container.appendChild(ownerDoc.importNode(source, true));
        }
        sanitizeFragmentRoot(container);
        adopter.adoptFromRoot(container);
        prepared = container;
    }

    target.replaceChildren(prepared);
    const runMount = options.mount ?? mountIslands;
    await runMount(target);
}

if (typeof document !== 'undefined') {
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', () => {
            adoptFragmentStyles(document);
        });
    } else {
        adoptFragmentStyles(document);
    }
}
