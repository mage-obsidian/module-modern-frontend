<?php
/**
 * This file is part of the MageObsidian - ModernFrontend project.
 *
 * SPDX-FileCopyrightText: 2024 Jeanmarcos Juarez
 * SPDX-License-Identifier: MIT
 */
declare(strict_types=1);

namespace MageObsidian\ModernFrontend\Plugin\Deploy\Package;

use MageObsidian\ModernFrontend\Api\ConfigManagerInterface;
use MageObsidian\ModernFrontend\Api\Data\ConfigInterface;
use Magento\Deploy\Package\Package;
use Magento\Deploy\Package\PackageFile;
use Magento\Framework\Exception\FileSystemException;
use Magento\Framework\Exception\LocalizedException;

readonly class PackageFilePlugin
{
    private const EXCLUDED_MODULE_CONFIG = 'module\.config\..*';
    private const EXCLUDED_CSS = 'css/.*\.css';
    private const EXCLUDED_THEME_CONFIG = 'theme\.config\.cjs';
    private const EXCLUDED_NODE_MODULES = 'node_modules/.*';

    // Less/Sass sources must be filtered out too: PoolPlugin disables the
    // css/less/scss pre-processor pool for enabled themes, so any source left in
    // the package can never be compiled and the deploy logs an unresolvable
    // asset (e.g. Magento_PageBuilder's css/source/hljs/hljs.less).
    private const EXCLUDED_PREPROCESSOR_SOURCES = '.*\.(?:less|scss)';

    public function __construct(
        private ConfigManagerInterface $configManager
    ) {
    }

    /**
     * @throws LocalizedException
     * @throws FileSystemException
     */
    public function aroundSetPackage(
        PackageFile $file,
        callable $proceed,
        Package $package
    ) {
        if ($this->canAddFile(
            $file,
            $package
        )) {
            return $proceed($package);
        }
        return null;
    }

    /**
     * Determine if the file can be added to the package.
     *
     * @throws LocalizedException
     * @throws FileSystemException
     */
    private function canAddFile(PackageFile $file, Package $package): bool
    {
        if ($this->isGeneratedThemeFile($file)) {
            $packageTheme = (string)$package->getTheme();
            if ($packageTheme === '' || !$this->configManager->isThemeEnabled($packageTheme)) {
                return false;
            }

            if (!$this->belongsToPackageTheme($file, $packageTheme)) {
                return false;
            }

            return $this->isFileEligibleForProcessing($file);
        }

        $module = $file->getModule() ?? '';
        $isObsidianModuleFile = $module !== '' && $this->configManager->isModuleEnabled($module);

        // Legacy theme packages (blank/luma) deploy normally — EXCEPT for the web
        // assets of an enabled MageObsidian module. Those are Vite-only ESM/Vue/CSS
        // and must be filtered out of the legacy Less/RequireJS pipeline regardless
        // of the theme being deployed; otherwise the pipeline tries to read ESM it
        // cannot parse. Discriminate by module, not by theme.
        if (!$isObsidianModuleFile && !$this->configManager->isThemeEnabled($package->getTheme())) {
            return true;
        }

        return $this->isFileEligibleForProcessing($file);
    }

    private function isGeneratedThemeFile(PackageFile $file): bool
    {
        $module = (string)$file->getModule();
        if ($module !== '') {
            return false;
        }

        foreach ([(string)$file->getFileName(), (string)$file->getDeployedFileName()] as $relative) {
            $normalized = ltrim(str_replace('\\', '/', $relative), '/');
            if (
                $normalized === ConfigInterface::GENERATED_PATH
                || str_starts_with($normalized, ConfigInterface::GENERATED_PATH . '/')
                || $normalized === ConfigInterface::VITE_GENERATED_PATH
                || str_starts_with($normalized, ConfigInterface::VITE_GENERATED_PATH . '/')
            ) {
                return true;
            }
        }

        $sourcePath = str_replace('\\', '/', (string)$file->getSourcePath());
        return str_contains($sourcePath, '/web/' . ConfigInterface::GENERATED_PATH . '/')
            || str_ends_with($sourcePath, '/web/' . ConfigInterface::GENERATED_PATH)
            || str_contains($sourcePath, '/web/' . ConfigInterface::VITE_GENERATED_PATH . '/')
            || str_ends_with($sourcePath, '/web/' . ConfigInterface::VITE_GENERATED_PATH);
    }

    private function belongsToPackageTheme(PackageFile $file, string $packageTheme): bool
    {
        $fileTheme = (string)$file->getTheme();
        $origTheme = self::origThemeOf($file->getOrigPackage());

        if ($fileTheme === '' && $origTheme === '') {
            return false;
        }
        if ($fileTheme !== '' && $fileTheme !== $packageTheme) {
            return false;
        }
        if ($origTheme !== '' && $origTheme !== $packageTheme) {
            return false;
        }

        $contractThemes = $this->configManager->get()['themes'] ?? [];
        $themeSrc = is_array($contractThemes[$packageTheme] ?? null)
            ? ($contractThemes[$packageTheme]['src'] ?? null)
            : null;
        $sourcePath = str_replace('\\', '/', (string)$file->getSourcePath());
        if (is_string($themeSrc) && $themeSrc !== '' && $sourcePath !== '') {
            $expectedPrefix = rtrim(str_replace('\\', '/', $themeSrc), '/') . '/web/';
            if (!str_starts_with($sourcePath, $expectedPrefix)) {
                return false;
            }
        }

        return true;
    }

    private static function origThemeOf(mixed $origPackage): string
    {
        return $origPackage instanceof Package ? (string)$origPackage->getTheme() : '';
    }

    /**
     * Check if the file is eligible for processing.
     */
    private function isFileEligibleForProcessing(PackageFile $file): bool
    {
        $area = $file->getArea();
        if (empty($area)) {
            return false;
        }

        $module = $file->getModule() ?? '';
        $theme = $file->getTheme() ?? '';

        $hasTheme = !empty($theme);
        $hasModule = !empty($module);

        // Validate theme or module-specific conditions
        if (!$hasTheme && !$hasModule) {
            return false;
        }

        if ($hasTheme && !$this->configManager->isThemeEnabled($theme)) {
            return false;
        }

        return $this->filterSourceFiles($file);
    }

    /**
     * Filter source files based on predefined patterns.
     */
    private function filterSourceFiles(PackageFile $file): bool
    {
        $deployedFileName = $file->getSourcePath();

        $patterns = $this->getPatterns($file);

        // Combine patterns into a single regex
        $regex = '#(' . implode(
                '|',
                $patterns
            ) . ')#';

        // Check for a match
        return !preg_match(
            $regex,
            $deployedFileName
        ); // Return true if no match is found
    }

    /**
     * Generate file filtering patterns based on the file context.
     */
    private function getPatterns(PackageFile $file): array
    {
        $basePaths = ['view/frontend/web/', 'view/base/web/'];
        $module = $file->getModule();
        $theme = $file->getTheme();

        $patterns = [];

        if (!$theme) {
            foreach ($basePaths as $path) {
                $quotedPath = preg_quote($path, '#');
                $patterns[] = $quotedPath . self::EXCLUDED_MODULE_CONFIG;
                $patterns[] = $quotedPath . self::EXCLUDED_CSS;
                $patterns[] = $quotedPath . self::EXCLUDED_PREPROCESSOR_SOURCES;
                $patterns[] = $quotedPath . ConfigInterface::VUE_COMPONENTS_PATH . '/.*';
                $patterns[] = $quotedPath . ConfigInterface::JS_PATH . '/.*';
                $patterns[] = $quotedPath . self::EXCLUDED_NODE_MODULES;
            }
        } else {
            $quotedModule = preg_quote((string)$module, '#');
            $patterns[] = $quotedModule . '/web/' . self::EXCLUDED_MODULE_CONFIG;
            $patterns[] = $quotedModule . '/web/' . self::EXCLUDED_CSS;
            $patterns[] = $quotedModule . '/web/' . self::EXCLUDED_PREPROCESSOR_SOURCES;
            $patterns[] = $quotedModule . '/web/' . ConfigInterface::VUE_COMPONENTS_PATH . '/.*';
            $patterns[] = $quotedModule . '/web/' . ConfigInterface::JS_PATH . '/.*';
            $patterns[] = $quotedModule . '/web/' . self::EXCLUDED_NODE_MODULES;

            $quotedTheme = preg_quote($theme, '#');
            $patterns[] = $quotedTheme . '/web/' . self::EXCLUDED_THEME_CONFIG;
            $patterns[] = $quotedTheme . '/web/' . self::EXCLUDED_CSS;
            $patterns[] = $quotedTheme . '/web/' . self::EXCLUDED_PREPROCESSOR_SOURCES;
            $patterns[] = $quotedTheme . '/web/' . self::EXCLUDED_NODE_MODULES;
        }

        return $patterns;
    }
}
