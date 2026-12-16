<?php
/**
 * This file is part of the MageObsidian - ModernFrontend project.
 *
 * SPDX-FileCopyrightText: 2024 Jeanmarcos Juarez
 * SPDX-License-Identifier: MIT
 */
declare(strict_types=1);

namespace MageObsidian\ModernFrontend\Test\Unit\Service\Theme;

use Magento\Framework\App\Area;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\State;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\ObjectManager\ResetAfterRequestInterface;
use Magento\Framework\Phrase;
use Magento\Framework\View\Design\Theme\FlyweightFactory;
use Magento\Framework\View\Design\ThemeInterface;
use Magento\Framework\View\DesignInterface;
use Magento\Store\Model\ScopeInterface;
use MageObsidian\ModernFrontend\Api\ConfigManagerInterface;
use MageObsidian\ModernFrontend\Service\Theme\ObsidianThemeDetector;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

class ObsidianThemeDetectorTest extends TestCase
{
    public function testEnabledThemeIsActive(): void
    {
        $configManager = $this->createMock(ConfigManagerInterface::class);
        $configManager->method('isThemeEnabled')->with('MageObsidian/default')->willReturn(true);

        $detector = $this->buildDetector($this->designReturning('MageObsidian/default'), $configManager);

        $this->assertTrue($detector->isActive());
    }

    public function testLegacyThemeIsNotActive(): void
    {
        $configManager = $this->createMock(ConfigManagerInterface::class);
        $configManager->method('isThemeEnabled')->with('Magento/luma')->willReturn(false);

        $detector = $this->buildDetector($this->designReturning('Magento/luma'), $configManager);

        $this->assertFalse($detector->isActive());
    }

    public function testAStorefrontResponseServedBeforeAnyThemeLoadedUsesTheStoreTheme(): void
    {
        $configManager = $this->createMock(ConfigManagerInterface::class);
        $configManager->method('isThemeEnabled')->with('MageObsidian/default')->willReturn(true);

        $detector = $this->buildDetector(
            $this->designReturning('', '5'),
            $configManager,
            themes: $this->themesLoading('5', 'MageObsidian/default')
        );

        $this->assertTrue($detector->isActive());
    }

    public function testAStorefrontResponseServedBeforeAnyThemeLoadedOnALegacyStoreIsNotActive(): void
    {
        $configManager = $this->createMock(ConfigManagerInterface::class);
        $configManager->method('isThemeEnabled')->with('Magento/luma')->willReturn(false);

        $detector = $this->buildDetector(
            $this->designReturning('', '3'),
            $configManager,
            themes: $this->themesLoading('3', 'Magento/luma')
        );

        $this->assertFalse($detector->isActive());
    }

    public function testALoadedThemeWinsOverTheStoreTheme(): void
    {
        $configManager = $this->createMock(ConfigManagerInterface::class);
        $configManager->method('isThemeEnabled')->with('Magento/luma')->willReturn(false);
        $themes = $this->createMock(FlyweightFactory::class);
        $themes->expects($this->never())->method('create');

        $detector = $this->buildDetector($this->designReturning('Magento/luma', '5'), $configManager, themes: $themes);

        $this->assertFalse($detector->isActive());
    }

    public function testAStoreWithoutAConfiguredThemeIsNotActive(): void
    {
        $configManager = $this->createMock(ConfigManagerInterface::class);
        $configManager->expects($this->never())->method('isThemeEnabled');
        $themes = $this->createMock(FlyweightFactory::class);
        $themes->expects($this->never())->method('create');

        $detector = $this->buildDetector($this->designReturning(''), $configManager, themes: $themes);

        $this->assertFalse($detector->isActive());
    }

    public function testEmptyThemeCodeOutsideTheStorefrontIsNotActiveAndSkipsTheContract(): void
    {
        $configManager = $this->createMock(ConfigManagerInterface::class);
        $configManager->expects($this->never())->method('isThemeEnabled');
        $themes = $this->createMock(FlyweightFactory::class);
        $themes->expects($this->never())->method('create');

        $detector = $this->buildDetector(
            $this->designReturning('', '5'),
            $configManager,
            state: $this->stateIn(Area::AREA_ADMINHTML),
            themes: $themes
        );

        $this->assertFalse($detector->isActive());
    }

    public function testEmptyThemeCodeWithoutAnAreaIsNotActiveAndLogsNothing(): void
    {
        $state = $this->createMock(State::class);
        $state->method('getAreaCode')->willThrowException(new LocalizedException(new Phrase('Area code is not set')));
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->never())->method('warning');

        $detector = $this->buildDetector(
            $this->designReturning('', '5'),
            $this->createMock(ConfigManagerInterface::class),
            $logger,
            $state
        );

