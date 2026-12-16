<?php
/**
 * This file is part of the MageObsidian - ModernFrontend project.
 *
 * SPDX-FileCopyrightText: 2026 Jeanmarcos Juarez
 * SPDX-License-Identifier: MIT
 */
declare(strict_types=1);

namespace MageObsidian\ModernFrontend\Test\Unit\Service\Checkout;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\Request\Http;
use Magento\Store\Api\Data\StoreInterface;
use Magento\Store\Model\StoreManagerInterface;
use MageObsidian\ModernFrontend\Model\Config\ConfigProvider;
use MageObsidian\ModernFrontend\Service\Checkout\ShellGate;
use MageObsidian\ModernFrontend\Service\Theme\ObsidianThemeDetector;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class ShellGateTest extends TestCase
{
    public static function acceptedPathsProvider(): array
    {
        return [
            'bare checkout' => ['/checkout', null],
            'trailing slash' => ['/checkout/', null],
            'checkout index' => ['/checkout/index', null],
            'checkout index index' => ['/checkout/index/index/', null],
            'with index.php prefix' => ['/index.php/checkout/', null],
            'with query string' => ['/checkout/?obsidian_shell=1', null],
            'with store code in url' => ['/es/checkout/', 'es'],
            'with index.php and store code' => ['/index.php/en/checkout/index', 'en'],
        ];
    }

    #[DataProvider('acceptedPathsProvider')]
    public function testPassesPathAcceptsCanonicalCheckoutShellRoutes(string $path, ?string $storeCode): void
    {
        $this->assertTrue($this->gate()->passesPath($path, $storeCode));
    }

    public static function rejectedPathsProvider(): array
    {
        return [
            'empty' => [''],
            'root' => ['/'],
            'cart' => ['/checkout/cart'],
            'success' => ['/checkout/onepage/success'],
            'sidebar ajax' => ['/checkout/sidebar/updateItemQty'],
            'double slash' => ['/checkout//index'],
            'dot traversal' => ['/checkout/../checkout'],
            'encoded slash' => ['/checkout%2fcart'],
            'encoded backslash' => ['/checkout%5ccart'],
            'null byte' => ["/checkout\0"],
            'catalog' => ['/catalog/product/view/id/1'],
            'unconfigured store prefix' => ['/es/checkout/'],
        ];
    }

    #[DataProvider('rejectedPathsProvider')]
    public function testPassesPathRejectsNonShellAndMalformedRoutes(string $path): void
    {
        $this->assertFalse($this->gate()->passesPath($path));
    }

    public function testRoutesShellGatingThroughPassesPathAndHonorsBypassAndConfig(): void
    {
        $cacheableGate = $this->gate(
            shellEnabled: true,
            obsidian: true,
            path: '/es/checkout/',
            storeInUrl: true,
            storeCode: 'es'
        );
        $this->assertTrue($cacheableGate->isCheckoutRequest());
        $this->assertTrue($cacheableGate->isCacheable());

        $bypassedGate = $this->gate(
            shellEnabled: true,
            obsidian: true,
            path: '/checkout/',
            bypassParam: '0'
        );
        $this->assertTrue($bypassedGate->isCheckoutRequest());
        $this->assertFalse($bypassedGate->isCacheable());

        $junkParamGate = $this->gate(
            shellEnabled: true,
            obsidian: true,
            path: '/checkout/',
            bypassParam: 'junk'
        );
        $this->assertTrue($junkParamGate->isCacheable());

        $cartGate = $this->gate(shellEnabled: true, obsidian: true, path: '/checkout/cart/');
        $this->assertFalse($cartGate->isCheckoutRequest());
        $this->assertFalse($cartGate->isCacheable());

        $disabledConfigGate = $this->gate(shellEnabled: false, obsidian: true, path: '/checkout/');
        $this->assertTrue($disabledConfigGate->isCheckoutRequest());
        $this->assertFalse($disabledConfigGate->isCacheable());

        $nonObsidianGate = $this->gate(shellEnabled: true, obsidian: false, path: '/checkout/');
        $this->assertFalse($nonObsidianGate->isCacheable());

        $postGate = $this->gate(shellEnabled: true, obsidian: true, path: '/checkout/', method: 'POST');
        $this->assertFalse($postGate->isCacheable());
    }

    private function gate(
        bool $shellEnabled = true,
        bool $obsidian = true,
        string $path = '/checkout/',
        string $action = '__',
        ?string $bypassParam = null,
        string $method = 'GET',
        bool $storeInUrl = false,
        string $storeCode = 'default'
    ): ShellGate {
        $configProvider = $this->createStub(ConfigProvider::class);
        $configProvider->method('isCheckoutShellCacheable')->willReturn($shellEnabled);

        $request = $this->createStub(Http::class);
        $request->method('getPathInfo')->willReturn($path);
        $request->method('getFullActionName')->willReturn($action);
        $request->method('isGet')->willReturn($method === 'GET');
        $request->method('isHead')->willReturn($method === 'HEAD');
        $request->method('getParam')->willReturnCallback(
            static fn (string $key) => $key === ShellGate::BYPASS_PARAM ? $bypassParam : null
        );

        $detector = $this->createStub(ObsidianThemeDetector::class);
        $detector->method('isActive')->willReturn($obsidian);

        $scopeConfig = $this->createStub(ScopeConfigInterface::class);
        $scopeConfig->method('isSetFlag')->willReturn($storeInUrl);

        $store = $this->createStub(StoreInterface::class);
        $store->method('getCode')->willReturn($storeCode);
        $storeManager = $this->createStub(StoreManagerInterface::class);
        $storeManager->method('getStore')->willReturn($store);

        return new ShellGate($configProvider, $request, $detector, $scopeConfig, $storeManager);
    }
}
