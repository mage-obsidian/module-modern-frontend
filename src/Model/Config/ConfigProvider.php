<?php
/**
 * This file is part of the MageObsidian - ModernFrontend project.
 *
 * SPDX-FileCopyrightText: 2024 Jeanmarcos Juarez
 * SPDX-License-Identifier: MIT
 */
declare(strict_types=1);

namespace MageObsidian\ModernFrontend\Model\Config;

use MageObsidian\ModernFrontend\Api\Data\ConfigInterface;
use MageObsidian\ModernFrontend\Service\Dev\ViteEnvFile;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\DeploymentConfig;
use Magento\Framework\App\State;
use Magento\Framework\View\Element\Block\ArgumentInterface;
use Magento\Store\Model\ScopeInterface;

class ConfigProvider implements ArgumentInterface
{
    public const string ROOT_PATH = 'mage_obsidian/';
    public const string HMR_ENABLED = self::ROOT_PATH . 'hmr/enabled';
    public const string HMR_DEPLOYMENT_PATH = 'system/default/' . self::HMR_ENABLED;
    public const string DEV_SERVER_PATH = self::ROOT_PATH . 'dev_server/';
    public const string DEV_SERVER_HOST = self::DEV_SERVER_PATH . 'host';
    public const string DEV_SERVER_PORT = self::DEV_SERVER_PATH . 'port';
    public const string DEV_SERVER_SECURE = self::DEV_SERVER_PATH . 'secure';
    public const string DEV_SERVER_HMR_PATH = self::DEV_SERVER_PATH . 'hmr_path';
    public const string DEV_SERVER_PUBLIC_HOST = self::DEV_SERVER_PATH . 'public_host';
    public const string DEV_SERVER_ALLOWED_HOSTS = self::DEV_SERVER_PATH . 'allowed_hosts';
    public const string SEO_PATH = self::ROOT_PATH . 'seo/';
    public const string STRUCTURED_DATA_ENABLED = self::SEO_PATH . 'structured_data_enabled';
    public const string CHECKOUT_PATH = self::ROOT_PATH . 'checkout/';
    public const string CHECKOUT_LAYOUT_MODE = self::CHECKOUT_PATH . 'layout_mode';
    public const string CHECKOUT_CACHEABLE_SHELL = self::CHECKOUT_PATH . 'cacheable_shell';
    public const string STOREFRONT_PATH = self::ROOT_PATH . 'storefront/';
    public const string STOREFRONT_OPTIMISTIC_UI = self::STOREFRONT_PATH . 'optimistic_ui';
    public const string STOREFRONT_ISLAND_PRELOAD = self::STOREFRONT_PATH . 'island_preload';
    public const string HEAD_PATH = self::ROOT_PATH . 'head/';
    public const string HEAD_INCLUDES_DEFER_SCRIPTS = self::HEAD_PATH . 'includes_defer_scripts';
    public const string HEAD_INCLUDES_DEFER_STYLES = self::HEAD_PATH . 'includes_defer_styles';
    public const string CART_SUMMARY_USE_QTY = 'checkout/cart_link/use_qty';

    /**
     * @param ScopeConfigInterface $scopeConfig
     * @param State $state
     * @param DeploymentConfig $deploymentConfig
     */
    public function __construct(
        private readonly ScopeConfigInterface $scopeConfig,
        private readonly State $state,
        private readonly DeploymentConfig $deploymentConfig
    ) {
    }

    /**
     * Whether an eager island may announce its dependency chunks with modulepreload.
     *
     * @return bool
     */
    public function isIslandPreloadEnabled(): bool
    {
        return (bool)$this->scopeConfig->getValue(self::STOREFRONT_ISLAND_PRELOAD, ScopeInterface::SCOPE_STORE);
    }

    /**
     * Get the value of HMR enabled configuration.
     *
     * @return bool
     */
    public function isHmrEnabled(): bool
    {
        $mode = $this->state->getMode();
        if ($mode === State::MODE_PRODUCTION || !$this->isHmrRequested()) {
            return false;
        }

        if ($this->isHmrPinned()) {
            return $this->isHmrPinnedOn();
        }

        return $mode === State::MODE_DEVELOPER;
    }

    public function isHmrRequested(): bool
    {
        return (bool)$this->scopeConfig->getValue(self::HMR_ENABLED, ScopeInterface::SCOPE_STORE);
    }

    public function isHmrPinned(): bool
    {
        return $this->deploymentConfig->get(self::HMR_DEPLOYMENT_PATH) !== null;
    }

