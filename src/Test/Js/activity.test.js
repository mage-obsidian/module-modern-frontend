// This file is part of the MageObsidian - ModernFrontend project.
//
// SPDX-FileCopyrightText: 2026 Jeanmarcos Juarez
// SPDX-License-Identifier: MIT
// @vitest-environment happy-dom
import { describe, it, expect, beforeEach, vi } from "vitest";
import { isRef, nextTick, watch } from "vue";
import { installReactivityBridge } from "../../view/frontend/web/js/derived.ts";
import events from "../../view/frontend/web/js/events.ts";
import { LifecycleEvent } from "mage-obsidian/runtime/lifecycleEvents.ts";

const loadActivity = async () => {
    delete window.__MAGE_OBSIDIAN_ACTIVITY__;
    vi.resetModules();
    const module = await import("../../view/frontend/web/js/activity.ts");
    return module.useActivity();
};

describe("activity without Vue", () => {
    beforeEach(() => installReactivityBridge(null));

    it("reports pending work and notifies subscribers without a reactivity bridge", async () => {
        const activity = await loadActivity();
        const seen = [];
        activity.subscribe((scope, pending) => seen.push([scope, pending]));

        await events.dispatch(LifecycleEvent.SectionReloadBefore, { names: [] });
        expect(activity.isBusy("section")).toBe(true);
        expect(activity.busy("section").value).toBe(true);
        expect(isRef(activity.busy("section"))).toBe(false);

        await events.dispatch(LifecycleEvent.SectionReloadAfter, { names: [], changed: [] });
        expect(activity.isBusy("section")).toBe(false);
        expect(seen.length).toBeGreaterThanOrEqual(2);
        expect(seen.at(-1)[1]).toBe(0);
    });

    it("stops notifying a subscriber after it unsubscribes", async () => {
        const activity = await loadActivity();
        const seen = [];
        const stop = activity.subscribe((scope) => seen.push(scope));
        stop();

        await events.dispatch(LifecycleEvent.SectionReloadBefore, { names: [] });
        await events.dispatch(LifecycleEvent.SectionReloadAfter, { names: [], changed: [] });

        expect(seen).toEqual([]);
    });
});

describe("activity with the Vue bridge", () => {
    beforeEach(async () => {
        installReactivityBridge(null);
        const { installVueReactivity } = await import("../../view/frontend/web/js/section-reactivity.ts");
        installVueReactivity();
    });

    it("exposes a computed that follows the pending count", async () => {
        const activity = await loadActivity();
        const busy = activity.busy("section");
        const seen = [];
        watch(busy, (value) => seen.push(value));

        expect(isRef(busy)).toBe(true);
        await events.dispatch(LifecycleEvent.SectionReloadBefore, { names: [] });
        await nextTick();
        await events.dispatch(LifecycleEvent.SectionReloadAfter, { names: [], changed: [] });
        await nextTick();

        expect(seen).toEqual([true, false]);
    });
});
