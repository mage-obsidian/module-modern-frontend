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
use Magento\Framework\App\Area;
use Magento\Framework\Exception\FileSystemException;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Module\Manager as MagentoManager;
use Magento\Framework\Module\ModuleListInterface;
use Magento\Framework\Module\Output;
use Magento\Framework\View\Design\Theme\FlyweightFactory;
use Magento\Framework\View\DesignInterface;
use Throwable;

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
        array $outputConfigPaths = [],
        private readonly ?FlyweightFactory $themes = null
    ) {
        parent::__construct($outputConfig, $moduleList, $outputConfigPaths);
    }

    private function isThemeEnabled(): bool
    {
        $themeCode = $this->resolveThemeCode();
        if ($themeCode === '') {
            return false;
        }

        return $this->themeEnabled[$themeCode] ??= $this->configManager->isThemeEnabled($themeCode);
    }

    private function resolveThemeCode(): string
    {
        $themeCode = (string)$this->design->getDesignTheme()->getCode();
        if ($themeCode !== '') {
            return $themeCode;
        }

        $configuredTheme = (string)$this->design->getConfigurationDesignTheme(Area::AREA_FRONTEND);
        if ($configuredTheme === '') {
            return '';
        }

        if ($this->themes !== null) {
            try {
                return (string)$this->themes->create($configuredTheme, Area::AREA_FRONTEND)->getCode();
            } catch (Throwable) {
                return '';
            }
        }

        if (!is_numeric($configuredTheme)) {
            $prefix = Area::AREA_FRONTEND . '/';

            return str_starts_with($configuredTheme, $prefix)
                ? substr($configuredTheme, strlen($prefix))
                : $configuredTheme;
        }

        return '';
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
