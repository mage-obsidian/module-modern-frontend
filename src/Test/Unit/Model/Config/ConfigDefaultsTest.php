<?php
/**
 * This file is part of the MageObsidian - ModernFrontend project.
 *
 * SPDX-FileCopyrightText: 2024 Jeanmarcos Juarez
 * SPDX-License-Identifier: MIT
 */
declare(strict_types=1);

namespace MageObsidian\ModernFrontend\Test\Unit\Model\Config;

use MageObsidian\ModernFrontend\Model\Config\ConfigProvider;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\State;
use Magento\Framework\View\Asset\Minification;
use PHPUnit\Framework\TestCase;

final class ConfigDefaultsTest extends TestCase
{
    private const string CONFIG_FILE = __DIR__ . '/../../../../etc/config.xml';

    public function testHmrShipsDisabled(): void
    {
        $config = simplexml_load_file(self::CONFIG_FILE);
        $value = $config->xpath('default/' . ConfigProvider::HMR_ENABLED);

        self::assertCount(1, $value);
        self::assertSame('0', trim((string)$value[0]));
    }

    public function testPaymentPagesLeaveTheirInlineStylesToMagento(): void
    {
        $config = simplexml_load_file(self::CONFIG_FILE);

        foreach (['storefront_checkout_index_index', 'storefront_multishipping_checkout_billing'] as $page) {
            self::assertSame([], $config->xpath('default/csp/policies/' . $page . '/styles/inline'), $page);
        }
    }

    public function testTheStorefrontInlinePoliciesAreLeftToMagento(): void
    {
        $config = simplexml_load_file(self::CONFIG_FILE);

        foreach (['scripts', 'styles'] as $directive) {
            self::assertSame(
                [],
                $config->xpath('default/csp/policies/storefront/' . $directive . '/inline'),
                $directive
            );
        }
    }

    public function testJsMinifyExcludeProtectsGeneratedBundlesFromDoubleMinification(): void
    {
        $config = simplexml_load_file(self::CONFIG_FILE);
        self::assertNotFalse($config);
        $nodes = $config->xpath('default/dev/js/minify_exclude/*') ?: [];
        $excludes = [];
        foreach ($nodes as $node) {
            $excludes[$node->getName()] = trim((string)$node);
        }

        self::assertContains('web/generated/', array_values($excludes));

        $scopeConfig = $this->createStub(ScopeConfigInterface::class);
        $scopeConfig->method('isSetFlag')->willReturn(true);
        $scopeConfig->method('getValue')->willReturnCallback(
            static fn(string $path): array => $path === 'dev/js/minify_exclude' ? $excludes : []
        );
        $state = $this->createStub(State::class);
        $state->method('getMode')->willReturn(State::MODE_PRODUCTION);

        $minification = new Minification($scopeConfig, $state);

        self::assertTrue($minification->isExcluded('/app/design/frontend/Acme/shop/web/generated/lib/vue.js'));
        self::assertTrue($minification->isExcluded('frontend/Acme/shop/en_US/generated/Acme_Catalog/components/Card.js'));
        self::assertTrue($minification->isExcluded('generated/lib/vue.js'));
        self::assertFalse($minification->isExcluded('frontend/Magento/luma/en_US/js/theme.js'));
    }
}
