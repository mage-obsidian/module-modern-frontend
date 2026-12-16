<?php
/**
 * This file is part of the MageObsidian - ModernFrontend project.
 *
 * SPDX-FileCopyrightText: 2024 Jeanmarcos Juarez
 * SPDX-License-Identifier: MIT
 */
declare(strict_types=1);

namespace MageObsidian\ModernFrontend\Test\Unit\Service\Dev;

use MageObsidian\ModernFrontend\Service\Dev\ModuleCoverageMatrix;
use PHPUnit\Framework\TestCase;

class ModuleCoverageMatrixTest extends TestCase
{
    public function testClassifiesCoveredAdoptedNativeObsidianAndUncoveredStorefrontModules(): void
    {
        $matrix = new ModuleCoverageMatrix();

        $result = $matrix->build(
            storefrontModules: [
                'Magento_Catalog',
                'Magento_Csp',
                'Magento_Wishlist',
                'MageObsidian_Catalog',
            ],
            enabledCompatibleModules: [
                'MageObsidian_Catalog' => [
                    'covers' => ['Magento_Catalog', 'Magento_NotInstalled'],
                    'adopts' => [],
                ],
                'MageObsidian_ModernFrontend' => [
                    'covers' => [],
                    'adopts' => ['Magento_Csp'],
                ],
            ],
            allEnabledModules: [
                'Magento_Backend',
                'Magento_Catalog',
                'Magento_Csp',
                'Magento_Wishlist',
                'MageObsidian_Catalog',
                'MageObsidian_ModernFrontend',
            ]
        );

        $this->assertSame(
            [
                'covered' => 1,
                'adopted' => 1,
                'native-obsidian' => 2,
                'uncovered' => 1,
            ],
            $result['counts']
        );

        $this->assertSame(
            [
                ['module' => 'MageObsidian_Catalog', 'status' => 'native-obsidian', 'by' => []],
                ['module' => 'MageObsidian_ModernFrontend', 'status' => 'native-obsidian', 'by' => []],
                ['module' => 'Magento_Catalog', 'status' => 'covered', 'by' => ['MageObsidian_Catalog']],
                ['module' => 'Magento_Csp', 'status' => 'adopted', 'by' => ['MageObsidian_ModernFrontend']],
                ['module' => 'Magento_Wishlist', 'status' => 'uncovered', 'by' => []],
            ],
            $result['entries']
        );
    }
}
