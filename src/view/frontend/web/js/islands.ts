// This file is part of the MageObsidian - ModernFrontend project.
//
// SPDX-FileCopyrightText: 2024 Jeanmarcos Juarez
// SPDX-License-Identifier: MIT
/**
 * Page-level island bootstrap. Loaded once per page (see Block\IslandsRuntime),
 * it discovers the markers emitted by `renderVueComponent` and mounts each as a
 * Vue island.
 *
 * Vue and the i18n plugin are imported lazily, by the first island that actually
 * mounts (see `island-runtime.ts`), so pages whose islands never mount pay
 * nothing — not even the Vue runtime.
 * The reusable discovery/hydration logic lives in the engine
 * (`mage-obsidian/runtime/islands.ts`); here we provide the concrete browser
 * side effects: component resolution against the map the build generated, app
 * creation, plugin wiring, and viewport observation for the default "visible"
 * (lazy) strategy.
 *
 * A marker carrying the component's initial state is adopted with `createSSRApp`;
 * one whose contents are a placeholder is cleared and mounted with `createApp`.
 * `createSSRApp` would also fall back to a full mount on an empty container, but
 * warns each time it does, which buries the warnings that matter.
 */
import { componentKey, hydrateAll, IslandStrategy, resolveStrategy } from 'mage-obsidian/runtime/islands.ts';
import { bindIslandInteraction } from 'mage-obsidian/runtime/islandInteraction.ts';
import { createFragmentStyleAdopter } from 'mage-obsidian/runtime/fragmentStyleAdopter.ts';
import { diffHydration, formatMismatch } from 'mage-obsidian/runtime/hydrationDiff.ts';
import { publishPageConfigs } from 'mage-obsidian/runtime/pageConfig.ts';
import { announcePageReady, bindPageLifecycle } from 'MageObsidian_ModernFrontend::js/lifecycle';

// Values the server cannot predict (a generated id, a locale-formatted number)
// are exempted with Vue's own attribute, so they are cut from both sides rather
// than reported every page load.
const ALLOWED_MISMATCH = '[data-allow-mismatch]';

// Defined by the Vite config. Not `import.meta.env.DEV`: `vite build` always runs
// in production mode, so that one is false even on a developer-mode storefront.
declare const __MAGE_OBSIDIAN_DEV__: boolean;

function isDevRuntime(): boolean {
    if (typeof __MAGE_OBSIDIAN_DEV__ === 'boolean') {
        return __MAGE_OBSIDIAN_DEV__;
    }
    return Boolean((import.meta as { env?: { DEV?: boolean } }).env?.DEV);
}

function islandName(marker: HTMLElement): string {
    const source = marker.dataset.component ?? '(unknown)';
    const path = componentKey(source);
    if (!path) {
        return source;
    }
    const [vendor, ...rest] = path.split('/');
    return `${vendor}::${rest.filter((part) => part !== 'components').join('/')}`;
}

interface IslandSnapshot {
    /** Only for a hydration target: the markup Vue is expected to adopt as-is. */
    markup: string | null;
    height: number;
}

function comparableMarkup(element: HTMLElement): string {
    const clone = element.cloneNode(true) as HTMLElement;
    clone.querySelectorAll(ALLOWED_MISMATCH).forEach((node) => node.remove());
    return clone.innerHTML;
}

function takeSnapshot(element: HTMLElement): IslandSnapshot {
    return {
        markup: element.dataset.hydrate ? comparableMarkup(element) : null,
        height: element.offsetHeight,
    };
}

// Two distinct failures, reported apart because they have different fixes: a
// hydration that did not match (the template drifted from the component) and an
// island that resized after the page painted (the shift this all exists to
// prevent). Size is the honest test — an empty container that occupies no space,
// like a drawer or a toast host, moves nothing and is not a defect.
function inspect(element: HTMLElement, snapshot: unknown): void {
    const before = snapshot as IslandSnapshot;

    if (before.markup !== null) {
        const mismatch = diffHydration(before.markup, comparableMarkup(element));
        if (mismatch) {
            console.error(formatMismatch(mismatch, islandName(element)), element);
        }
    }

    const height = element.offsetHeight;
    if (element.dataset.strategy === 'eager' && height !== before.height) {
        console.warn(
            `[MageObsidian] Island "${islandName(element)}" resized on mount ` +
                `(${before.height}px → ${height}px), shifting everything below it. Render its ` +
                'initial state server-side and hydrate: https://mage-obsidian.jeanmarcos.dev/guides/vue/islands/',
            element,
        );
    }
}

async function start(): Promise<void> {
    createFragmentStyleAdopter(document).adoptFromRoot(document);
    publishPageConfigs();
    bindPageLifecycle();

    const markers = document.querySelectorAll<HTMLElement>('[data-mage-island]');
    announcePageReady(markers.length);
    if (markers.length === 0) {
        return;
    }

    const devMode = isDevRuntime();
    const overrides = {
        dev: devMode,
        snapshot: devMode ? takeSnapshot : undefined,
        onMounted: devMode ? inspect : undefined,
    };
    const loadRuntime = () => import('MageObsidian_ModernFrontend::js/island-runtime');

    const immediate: HTMLElement[] = [];
    for (const marker of markers) {
        if (resolveStrategy(marker.dataset.strategy) !== IslandStrategy.Interaction) {
            immediate.push(marker);
            continue;
        }
        bindIslandInteraction(marker, {
            prefetch: () => void loadRuntime().then(({ prefetchIsland }) => prefetchIsland(marker)),
            activate: (trigger) =>
                void loadRuntime().then(({ activateInteractionIsland }) =>
                    activateInteractionIsland(marker, trigger, overrides),
                ),
        });
    }

    if (immediate.length > 0) {
        const { createIslandDeps } = await loadRuntime();
        hydrateAll(immediate, createIslandDeps(overrides));
    }
}

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', start);
} else {
    void start();
}
