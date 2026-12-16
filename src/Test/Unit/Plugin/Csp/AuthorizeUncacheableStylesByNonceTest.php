<?php
/**
 * This file is part of the MageObsidian - ModernFrontend project.
 *
 * SPDX-FileCopyrightText: 2026 Jeanmarcos Juarez
 * SPDX-License-Identifier: MIT
 */
declare(strict_types=1);

namespace MageObsidian\ModernFrontend\Test\Unit\Plugin\Csp;

use Magento\Csp\Api\Data\PolicyInterface;
use Magento\Csp\Helper\CspNonceProvider;
use Magento\Csp\Helper\InlineUtil;
use Magento\Csp\Model\Collector\DynamicCollector;
use Magento\Csp\Model\Policy\FetchPolicy;
use Magento\Framework\View\Helper\SecureHtmlRender\TagData;
use MageObsidian\ModernFrontend\Plugin\Csp\AuthorizeUncacheableStylesByNonce;
use MageObsidian\ModernFrontend\Service\Csp\InlineStylePolicy;
use MageObsidian\ModernFrontend\Service\Csp\ResponseCacheability;
use MageObsidian\ModernFrontend\Service\RenderContext;
use MageObsidian\ModernFrontend\Service\Theme\ObsidianThemeDetector;
use PHPUnit\Framework\TestCase;

class AuthorizeUncacheableStylesByNonceTest extends TestCase
{
    private const string RAW_NONCE = '0123456789abcdef0123456789abcdef';

    private array $collected = [];

    private array $proceeded = [];

    protected function setUp(): void
    {
        $this->collected = [];
        $this->proceeded = [];
    }

    public function testAuthorizesStyleByNonceStrictlyOnNonCacheableResponses(): void
    {
        $css = '@font-face { font-family: "Inter"; src: url("https://fonts.cdn.test/inter.woff2"); } a { color: red; }';
        $tag = new TagData('style', ['media' => 'screen'], $css, false);
        $encodedNonce = base64_encode(self::RAW_NONCE);

        $result = $this->plugin(storable: false)
            ->aroundProcessTag($this->createStub(InlineUtil::class), $this->proceed(), $tag);

        $this->assertSame([], $this->proceeded);
        $this->assertSame($encodedNonce, $result->getAttributes()['nonce'] ?? null);
        $this->assertSame('screen', $result->getAttributes()['media'] ?? null);
        $this->assertCount(1, $this->collected);

        $policy = $this->collected[0];
        $this->assertInstanceOf(FetchPolicy::class, $policy);
        $this->assertSame('style-src', $policy->getId());
        $this->assertSame(['https://fonts.cdn.test'], $policy->getHostSources());
        $this->assertSame([], $policy->getHashes());
        $this->assertStringContainsString("'nonce-{$encodedNonce}'", $policy->getValue());
    }

    public function testNeverUsesStyleNonceOnCacheableResponses(): void
    {
        $tag = new TagData('style', [], 'a { color: red; }', false);

        $result = $this->plugin(storable: true)
            ->aroundProcessTag($this->createStub(InlineUtil::class), $this->proceed(), $tag);

        $this->assertSame([$tag], $this->proceeded);
        $this->assertArrayNotHasKey('nonce', $result->getAttributes());
        $this->assertSame([], $this->collected);
    }

    public function testLeavesScriptTagsInlineAllowedStylesNonObsidianAndEmailsUntouched(): void
    {
        $script = new TagData('script', [], 'window.x = 1;', false);
        $style = new TagData('style', [], 'a { color: red; }', false);

        $this->plugin(storable: false)
            ->aroundProcessTag($this->createStub(InlineUtil::class), $this->proceed(), $script);
        $this->plugin(obsidian: false, storable: false)
            ->aroundProcessTag($this->createStub(InlineUtil::class), $this->proceed(), $style);
        $this->plugin(inlineAllowed: true, storable: false)
            ->aroundProcessTag($this->createStub(InlineUtil::class), $this->proceed(), $style);

        $this->assertCount(3, $this->proceeded);
        $this->assertSame([], $this->collected);

        $emailContext = new RenderContext();
        $emailContext->enterEmail();
        $emailResult = $this->plugin(storable: false, renderContext: $emailContext)
            ->aroundProcessTag($this->createStub(InlineUtil::class), $this->proceed(), $style);

        $this->assertSame($style, $emailResult);
        $this->assertCount(3, $this->proceeded);
        $this->assertSame([], $this->collected);
    }

    private function proceed(): callable
    {
        return function (TagData $data): TagData {
            $this->proceeded[] = $data;
            return $data;
        };
    }

    private function plugin(
        bool $obsidian = true,
        bool $inlineAllowed = false,
        bool $storable = true,
        ?RenderContext $renderContext = null
    ): AuthorizeUncacheableStylesByNonce {
        $detector = $this->createStub(ObsidianThemeDetector::class);
        $detector->method('isActive')->willReturn($obsidian);

        $inlinePolicy = $this->createStub(InlineStylePolicy::class);
        $inlinePolicy->method('allowsInlineStyles')->willReturn($inlineAllowed);

        $cacheability = $this->createStub(ResponseCacheability::class);
        $cacheability->method('mayBeStored')->willReturn($storable);

        $nonceProvider = $this->createStub(CspNonceProvider::class);
        $nonceProvider->method('generateNonce')->willReturn(base64_encode(self::RAW_NONCE));

        $collector = $this->createStub(DynamicCollector::class);
        $collector->method('add')->willReturnCallback(function (PolicyInterface $policy): void {
            $this->collected[] = $policy;
        });

        return new AuthorizeUncacheableStylesByNonce(
            $detector,
            $inlinePolicy,
            $cacheability,
            $nonceProvider,
            $collector,
            $renderContext ?? new RenderContext()
        );
    }
}
