<?php
/**
 * This file is part of the MageObsidian - ModernFrontend project.
 *
 * SPDX-FileCopyrightText: 2024 Jeanmarcos Juarez
 * SPDX-License-Identifier: MIT
 */
declare(strict_types=1);

namespace MageObsidian\ModernFrontend\Service\Dev;

use Magento\Framework\Component\ComponentRegistrar;
use Magento\Framework\Component\ComponentRegistrarInterface;
use Magento\Framework\Filesystem\DriverInterface;
use Magento\Framework\Module\ModuleListInterface as MagentoModuleListInterface;
use MageObsidian\ModernFrontend\Api\ModuleListInterface as ObsidianModuleListInterface;

class ModuleCoverageProvider
{
    private const array STOREFRONT_VIEW_DIRS = [
        '/view/frontend/layout',
        '/view/frontend/page_layout',
        '/view/frontend/templates',
    ];

    public function __construct(
        private readonly MagentoModuleListInterface $magentoModuleList,
        private readonly ComponentRegistrarInterface $componentRegistrar,
        private readonly DriverInterface $fileDriver,
        private readonly ObsidianModuleListInterface $obsidianModuleList,
        private readonly ModuleCoverageMatrix $matrix
    ) {
    }

    public function collect(): array
    {
        $enabledModules = $this->magentoModuleList->getNames();
        $storefrontModules = [];

        foreach ($enabledModules as $moduleName) {
            $path = $this->componentRegistrar->getPath(ComponentRegistrar::MODULE, $moduleName);
            if (is_string($path) && $path !== '' && $this->hasStorefrontSurface($path)) {
                $storefrontModules[] = $moduleName;
            }
        }

        return $this->matrix->build(
            $storefrontModules,
            $this->obsidianModuleList->getAllEnabled(),
            $enabledModules
        );
    }

    private function hasStorefrontSurface(string $modulePath): bool
    {
        $base = rtrim($modulePath, '/');
        foreach (self::STOREFRONT_VIEW_DIRS as $suffix) {
            $dir = $base . $suffix;
            if ($this->fileDriver->isExists($dir) && $this->fileDriver->isDirectory($dir)) {
                if ($this->fileDriver->readDirectory($dir) !== []) {
                    return true;
                }
            }
        }

        return false;
    }
}
