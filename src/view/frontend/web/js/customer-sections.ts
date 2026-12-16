// This file is part of the MageObsidian - ModernFrontend project.
//
// SPDX-FileCopyrightText: 2026 Jeanmarcos Juarez
// SPDX-License-Identifier: MIT
import { readSectionRuntimeConfig } from 'mage-obsidian/runtime/sectionStoreCore.ts';
import {
    createSectionData,
    type SectionDataApi,
    type SectionStoreConfig,
} from 'MageObsidian_ModernFrontend::js/section-data';

const GLOBAL_KEY = '__MAGE_OBSIDIAN_CUSTOMER_SECTIONS__';

interface CustomerSectionsScope {
    [GLOBAL_KEY]?: SectionDataApi;
}

export function customerSectionsConfig(): SectionStoreConfig {
    const runtime = readSectionRuntimeConfig();

    return {
        id: 'mageObsidianCustomerData',
        endpoint: 'customer/section/load/',
        storageKey: 'mage-cache-storage',
        versionKey: 'mage-cache-storage-section-version',
        versionCookie: 'private_content_version',
        sessionCookie: 'mage-cache-sessid',
        lifetimeSeconds: runtime.lifetimeSeconds,
        expirableSections: runtime.expirableSections,
        sessionLifetimeSeconds: runtime.sessionLifetimeSeconds,
        sessionSections: runtime.sessionSections,
        requiredSections: runtime.requiredSections,
    };
}

export function customerSections(): SectionDataApi {
    const scope = globalThis as unknown as CustomerSectionsScope;
    scope[GLOBAL_KEY] ??= createSectionData(customerSectionsConfig());

    return scope[GLOBAL_KEY];
}

export type { SectionDataApi };

export default customerSections;
