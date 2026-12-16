// This file is part of the MageObsidian - ModernFrontend project.
//
// SPDX-FileCopyrightText: 2024 Jeanmarcos Juarez
// SPDX-License-Identifier: MIT
import type { ComputedRef } from 'vue';
import { createActivityTracker, matchActivity } from 'mage-obsidian/runtime/activity.ts';
import events from 'MageObsidian_ModernFrontend::js/events';
import { createDependency, derive } from 'MageObsidian_ModernFrontend::js/derived';

const GLOBAL_KEY = '__MAGE_OBSIDIAN_ACTIVITY__';

export type ActivityListener = (scope: string, pending: number) => void;

export interface ActivityApi {
    pending(scope: string): number;
    isBusy(scope: string): boolean;
    busy(scope: string): ComputedRef<boolean>;
    subscribe(listener: ActivityListener): () => void;
}

declare global {
    interface Window {
        [GLOBAL_KEY]?: ActivityApi;
    }
}

function create(): ActivityApi {
    let counts: Record<string, number> = {};
    const dependency = createDependency();
    const listeners = new Set<ActivityListener>();

    const tracker = createActivityTracker({
        onChange(scope, pending) {
            counts = { ...counts, [scope]: pending };
            dependency.trigger();
            for (const listener of Array.from(listeners)) {
                try {
                    listener(scope, pending);
                } catch (error) {
                    console.error('[MageObsidian] An activity subscriber failed.', error);
                }
            }
        },
        onStuck(scope) {
            console.warn(
                `[MageObsidian] "${scope}" dispatched a _before with no matching _after or ` +
                    '_failed; releasing its loading state.',
            );
        },
    });

    events.onDispatch({
        start(event) {
            const match = matchActivity(event);
            if (match?.phase === 'begin') {
                match.scopes.forEach((scope) => tracker.begin(scope));
            }
        },
        end(event, data) {
            const match = matchActivity(event);
            if (!match) {
                return;
            }
            const cancelled = (data as { cancelled?: boolean }).cancelled === true;
            if (match.phase === 'end' || cancelled) {
                match.scopes.forEach((scope) => tracker.end(scope));
            }
        },
    });

    const pending = (scope: string): number => {
        dependency.track();
        return counts[scope] ?? 0;
    };

    return {
        pending,
        isBusy: (scope: string) => pending(scope) > 0,
        busy: (scope: string) => derive(() => pending(scope) > 0),
        subscribe(listener: ActivityListener) {
            listeners.add(listener);
            return () => {
                listeners.delete(listener);
            };
        },
    };
}

const activity: ActivityApi = (window[GLOBAL_KEY] ??= create());

export function useActivity(): ActivityApi {
    return activity;
}

export default useActivity;
