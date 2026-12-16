<?php
/**
 * This file is part of the MageObsidian - ModernFrontend project.
 *
 * SPDX-FileCopyrightText: 2024 Jeanmarcos Juarez
 * SPDX-License-Identifier: MIT
 */
declare(strict_types=1);

namespace MageObsidian\ModernFrontend\Test\Unit\Framework\Module;

use MageObsidian\ModernFrontend\Api\ConfigManagerInterface;
use MageObsidian\ModernFrontend\Framework\Module\Manager;
use Magento\Framework\App\Area;
use Magento\Framework\Module\ModuleListInterface;
use Magento\Framework\Module\Output\ConfigInterface as OutputConfigInterface;
use Magento\Framework\View\Design\Theme\FlyweightFactory;
use Magento\Framework\View\Design\ThemeInterface;
use Magento\Framework\View\DesignInterface;
use LogicException;
use PHPUnit\Framework\TestCase;

/**
 * Covers the layout-file gating in isOutputEnabled(): the theme×module matrix
 * plus the <universal> opt-in. Mocks the Magento framework collaborators, so it
 * needs the framework autoloader (runs in a Magento root, not the standalone CI
 * suite).
 */
class ManagerTest extends TestCase
{
    private const MODULE = 'Vendor_Mod';
    private const THEME = 'Vendor/theme';

    public function testObsidianThemeKeepsContractModule(): void
    {
        $manager = $this->makeManager(themeEnabled: true, moduleInContract: true);
        $this->assertTrue($manager->isOutputEnabled(self::MODULE));
    }

    public function testObsidianThemeDropsNonContractModule(): void
    {
        $manager = $this->makeManager(themeEnabled: true, moduleInContract: false);
        $this->assertFalse($manager->isOutputEnabled(self::MODULE));
    }

    public function testLegacyThemeDropsContractModule(): void
    {
        $manager = $this->makeManager(themeEnabled: false, moduleInContract: true);
        $this->assertFalse($manager->isOutputEnabled(self::MODULE));
    }

    public function testLegacyThemeKeepsUniversalContractModule(): void
    {
        $manager = $this->makeManager(themeEnabled: false, moduleInContract: true, universal: true);
        $this->assertTrue($manager->isOutputEnabled(self::MODULE));
    }

    public function testLegacyThemeKeepsNativeModule(): void
    {
        $manager = $this->makeManager(themeEnabled: false, moduleInContract: false);
        $this->assertTrue($manager->isOutputEnabled(self::MODULE));
    }

    public function testModuleDisabledInMagentoIsAlwaysOff(): void
    {
        // parent::isOutputEnabled() false → short-circuit before any contract
        // lookup, regardless of theme.
        $configManager = $this->createMock(ConfigManagerInterface::class);
        $configManager->method('isThemeEnabled')->willReturn(true);
        $configManager->expects($this->never())->method('isModuleEnabled');
        $configManager->expects($this->never())->method('isModuleUniversal');

        $manager = $this->buildManager($configManager, nativeHas: false);

        $this->assertFalse($manager->isOutputEnabled(self::MODULE));
    }

    public function testBuildingTheManagerDoesNotResolveTheTheme(): void
    {
        $design = $this->createMock(DesignInterface::class);
        $design->expects($this->never())->method('getDesignTheme');
        $configManager = $this->createMock(ConfigManagerInterface::class);
        $configManager->expects($this->never())->method('isThemeEnabled');

        new Manager(
            $this->createStub(OutputConfigInterface::class),
            $this->createStub(ModuleListInterface::class),
            $design,
            $configManager
        );
    }

    public function testFollowsTheThemeOfAnEmulatedStore(): void
    {
        $configManager = $this->createStub(ConfigManagerInterface::class);
        $configManager->method('isThemeEnabled')->willReturnCallback(
            static fn(string $theme): bool => $theme === self::THEME
        );
        $configManager->method('isModuleEnabled')->willReturn(true);
        $themeCode = self::THEME;
        $theme = $this->createStub(ThemeInterface::class);
        $theme->method('getCode')->willReturnCallback(static function () use (&$themeCode): string {
            return $themeCode;
        });
        $manager = $this->buildManager($configManager, theme: $theme);

        $this->assertTrue($manager->isOutputEnabled(self::MODULE));
        $themeCode = 'Magento/luma';
        $this->assertFalse($manager->isOutputEnabled(self::MODULE));
        $themeCode = self::THEME;
        $this->assertTrue($manager->isOutputEnabled(self::MODULE));
    }

