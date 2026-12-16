<?php
/**
 * This file is part of the MageObsidian - ModernFrontend project.
 *
 * SPDX-FileCopyrightText: 2024 Jeanmarcos Juarez
 * SPDX-License-Identifier: MIT
 */
declare(strict_types=1);

namespace MageObsidian\ModernFrontend\Setup;

use MageObsidian\ModernFrontend\Api\ConfigManagerInterface;
use MageObsidian\ModernFrontend\Service\ConfigManager;
use Magento\Framework\Exception\FileSystemException;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Setup\InstallDataInterface;
use Magento\Framework\Setup\ModuleContextInterface;
use Magento\Framework\Setup\ModuleDataSetupInterface;
use Psr\Log\LoggerInterface;
use Throwable;

class RecurringData implements InstallDataInterface
{
    public function __construct(
        private readonly ConfigManagerInterface $configManager,
        private readonly LoggerInterface $logger
    ) {
    }

    public function install(ModuleDataSetupInterface $setup, ModuleContextInterface $context): void
    {
        $paths = $this->configManager->getConfigFilePath();
        $phpPath = $paths['php'];
        $etcDir = $phpPath !== '' ? dirname($phpPath) : '';

        if ($etcDir !== '' && is_dir($etcDir) && !is_writable($etcDir)) {
            $this->handleReadOnlyFailure(sprintf('directory "%s" is read-only', $etcDir));
            return;
        }

        try {
            $this->configManager->generate();
        } catch (FileSystemException $e) {
            $this->handleReadOnlyFailure($e->getMessage(), $e);
        }
    }

    private function handleReadOnlyFailure(string $reason, ?Throwable $previous = null): void
    {
        if ($this->hasValidExistingContract()) {
            $this->logger->warning(
                'MageObsidian: the frontend contract was not regenerated ('
                . $reason
                . '). Run bin/magento mage-obsidian:frontend:config --generate.'
            );
            return;
        }

        throw new LocalizedException(
            __(
                'MageObsidian: cannot write frontend contract to read-only app/etc and no valid pre-built contract exists (%1). '
                . 'Run "bin/magento mage-obsidian:frontend:config --generate" in the build phase.',
                $reason
            ),
            $previous instanceof \Exception ? $previous : null
        );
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
                && is_array($contract['modules'] ?? null)
                && is_array($contract['themes'] ?? null);
        } catch (Throwable) {
            return false;
        }
    }
}
