<?php
/**
 * This file is part of the MageObsidian - ModernFrontend project.
 *
 * SPDX-FileCopyrightText: 2026 Jeanmarcos Juarez
 * SPDX-License-Identifier: MIT
 */
declare(strict_types=1);

namespace MageObsidian\ModernFrontend\Test\Unit\Observer;

use Magento\Framework\App\PageCache\Version;
use Magento\Framework\App\Request\Http;
use Magento\Framework\Event\Observer;
use Magento\Framework\Stdlib\Cookie\CookieMetadataFactory;
use Magento\Framework\Stdlib\Cookie\PublicCookieMetadata;
use Magento\Framework\Stdlib\CookieManagerInterface;
use MageObsidian\ModernFrontend\Observer\BumpPrivateContentVersionOnGetLogin;
use MageObsidian\ModernFrontend\Service\Theme\ObsidianThemeDetector;
use PHPUnit\Framework\TestCase;

class BumpPrivateContentVersionOnGetLoginTest extends TestCase
{
    public function testSetsVersionCookieOnGetLoginInObsidianTheme(): void
    {
        $request = $this->createStub(Http::class);
        $request->method('isPost')->willReturn(false);
        $request->method('isSecure')->willReturn(true);

        $detector = $this->createStub(ObsidianThemeDetector::class);
        $detector->method('isActive')->willReturn(true);

        $metadata = new PublicCookieMetadata();
        $metadataFactory = $this->createStub(CookieMetadataFactory::class);
        $metadataFactory->method('createPublicCookieMetadata')->willReturn($metadata);

        $cookieManager = $this->createMock(CookieManagerInterface::class);
        $cookieManager->expects($this->once())
            ->method('setPublicCookie')
            ->with(
                Version::COOKIE_NAME,
                $this->matchesRegularExpression('/^[a-f0-9]{32}$/'),
                $this->callback(static fn (PublicCookieMetadata $meta): bool =>
                    $meta->getPath() === '/'
                    && $meta->getSecure() === true
                    && $meta->getHttpOnly() === false
                    && $meta->getSameSite() === 'Lax'
                )
            );

        $observer = new BumpPrivateContentVersionOnGetLogin($request, $detector, $cookieManager, $metadataFactory);
        $observer->execute(new Observer());
    }

    public function testSkipsPostLoginsAndNonObsidianThemes(): void
    {
        $postRequest = $this->createStub(Http::class);
        $postRequest->method('isPost')->willReturn(true);

        $getRequest = $this->createStub(Http::class);
        $getRequest->method('isPost')->willReturn(false);

        $active = $this->createStub(ObsidianThemeDetector::class);
        $active->method('isActive')->willReturn(true);

        $inactive = $this->createStub(ObsidianThemeDetector::class);
        $inactive->method('isActive')->willReturn(false);

        $metadataFactory = $this->createStub(CookieMetadataFactory::class);
        $cookieManager = $this->createMock(CookieManagerInterface::class);
        $cookieManager->expects($this->never())->method('setPublicCookie');

        (new BumpPrivateContentVersionOnGetLogin($postRequest, $active, $cookieManager, $metadataFactory))
            ->execute(new Observer());
        (new BumpPrivateContentVersionOnGetLogin($getRequest, $inactive, $cookieManager, $metadataFactory))
            ->execute(new Observer());
    }
}
