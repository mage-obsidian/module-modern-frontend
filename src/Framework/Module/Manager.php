<?php
/**
 * This file is part of the MageObsidian - ModernFrontend project.
 *
 * SPDX-FileCopyrightText: 2024 Jeanmarcos Juarez
 * SPDX-License-Identifier: MIT
 */
declare(strict_types=1);

namespace MageObsidian\ModernFrontend\Framework\Module;

use MageObsidian\ModernFrontend\Api\ConfigManagerInterface;
use Magento\Framework\Exception\FileSystemException;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Module\Manager as MagentoManager;
use Magento\Framework\Module\ModuleListInterface;
use Magento\Framework\Module\Output;
use Magento\Framework\View\DesignInterface;

class Manager extends MagentoManager
{
    private array $themeEnabled = [];

    /**
     * Manager constructor.
     *
     * @param Output\ConfigInterface $outputConfig
     * @param ModuleListInterface $moduleList
     * @param DesignInterface $design
     * @param ConfigManagerInterface $configManager
     * @param array $outputConfigPaths
     *
     * @return void
     */
    public function __construct(
        Output\ConfigInterface $outputConfig,
        ModuleListInterface $moduleList,
        private readonly DesignInterface $design,
        private readonly ConfigManagerInterface $configManager,
        array $outputConfigPaths = []
    ) {
        parent::__construct($outputConfig, $moduleList, $outputConfigPaths);
    }

    /**
     * Check if the current theme is enabled.
     *
     * @throws LocalizedException
     * @throws FileSystemException
     */
    private function isThemeEnabled(): bool
    {
        $themeCode = (string)$this->design->getDesignTheme()->getCode();
        if ($themeCode === '') {
            return false;
        }

        return $this->themeEnabled[$themeCode] ??= $this->configManager->isThemeEnabled($themeCode);
    }

    /**
     * Check if the output is enabled for a module.
     *
     * @param string $moduleName
     *
     * @return bool
     * @throws LocalizedException
     * @throws FileSystemException
     */
    public function isOutputEnabled(
        $moduleName
    ): bool {
        $result = parent::isOutputEnabled($moduleName);
        if (!$result) {
            return false;
        }
        $isObsidianModule = $this->configManager->isModuleEnabled($moduleName);
        if ($this->isThemeEnabled()) {
            return $isObsidianModule;
        }
        // Legacy theme: keep native modules and exclude Obsidian modules so
        // their islands (and neutralization) never reach a non-Obsidian theme,
        // unless the module opts into every theme via <universal>.
        return !$isObsidianModule || $this->configManager->isModuleUniversal($moduleName);
    }
}
