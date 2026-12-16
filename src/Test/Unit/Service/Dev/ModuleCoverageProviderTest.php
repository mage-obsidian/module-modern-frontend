<?php
/**
 * This file is part of the MageObsidian - ModernFrontend project.
 *
 * SPDX-FileCopyrightText: 2024 Jeanmarcos Juarez
 * SPDX-License-Identifier: MIT
 */
declare(strict_types=1);

namespace MageObsidian\ModernFrontend\Test\Unit\Service\Dev;

use Magento\Framework\Component\ComponentRegistrar;
use Magento\Framework\Component\ComponentRegistrarInterface;
use Magento\Framework\Filesystem\DriverInterface;
use Magento\Framework\Module\ModuleListInterface as MagentoModuleListInterface;
use MageObsidian\ModernFrontend\Api\ModuleListInterface as ObsidianModuleListInterface;
use MageObsidian\ModernFrontend\Service\Dev\ModuleCoverageMatrix;
use MageObsidian\ModernFrontend\Service\Dev\ModuleCoverageProvider;
use PHPUnit\Framework\TestCase;

class ModuleCoverageProviderTest extends TestCase
{
    public function testCollectsOnlyEnabledStorefrontSurfaceModulesAndCompatibleModules(): void
    {
        $magentoModules = $this->createStub(MagentoModuleListInterface::class);
        $magentoModules->method('getNames')->willReturn([
            'Magento_Backend',
            'Magento_Catalog',
            'Magento_Csp',
            'Magento_GiftRegistry',
            'MageObsidian_Catalog',
        ]);

        $registrar = $this->createStub(ComponentRegistrarInterface::class);
        $registrar->method('getPath')->willReturnCallback(
            static fn(string $type, string $name): ?string => $type === ComponentRegistrar::MODULE
                ? '/app/' . $name
                : null
        );

        $existingDirs = [
            '/app/Magento_Catalog/view/frontend/templates' => ['/app/Magento_Catalog/view/frontend/templates/view.phtml'],
            '/app/Magento_Csp/view/frontend/layout' => ['/app/Magento_Csp/view/frontend/layout/default.xml'],
            '/app/Magento_GiftRegistry/view/frontend/page_layout' => ['/app/Magento_GiftRegistry/view/frontend/page_layout/1column.xml'],
        ];

        $driver = $this->createStub(DriverInterface::class);
        $driver->method('isExists')->willReturnCallback(static fn(string $p): bool => isset($existingDirs[$p]));
        $driver->method('isDirectory')->willReturnCallback(static fn(string $p): bool => isset($existingDirs[$p]));
        $driver->method('readDirectory')->willReturnCallback(static fn(string $p): array => $existingDirs[$p] ?? []);

        $obsidianModules = $this->createStub(ObsidianModuleListInterface::class);
        $obsidianModules->method('getAllEnabled')->willReturn([
            'MageObsidian_Catalog' => [
                'data' => [
                    'covers' => ['Magento_Catalog'],
                    'adopts' => ['Magento_Csp'],
                ],
            ],
        ]);

        $provider = new ModuleCoverageProvider(
            $magentoModules,
            $registrar,
            $driver,
            $obsidianModules,
            new ModuleCoverageMatrix()
        );

        $matrix = $provider->collect();

        $this->assertSame(
            [
                'covered' => 1,
                'adopted' => 1,
                'native-obsidian' => 1,
                'uncovered' => 1,
            ],
            $matrix['counts']
        );
    }
}
