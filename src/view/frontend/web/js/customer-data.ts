// This file is part of the MageObsidian - ModernFrontend project.
//
// SPDX-FileCopyrightText: 2024 Jeanmarcos Juarez
// SPDX-License-Identifier: MIT
/**
 * `useCustomerData` — the Magento binding of the generic section store.
 *
 * It mirrors Magento's private content (the `customer-data` sections: cart,
 * customer, wishlist, …) into a reactive Pinia store shared across islands. All
 * the mechanism lives in the domain-agnostic `createSectionStore` factory; this
 * file only supplies the Magento specifics: the `/customer/section/load/`
 * endpoint, the `private_content_version` cookie and the `mage-cache-storage`
 * keys. The name "customer data" belongs here — to the Magento integration —
 * not to the generic store.
 *
 * Read-mostly by design: Magento's native `customer-data.js`, when present,
 * remains the owner of the canonical store and the section-load endpoint, so
 * this never breaks Full Page Cache. In this stack (no native customer-data),
 * the binding owns persistence itself — the factory handles that transparently.
 *
 * Opt-in: importing this module loads Pinia and activates the shared instance;
 * components that never import it pay nothing. Requires `pinia` in the theme's
 * `exposeNpmPackages` (the build fails loudly otherwise).
 */
import {
    createSectionStore,
    registerRequestDecorator,
    clearRequestDecorators,
    type RequestDecorator,
} from 'MageObsidian_ModernFrontend::js/section-store';
import { customerSections, customerSectionsConfig } from 'MageObsidian_ModernFrontend::js/customer-sections';

export { registerRequestDecorator, clearRequestDecorators, type RequestDecorator };

export const useCustomerData = createSectionStore(customerSectionsConfig(), customerSections);

export default useCustomerData;
