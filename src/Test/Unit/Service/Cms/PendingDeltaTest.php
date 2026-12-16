<?php
/**
 * This file is part of the MageObsidian - ModernFrontend project.
 *
 * SPDX-FileCopyrightText: 2024 Jeanmarcos Juarez
 * SPDX-License-Identifier: MIT
 */
declare(strict_types=1);

namespace MageObsidian\ModernFrontend\Test\Unit\Service\Cms;

use Magento\Framework\FlagManager;
use MageObsidian\ModernFrontend\Service\Cms\DeltaStylesheet;
use MageObsidian\ModernFrontend\Service\Cms\PendingDelta;
use PHPUnit\Framework\TestCase;

class PendingDeltaTest extends TestCase
{
    public function testSkipsCompilationWhenDirtyFlagIsNotSet(): void
    {
        $flagManager = $this->createMock(FlagManager::class);
        $flagManager->method('getFlagData')->with(PendingDelta::FLAG_CODE)->willReturn(null);
        $flagManager->expects($this->never())->method('deleteFlag');

        $delta = $this->createMock(DeltaStylesheet::class);
        $delta->expects($this->never())->method('regenerate');

        $pending = new PendingDelta($flagManager, $delta);

        $this->assertFalse($pending->isPending());
        $this->assertNull($pending->compileIfPending());
    }

    public function testCompilesAndClearsDirtyFlagWhenRegenerationSucceeds(): void
    {
        $flagManager = $this->createMock(FlagManager::class);
        $flagManager->method('getFlagData')->with(PendingDelta::FLAG_CODE)->willReturn(1_700_000_000);
        $flagManager->expects($this->once())->method('deleteFlag')->with(PendingDelta::FLAG_CODE)->willReturn(true);

        $delta = $this->createMock(DeltaStylesheet::class);
        $delta->expects($this->once())->method('regenerate')->willReturn([
            'classes' => 3,
            'unresolved' => [],
            'bytes' => 120,
            'themes' => 1,
            'failed' => 0,
            'skipped' => false,
        ]);

        $result = (new PendingDelta($flagManager, $delta))->compileIfPending();

        $this->assertNotNull($result);
        $this->assertTrue($result['cleared']);
        $this->assertSame(3, $result['classes']);
    }

    public function testRetainsDirtyFlagWhenThemeCompilationFails(): void
    {
        $flagManager = $this->createMock(FlagManager::class);
        $flagManager->method('getFlagData')->with(PendingDelta::FLAG_CODE)->willReturn(1_700_000_000);
        $flagManager->expects($this->never())->method('deleteFlag');

        $delta = $this->createMock(DeltaStylesheet::class);
        $delta->expects($this->once())->method('regenerate')->willReturn([
            'classes' => 0,
            'unresolved' => [],
            'bytes' => 0,
            'themes' => 1,
            'failed' => 1,
            'skipped' => false,
        ]);

        $result = (new PendingDelta($flagManager, $delta))->compileIfPending();

        $this->assertNotNull($result);
        $this->assertFalse($result['cleared']);
    }

    public function testRetainsDirtyFlagWhenRegenerationIsSkippedDueToLock(): void
    {
        $flagManager = $this->createMock(FlagManager::class);
        $flagManager->method('getFlagData')->with(PendingDelta::FLAG_CODE)->willReturn(1_700_000_000);
        $flagManager->expects($this->never())->method('deleteFlag');

        $delta = $this->createMock(DeltaStylesheet::class);
        $delta->expects($this->once())->method('regenerate')->willReturn([
            'classes' => 0,
            'unresolved' => [],
            'bytes' => 0,
            'themes' => 0,
            'failed' => 0,
            'skipped' => true,
        ]);

        $result = (new PendingDelta($flagManager, $delta))->compileIfPending();

        $this->assertNotNull($result);
        $this->assertFalse($result['cleared']);
    }
}
