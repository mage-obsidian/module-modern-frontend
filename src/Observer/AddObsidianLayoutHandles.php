<?php
/**
 * This file is part of the MageObsidian - ModernFrontend project.
 *
 * SPDX-FileCopyrightText: 2026 Jeanmarcos Juarez
 * SPDX-License-Identifier: MIT
 */
declare(strict_types=1);

namespace MageObsidian\ModernFrontend\Observer;

use Magento\Framework\Event;
use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;
use Magento\Framework\View\LayoutInterface;
use MageObsidian\ModernFrontend\Service\Theme\ObsidianThemeDetector;

class AddObsidianLayoutHandles implements ObserverInterface
{
    public const string DEFAULT_HANDLE = 'mage_obsidian_default';
    public const string ACTION_HANDLE_PREFIX = 'mage_obsidian_';

    public function __construct(
        private readonly ObsidianThemeDetector $themeDetector
    ) {
    }

    public function execute(Observer $observer): void
    {
        if (!$this->themeDetector->isActive()) {
            return;
        }

        $event = $observer->getData('event');
        $layout = $observer->getData('layout') ?? ($event instanceof Event ? $event->getData('layout') : null);
        if (!$layout instanceof LayoutInterface) {
            return;
        }

        $update = $layout->getUpdate();
        $update->addHandle(self::DEFAULT_HANDLE);

        $rawAction = $observer->getData('full_action_name')
            ?? ($event instanceof Event ? $event->getData('full_action_name') : null)
            ?? '';
        $fullActionName = trim((string)$rawAction);
        if ($fullActionName !== '' && $fullActionName !== '__') {
            $update->addHandle(self::ACTION_HANDLE_PREFIX . $fullActionName);
        }
    }
}
