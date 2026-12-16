// This file is part of the MageObsidian - ModernFrontend project.
//
// SPDX-FileCopyrightText: 2026 Jeanmarcos Juarez
// SPDX-License-Identifier: MIT
import type { App } from 'vue';
import {
    componentKey,
    hydrateIsland,
    sectionHasItems,
    type IslandAnnouncement,
    type IslandElement,
    type hydrateAll,
} from 'mage-obsidian/runtime/islands.ts';
import islandComponents from 'mage-obsidian/runtime/islandComponents.ts';
import {
    bindIslandInteraction,
    settleInteraction,
    type InteractionTrigger,
} from 'mage-obsidian/runtime/islandInteraction.ts';
import { LifecycleEvent, type IslandEvent } from 'mage-obsidian/runtime/lifecycleEvents.ts';
import { MutationPhase } from 'mage-obsidian/runtime/mutationEvent.ts';
import events from 'MageObsidian_ModernFrontend::js/events';

type IslandDiscoverDeps = Parameters<typeof hydrateAll>[1];

export interface IslandRuntime {
    createApp(component: unknown, props: Record<string, unknown>, hydrate: boolean): App;
    configureApp(app: App): void;
}

const ISLAND_EVENT: Record<MutationPhase, LifecycleEvent> = {
    [MutationPhase.Before]: LifecycleEvent.IslandMountBefore,
    [MutationPhase.After]: LifecycleEvent.IslandMountAfter,
    [MutationPhase.Failed]: LifecycleEvent.IslandMountFailed,
};

let runtimePromise: Promise<IslandRuntime> | null = null;

export function loadIslandRuntime(): Promise<IslandRuntime> {
    runtimePromise ??= Promise.all([
        import('vue'),
        import('MageObsidian_ModernFrontend::js/i18n'),
        import('MageObsidian_ModernFrontend::js/safe-html'),
        import('MageObsidian_ModernFrontend::js/section-reactivity'),
    ]).then(([{ createApp, createSSRApp }, { default: obsidianI18n }, { default: safeHtml }]) => ({
        createApp: (component, props, hydrate) =>
            (hydrate ? createSSRApp : createApp)(
                component as Parameters<typeof createApp>[0],
                props,
            ),
        configureApp: (app) => {
            app.use(obsidianI18n);
            app.use(safeHtml);
            const sharedPinia = window.__MAGE_OBSIDIAN_PINIA__;
            if (sharedPinia) {
                app.use(sharedPinia);
            }
        },
    }));
    runtimePromise.catch(() => {
        runtimePromise = null;
    });

    return runtimePromise;
}

export function normalizeSpecifierKey(specifier: string): string {
    return specifier.replace(/(?:\.min)?\.js$/, '');
}

export function announceIsland(phase: MutationPhase, detail: IslandAnnouncement): void {
    void events.dispatch(ISLAND_EVENT[phase], {
        component: detail.component,
        strategy: detail.strategy,
        element: detail.element,
        durationMs: detail.durationMs,
        error: detail.error,
    } satisfies IslandEvent);
}

export function observeOnce(element: HTMLElement, onVisible: () => void): void {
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

function whenIdle(run: () => void): void {
    const idle = (globalThis as { requestIdleCallback?: (cb: () => void) => number }).requestIdleCallback;
    if (typeof idle === 'function') {
        idle(run);
        return;
    }
    setTimeout(run, 1);
}

function watchSection(name: string, onContent: (hasItems: boolean) => void): () => void {
    let stopped = false;
    let unwatch: (() => void) | null = null;
    void import('MageObsidian_ModernFrontend::js/customer-sections').then(({ customerSections }) => {
        if (stopped) {
            return;
        }
        unwatch = customerSections().watchSections([name], (selection) => {
            onContent(sectionHasItems(selection[name]));
        });
    });

    return () => {
        stopped = true;
        unwatch?.();
    };
}

export function createIslandDeps(
    overrides: Partial<IslandDiscoverDeps> = {},
): IslandDiscoverDeps {
    let runtime: IslandRuntime | null = null;
    const resolveComponent = (name: string) =>
        islandComponents[normalizeSpecifierKey(name)] ?? islandComponents[name];

    return {
        resolveComponent,
        runtime: async () => {
            runtime = await loadIslandRuntime();
        },
        prefetch: (element: IslandElement) => {
            void loadIslandRuntime();
            const name = componentKey(element.dataset.component ?? '');
            const load = name === null ? undefined : resolveComponent(name);
            void load?.();
        },
        createApp: (component, props, hydrate) => {
            if (runtime === null) {
                throw new Error('The island runtime was not loaded before mounting.');
            }
            return runtime.createApp(component, props, hydrate);
        },
        configureApp: (app) => runtime?.configureApp(app as unknown as App),
        clearContainer: (element) => {
            (element as unknown as HTMLElement).innerHTML = '';
        },
        announce: announceIsland,
        observe: (element, onVisible) => observeOnce(element as unknown as HTMLElement, onVisible),
        whenIdle,
        watchSection,
        interact: (element, handlers) => {
            bindIslandInteraction(element as unknown as HTMLElement, handlers);
        },
        afterMount: (element, trigger) => {
            settleInteraction(element as unknown as HTMLElement, trigger as InteractionTrigger | undefined);
        },
        ...overrides,
    };
}

const explicitMounts = new WeakMap<object, Promise<void>>();

export function mountIslandNow(
    element: HTMLElement,
    overrides: Partial<IslandDiscoverDeps> = {},
): Promise<void> {
    const existing = explicitMounts.get(element);
    if (existing) {
        return existing;
    }
    const mounting = hydrateIsland(element, createIslandDeps(overrides)).then(() => {
        if (element.dataset.mageIslandReady !== '1') {
            throw new Error(`The island "${element.dataset.component ?? ''}" did not mount.`);
        }
    });
    explicitMounts.set(element, mounting);
    mounting.catch(() => {
        explicitMounts.delete(element);
        delete element.dataset.mageIslandMounted;
    });

    return mounting;
}

export function activateInteractionIsland(
    element: HTMLElement,
    trigger: unknown,
    overrides: Partial<IslandDiscoverDeps> = {},
): Promise<void> {
    return hydrateIsland(element, createIslandDeps(overrides)).then(
        (app) => {
            if (app !== undefined) {
                settleInteraction(element, trigger as InteractionTrigger | undefined);
            }
        },
        () => undefined,
    );
}

export function prefetchIsland(element: HTMLElement): void {
    createIslandDeps().prefetch?.(element as unknown as IslandElement);
}
