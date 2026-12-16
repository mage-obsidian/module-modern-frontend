<?php
/**
 * This file is part of the MageObsidian - ModernFrontend project.
 *
 * SPDX-FileCopyrightText: 2026 Jeanmarcos Juarez
 * SPDX-License-Identifier: MIT
 */
declare(strict_types=1);

namespace MageObsidian\ModernFrontend\Plugin\Session;

use Magento\Framework\App\Request\Http;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\Session\Config\ConfigInterface;
use Magento\Framework\Session\SessionStartChecker;
use MageObsidian\ModernFrontend\Service\Theme\ObsidianThemeDetector;

class SkipCookielessSectionLoadSession
{
    private const string DEFAULT_SESSION_COOKIE = 'PHPSESSID';

    private const string DEFAULT_PERSISTENT_COOKIE = 'persistent_shopping_cart';

    private const string SECTION_LOAD_ACTION = 'customer_section_load';

    private const string SECTION_LOAD_PATH = 'customer/section/load';

    public function __construct(
        private readonly RequestInterface $request,
        private readonly ObsidianThemeDetector $themeDetector,
        private readonly ConfigInterface $sessionConfig,
        private readonly string $persistentCookieName = self::DEFAULT_PERSISTENT_COOKIE
    ) {
    }

    public function afterCheck(SessionStartChecker $subject, bool $result): bool
    {
        if (!$result || !($this->request instanceof Http)) {
            return $result;
        }

        $method = strtoupper((string)$this->request->getMethod());
        if ($method !== 'GET' && $method !== 'HEAD') {
            return true;
        }

        if (!$this->isSectionLoadRequest($this->request)) {
            return true;
        }

        if (!$this->themeDetector->isActive()) {
            return true;
        }

        if ($this->hasCookie($this->request, $this->resolveSessionCookieName())) {
            return true;
        }

        if ($this->persistentCookieName !== '' && $this->hasCookie($this->request, $this->persistentCookieName)) {
            return true;
        }

        return false;
    }

    private function isSectionLoadRequest(Http $request): bool
    {
        if (strtolower((string)$request->getFullActionName()) === self::SECTION_LOAD_ACTION) {
            return true;
        }

        $path = strtolower(trim((string)$request->getPathInfo(), '/'));
        if ($path === self::SECTION_LOAD_PATH) {
            return true;
        }

        return preg_match('~^[a-z0-9_-]+/customer/section/load$~', $path) === 1;
    }

    private function resolveSessionCookieName(): string
    {
        $configured = trim((string)$this->sessionConfig->getName());
        if ($configured !== '') {
            return $configured;
        }

        $runtimeName = trim((string)session_name());

        return $runtimeName !== '' ? $runtimeName : self::DEFAULT_SESSION_COOKIE;
    }

    private function hasCookie(Http $request, string $cookieName): bool
    {
        $value = $request->getCookie($cookieName, null);

        return is_string($value) && trim($value) !== '';
    }
}
