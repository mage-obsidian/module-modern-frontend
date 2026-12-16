// This file is part of the MageObsidian - ModernFrontend project.
//
// SPDX-FileCopyrightText: 2024 Jeanmarcos Juarez
// SPDX-License-Identifier: MIT
import { ref } from 'vue';
import { defineStore } from 'pinia';
import { selectSection, type SectionData, type SectionMap } from 'mage-obsidian/runtime/sectionStoreCore.ts';
import { ensureSharedPinia } from 'MageObsidian_ModernFrontend::js/store';
import {
    createSectionData,
    registerRequestDecorator,
    clearRequestDecorators,
    type RequestDecorator,
    type SectionDataApi,
    type SectionStoreConfig,
} from 'MageObsidian_ModernFrontend::js/section-data';

export { registerRequestDecorator, clearRequestDecorators };
export type { RequestDecorator, SectionStoreConfig };

export function createSectionStore(
    config: SectionStoreConfig,
    resolveData: () => SectionDataApi = () => createSectionData(config),
) {
    ensureSharedPinia();

    return defineStore(config.id, () => {
        const data = resolveData();
        const sections = ref<SectionMap>(data.sections());
        data.subscribe((next) => {
            sections.value = next;
        });

        function section(name: string): SectionData | null {
            return selectSection(sections.value, name);
        }

        function isStale(sectionName?: string): boolean {
            void sections.value;
            return data.isStale(sectionName);
        }

        return {
            sections,
            section,
            isStale,
            sync: () => data.sync(),
            reload: (names?: string[], options?: { force?: boolean }) => data.reload(names, options),
            patch: (name: string, partial: SectionData) => data.patch(name, partial),
            snapshot: (names?: string[]) => data.snapshot(names),
            restore: (previous: SectionMap) => data.restore(previous),
        };
    });
}

export default createSectionStore;
