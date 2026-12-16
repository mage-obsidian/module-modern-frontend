<?php
/**
 * This file is part of the MageObsidian - ModernFrontend project.
 *
 * SPDX-FileCopyrightText: 2024 Jeanmarcos Juarez
 * SPDX-License-Identifier: MIT
 */
declare(strict_types=1);

namespace MageObsidian\ModernFrontend\Test\Unit\Block;

use Magento\Framework\View\Element\Context;
use MageObsidian\ModernFrontend\Block\I18nRuntime;
use MageObsidian\ModernFrontend\Service\I18n\LocaleFallbackResolver;
use MageObsidian\ModernFrontend\Service\PageConfigRenderer;
use MageObsidian\ModernFrontend\ViewModel\ViteResolver;
use PHPUnit\Framework\TestCase;

class I18nRuntimeTest extends TestCase
{
    protected function setUp(): void
    {
        if (!class_exists(Context::class)) {
            $this->markTestSkipped('Magento framework is not available in this runtime.');
        }
    }

    public function testEmitsTheConfigAsADataBlock(): void
    {
        $this->assertSame(
            '<script type="application/json" data-mage-obsidian-config="i18n">'
            . '{"locale":"en_US","dictionaryUrl":"https:\\/\\/shop.test\\/js-translation.json"}</script>',
            $this->render(['locale' => 'en_US', 'dictionaryUrl' => 'https://shop.test/js-translation.json'])
        );
    }

    public function testAValueCannotCloseTheBlock(): void
    {
        $html = $this->render(['locale' => '</script><script>alert(1)', 'dictionaryUrl' => null]);

        $this->assertSame(1, substr_count($html, '</script>'));
    }

    public function testPublishesRegionalFallbackLocalesAndDictionaryUrlsWhenConfigured(): void
    {
        $resolver = $this->createStub(ViteResolver::class);
        $resolver->method('getI18nRuntimeConfig')->willReturn([
            'locale' => 'es_CL',
            'dictionaryUrl' => 'https://shop.test/static/frontend/Vendor/theme/es_CL/js-translation.json',
        ]);
        $resolver->method('getViewFileUrl')->willReturnCallback(
            static fn(string $fileId, array $params = []): string => sprintf(
                'https://shop.test/static/frontend/Vendor/theme/%s/%s',
                $params['_locale'] ?? 'es_CL',
                $fileId
            )
        );

        $block = new I18nRuntime(
            $this->createStub(Context::class),
            $resolver,
            new PageConfigRenderer(),
            [],
            new LocaleFallbackResolver(['es_CL' => 'es_ES'])
        );
        $html = (string)(new \ReflectionMethod($block, '_toHtml'))->invoke($block);

        $this->assertStringContainsString('"fallbackLocales":["es_ES"]', $html);
        $this->assertStringContainsString(
            '"fallbackDictionaryUrls":["https:\\/\\/shop.test\\/static\\/frontend\\/Vendor\\/theme\\/es_ES\\/js-translation.json"]',
            $html
        );
    }

    private function render(array $config): string
    {
        $resolver = $this->createStub(ViteResolver::class);
        $resolver->method('getI18nRuntimeConfig')->willReturn($config);

        $block = new I18nRuntime($this->createStub(Context::class), $resolver, new PageConfigRenderer());

        return (new \ReflectionMethod($block, '_toHtml'))->invoke($block);
    }
}
