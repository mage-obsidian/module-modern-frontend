<?php
/**
 * This file is part of the MageObsidian - ModernFrontend project.
 *
 * SPDX-FileCopyrightText: 2024 Jeanmarcos Juarez
 * SPDX-License-Identifier: MIT
 */
declare(strict_types=1);

namespace MageObsidian\ModernFrontend\Test\Unit\Service\Cms;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\Filesystem\DirectoryList;
use Magento\Framework\Exception\FileSystemException;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Filesystem\Driver\File;
use Magento\Framework\Phrase;
use MageObsidian\ModernFrontend\Service\Cms\TailwindCli;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Symfony\Component\Process\Exception\ProcessTimedOutException;
use Symfony\Component\Process\Process;

/**
 * Resolving the binary and refusing to run without it are the parts that decide
 * whether saving a page can break. Actually invoking Tailwind is covered by the
 * end-to-end run, not here — a unit test that shells out is a unit test that
 * fails on someone else's machine.
 */
class TailwindCliTest extends TestCase
{
    private ScopeConfigInterface&Stub $scopeConfig;
    private File&Stub $fileDriver;
    private LoggerInterface&Stub $logger;
    private string $sandbox = '';
    private string $root = '';
    private string $outside = '';
    private string $binary = '';

    protected function setUp(): void
    {
        $this->scopeConfig = $this->createStub(ScopeConfigInterface::class);
        $this->fileDriver = $this->createStub(File::class);
        $this->logger = $this->createStub(LoggerInterface::class);

        $repoRoot = is_dir(dirname(__DIR__, 7) . '/packages') ? dirname(__DIR__, 7) : dirname(__DIR__, 5);
        $base = $repoRoot . '/.claude-tmp';
        if (!is_dir($base)) {
            mkdir($base, 0o775, true);
        }
        $this->sandbox = $base . '/tailwind-cli-' . bin2hex(random_bytes(6));
        $this->root = $this->sandbox . '/magento';
        $this->outside = $this->sandbox . '/outside';
        mkdir($this->root . '/bin', 0o775, true);
        mkdir($this->root . '/var', 0o775, true);
        mkdir($this->outside, 0o775, true);
        $this->root = (string)realpath($this->root);
        $this->outside = (string)realpath($this->outside);
    }

    protected function tearDown(): void
    {
        if ($this->sandbox !== '' && is_dir($this->sandbox)) {
            $this->removeDir($this->sandbox);
        }
    }