        $this->assertFalse($detector->isActive());
    }

    public function testFailureDegradesToNotActiveAndLogs(): void
    {
        $configManager = $this->createMock(ConfigManagerInterface::class);
        $configManager->method('isThemeEnabled')->willThrowException(new RuntimeException('contract missing'));
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->once())->method('warning');

        $detector = $this->buildDetector($this->designReturning('MageObsidian/default'), $configManager, $logger);

        $this->assertFalse($detector->isActive());
    }

    public function testIsThemeObsidianChecksThemeCodeAndSkipsEmptyCode(): void
    {
        $configManager = $this->createMock(ConfigManagerInterface::class);
        $configManager->expects($this->exactly(2))
            ->method('isThemeEnabled')
            ->willReturnMap([
                ['MageObsidian/default', true],
                ['Magento/luma', false],
            ]);

        $detector = $this->buildDetector($this->designReturning(''), $configManager);

        $this->assertFalse($detector->isThemeObsidian(''));
        $this->assertTrue($detector->isThemeObsidian('MageObsidian/default'));
        $this->assertFalse($detector->isThemeObsidian('Magento/luma'));
    }

    public function testIsThemeObsidianDegradesToFalseAndLogsWarningOnFailure(): void
    {
        $configManager = $this->createMock(ConfigManagerInterface::class);
        $configManager->method('isThemeEnabled')->willThrowException(new RuntimeException('broken contract'));
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->once())->method('warning');

        $detector = $this->buildDetector($this->designReturning(''), $configManager, $logger);

        $this->assertFalse($detector->isThemeObsidian('MageObsidian/default'));
    }

    public static function nonStorefrontAreasProvider(): array
    {
        return [
            'webapi_rest' => [Area::AREA_WEBAPI_REST],
            'crontab' => [Area::AREA_CRONTAB],
            'adminhtml' => [Area::AREA_ADMINHTML],
            'frontend' => [Area::AREA_FRONTEND],
        ];
    }

    #[DataProvider('nonStorefrontAreasProvider')]
    public function testIsStoreObsidianResolvesStoreThemeIndependentlyOfArea(string $area): void
    {
        $design = $this->createMock(DesignInterface::class);
        $design->expects($this->never())->method('getDesignTheme');
        $design->expects($this->never())->method('getConfigurationDesignTheme');

        $scopeConfig = $this->createMock(ScopeConfigInterface::class);
        $scopeConfig->expects($this->once())
            ->method('getValue')
            ->with(DesignInterface::XML_PATH_THEME_ID, ScopeInterface::SCOPE_STORE, 7)
            ->willReturn('12');

        $configManager = $this->createMock(ConfigManagerInterface::class);
        $configManager->expects($this->once())
            ->method('isThemeEnabled')
            ->with('MageObsidian/default')
            ->willReturn(true);

        $detector = $this->buildDetector(
            $design,
            $configManager,
            state: $this->stateIn($area),
            themes: $this->themesLoading('12', 'MageObsidian/default'),
            scopeConfig: $scopeConfig
        );

        $this->assertTrue($detector->isStoreObsidian(7));
    }

    public function testIsStoreObsidianWorksForEmailOrCliWhenNoAreaIsSet(): void
    {
        $state = $this->createMock(State::class);
        $state->method('getAreaCode')->willThrowException(new LocalizedException(new Phrase('Area code is not set')));

        $design = $this->createMock(DesignInterface::class);
        $design->expects($this->never())->method('getDesignTheme');

        $scopeConfig = $this->createMock(ScopeConfigInterface::class);
        $scopeConfig->expects($this->once())
            ->method('getValue')
            ->with(DesignInterface::XML_PATH_THEME_ID, ScopeInterface::SCOPE_STORE, 4)
            ->willReturn('9');

        $configManager = $this->createMock(ConfigManagerInterface::class);
        $configManager->expects($this->once())
            ->method('isThemeEnabled')
            ->with('MageObsidian/default')
            ->willReturn(true);

        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->never())->method('warning');

        $detector = $this->buildDetector(
            $design,
            $configManager,
            $logger,
            $state,
            $this->themesLoading('9', 'MageObsidian/default'),
            $scopeConfig
        );

        $this->assertTrue($detector->isStoreObsidian(4));
    }

    public function testIsStoreObsidianMemoizesPerStoreIdAndClearsOnReset(): void
    {
        $themeIdForStore1 = '10';
        $scopeConfig = $this->createMock(ScopeConfigInterface::class);
        $scopeConfig->expects($this->exactly(5))
            ->method('getValue')
            ->willReturnCallback(static function (string $path, string $scope, int $storeId) use (&$themeIdForStore1): ?string {
                return match ($storeId) {
                    1 => $themeIdForStore1,
                    2 => '20',
                    3 => null,
                    default => null,
                };
            });

        $obsidianTheme = $this->createStub(ThemeInterface::class);
        $obsidianTheme->method('getCode')->willReturn('MageObsidian/default');
        $lumaTheme = $this->createStub(ThemeInterface::class);
        $lumaTheme->method('getCode')->willReturn('Magento/luma');

        $themes = $this->createMock(FlyweightFactory::class);
        $themes->expects($this->exactly(4))
            ->method('create')
            ->willReturnCallback(static fn (string $key, string $area): ThemeInterface => $key === '10' ? $obsidianTheme : $lumaTheme);

        $configManager = $this->createMock(ConfigManagerInterface::class);
        $configManager->expects($this->exactly(4))
            ->method('isThemeEnabled')
            ->willReturnMap([
                ['MageObsidian/default', true],
                ['Magento/luma', false],
            ]);

        $detector = $this->buildDetector(
            $this->designReturning(''),
            $configManager,
            themes: $themes,
            scopeConfig: $scopeConfig
        );

        $this->assertInstanceOf(ResetAfterRequestInterface::class, $detector);
        $this->assertTrue($detector->isStoreObsidian(1));
        $this->assertTrue($detector->isStoreObsidian(1));
        $this->assertFalse($detector->isStoreObsidian(2));
        $this->assertFalse($detector->isStoreObsidian(2));
        $this->assertFalse($detector->isStoreObsidian(3));
        $this->assertFalse($detector->isStoreObsidian(3));

        $themeIdForStore1 = '20';
        $this->assertTrue($detector->isStoreObsidian(1));

        $detector->reset();
        $this->assertFalse($detector->isStoreObsidian(1));

        $themeIdForStore1 = '10';
        $detector->_resetState();
        $this->assertTrue($detector->isStoreObsidian(1));
    }

    public function testIsStoreObsidianDegradesSafelyToFalseAndLogsWarningOnException(): void
    {
        $scopeConfig = $this->createMock(ScopeConfigInterface::class);
        $scopeConfig->method('getValue')->willThrowException(new RuntimeException('config unavailable'));

        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->once())->method('warning');

        $detector = $this->buildDetector(
            $this->designReturning(''),
            $this->createMock(ConfigManagerInterface::class),
            $logger,
            scopeConfig: $scopeConfig
        );

        $this->assertFalse($detector->isStoreObsidian(1));
    }

    public function testIsActiveTransitionsCleanlyFromObsidianToLumaWithoutCrossStoreContamination(): void
    {
        $activeCode = 'MageObsidian/default';
        $theme = $this->createMock(ThemeInterface::class);
        $theme->method('getCode')->willReturnCallback(static function () use (&$activeCode): string {
            return $activeCode;
        });

        $design = $this->createMock(DesignInterface::class);
        $design->method('getDesignTheme')->willReturn($theme);

        $configManager = $this->createMock(ConfigManagerInterface::class);
        $configManager->method('isThemeEnabled')->willReturnMap([
            ['MageObsidian/default', true],
            ['Magento/luma', false],
        ]);

        $detector = $this->buildDetector($design, $configManager);

        $this->assertTrue($detector->isActive());

        $activeCode = 'Magento/luma';
        $this->assertFalse($detector->isActive());

        $activeCode = 'MageObsidian/default';
        $this->assertTrue($detector->isActive());
    }

    private function buildDetector(
        DesignInterface $design,
        ConfigManagerInterface $configManager,
        ?LoggerInterface $logger = null,
        ?State $state = null,
        ?FlyweightFactory $themes = null,
        ?ScopeConfigInterface $scopeConfig = null
    ): ObsidianThemeDetector {
        return new ObsidianThemeDetector(
            $design,
            $configManager,
            $logger ?? $this->createMock(LoggerInterface::class),
            $state ?? $this->stateIn(Area::AREA_FRONTEND),
            $themes ?? $this->createMock(FlyweightFactory::class),
            $scopeConfig ?? $this->createMock(ScopeConfigInterface::class)
        );
    }

    private function designReturning(string $themeCode, ?string $storeTheme = null): DesignInterface
    {
        $theme = $this->createMock(ThemeInterface::class);
        $theme->method('getCode')->willReturn($themeCode);
        $design = $this->createMock(DesignInterface::class);
        $design->method('getDesignTheme')->willReturn($theme);
        $design->method('getConfigurationDesignTheme')->with(Area::AREA_FRONTEND)->willReturn($storeTheme);

        return $design;
    }

    private function stateIn(string $area): State
    {
        $state = $this->createMock(State::class);
        $state->method('getAreaCode')->willReturn($area);

        return $state;
    }

    private function themesLoading(string $themeKey, string $themeCode): FlyweightFactory
    {
        $theme = $this->createMock(ThemeInterface::class);
        $theme->method('getCode')->willReturn($themeCode);
        $themes = $this->createMock(FlyweightFactory::class);
        $themes->expects($this->once())->method('create')->with($themeKey, Area::AREA_FRONTEND)->willReturn($theme);

        return $themes;
    }
}
