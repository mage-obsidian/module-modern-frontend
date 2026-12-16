<?php
/**
 * This file is part of the MageObsidian - ModernFrontend project.
 *
 * SPDX-FileCopyrightText: 2024 Jeanmarcos Juarez
 * SPDX-License-Identifier: MIT
 */
declare(strict_types=1);

namespace MageObsidian\ModernFrontend\Test\Unit\Cron;

use MageObsidian\ModernFrontend\Cron\CompilePendingCmsDelta;
use MageObsidian\ModernFrontend\Service\Cms\PendingDelta;
use PHPUnit\Framework\TestCase;

class CompilePendingCmsDeltaTest extends TestCase
{
    public function testDelegatesToPendingDeltaCompiler(): void
    {
        $pendingDelta = $this->createMock(PendingDelta::class);
        $pendingDelta->expects($this->once())->method('compileIfPending')->willReturn(null);

        (new CompilePendingCmsDelta($pendingDelta))->execute();
    }
}
