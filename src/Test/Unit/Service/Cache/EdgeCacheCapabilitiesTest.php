<?php
/**
 * This file is part of the MageObsidian - ModernFrontend project.
 *
 * SPDX-FileCopyrightText: 2026 Jeanmarcos Juarez
 * SPDX-License-Identifier: MIT
 */
declare(strict_types=1);

namespace MageObsidian\ModernFrontend\Test\Unit\Service\Cache;

use DOMDocument;
use DOMXPath;
use Magento\Framework\App\Cache\StateInterface;
use Magento\Framework\App\Config\ScopeConfigInterface;
use MageObsidian\ModernFrontend\Api\EdgeCacheCapabilitiesInterface;
use MageObsidian\ModernFrontend\Service\Cache\EdgeCacheCapabilities;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

class EdgeCacheCapabilitiesTest extends TestCase
{
    public function testBuiltinPageCacheReportsNoExternalEdgeCapabilities(): void
    {
        $capabilities = $this->capabilities('1', true);

        $this->assertInstanceOf(EdgeCacheCapabilitiesInterface::class, $capabilities);
        $this->assertTrue($capabilities->isBuiltinCacheConfigured());
        $this->assertFalse($capabilities->isEdgeCacheConfigured());
        $this->assertFalse($capabilities->isEdgeCacheActive());
        $this->assertFalse($capabilities->handlesVaryAtEdge());
        $this->assertFalse($capabilities->supportsEsi());
        $this->assertTrue($capabilities->supportsTagPurge());
    }

    public function testVarnishConfigurationEnablesEdgeCapabilitiesWhenFullPageCacheIsActive(): void
    {
        $active = $this->capabilities('2', true);

        $this->assertFalse($active->isBuiltinCacheConfigured());
        $this->assertTrue($active->isEdgeCacheConfigured());
        $this->assertTrue($active->isEdgeCacheActive());
        $this->assertTrue($active->handlesVaryAtEdge());
        $this->assertTrue($active->supportsEsi());
        $this->assertTrue($active->supportsTagPurge());

        $disabled = $this->capabilities('2', false);

        $this->assertTrue($disabled->isEdgeCacheConfigured());
        $this->assertTrue($disabled->handlesVaryAtEdge());
        $this->assertFalse($disabled->isEdgeCacheActive());
        $this->assertFalse($disabled->supportsEsi());
        $this->assertFalse($disabled->supportsTagPurge());
    }

    public function testAcceptsVendorNeutralExternalEdgeApplicationTypesViaDependencyInjection(): void
    {
        $customEdge = $this->capabilities('custom_cdn', true, [EdgeCacheCapabilities::APPLICATION_VARNISH, 'custom_cdn']);

        $this->assertTrue($customEdge->isEdgeCacheConfigured());
        $this->assertTrue($customEdge->isEdgeCacheActive());
        $this->assertTrue($customEdge->handlesVaryAtEdge());
        $this->assertTrue($customEdge->supportsEsi());
        $this->assertFalse($customEdge->isBuiltinCacheConfigured());
    }

    public function testDiXmlBindsEdgeCacheCapabilitiesInterfaceAndCoreContainsZeroFastlyReferences(): void
    {
        $diPath = dirname(__DIR__, 4) . '/etc/di.xml';
        $dom = new DOMDocument();
        $this->assertTrue($dom->load($diPath));

        $xpath = new DOMXPath($dom);
        $nodes = $xpath->query(
            sprintf('//preference[@for="%s"]', EdgeCacheCapabilitiesInterface::class)
        );
        $this->assertNotFalse($nodes);
        $this->assertSame(1, $nodes->length);
        $this->assertSame(
            EdgeCacheCapabilities::class,
            $nodes->item(0)?->attributes?->getNamedItem('type')?->nodeValue
        );

        $roots = [
            dirname(__DIR__, 4),
            dirname(__DIR__, 6) . '/module-modern-frontend-cli/src',
        ];
        foreach ($roots as $root) {
            if (!is_dir($root)) {
                continue;
            }
            $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root));
            foreach ($iterator as $file) {
                if (!$file->isFile()) {
                    continue;
                }
                $pathname = $file->getPathname();
                if (str_contains($pathname, DIRECTORY_SEPARATOR . 'Test' . DIRECTORY_SEPARATOR)) {
                    continue;
                }
                $ext = pathinfo($pathname, PATHINFO_EXTENSION);
                if (!in_array($ext, ['php', 'xml'], true)) {
                    continue;
                }
                $contents = (string)file_get_contents($pathname);
                $this->assertDoesNotMatchRegularExpression('/fastly/i', $contents, $pathname);
            }
        }
    }

    private function capabilities(
        ?string $configuredApp,
        bool $fpcEnabled,
        array $edgeTypes = [EdgeCacheCapabilities::APPLICATION_VARNISH]
    ): EdgeCacheCapabilities {
        $scopeConfig = $this->createStub(ScopeConfigInterface::class);
        $scopeConfig->method('getValue')
            ->willReturnCallback(
                static fn (string $path): ?string => $path === EdgeCacheCapabilities::XML_PATH_CACHING_APPLICATION
                    ? $configuredApp
                    : null
            );

        $cacheState = $this->createStub(StateInterface::class);
        $cacheState->method('isEnabled')
            ->willReturnCallback(static fn (string $type): bool => $type === 'full_page' && $fpcEnabled);

        return new EdgeCacheCapabilities($scopeConfig, $cacheState, $edgeTypes);
    }
}
