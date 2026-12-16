<?php
/**
 * This file is part of the MageObsidian - ModernFrontend project.
 *
 * SPDX-FileCopyrightText: 2026 Jeanmarcos Juarez
 * SPDX-License-Identifier: MIT
 */
declare(strict_types=1);

namespace MageObsidian\ModernFrontend\Observer;

use Magento\Framework\App\PageCache\Version;
use Magento\Framework\App\Request\Http;
use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;
use Magento\Framework\Stdlib\Cookie\CookieMetadataFactory;
use Magento\Framework\Stdlib\CookieManagerInterface;
use MageObsidian\ModernFrontend\Service\Theme\ObsidianThemeDetector;

class BumpPrivateContentVersionOnGetLogin implements ObserverInterface
{
    public function __construct(
        private readonly Http $request,
        private readonly ObsidianThemeDetector $themeDetector,
        private readonly CookieManagerInterface $cookieManager,
        private readonly CookieMetadataFactory $cookieMetadataFactory
    ) {
    }

    public function execute(Observer $observer): void
    {
        if ($this->request->isPost() || !$this->themeDetector->isActive()) {
            return;
        }

        $metadata = $this->cookieMetadataFactory->createPublicCookieMetadata()
            ->setDuration(Version::COOKIE_PERIOD)
            ->setPath('/')
            ->setSecure($this->request->isSecure())
            ->setHttpOnly(false)
            ->setSameSite('Lax');

        $this->cookieManager->setPublicCookie(
            Version::COOKIE_NAME,
            bin2hex(random_bytes(16)),
            $metadata
        );
    }
}