    private function removeDir(string $dir): void
    {
        foreach (scandir($dir) ?: [] as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }
            $path = $dir . '/' . $entry;
            if (is_link($path) || !is_dir($path)) {
                unlink($path);
                continue;
            }
            $this->removeDir($path);
        }
        rmdir($dir);
    }

    private function cli(): TailwindCli
    {
        $directoryList = $this->createStub(DirectoryList::class);
        $directoryList->method('getRoot')->willReturn($this->root);
        $directoryList->method('getPath')->willReturn($this->root . '/var');

        return new TailwindCli($this->scopeConfig, $directoryList, $this->fileDriver, $this->logger);
    }

    private function binary(int $mode): string
    {
        $this->binary = $this->root . '/bin/tailwindcss';
        file_put_contents($this->binary, "#!/bin/sh\n");
        chmod($this->binary, $mode);
        $this->scopeConfig->method('getValue')->willReturn($this->binary);
        $this->fileDriver->method('isExists')->willReturn(true);
        $this->fileDriver->method('isDirectory')->willReturn(true);

        return $this->binary;
    }

    private function cliRunning(Process $process): TailwindCli
    {
        $directoryList = $this->createStub(DirectoryList::class);
        $directoryList->method('getRoot')->willReturn($this->root);
        $directoryList->method('getPath')->willReturn($this->root . '/var');

        return new class ($this->scopeConfig, $directoryList, $this->fileDriver, $this->logger, $process) extends TailwindCli {
            public function __construct(
                ScopeConfigInterface $scopeConfig,
                DirectoryList $directoryList,
                File $fileDriver,
                LoggerInterface $logger,
                private readonly Process $stub
            ) {
                parent::__construct($scopeConfig, $directoryList, $fileDriver, $logger);
            }

            protected function createProcess(array $command): Process
            {
                return $this->stub;
            }
        };
    }

    public function testDefaultsToBinTailwindcssInTheMagentoRoot(): void
    {
        $this->scopeConfig->method('getValue')->willReturn(null);

        $this->assertSame($this->root . '/bin/tailwindcss', $this->cli()->getBinaryPath());
    }

    public function testAConfiguredRelativePathIsResolvedFromTheRoot(): void
    {
        $this->scopeConfig->method('getValue')->willReturn('tools/tw');

        $this->assertSame($this->root . '/tools/tw', $this->cli()->getBinaryPath());
    }

    public function testAConfiguredAbsolutePathInsideTheRootIsResolvedViaRealpath(): void
    {
        mkdir($this->root . '/tools', 0o775, true);
        $inside = $this->root . '/tools/tw';
        file_put_contents($inside, "#!/bin/sh\n");
        $this->scopeConfig->method('getValue')->willReturn($this->root . '/bin/../tools/tw');

        $this->assertSame($inside, $this->cli()->getBinaryPath());
    }

    public function testRejectsConfiguredAbsolutePathOutsideMagentoRoot(): void
    {
        $outsideBin = $this->outside . '/tailwindcss';
        file_put_contents($outsideBin, "#!/bin/sh\n");
        $this->scopeConfig->method('getValue')->willReturn($outsideBin);

        $this->expectException(LocalizedException::class);
        $this->expectExceptionMessage('outside the Magento root');
        $this->cli()->getBinaryPath();
    }

    public function testRejectsParentTraversalEscapingMagentoRoot(): void
    {
        $this->scopeConfig->method('getValue')->willReturn('../outside/tailwindcss');

        $this->expectException(LocalizedException::class);
        $this->expectExceptionMessage('outside the Magento root');
        $this->cli()->getBinaryPath();
    }

    public function testRejectsNonExistentParentTraversalEscapingMagentoRoot(): void
    {
        $this->scopeConfig->method('getValue')->willReturn('nonexistent/../../outside/tailwindcss');

        $this->expectException(LocalizedException::class);
        $this->expectExceptionMessage('outside the Magento root');
        $this->cli()->getBinaryPath();
    }

    public function testRejectsSymlinkEscapingMagentoRoot(): void
    {
        $outsideBin = $this->outside . '/tailwindcss';
        file_put_contents($outsideBin, "#!/bin/sh\n");
        chmod($outsideBin, 0o755);
        symlink($outsideBin, $this->root . '/bin/tailwindcss');
        $this->scopeConfig->method('getValue')->willReturn(null);

        $this->expectException(LocalizedException::class);
        $this->expectExceptionMessage('outside the Magento root');
        $this->cli()->getBinaryPath();
    }

    public function testAcceptsSymlinkPointingToTargetInsideMagentoRoot(): void
    {
        mkdir($this->root . '/tools', 0o775, true);
        $target = $this->root . '/tools/tailwindcss-linux-x64';
        file_put_contents($target, "#!/bin/sh\n");
        chmod($target, 0o755);
        symlink($target, $this->root . '/bin/tailwindcss');
        $this->scopeConfig->method('getValue')->willReturn(null);

        $this->assertSame($target, $this->cli()->getBinaryPath());
    }

    public function testIsNotAvailableWhenTheBinaryIsMissing(): void
    {
        $this->scopeConfig->method('getValue')->willReturn(null);
        $this->fileDriver->method('isExists')->willReturn(false);

        $cli = $this->cli();

        $this->assertFalse($cli->isAvailable());
        $this->assertSame('', $cli->getVersion());
    }

    public function testCompilingWithoutTheBinaryIsAFailureNotAnEmptyDelta(): void
    {
        $this->scopeConfig->method('getValue')->willReturn(null);
        $this->fileDriver = $this->createMock(File::class);
        $this->fileDriver->method('isExists')->willReturn(false);
        $this->fileDriver->expects($this->never())->method('filePutContents');

        $this->assertNull($this->cli()->compile(['p-4'], '/theme/theme.source.css'));
    }

    public function testABinaryThatCannotBeExecutedIsAFailure(): void
    {
        $this->binary(0644);

        $this->assertNull($this->cli()->compile(['p-4'], '/theme/theme.source.css'));
    }

    public function testAProcessThatFailsIsAFailure(): void
    {
        $this->binary(0755);
        $process = $this->createStub(Process::class);
        $process->method('isSuccessful')->willReturn(false);
        $process->method('getErrorOutput')->willReturn('boom');
        $this->logger = $this->createMock(LoggerInterface::class);
        $this->logger->expects($this->once())->method('warning');

        $this->assertNull($this->cliRunning($process)->compile(['p-4'], '/theme/theme.source.css'));
    }

    public function testATimeoutIsAFailure(): void
    {
        $this->binary(0755);
        $process = $this->createStub(Process::class);
        $process->method('run')->willThrowException(
            new ProcessTimedOutException($process, ProcessTimedOutException::TYPE_GENERAL)
        );

        $this->assertNull($this->cliRunning($process)->compile(['p-4'], '/theme/theme.source.css'));
    }

    public function testACleanupThatFailsDoesNotLoseTheCompiledCss(): void
    {
        $this->binary(0755);
        $process = $this->createStub(Process::class);
        $process->method('isSuccessful')->willReturn(true);
        $this->fileDriver->method('fileGetContents')->willReturn('.p-4{padding:1rem}');
        $this->fileDriver->method('deleteFile')->willThrowException(new FileSystemException(new Phrase('locked')));
        $this->logger = $this->createMock(LoggerInterface::class);
        $this->logger->expects($this->atLeastOnce())->method('warning');

        $this->assertSame('.p-4{padding:1rem}', $this->cliRunning($process)->compile(['p-4'], '/theme/theme.source.css'));
    }

    public function testASuccessfulRunReturnsTheCss(): void
    {
        $this->binary(0755);
        $process = $this->createStub(Process::class);
        $process->method('isSuccessful')->willReturn(true);
        $this->fileDriver->method('fileGetContents')->willReturn('.p-4{padding:1rem}');

        $this->assertSame('.p-4{padding:1rem}', $this->cliRunning($process)->compile(['p-4'], '/theme/theme.source.css'));
    }

    public function testCompilingNothingSkipsTheBinaryEntirely(): void
    {
        $this->scopeConfig->method('getValue')->willReturn(null);
        $this->fileDriver = $this->createMock(File::class);
        $this->fileDriver->expects($this->never())->method('isExists');

        $this->assertSame('', $this->cli()->compile([], '/theme/theme.source.css'));
    }
}
