<?php
/**
 * This file is part of the MageObsidian - ModernFrontend project.
 *
 * SPDX-FileCopyrightText: 2024 Jeanmarcos Juarez
 * SPDX-License-Identifier: MIT
 */
declare(strict_types=1);

namespace MageObsidian\ModernFrontend\Test\Unit\Plugin\View\Asset;

use DOMDocument;
use DOMXPath;
use MageObsidian\ModernFrontend\Api\ConfigManagerInterface;
use MageObsidian\ModernFrontend\Plugin\View\Asset\MinifyHtmlThemePlugin;
use Magento\Framework\View\Asset\ConfigInterface;
use Magento\Framework\View\Design\ThemeInterface;
use Magento\Framework\View\DesignInterface;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Mocks Magento framework types, so it runs in a Magento root (see phpunit.xml)
 * and is excluded from the standalone CI suite.
 */
class MinifyHtmlThemePluginTest extends TestCase
{
    public function testFlagAlreadyOffStaysOffWithoutResolvingTheTheme(): void
    {
        $design = $this->createMock(DesignInterface::class);
        $design->expects($this->never())->method('getDesignTheme');
        $configManager = $this->createMock(ConfigManagerInterface::class);
        $configManager->expects($this->never())->method('isThemeEnabled');

        $plugin = $this->buildPlugin($design, $configManager);

        $this->assertFalse($plugin->afterIsMinifyHtml($this->createMock(ConfigInterface::class), false));
    }

    public function testObsidianThemeDisablesMinification(): void
    {
        $configManager = $this->createMock(ConfigManagerInterface::class);
        $configManager->method('isThemeEnabled')->with('MageObsidian/default')->willReturn(true);

        $plugin = $this->buildPlugin($this->designReturning('MageObsidian/default'), $configManager);

        $this->assertFalse($plugin->afterIsMinifyHtml($this->createMock(ConfigInterface::class), true));
    }

    public function testLegacyThemeKeepsMinification(): void
    {
        $configManager = $this->createMock(ConfigManagerInterface::class);
        $configManager->method('isThemeEnabled')->with('Magento/luma')->willReturn(false);

        $plugin = $this->buildPlugin($this->designReturning('Magento/luma'), $configManager);

        $this->assertTrue($plugin->afterIsMinifyHtml($this->createMock(ConfigInterface::class), true));
    }

    public function testEmptyThemeCodeKeepsNativeBehaviour(): void
    {
        $configManager = $this->createMock(ConfigManagerInterface::class);
        $configManager->expects($this->never())->method('isThemeEnabled');

        $plugin = $this->buildPlugin($this->designReturning(''), $configManager);

        $this->assertTrue($plugin->afterIsMinifyHtml($this->createMock(ConfigInterface::class), true));
    }

    public function testConfigFailureDegradesToNativeBehaviourAndLogs(): void
    {
        $configManager = $this->createMock(ConfigManagerInterface::class);
        $configManager->method('isThemeEnabled')->willThrowException(new RuntimeException('contract missing'));
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->once())->method('warning');

        $plugin = $this->buildPlugin($this->designReturning('MageObsidian/default'), $configManager, $logger);

        $this->assertTrue($plugin->afterIsMinifyHtml($this->createMock(ConfigInterface::class), true));
    }

    public function testPluginIsWiredInGlobalDiXmlAndRemovedFromFrontendDiXmlForQueueAndEmailAreas(): void
    {
        $globalDiPath = dirname(__DIR__, 5) . '/etc/di.xml';
        $frontendDiPath = dirname(__DIR__, 5) . '/etc/frontend/di.xml';

        $globalDom = new DOMDocument();
        $this->assertTrue($globalDom->load($globalDiPath));
        $globalXpath = new DOMXPath($globalDom);

        $globalPlugin = $globalXpath->query(
            '//type[@name="Magento\\Framework\\View\\Asset\\ConfigInterface"]/plugin[@name="mageObsidian_skipMinifyHtmlForObsidianThemes"]'
        );
        $this->assertNotFalse($globalPlugin);
        $this->assertSame(1, $globalPlugin->length);
        $this->assertSame(
            MinifyHtmlThemePlugin::class,
            $globalPlugin->item(0)?->attributes?->getNamedItem('type')?->nodeValue
        );

        $proxyArg = $globalXpath->query(
            '//type[@name="' . MinifyHtmlThemePlugin::class . '"]/arguments/argument[@name="design"]'
        );
        $this->assertNotFalse($proxyArg);
        $this->assertSame(1, $proxyArg->length);
        $this->assertSame('Magento\\Framework\\View\\DesignInterface\\Proxy', trim((string)$proxyArg->item(0)?->textContent));

        $frontendDom = new DOMDocument();
        $this->assertTrue($frontendDom->load($frontendDiPath));
        $frontendXpath = new DOMXPath($frontendDom);
        $frontendPlugin = $frontendXpath->query(
            '//plugin[@type="' . MinifyHtmlThemePlugin::class . '"]'
        );
        $this->assertNotFalse($frontendPlugin);
        $this->assertSame(0, $frontendPlugin->length);
    }

    public function testEmulatedThemePathInQueueConsumerDisablesHtmlMinification(): void
    {
        $theme = $this->createStub(ThemeInterface::class);
        $theme->method('getCode')->willReturn('');
        $theme->method('getThemePath')->willReturn('MageObsidian/default');
        $design = $this->createStub(DesignInterface::class);
        $design->method('getDesignTheme')->willReturn($theme);

        $configManager = $this->createMock(ConfigManagerInterface::class);
        $configManager->expects($this->once())
            ->method('isThemeEnabled')
            ->with('MageObsidian/default')
            ->willReturn(true);

        $plugin = $this->buildPlugin($design, $configManager);

        $this->assertFalse($plugin->afterIsMinifyHtml($this->createMock(ConfigInterface::class), true));
    }

    private function buildPlugin(
        DesignInterface $design,
        ConfigManagerInterface $configManager,
        ?LoggerInterface $logger = null
    ): MinifyHtmlThemePlugin {
        return new MinifyHtmlThemePlugin(
            $design,
            $configManager,
            $logger ?? $this->createMock(LoggerInterface::class)
        );
    }

    private function designReturning(string $themeCode): DesignInterface
    {
        $theme = $this->createMock(ThemeInterface::class);
        $theme->method('getCode')->willReturn($themeCode);
        $design = $this->createMock(DesignInterface::class);
        $design->method('getDesignTheme')->willReturn($theme);

        return $design;
    }
}
