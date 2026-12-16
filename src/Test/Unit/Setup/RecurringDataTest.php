<?php
/**
 * This file is part of the MageObsidian - ModernFrontend project.
 *
 * SPDX-FileCopyrightText: 2024 Jeanmarcos Juarez
 * SPDX-License-Identifier: MIT
 */
declare(strict_types=1);

namespace MageObsidian\ModernFrontend\Test\Unit\Setup;

use MageObsidian\ModernFrontend\Api\ConfigManagerInterface;
use MageObsidian\ModernFrontend\Setup\RecurringData;
use Magento\Framework\Exception\FileSystemException;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Phrase;
use Magento\Framework\Setup\ModuleContextInterface;
use Magento\Framework\Setup\ModuleDataSetupInterface;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

class RecurringDataTest extends TestCase
{
    private string $sandbox;

    protected function setUp(): void
    {
        $base = dirname(__DIR__, 6) . '/.claude-tmp';
        if (!is_dir($base)) {
            mkdir($base, 0o775, true);
        }
        $this->sandbox = $base . '/recurring-data-' . bin2hex(random_bytes(6));
        mkdir($this->sandbox . '/app/etc', 0o775, true);
    }

    protected function tearDown(): void
    {
        if (is_dir($this->sandbox . '/app/etc')) {
            chmod($this->sandbox . '/app/etc', 0o775);
        }
        if (is_dir($this->sandbox)) {
            exec('rm -rf ' . escapeshellarg($this->sandbox));
        }
    }

    public function testInstallRegeneratesContractWhenAppEtcIsWritable(): void
    {
        $configManager = $this->createMock(ConfigManagerInterface::class);
        $configManager->method('getConfigFilePath')->willReturn([
            'php' => $this->sandbox . '/app/etc/mage_obsidian_frontend_modules.php',
            'json' => $this->sandbox . '/app/etc/mage_obsidian_frontend_modules.json',
        ]);
        $configManager->expects($this->once())->method('generate')->willReturn([]);

        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->never())->method('warning');

        $recurring = new RecurringData($configManager, $logger);
        $recurring->install(
            $this->createStub(ModuleDataSetupInterface::class),
            $this->createStub(ModuleContextInterface::class)
        );
    }

    public function testInstallLogsWarningAndSucceedsOnReadOnlyAppEtcWhenValidContractExists(): void
    {
        chmod($this->sandbox . '/app/etc', 0o555);

        $configManager = $this->createMock(ConfigManagerInterface::class);
        $configManager->method('getConfigFilePath')->willReturn([
            'php' => $this->sandbox . '/app/etc/mage_obsidian_frontend_modules.php',
            'json' => $this->sandbox . '/app/etc/mage_obsidian_frontend_modules.json',
        ]);
        $configManager->expects($this->never())->method('generate');
        $configManager->method('hasConfig')->willReturn(true);
        $configManager->method('get')->willReturn([
            'schema_version' => '1.2.0',
            'modules' => [],
            'themes' => [],
        ]);

        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->once())
            ->method('warning')
            ->with($this->stringContains('MageObsidian: the frontend contract was not regenerated'));

        $recurring = new RecurringData($configManager, $logger);
        $recurring->install(
            $this->createStub(ModuleDataSetupInterface::class),
            $this->createStub(ModuleContextInterface::class)
        );
    }

    public function testInstallCatchesFileSystemWriteExceptionAndWarnsWhenValidContractExists(): void
    {
        $configManager = $this->createMock(ConfigManagerInterface::class);
        $configManager->method('getConfigFilePath')->willReturn([
            'php' => '/virtual-readonly/app/etc/mage_obsidian_frontend_modules.php',
            'json' => '/virtual-readonly/app/etc/mage_obsidian_frontend_modules.json',
        ]);
        $configManager->expects($this->once())
            ->method('generate')
            ->willThrowException(new FileSystemException(new Phrase('Read-only file system')));
        $configManager->method('hasConfig')->willReturn(true);
        $configManager->method('get')->willReturn([
            'schema_version' => '1.2.0',
            'modules' => [],
            'themes' => [],
        ]);

        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->once())
            ->method('warning')
            ->with($this->stringContains('Read-only file system'));

        $recurring = new RecurringData($configManager, $logger);
        $recurring->install(
            $this->createStub(ModuleDataSetupInterface::class),
            $this->createStub(ModuleContextInterface::class)
        );
    }

    public function testInstallFailsLoudlyOnReadOnlyAppEtcWhenNoValidContractExists(): void
    {
        chmod($this->sandbox . '/app/etc', 0o555);

        $configManager = $this->createStub(ConfigManagerInterface::class);
        $configManager->method('getConfigFilePath')->willReturn([
            'php' => $this->sandbox . '/app/etc/mage_obsidian_frontend_modules.php',
            'json' => $this->sandbox . '/app/etc/mage_obsidian_frontend_modules.json',
        ]);
        $configManager->method('hasConfig')->willReturn(false);

        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->never())->method('warning');

        $recurring = new RecurringData($configManager, $logger);

        $this->expectException(LocalizedException::class);
        $this->expectExceptionMessage('mage-obsidian:frontend:config --generate');

        $recurring->install(
            $this->createStub(ModuleDataSetupInterface::class),
            $this->createStub(ModuleContextInterface::class)
        );
    }
}
