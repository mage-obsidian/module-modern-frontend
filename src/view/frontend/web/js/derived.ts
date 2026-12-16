// This file is part of the MageObsidian - ModernFrontend project.
//
// SPDX-FileCopyrightText: 2026 Jeanmarcos Juarez
// SPDX-License-Identifier: MIT
import type { ComputedRef } from 'vue';

export interface Dependency {
    track(): void;
    trigger(): void;
}

export interface ReactivityBridge {
    derive<T>(getter: () => T): ComputedRef<T>;
    createDependency(): Dependency;
}

const GLOBAL_KEY = '__MAGE_OBSIDIAN_REACTIVITY__';

interface BridgeScope {
    [GLOBAL_KEY]?: ReactivityBridge;
}

function scope(): BridgeScope {
    return globalThis as unknown as BridgeScope;
}

export function installReactivityBridge(bridge: ReactivityBridge | null): void {
    if (bridge === null) {
        delete scope()[GLOBAL_KEY];
        return;
    }
    scope()[GLOBAL_KEY] = bridge;
}

export function createDependency(): Dependency {
    let bound: Dependency | null = null;
    const resolve = (): Dependency | null => {
        const bridge = scope()[GLOBAL_KEY];
        if (!bound && bridge) {
            bound = bridge.createDependency();
        }
        return bound;
    };
    return {
        track: () => resolve()?.track(),
        trigger: () => resolve()?.trigger(),
    };
}

export function derive<T>(getter: () => T): ComputedRef<T> {
    const bridge = scope()[GLOBAL_KEY];
    if (bridge) {
        return bridge.derive(getter);
    }
    return {
        get value(): T {
            return getter();
        },
    } as ComputedRef<T>;
}

export default derive;
