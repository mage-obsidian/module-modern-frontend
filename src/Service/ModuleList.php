<?php
/**
 * This file is part of the MageObsidian - ModernFrontend project.
 *
 * SPDX-FileCopyrightText: 2024 Jeanmarcos Juarez
 * SPDX-License-Identifier: MIT
 */
declare(strict_types=1);

namespace MageObsidian\ModernFrontend\Service;

use Magento\Framework\Exception\FileSystemException;
use Magento\Framework\Exception\LocalizedException;
use MageObsidian\ModernFrontend\Api\ModuleListInterface;
use MageObsidian\ModernFrontend\Service\ModuleList\Loader;

class ModuleList implements ModuleListInterface
{
    public function __construct(
        private readonly Loader $loader,
    ) {
    }

    public function getAllEnabled(): array
    {
        $all = $this->getAll();
        if (empty($all)) {
            return [];
        }
        $enabled = [];
        foreach ($all as $moduleName => $moduleConfig) {
            $isEnabled = filter_var($moduleConfig['data']['features']['compatibility'] ?? false, FILTER_VALIDATE_BOOLEAN);
            if ($isEnabled) {
                $enabled[$moduleName] = $moduleConfig;
            }
        }

        return $enabled;
    }

    public function getAll(): array
    {
        return $this->loader->load();
    }
}
