<?php
/**
 * This file is part of the MageObsidian - ModernFrontend project.
 *
 * SPDX-FileCopyrightText: 2024 Jeanmarcos Juarez
 * SPDX-License-Identifier: MIT
 */
declare(strict_types=1);

namespace MageObsidian\ModernFrontend\Plugin\View\Design\FileResolution\Fallback;

use MageObsidian\ModernFrontend\Api\ConfigManagerInterface;
use MageObsidian\ModernFrontend\Api\Data\ConfigInterface;
use Magento\Framework\Component\ComponentRegistrar;
use Magento\Framework\Component\ComponentRegistrarInterface;
use Magento\Framework\View\Design\FileResolution\Fallback\StaticFile;
use Magento\Framework\View\Design\ThemeInterface;

readonly class StaticFilePlugin
{
    public function __construct(
        private ConfigManagerInterface $configManager,
        private ComponentRegistrarInterface $componentRegistrar
    ) {
    }

    public function aroundGetFile(
        StaticFile $subject,
        callable $proceed,
        string $area,
        ThemeInterface $themeModel,
        ?string $locale,
        string $file,
        ?string $module = null
    ): string|bool {
        if (!self::isGeneratedAssetPath($file, $module)) {
            return $proceed($area, $themeModel, $locale, $file, $module);
        }

        $themeCode = self::resolveThemeCode($themeModel);
        if ($themeCode === '' || !$this->configManager->isThemeEnabled($themeCode)) {
            return $proceed($area, $themeModel, $locale, $file, $module);
        }

        $isolatedTheme = self::isolateTheme($themeModel);
        $normalizedFile = self::stripLeadingWebPrefix($file);
        $resolved = $proceed($area, $isolatedTheme, $locale, $normalizedFile, $module);
        if (!is_string($resolved) || $resolved === '') {
            return false;
        }

        $themeDir = $this->resolveThemeDirectory($themeModel, $area, $themeCode);
        if ($themeDir === null) {
            return false;
        }

        $normalizedResolved = str_replace('\\', '/', $resolved);
        $allowedPrefix = rtrim(str_replace('\\', '/', $themeDir), '/') . '/web/';
        if (!str_starts_with($normalizedResolved, $allowedPrefix)) {
            return false;
        }

        if (is_dir($themeDir)) {
            $realThemeWeb = realpath(rtrim($themeDir, '/') . '/web');
            $realResolved = realpath($resolved);
            if (
                $realThemeWeb === false
                || $realResolved === false
                || !str_starts_with($realResolved, rtrim($realThemeWeb, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR)
            ) {
                return false;
            }
        }

        return $resolved;
    }

    private function resolveThemeDirectory(ThemeInterface $themeModel, string $area, string $themeCode): ?string
    {
        $fullPath = (string)$themeModel->getFullPath();
        if ($fullPath === '' && $area !== '' && $themeCode !== '') {
            $fullPath = $area . '/' . $themeCode;
        }
        if ($fullPath !== '') {
            $registered = $this->componentRegistrar->getPath(ComponentRegistrar::THEME, $fullPath);
            if (is_string($registered) && $registered !== '') {
                return $registered;
            }
        }

        $contractThemes = $this->configManager->get()['themes'] ?? [];
        $contractSrc = is_array($contractThemes[$themeCode] ?? null)
            ? ($contractThemes[$themeCode]['src'] ?? null)
            : null;

        return is_string($contractSrc) && $contractSrc !== '' ? $contractSrc : null;
    }

    private static function resolveThemeCode(ThemeInterface $themeModel): string
    {
        $code = (string)$themeModel->getCode();
        if ($code !== '') {
            return $code;
        }

        return (string)$themeModel->getThemePath();
    }

    private static function isGeneratedAssetPath(string $file, ?string $module): bool
    {
        if ($module !== null && $module !== '') {
            return false;
        }

        $normalized = ltrim(str_replace('\\', '/', $file), '/');
        foreach ([ConfigInterface::GENERATED_PATH, ConfigInterface::VITE_GENERATED_PATH] as $segment) {
            if (
                $normalized === $segment
                || str_starts_with($normalized, $segment . '/')
                || $normalized === 'web/' . $segment
                || str_starts_with($normalized, 'web/' . $segment . '/')
            ) {
                return true;
            }
        }

        return false;
    }

    private static function stripLeadingWebPrefix(string $file): string
    {
        $normalized = ltrim(str_replace('\\', '/', $file), '/');
        foreach ([ConfigInterface::GENERATED_PATH, ConfigInterface::VITE_GENERATED_PATH] as $segment) {
            if ($normalized === 'web/' . $segment || str_starts_with($normalized, 'web/' . $segment . '/')) {
                return substr($normalized, 4);
            }
        }

        return $file;
    }

    private static function isolateTheme(ThemeInterface $themeModel): ThemeInterface
    {
        return new class ($themeModel) implements ThemeInterface {
            public function __construct(private readonly ThemeInterface $inner)
            {
            }

            public function getArea(): string
            {
                return (string)$this->inner->getArea();
            }

            public function getThemePath(): string
            {
                return (string)$this->inner->getThemePath();
            }

            public function getFullPath(): string
            {
                return (string)$this->inner->getFullPath();
            }

            public function getParentTheme(): ?ThemeInterface
            {
                return null;
            }

            public function getInheritedThemes(): array
            {
                return [$this];
            }

            public function getCode(): string
            {
                return (string)$this->inner->getCode();
            }

            public function isPhysical(): bool
            {
                return (bool)$this->inner->isPhysical();
            }

            public function getId(): mixed
            {
                return $this->inner->getId();
            }
        };
    }
}
