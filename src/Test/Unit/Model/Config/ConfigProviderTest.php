<?php
/**
 * This file is part of the MageObsidian - ModernFrontend project.
 *
 * SPDX-FileCopyrightText: 2024 Jeanmarcos Juarez
 * SPDX-License-Identifier: MIT
 */
declare(strict_types=1);

namespace MageObsidian\ModernFrontend\Test\Unit\Model\Config;

use MageObsidian\ModernFrontend\Model\Config\ConfigProvider;
use MageObsidian\ModernFrontend\Model\Config\Source\CheckoutLayout;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\State;
use Magento\Store\Model\ScopeInterface;
use PHPUnit\Framework\TestCase;

/**
 * Mocks Magento framework config/state types, so it runs in a Magento root (not
 * the standalone CI suite).
 */
class ConfigProviderTest extends TestCase
{
    public function testCheckoutLayoutModeReturnsTheConfiguredValue(): void
    {
        $provider = $this->provider('onepage');
        $this->assertSame('onepage', $provider->getCheckoutLayoutMode());
    }

    public function testCheckoutLayoutModeFallsBackToStepped(): void
    {
        $provider = $this->provider('');
        $this->assertSame(CheckoutLayout::STEPPED, $provider->getCheckoutLayoutMode());
    }

    public function testOptimisticUiIsOnWhenEnabled(): void
    {
        $this->assertTrue($this->optimisticProvider('1')->isOptimisticUiEnabled());
    }

    public function testOptimisticUiIsOffWhenTheMerchantTurnedItOff(): void
    {
        $this->assertFalse($this->optimisticProvider('0')->isOptimisticUiEnabled());
    }

    public function testHmrRunsInDeveloperModeWhenEnabled(): void
    {
        $this->assertTrue($this->hmrProvider(State::MODE_DEVELOPER)->isHmrEnabled());
    }

    public function testHmrRunsInDefaultModeWhenEnabled(): void
    {
        $this->assertTrue($this->hmrProvider(State::MODE_DEFAULT)->isHmrEnabled());
    }

    public function testHmrIsForcedOffInProductionMode(): void
    {
        $this->assertFalse($this->hmrProvider(State::MODE_PRODUCTION)->isHmrEnabled());
    }

    private function hmrProvider(string $mode): ConfigProvider
    {
        $scopeConfig = $this->createStub(ScopeConfigInterface::class);
        $scopeConfig->method('getValue')->willReturnMap([
            [ConfigProvider::HMR_ENABLED, ScopeInterface::SCOPE_STORE, null, '1'],
        ]);
        $state = $this->createStub(State::class);
        $state->method('getMode')->willReturn($mode);

        return new ConfigProvider($scopeConfig, $state);
    }

    private function optimisticProvider(?string $storedValue): ConfigProvider
    {
        $scopeConfig = $this->createMock(ScopeConfigInterface::class);
        $scopeConfig->method('getValue')
            ->with(ConfigProvider::STOREFRONT_OPTIMISTIC_UI, ScopeInterface::SCOPE_STORE)
            ->willReturn($storedValue);

        return new ConfigProvider($scopeConfig, $this->createMock(State::class));
    }

    private function provider(?string $storedValue): ConfigProvider
    {
        $scopeConfig = $this->createMock(ScopeConfigInterface::class);
        $scopeConfig->method('getValue')
            ->with(ConfigProvider::CHECKOUT_LAYOUT_MODE, ScopeInterface::SCOPE_STORE)
            ->willReturn($storedValue);

        return new ConfigProvider($scopeConfig, $this->createMock(State::class));
    }
}
