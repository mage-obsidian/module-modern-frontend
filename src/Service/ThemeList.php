<?php
/**
 * This file is part of the MageObsidian - ModernFrontend project.
 *
 * SPDX-FileCopyrightText: 2024 Jeanmarcos Juarez
 * SPDX-License-Identifier: MIT
 */
declare(strict_types=1);

namespace MageObsidian\ModernFrontend\Service;

use MageObsidian\ModernFrontend\Api\ThemeListInterface;
use MageObsidian\ModernFrontend\Service\ThemeList\Loader;
use Magento\Framework\Exception\FileSystemException;
use Magento\Framework\Exception\LocalizedException;

class ThemeList implements ThemeListInterface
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
        foreach ($all as $themeName => $themeConfig) {
            $isEnabled = filter_var($themeConfig['data']['features']['compatibility'] ?? false, FILTER_VALIDATE_BOOLEAN);
            if ($isEnabled) {
                $enabled[$themeName] = $themeConfig;
            }
        }

        return $enabled;
    }

    public function getAll(): array
    {
        return $this->loader->load();
    }
}
