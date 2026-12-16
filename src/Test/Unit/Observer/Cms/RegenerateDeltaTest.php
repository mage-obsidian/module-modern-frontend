<?php
/**
 * This file is part of the MageObsidian - ModernFrontend project.
 *
 * SPDX-FileCopyrightText: 2024 Jeanmarcos Juarez
 * SPDX-License-Identifier: MIT
 */
declare(strict_types=1);

namespace MageObsidian\ModernFrontend\Test\Unit\Observer\Cms;

use Magento\Framework\Event\Observer;
use Magento\Framework\FlagManager;
use MageObsidian\ModernFrontend\Observer\Cms\RegenerateDelta;
use MageObsidian\ModernFrontend\Service\Cms\PendingDelta;
use PHPUnit\Framework\TestCase;

class RegenerateDeltaTest extends TestCase
{
    public function testMarksDirtyFlagViaFlagManagerWithoutRunningTailwind(): void
    {
        $flagManager = $this->createMock(FlagManager::class);
        $flagManager->expects($this->once())
            ->method('saveFlag')
            ->with(
                PendingDelta::FLAG_CODE,
                $this->callback(static fn(mixed $value): bool => is_int($value) && $value > 0)
            )
            ->willReturn(true);

        (new RegenerateDelta($flagManager))->execute(new Observer());
    }
}