    public function isHmrPinnedOn(): bool
    {
        return (bool)$this->deploymentConfig->get(self::HMR_DEPLOYMENT_PATH);
    }

    /**
     * Whether the storefront should auto-emit schema.org structured data.
     *
     * On by default; can be turned off per store (e.g. when another SEO
     * extension already emits JSON-LD, to avoid duplicate structured data).
     *
     * @return bool
     */
    public function isStructuredDataEnabled(): bool
    {
        return (bool)$this->scopeConfig->getValue(self::STRUCTURED_DATA_ENABLED, ScopeInterface::SCOPE_STORE);
    }

    /**
     * Checkout layout mode: 'stepped' (the 4-step wizard) or 'onepage' (all
     * sections on a single screen). Read at store scope so a merchant can choose
     * per store view; defaults to the stepped wizard.
     *
     * @return string
     */
    public function getCheckoutLayoutMode(): string
    {
        $mode = (string)$this->scopeConfig->getValue(self::CHECKOUT_LAYOUT_MODE, ScopeInterface::SCOPE_STORE);
        return $mode !== '' ? $mode : Source\CheckoutLayout::STEPPED;
    }

    /**
     * Whether the checkout page is served as a cacheable shell, with the quote
     * delivered through customer-data instead of inlined.
     *
     * Off by default: turning it on changes what the full-page cache stores for
     * this URL, and a mistake there shows one shopper another's cart. Merchants
     * opt in once they have verified their own payment and shipping extensions
     * against it.
     *
     * @return bool
     */
    public function isCheckoutShellCacheable(): bool
    {
        return $this->scopeConfig->isSetFlag(self::CHECKOUT_CACHEABLE_SHELL, ScopeInterface::SCOPE_STORE);
    }

    /**
     * Whether cart mutations may render their outcome before the server confirms
     * it (reverting when it refuses). On by default.
     *
     * @return bool
     */
    public function isOptimisticUiEnabled(): bool
    {
        return (bool)$this->scopeConfig->getValue(self::STOREFRONT_OPTIMISTIC_UI, ScopeInterface::SCOPE_STORE);
    }

    /**
     * Whether the cart badge counts units rather than distinct lines
     * (Magento's own `checkout/cart_link/use_qty`). The storefront needs it to
     * predict the badge while an add is in flight.
     *
     * @return bool
     */
    public function doesCartSummaryCountQty(): bool
    {
        return (bool)$this->scopeConfig->getValue(self::CART_SUMMARY_USE_QTY, ScopeInterface::SCOPE_STORE);
    }

    /**
     * Get path to the generated files.
     *
     * @return string
     */
    public function getViteGeneratedPath(): string
    {
        if ($this->isHmrEnabled()) {
            return ConfigInterface::VITE_GENERATED_PATH;
        }
        return ConfigInterface::GENERATED_PATH;
    }

    /**
     * Vite dev server config read from Magento (the single source of truth for
     * the JS harness). Resolved at default scope: the dev server is a developer
     * environment concern, not a per-store setting.
     */
    public function getDevServerHost(): string
    {
        return (string)$this->scopeConfig->getValue(self::DEV_SERVER_HOST);
    }

    public function getDevServerPort(): string
    {
        return (string)$this->scopeConfig->getValue(self::DEV_SERVER_PORT);
    }

    public function isDevServerSecure(): bool
    {
        return (bool)$this->scopeConfig->getValue(self::DEV_SERVER_SECURE);
    }

    public function getDevServerHmrPath(): string
    {
        return (string)$this->scopeConfig->getValue(self::DEV_SERVER_HMR_PATH);
    }

    public function getDevServerPublicHost(): string
    {
        return (string)$this->scopeConfig->getValue(self::DEV_SERVER_PUBLIC_HOST);
    }

    public function getDevServerAllowedHosts(): string
    {
        return (string)$this->scopeConfig->getValue(self::DEV_SERVER_ALLOWED_HOSTS);
    }

    /**
     * Resolve the full Vite env-var map from Magento config, ready to render
     * into the harness `.env`.
     *
     * @return array<string, string>
     */
    public function getViteEnvVars(): array
    {
        return ViteEnvFile::buildVars(
            $this->getDevServerHost(),
            $this->getDevServerPort(),
            $this->isDevServerSecure(),
            $this->getDevServerHmrPath(),
            $this->getDevServerPublicHost(),
            $this->getDevServerAllowedHosts()
        );
    }
}
