<?php
/**
 * This file is part of the MageObsidian - ModernFrontend project.
 *
 * SPDX-FileCopyrightText: 2026 Jeanmarcos Juarez
 * SPDX-License-Identifier: MIT
 */
declare(strict_types=1);

namespace MageObsidian\ModernFrontend\Service\Checkout;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\Request\Http;
use Magento\Framework\App\RequestInterface;
use Magento\Store\Model\StoreManagerInterface;
use MageObsidian\ModernFrontend\Model\Config\ConfigProvider;
use MageObsidian\ModernFrontend\Service\Theme\ObsidianThemeDetector;
use Throwable;

class ShellGate
{
    public const string BYPASS_PARAM = 'obsidian_shell';

    public const string BYPASS_VALUE_OFF = '0';

    public const string CHECKOUT_ACTION = 'checkout_index_index';

    private const string XML_PATH_STORE_IN_URL = 'web/url/use_store';

    public function __construct(
        private readonly ConfigProvider $configProvider,
        private readonly RequestInterface $request,
        private readonly ObsidianThemeDetector $themeDetector,
        private readonly ?ScopeConfigInterface $scopeConfig = null,
        private readonly ?StoreManagerInterface $storeManager = null
    ) {
    }

    public function passesPath(string $path, ?string $storeCode = null): bool
    {
        if ($path === '' || str_contains($path, "\0") || preg_match('/%(?:2f|5c)/i', $path) === 1) {
            return false;
        }

        $rawPath = substr($path, 0, strcspn($path, '?#'));
        $trimmed = trim($rawPath, '/');
        if ($trimmed === '' || str_contains($trimmed, '//')) {
            return false;
        }

        $segments = explode('/', $trimmed);
        foreach ($segments as $segment) {
            if ($segment === '' || $segment === '.' || $segment === '..') {
                return false;
            }
        }

        if (strtolower($segments[0]) === 'index.php') {
            array_shift($segments);
        }

        if ($segments === []) {
            return false;
        }

        if ($storeCode !== null && $storeCode !== '' && strtolower($storeCode) !== 'checkout') {
            if ($segments[0] === $storeCode) {
                array_shift($segments);
            }
        }

        if ($segments === []) {
            return false;
        }

        $lower = array_map('strtolower', $segments);

        return $lower === ['checkout']
            || $lower === ['checkout', 'index']
            || $lower === ['checkout', 'index', 'index'];
    }

    public function isCheckoutRequest(?RequestInterface $request = null): bool
    {
        $target = $request ?? $this->request;
        if (!$target instanceof Http) {
            return false;
        }

        $action = trim((string)$target->getFullActionName());
        if ($action !== '' && $action !== '__' && $action !== self::CHECKOUT_ACTION) {
            return false;
        }

        $path = $this->extractPath($target);
        if ($path === '') {
            return $action === self::CHECKOUT_ACTION;
        }

        return $this->passesPath($path, $this->resolveStoreCodeInUrl());
    }

    public function isCacheable(?RequestInterface $request = null): bool
    {
        $target = $request ?? $this->request;
        if (!$this->themeDetector->isActive() || !$target instanceof Http) {
            return false;
        }

        if (!$target->isGet() && !$target->isHead()) {
            return false;
        }

        if (!$this->isCheckoutRequest($target)) {
            return false;
        }

        if ($target->getParam(self::BYPASS_PARAM) === self::BYPASS_VALUE_OFF) {
            return false;
        }

        return $this->configProvider->isCheckoutShellCacheable();
    }

    private function extractPath(Http $request): string
    {
        $pathInfo = (string)$request->getPathInfo();
        if ($pathInfo !== '') {
            return $pathInfo;
        }

        return (string)$request->getRequestUri();
    }

    private function resolveStoreCodeInUrl(): ?string
    {
        if ($this->scopeConfig === null || $this->storeManager === null) {
            return null;
        }

        try {
            if (!$this->scopeConfig->isSetFlag(self::XML_PATH_STORE_IN_URL)) {
                return null;
            }

            $code = trim((string)$this->storeManager->getStore()->getCode());

            return $code !== '' ? $code : null;
        } catch (Throwable) {
            return null;
        }
    }
}