    public function testFallsBackToConfigurationDesignThemeWhenDesignThemeHasNotLoadedYet(): void
    {
        $configManager = $this->createMock(ConfigManagerInterface::class);
        $configManager->expects($this->once())
            ->method('isThemeEnabled')
            ->with(self::THEME)
            ->willReturn(true);
        $configManager->method('isModuleEnabled')->with(self::MODULE)->willReturn(true);

        $unloadedTheme = $this->createStub(ThemeInterface::class);
        $unloadedTheme->method('getCode')->willReturn('');

        $resolvedTheme = $this->createStub(ThemeInterface::class);
        $resolvedTheme->method('getCode')->willReturn(self::THEME);

        $themes = $this->createMock(FlyweightFactory::class);
        $themes->expects($this->once())
            ->method('create')
            ->with('7', Area::AREA_FRONTEND)
            ->willReturn($resolvedTheme);

        $design = $this->createMock(DesignInterface::class);
        $design->method('getDesignTheme')->willReturn($unloadedTheme);
        $design->expects($this->once())
            ->method('getConfigurationDesignTheme')
            ->with(Area::AREA_FRONTEND)
            ->willReturn('7');

        $manager = $this->buildManagerWithDesign($configManager, $design, $themes);

        $this->assertTrue($manager->isOutputEnabled(self::MODULE));
    }

    public function testFallsBackToLegacyConfigurationDesignThemeWhenDesignThemeHasNotLoadedYet(): void
    {
        $configManager = $this->createMock(ConfigManagerInterface::class);
        $configManager->expects($this->once())
            ->method('isThemeEnabled')
            ->with('Magento/luma')
            ->willReturn(false);
        $configManager->method('isModuleEnabled')->with(self::MODULE)->willReturn(true);
        $configManager->method('isModuleUniversal')->with(self::MODULE)->willReturn(false);

        $unloadedTheme = $this->createStub(ThemeInterface::class);
        $unloadedTheme->method('getCode')->willReturn('');

        $resolvedTheme = $this->createStub(ThemeInterface::class);
        $resolvedTheme->method('getCode')->willReturn('Magento/luma');

        $themes = $this->createMock(FlyweightFactory::class);
        $themes->method('create')->with('2', Area::AREA_FRONTEND)->willReturn($resolvedTheme);

        $design = $this->createStub(DesignInterface::class);
        $design->method('getDesignTheme')->willReturn($unloadedTheme);
        $design->method('getConfigurationDesignTheme')->willReturn('2');

        $manager = $this->buildManagerWithDesign($configManager, $design, $themes);

        $this->assertFalse($manager->isOutputEnabled(self::MODULE));
    }

    public function testDegradesToLegacyWhenConfiguredFallbackThemeCannotBeLoaded(): void
    {
        $configManager = $this->createMock(ConfigManagerInterface::class);
        $configManager->expects($this->never())->method('isThemeEnabled');
        $configManager->method('isModuleEnabled')->with(self::MODULE)->willReturn(false);

        $unloadedTheme = $this->createStub(ThemeInterface::class);
        $unloadedTheme->method('getCode')->willReturn('');

        $themes = $this->createMock(FlyweightFactory::class);
        $themes->method('create')->willThrowException(new LogicException('missing theme'));

        $design = $this->createStub(DesignInterface::class);
        $design->method('getDesignTheme')->willReturn($unloadedTheme);
        $design->method('getConfigurationDesignTheme')->willReturn('999');

        $manager = $this->buildManagerWithDesign($configManager, $design, $themes);

        $this->assertTrue($manager->isOutputEnabled(self::MODULE));
    }

    private function makeManager(
        bool $themeEnabled,
        bool $moduleInContract = false,
        bool $universal = false
    ): Manager {
        $configManager = $this->createMock(ConfigManagerInterface::class);
        $configManager->method('isThemeEnabled')->willReturn($themeEnabled);
        $configManager->method('isModuleEnabled')->willReturn($moduleInContract);
        $configManager->method('isModuleUniversal')->willReturn($universal);

        return $this->buildManager($configManager);
    }

    private function buildManager(
        ConfigManagerInterface $configManager,
        bool $nativeHas = true,
        ?ThemeInterface $theme = null
    ): Manager {
        $outputConfig = $this->createMock(OutputConfigInterface::class);
        // isEnabled() here means "output disabled via config"; false keeps the
        // native result equal to moduleList->has().
        $outputConfig->method('isEnabled')->willReturn(false);

        $moduleList = $this->createMock(ModuleListInterface::class);
        $moduleList->method('has')->willReturn($nativeHas);

        if ($theme === null) {
            $theme = $this->createMock(ThemeInterface::class);
            $theme->method('getCode')->willReturn(self::THEME);
        }
        $design = $this->createMock(DesignInterface::class);
        $design->method('getDesignTheme')->willReturn($theme);

        return $this->buildManagerWithDesign($configManager, $design, null, $nativeHas);
    }

    private function buildManagerWithDesign(
        ConfigManagerInterface $configManager,
        DesignInterface $design,
        ?FlyweightFactory $themes = null,
        bool $nativeHas = true
    ): Manager {
        $outputConfig = $this->createMock(OutputConfigInterface::class);
        $outputConfig->method('isEnabled')->willReturn(false);

        $moduleList = $this->createMock(ModuleListInterface::class);
        $moduleList->method('has')->willReturn($nativeHas);

        return new Manager($outputConfig, $moduleList, $design, $configManager, [], $themes);
    }
}
