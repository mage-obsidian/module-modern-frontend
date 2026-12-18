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
use Magento\Framework\App\DeploymentConfig;
use Magento\Framework\App\State;
use Magento\Store\Model\ScopeInterface;
use PHPUnit\Framework\Attributes\DataProvider;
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

    public static function hmrMatrix(): array
    {
        return [
            'developer, flag on, not pinned' => [State::MODE_DEVELOPER, '1', null, true],
            'developer, flag on, pinned' => [State::MODE_DEVELOPER, '1', 1, true],
            'developer, flag on, pinned off' => [State::MODE_DEVELOPER, '1', 0, false],
            'developer, flag off' => [State::MODE_DEVELOPER, '0', null, false],
            'default, flag on from the admin only' => [State::MODE_DEFAULT, '1', null, false],
            'default, flag on and pinned in env.php' => [State::MODE_DEFAULT, '1', 1, true],
            'default, pinned off' => [State::MODE_DEFAULT, '1', 0, false],
            'default, flag off' => [State::MODE_DEFAULT, '0', 1, false],
            'production, flag on' => [State::MODE_PRODUCTION, '1', null, false],
            'production, flag on and pinned' => [State::MODE_PRODUCTION, '1', 1, false],
        ];
    }

    #[DataProvider('hmrMatrix')]
    public function testHmrIsEnabledPerModeAndPin(string $mode, string $flag, ?int $pinned, bool $expected): void
    {
        $this->assertSame($expected, $this->hmrProvider($mode, $flag, $pinned)->isHmrEnabled());
    }

    public function testHmrPinReadsTheDefaultScopeOfTheDeploymentConfig(): void
    {
        $deploymentConfig = $this->createMock(DeploymentConfig::class);
        $deploymentConfig->expects($this->once())
            ->method('get')
            ->with('system/default/mage_obsidian/hmr/enabled')
            ->willReturn(1);
        $provider = new ConfigProvider(
            $this->createStub(ScopeConfigInterface::class),
            $this->createStub(State::class),
            $deploymentConfig
        );

        $this->assertTrue($provider->isHmrPinned());
    }

    public function testHmrPinDistinguishesAnExistingKeyFromItsValue(): void
    {
        $this->assertFalse($this->hmrProvider(State::MODE_DEFAULT, '1', null)->isHmrPinned());
        $this->assertTrue($this->hmrProvider(State::MODE_DEFAULT, '1', 0)->isHmrPinned());
        $this->assertTrue($this->hmrProvider(State::MODE_DEFAULT, '1', 1)->isHmrPinned());
        $this->assertFalse($this->hmrProvider(State::MODE_DEFAULT, '1', null)->isHmrPinnedOn());
        $this->assertFalse($this->hmrProvider(State::MODE_DEFAULT, '1', 0)->isHmrPinnedOn());
        $this->assertTrue($this->hmrProvider(State::MODE_DEFAULT, '1', 1)->isHmrPinnedOn());
    }

    public function testHmrRequestedReportsTheFlagEvenWhenItIsIgnored(): void
    {
        $this->assertTrue($this->hmrProvider(State::MODE_DEFAULT, '1', null)->isHmrRequested());
        $this->assertFalse($this->hmrProvider(State::MODE_DEFAULT, '0', 1)->isHmrRequested());
    }

    private function hmrProvider(string $mode, string $flag = '1', ?int $pinned = null): ConfigProvider
    {
        $scopeConfig = $this->createStub(ScopeConfigInterface::class);
        $scopeConfig->method('getValue')->willReturnMap([
            [ConfigProvider::HMR_ENABLED, ScopeInterface::SCOPE_STORE, null, $flag],
        ]);
        $state = $this->createStub(State::class);
        $state->method('getMode')->willReturn($mode);
        $deploymentConfig = $this->createStub(DeploymentConfig::class);
        $deploymentConfig->method('get')->willReturn($pinned);

        return new ConfigProvider($scopeConfig, $state, $deploymentConfig);
    }

    private function optimisticProvider(?string $storedValue): ConfigProvider
    {
        $scopeConfig = $this->createMock(ScopeConfigInterface::class);
        $scopeConfig->method('getValue')
            ->with(ConfigProvider::STOREFRONT_OPTIMISTIC_UI, ScopeInterface::SCOPE_STORE)
            ->willReturn($storedValue);

        return new ConfigProvider(
            $scopeConfig,
            $this->createMock(State::class),
            $this->createStub(DeploymentConfig::class)
        );
    }

    private function provider(?string $storedValue): ConfigProvider
    {
        $scopeConfig = $this->createMock(ScopeConfigInterface::class);
        $scopeConfig->method('getValue')
            ->with(ConfigProvider::CHECKOUT_LAYOUT_MODE, ScopeInterface::SCOPE_STORE)
            ->willReturn($storedValue);

        return new ConfigProvider(
            $scopeConfig,
            $this->createMock(State::class),
            $this->createStub(DeploymentConfig::class)
        );
    }
}
