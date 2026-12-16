// This file is part of the MageObsidian - ModernFrontend project.
//
// SPDX-FileCopyrightText: 2026 Jeanmarcos Juarez
// SPDX-License-Identifier: MIT
import { computed, ref } from 'vue';
import { installReactivityBridge } from 'MageObsidian_ModernFrontend::js/derived';

export function installVueReactivity(): void {
    installReactivityBridge({
        derive: (getter) => computed(getter),
        createDependency: () => {
            const revision = ref(0);
            let counter = 0;
            return {
                track: () => {
                    void revision.value;
                },
                trigger: () => {
                    counter += 1;
                    revision.value = counter;
                },
            };
        },
    });
}

installVueReactivity();
