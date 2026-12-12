<?php
/**
 * This file is part of the MageObsidian - ModernFrontend project.
 *
 * SPDX-FileCopyrightText: 2024 Jeanmarcos Juarez
 * SPDX-License-Identifier: MIT
 */
declare(strict_types=1);

namespace MageObsidian\ModernFrontend\Plugin\Deploy\Package\Processor;

use MageObsidian\ModernFrontend\Api\ConfigManagerInterface;
use Magento\Deploy\Package\Package;
use Magento\Deploy\Package\Processor\ProcessorInterface;
use Magento\Framework\Exception\FileSystemException;
use Magento\Framework\Exception\LocalizedException;

readonly class FilterFilesThemePlugin
{
    public function __construct(
        private ConfigManagerInterface $configManager
    ) {
    }

    /**
     * @throws LocalizedException
     * @throws FileSystemException
     */
    public function aroundProcess(
        ProcessorInterface $subject,
        callable $proceed,
        Package $package,
        array $options
    ) {
        if (!$this->configManager->isThemeEnabled($package->getTheme())) {
            return $proceed(
                $package,
                $options
            );
        }
        return true;
    }
}
