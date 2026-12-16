<?php
/**
 * This file is part of the MageObsidian - ModernFrontend project.
 *
 * SPDX-FileCopyrightText: 2026 Jeanmarcos Juarez
 * SPDX-License-Identifier: MIT
 */
declare(strict_types=1);

namespace MageObsidian\ModernFrontend\Test\Unit\Service\Csp;

use Magento\Csp\Helper\CspNonceProvider;
use Magento\Csp\Helper\InlineUtil;
use Magento\Csp\Model\Collector\ConfigCollector;
use Magento\Csp\Model\Collector\DynamicCollector;
use Magento\Csp\Model\Collector\FetchPolicyMerger;
use Magento\Csp\Model\Policy\FetchPolicy;
use Magento\Framework\Escaper;
use Magento\Framework\Filter\Template;
use Magento\Framework\Math\Random;
use Magento\Framework\View\Helper\SecureHtmlRender\HtmlRenderer;
use Magento\Framework\View\Helper\SecureHtmlRenderer;
use MageObsidian\ModernFrontend\Plugin\Cms\SecureInlineStyles;
use MageObsidian\ModernFrontend\Service\Csp\InlineStylePolicy;
use MageObsidian\ModernFrontend\Service\Csp\SecureInlineHtml;
use MageObsidian\ModernFrontend\Service\RenderContext;
use MageObsidian\ModernFrontend\Service\Theme\ObsidianThemeDetector;
use PHPUnit\Framework\TestCase;

class SecureInlineHtmlTest extends TestCase
{
    public function testRewritesInlineStylesToDataMoStyleAndSingleHashedStyleTagWithZeroUnsafeHashes(): void
    {
        [$rewriter, $collector] = $this->rewriterWithRealCsp();

        $html = '<div class="banner" style="color: #112233; padding: 1rem;">'
            . '<p style="font-weight: 700">Hola — niño €15</p>'
            . '<span style="color: #112233; padding: 1rem">Duplicate rule</span>'
            . '</div>';

        $output = $rewriter->rewrite($html);

        $this->assertStringNotContainsString(' style=', $output);
        $this->assertSame(1, substr_count($output, '<style>'));
        $this->assertSame(1, substr_count($output, '</style>'));

        $hash1 = substr(hash('sha256', 'color: #112233; padding: 1rem'), 0, 12);
        $hash2 = substr(hash('sha256', 'font-weight: 700'), 0, 12);

        $this->assertStringContainsString('<div class="banner" data-mo-style="' . $hash1 . '">', $output);
        $this->assertStringContainsString('<span data-mo-style="' . $hash1 . '">Duplicate rule</span>', $output);
        $this->assertStringContainsString('<p data-mo-style="' . $hash2 . '">Hola — niño €15</p>', $output);
        $this->assertSame(1, substr_count($output, '[data-mo-style="' . $hash1 . '"]'));
        $this->assertSame(1, substr_count($output, '[data-mo-style="' . $hash2 . '"]'));
        $this->assertStringContainsString('[data-mo-style="' . $hash1 . '"]{color: #112233; padding: 1rem}', $output);
        $this->assertStringContainsString('[data-mo-style="' . $hash2 . '"]{font-weight: 700}', $output);
        $this->assertStringContainsString('Hola — niño €15', $output);

        $policies = $collector->collect();
        $this->assertCount(1, $policies);
        $policy = $policies[0];
        $this->assertInstanceOf(FetchPolicy::class, $policy);
        $this->assertSame('style-src', $policy->getId());
        $this->assertCount(1, $policy->getHashes());
        $this->assertFalse($policy->areEventHandlersAllowed());
        $this->assertFalse($policy->isInlineAllowed());
        $this->assertStringNotContainsString('unsafe-hashes', $policy->getValue());
    }

    public function testLeavesMarkupWithoutInlineStyleAttributesUntouched(): void
    {
        [$rewriter, $collector] = $this->rewriterWithRealCsp();

        $html = '<div class="prose" data-props="{&quot;style&quot;:&quot;color:red&quot;}"><p>Clean</p></div>';

        $this->assertSame($html, $rewriter->rewrite($html));
        $this->assertSame([], $collector->collect());
    }

    public function testStripsEmptyAndUnsafeBreakoutStyleValuesWithoutEmittingCssRules(): void
    {
        [$rewriter, $collector] = $this->rewriterWithRealCsp();

        $html = '<div style="   ">A</div>'
            . '<div style="color:red}</style><script>alert(1)</script>">B</div>'
            . '<div style="color:red; } body { display:none">C</div>'
            . '<div style="@import url(https://evil.test/x.css)">D</div>';

        $output = $rewriter->rewrite($html);

        $this->assertStringNotContainsString('style=', $output);
        $this->assertStringNotContainsString('<style', $output);
        $this->assertStringNotContainsString('<script', $output);
        $this->assertStringNotContainsString('data-mo-style', $output);
        $this->assertSame([], $collector->collect());
    }

    public function testPluginSkipsRewriteDuringEmailRenderingOrWhenInlineStylesAllowedOrNonObsidian(): void
    {
        [$rewriter] = $this->rewriterWithRealCsp();
        $filter = $this->createStub(Template::class);
        $input = '<p style="color: red">Email text</p>';

        $emailContext = new RenderContext();
        $emailContext->enterEmail();

        $pluginInEmail = new SecureInlineStyles(
            $rewriter,
            $this->detector(true),
            $this->inlinePolicy(false),
            $emailContext
        );
        $this->assertSame($input, $pluginInEmail->afterFilter($filter, $input));

        $pluginNonObsidian = new SecureInlineStyles(
            $rewriter,
            $this->detector(false),
            $this->inlinePolicy(false),
            new RenderContext()
        );
        $this->assertSame($input, $pluginNonObsidian->afterFilter($filter, $input));

        $pluginInlineAllowed = new SecureInlineStyles(
            $rewriter,
            $this->detector(true),
            $this->inlinePolicy(true),
            new RenderContext()
        );
        $this->assertSame($input, $pluginInlineAllowed->afterFilter($filter, $input));

        $pluginActive = new SecureInlineStyles(
            $rewriter,
            $this->detector(true),
            $this->inlinePolicy(false),
            new RenderContext()
        );
        $rewritten = $pluginActive->afterFilter($filter, $input);
        $this->assertStringContainsString('<style>[data-mo-style="', $rewritten);
        $this->assertStringNotContainsString('style="color: red"', $rewritten);
    }

    private function rewriterWithRealCsp(): array
    {
        $collector = new DynamicCollector(new FetchPolicyMerger());
        $configCollector = $this->createStub(ConfigCollector::class);
        $configCollector->method('collect')->willReturn([
            new FetchPolicy('style-src', false, [], [], true, false),
        ]);

        $htmlRenderer = new HtmlRenderer(new Escaper());
        $inlineUtil = new InlineUtil(
            $collector,
            false,
            $htmlRenderer,
            $configCollector,
            $this->createStub(CspNonceProvider::class)
        );
        $secureRenderer = new SecureHtmlRenderer($htmlRenderer, new Random(), [$inlineUtil]);

        return [new SecureInlineHtml($secureRenderer), $collector];
    }

    private function detector(bool $active): ObsidianThemeDetector
    {
        $detector = $this->createStub(ObsidianThemeDetector::class);
        $detector->method('isActive')->willReturn($active);

        return $detector;
    }

    private function inlinePolicy(bool $allowed): InlineStylePolicy
    {
        $policy = $this->createStub(InlineStylePolicy::class);
        $policy->method('allowsInlineStyles')->willReturn($allowed);

        return $policy;
    }
}
