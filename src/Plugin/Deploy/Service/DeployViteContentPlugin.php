<?php
/**
 * This file is part of the MageObsidian - ModernFrontend project.
 *
 * SPDX-FileCopyrightText: 2024 Jeanmarcos Juarez
 * SPDX-License-Identifier: MIT
 */
declare(strict_types=1);

namespace MageObsidian\ModernFrontend\Plugin\Deploy\Service;

use Magento\Deploy\Console\DeployStaticOptions;
use Magento\Deploy\Service\DeployStaticContent;
use Magento\Framework\App\Filesystem\DirectoryList;
use Magento\Framework\Exception\FileSystemException;
use Magento\Framework\Exception\LocalizedException;
use MageObsidian\ModernFrontend\Api\ConfigManagerInterface;
use MageObsidian\ModernFrontend\Model\Deploy\ConsoleOutputProvider;
use MageObsidian\ModernFrontend\Model\Deploy\DeployTargets;
use MageObsidian\ModernFrontend\Model\Deploy\ViteBuildPreflight;
use MageObsidian\ModernFrontend\Model\Deploy\ViteBuildRunner;
use MageObsidian\ModernFrontend\Model\Deploy\ViteOutputVerifier;
use MageObsidian\ModernFrontend\Service\ConfigManager;
use Symfony\Component\Console\Output\OutputInterface;
use Throwable;

/**
 * Drives the Vite build before Magento materializes static content.
 *
 * The Vite bundle is locale-agnostic, so it is built once per modern theme and
 * written to the theme source (`web/generated`). Magento's native deploy
 * pipeline then publishes that output to `pub/static/<area>/<theme>/<locale>/`
 * for every locale on its own — this plugin only produces the bundle, it does
 * not copy anything to pub/static.
 */
class DeployViteContentPlugin
{
    public const AVAILABLE_AREAS = ['frontend', 'all'];
    public const string SKIP_BUILD_ENV_VAR = 'MAGE_OBSIDIAN_SKIP_VITE_BUILD';
    private const string OUTPUT_DIR = '/web/generated';

    private readonly ConsoleOutputProvider $outputProvider;

    public function __construct(
        private readonly ConfigManagerInterface $configManager,
        private readonly DeployTargets $deployTargets,
        private readonly ViteBuildRunner $runner,
        private readonly ViteBuildPreflight $preflight,
        private readonly DirectoryList $directoryList,
        private readonly ?OutputInterface $output = null,
        ?ConsoleOutputProvider $outputProvider = null,
        private readonly ?ViteOutputVerifier $verifier = null
    ) {
        $this->outputProvider = $outputProvider ?? new ConsoleOutputProvider();
    }

    /**
     * @throws LocalizedException
     * @SuppressWarnings(PHPMD.UnusedFormalParameter)
     */
    public function beforeDeploy(DeployStaticContent $subject, array $options): array
    {
        if (
            $options[DeployStaticOptions::NO_JAVASCRIPT] === true ||
            !$this->hasFrontendArea($options[DeployStaticOptions::AREA]) ||
            $this->hasFrontendArea($options[DeployStaticOptions::EXCLUDE_AREA])
        ) {
            return [$options];
        }

        $skipBuild = self::isBuildSkipped(getenv(self::SKIP_BUILD_ENV_VAR));
        try {
            $contractThemes = $this->configManager->generate()['themes'] ?? [];
        } catch (FileSystemException $e) {
            if (!$skipBuild || !$this->hasValidExistingContract()) {
                throw $e;
            }
            $contractThemes = $this->configManager->get()['themes'] ?? [];
        }

        if ($skipBuild) {
            $this->verifier?->assertValidPrebuilt();
            $this->resolveOutput()->writeln(sprintf(
                '<comment>%s is set: the Vite build is skipped. The frontend contract was regenerated.</comment>',
                self::SKIP_BUILD_ENV_VAR
            ));
            return [$options];
        }

        $themes = array_values(array_filter(
            array_keys($contractThemes),
            fn (string $theme): bool => $this->deployTargets->includesTheme($theme, $options)
        ));
        if ($themes === []) {
            $this->resolveOutput()->writeln(
                '<comment>No MageObsidian theme is included in this deploy: nothing to build.</comment>'
            );
            return [$options];
        }

        $this->preflight->assertWritable(
            $this->directoryList->getRoot() . '/' . ViteBuildRunner::VITE_DIR,
            array_map(fn (string $theme): string => $contractThemes[$theme]['src'] . self::OUTPUT_DIR, $themes)
        );

        $this->resolveOutput()->writeln('<info>Starting Mage Obsidian Vite build generation...</info>');
        if (count($themes) === count($contractThemes)) {
            $this->runner->build();
        } else {
            foreach ($themes as $theme) {
                $this->runner->build($theme);
            }
        }
        $this->resolveOutput()->writeln('<info>Mage Obsidian Vite build generation finished.</info>');

        return [$options];
    }

    public static function isBuildSkipped(string|false $raw): bool
    {
        return $raw !== false && filter_var($raw, FILTER_VALIDATE_BOOLEAN);
    }

    private function resolveOutput(): OutputInterface
    {
        return $this->output ?? $this->outputProvider->get();
    }

    /**
     * @param string[] $areas
     */
    private function hasFrontendArea(array $areas): bool
    {
        foreach ($areas as $area) {
            if (in_array($area, self::AVAILABLE_AREAS, true)) {
                return true;
            }
        }
        return false;
    }

    private function hasValidExistingContract(): bool
    {
        if ($this->configManager instanceof ConfigManager) {
            return $this->configManager->hasValidConfig();
        }

        try {
            if (!$this->configManager->hasConfig()) {
                return false;
            }
            $contract = $this->configManager->get();
            return is_string($contract['schema_version'] ?? null)
                && $contract['schema_version'] !== ''
                && is_array($contract['themes'] ?? null);
        } catch (Throwable) {
            return false;
        }
    }
}
