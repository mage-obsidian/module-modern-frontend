<?php
/**
 * This file is part of the MageObsidian - ModernFrontend project.
 *
 * SPDX-FileCopyrightText: 2024 Jeanmarcos Juarez
 * SPDX-License-Identifier: MIT
 */
declare(strict_types=1);

namespace MageObsidian\ModernFrontend\Observer\Cms;

use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;
use Magento\Framework\FlagManager;
use MageObsidian\ModernFrontend\Service\Cms\PendingDelta;

class RegenerateDelta implements ObserverInterface
{
    public function __construct(
        private readonly FlagManager $flagManager
    ) {
    }

    public function execute(Observer $observer): void
    {
        $this->flagManager->saveFlag(PendingDelta::FLAG_CODE, time());
    }
}
