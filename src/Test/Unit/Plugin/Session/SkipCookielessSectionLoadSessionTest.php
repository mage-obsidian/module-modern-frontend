<?php
/**
 * This file is part of the MageObsidian - ModernFrontend project.
 *
 * SPDX-FileCopyrightText: 2026 Jeanmarcos Juarez
 * SPDX-License-Identifier: MIT
 */
declare(strict_types=1);

namespace MageObsidian\ModernFrontend\Test\Unit\Plugin\Session;

use Magento\Framework\App\Request\Http;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\Session\Config\ConfigInterface;
use Magento\Framework\Session\SessionStartChecker;
use MageObsidian\ModernFrontend\Plugin\Session\SkipCookielessSectionLoadSession;
use MageObsidian\ModernFrontend\Service\Theme\ObsidianThemeDetector;
use PHPUnit\Framework\TestCase;

class SkipCookielessSectionLoadSessionTest extends TestCase
{
    public function testPreservesFalseFromUpstreamChecker(): void
    {
        $request = $this->createMock(Http::class);
        $request->expects($this->never())->method('getMethod');
        $detector = $this->createMock(ObsidianThemeDetector::class);
        $detector->expects($this->never())->method('isActive');
        $sessionConfig = $this->createStub(ConfigInterface::class);

        $plugin = new SkipCookielessSectionLoadSession($request, $detector, $sessionConfig);

        $this->assertFalse($plugin->afterCheck(new SessionStartChecker(), false));
    }

    public function testIgnoresNonHttpRequests(): void
    {
        $request = $this->createStub(RequestInterface::class);
        $detector = $this->createMock(ObsidianThemeDetector::class);
        $detector->expects($this->never())->method('isActive');
        $sessionConfig = $this->createStub(ConfigInterface::class);

        $plugin = new SkipCookielessSectionLoadSession($request, $detector, $sessionConfig);

        $this->assertTrue($plugin->afterCheck(new SessionStartChecker(), true));
    }

    public function testBlocksCookielessGetSectionLoadOnObsidianTheme(): void
    {
        $plugin = $this->buildPlugin(
            method: 'GET',
            pathInfo: '/customer/section/load/',
            fullAction: 'customer_section_load',
            obsidianActive: true,
            cookies: []
        );

        $this->assertFalse($plugin->afterCheck(new SessionStartChecker(), true));
    }

    public function testBlocksCookielessHeadSectionLoadBeforeRoutingCompletes(): void
    {
        $plugin = $this->buildPlugin(
            method: 'HEAD',
            pathInfo: '/es/customer/section/load/',
            fullAction: '__',
            obsidianActive: true,
            cookies: ['PHPSESSID' => '   ']
        );

        $this->assertFalse($plugin->afterCheck(new SessionStartChecker(), true));
    }

    public function testAllowsSectionLoadWhenConfiguredSessionCookieIsPresent(): void
    {
        $plugin = $this->buildPlugin(
            method: 'GET',
            pathInfo: '/customer/section/load/',
            fullAction: 'customer_section_load',
            obsidianActive: true,
            cookies: ['CUSTOM_SESSID' => 'sess-123'],
            sessionName: 'CUSTOM_SESSID'
        );

        $this->assertTrue($plugin->afterCheck(new SessionStartChecker(), true));
    }

    public function testAllowsSectionLoadWhenPersistentCookieIsPresent(): void
    {
        $plugin = $this->buildPlugin(
            method: 'GET',
            pathInfo: '/customer/section/load/',
            fullAction: 'customer_section_load',
            obsidianActive: true,
            cookies: ['persistent_shopping_cart' => 'persist-token']
        );

        $this->assertTrue($plugin->afterCheck(new SessionStartChecker(), true));
    }

    public function testAllowsPostRequestsWithoutCookies(): void
    {
        $plugin = $this->buildPlugin(
            method: 'POST',
            pathInfo: '/customer/section/load/',
            fullAction: 'customer_section_load',
            obsidianActive: true,
            cookies: []
        );

        $this->assertTrue($plugin->afterCheck(new SessionStartChecker(), true));
    }

    public function testAllowsOtherRoutesWithoutCookies(): void
    {
        $plugin = $this->buildPlugin(
            method: 'GET',
            pathInfo: '/checkout/cart/',
            fullAction: 'checkout_cart_index',
            obsidianActive: true,
            cookies: []
        );

        $this->assertTrue($plugin->afterCheck(new SessionStartChecker(), true));
    }

    public function testLeavesNonObsidianThemesUntouched(): void
    {
        $plugin = $this->buildPlugin(
            method: 'GET',
            pathInfo: '/customer/section/load/',
            fullAction: 'customer_section_load',
            obsidianActive: false,
            cookies: []
        );

        $this->assertTrue($plugin->afterCheck(new SessionStartChecker(), true));
    }

    private function buildPlugin(
        string $method,
        string $pathInfo,
        string $fullAction,
        bool $obsidianActive,
        array $cookies,
        string $sessionName = 'PHPSESSID'
    ): SkipCookielessSectionLoadSession {
        $request = $this->createStub(Http::class);
        $request->method('getMethod')->willReturn($method);
        $request->method('getPathInfo')->willReturn($pathInfo);
        $request->method('getFullActionName')->willReturn($fullAction);
        $request->method('getCookie')->willReturnCallback(
            static fn(string $name, mixed $default = null): mixed => $cookies[$name] ?? $default
        );

        $detector = $this->createStub(ObsidianThemeDetector::class);
        $detector->method('isActive')->willReturn($obsidianActive);

        $sessionConfig = $this->createStub(ConfigInterface::class);
        $sessionConfig->method('getName')->willReturn($sessionName);

        return new SkipCookielessSectionLoadSession($request, $detector, $sessionConfig);
    }
}
