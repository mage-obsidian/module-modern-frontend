<?php
/**
 * This file is part of the MageObsidian - ModernFrontend project.
 *
 * SPDX-FileCopyrightText: 2026 Jeanmarcos Juarez
 * SPDX-License-Identifier: MIT
 */
declare(strict_types=1);

namespace MageObsidian\ModernFrontend\Test\Unit\Model\Csp\Collector;

use Magento\Csp\Model\Policy\FetchPolicy;
use Magento\Framework\UrlInterface;
use MageObsidian\ModernFrontend\Model\Csp\Collector\CdnOriginCollector;
use MageObsidian\ModernFrontend\Service\Theme\ObsidianThemeDetector;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class CdnOriginCollectorTest extends TestCase
{
    public function testAddsExactStaticAndMediaCdnOriginsWithoutTouchingScriptSrc(): void
    {
        $existing = new FetchPolicy('script-src', false, ['https://scripts.example.com']);
        $policies = $this->collector(
            true,
            'https://shop.example.com/',
            'https://static-cdn.example.com/pub/static/version123/',
            'https://media-cdn.example.com:8443/media/'
        )->collect([$existing]);

        $this->assertSame($existing, $policies[0]);
        $byDirective = [];
        foreach (array_slice($policies, 1) as $policy) {
            $this->assertInstanceOf(FetchPolicy::class, $policy);
            $byDirective[$policy->getId()] = $policy->getHostSources();
        }

        $expectedOrigins = ['https://static-cdn.example.com', 'https://media-cdn.example.com:8443'];
        $this->assertSame(
            [
                'style-src' => $expectedOrigins,
                'font-src' => $expectedOrigins,
                'img-src' => $expectedOrigins,
                'connect-src' => $expectedOrigins,
                'media-src' => $expectedOrigins,
            ],
            $byDirective
        );
        $this->assertArrayNotHasKey('script-src', $byDirective);
    }

    public function testDeduplicatesIdenticalStaticAndMediaCdnOriginsAndStripsDefaultPorts(): void
    {
        $policies = $this->collector(
            true,
            'https://shop.example.com/',
            'https://CDN.EXAMPLE.COM:443/static/',
            'https://cdn.example.com/media/'
        )->collect();

        $this->assertCount(5, $policies);
        foreach ($policies as $policy) {
            $this->assertInstanceOf(FetchPolicy::class, $policy);
            $this->assertSame(['https://cdn.example.com'], $policy->getHostSources());
        }
    }

    public function testSkipsSameOriginStaticAndMediaUrls(): void
    {
        $existing = [new FetchPolicy('default-src', false, [], [], true)];
        $policies = $this->collector(
            true,
            'https://shop.example.com:443/store/',
            'https://shop.example.com/static/',
            'https://shop.example.com/media/'
        )->collect($existing);

        $this->assertSame($existing, $policies);
    }

    public function testTreatsDifferentPortOnSameHostAsDistinctOrigin(): void
    {
        $policies = $this->collector(
            true,
            'https://shop.example.com/',
            'https://shop.example.com:9443/static/',
            'https://shop.example.com/media/'
        )->collect();

        $this->assertCount(5, $policies);
        foreach ($policies as $policy) {
            $this->assertSame(['https://shop.example.com:9443'], $policy->getHostSources());
        }
    }

    public static function rejectedUrlsProvider(): array
    {
        return [
            'wildcard subdomain' => ['https://*.cdn.example.com/static/'],
            'wildcard bare' => ['*'],
            'non-http scheme' => ['ftp://cdn.example.com/static/'],
            'data scheme' => ['data:text/plain;base64,AA=='],
            'relative path' => ['/static/version123/'],
            'userinfo url' => ['https://user:pass@cdn.example.com/static/'],
            'whitespace in url' => ['https://cdn.example.com/static path/'],
        ];
    }

    #[DataProvider('rejectedUrlsProvider')]
    public function testRejectsWildcardsRelativeUrlsAndUnsupportedSchemes(string $badUrl): void
    {
        $policies = $this->collector(true, 'https://shop.example.com/', $badUrl, $badUrl)->collect();

        $this->assertSame([], $policies);
    }

    public function testDoesNothingOutsideAnObsidianTheme(): void
    {
        $existing = [new FetchPolicy('style-src', false, [], [], true)];
        $policies = $this->collector(
            false,
            'https://shop.example.com/',
            'https://cdn.example.com/static/',
            'https://cdn.example.com/media/'
        )->collect($existing);

        $this->assertSame($existing, $policies);
    }

    public function testCollectorIsRegisteredInGlobalDiSoFrontendCompilePreservesCoreCollectors(): void
    {
        $globalDi = (string)file_get_contents(__DIR__ . '/../../../../../etc/di.xml');
        $frontendDi = (string)file_get_contents(__DIR__ . '/../../../../../etc/frontend/di.xml');

        $this->assertStringContainsString('mage_obsidian_cdn_origins', $globalDi);
        $this->assertStringNotContainsString('mage_obsidian_cdn_origins', $frontendDi);
    }

    private function collector(
        bool $obsidian,
        string $webUrl,
        string $staticUrl,
        string $mediaUrl
    ): CdnOriginCollector {
        $detector = $this->createStub(ObsidianThemeDetector::class);
        $detector->method('isActive')->willReturn($obsidian);

        $urlBuilder = $this->createStub(UrlInterface::class);
        $urlBuilder->method('getBaseUrl')->willReturnCallback(
            static fn (array $params = []): string => match ($params['_type'] ?? null) {
                UrlInterface::URL_TYPE_WEB => $webUrl,
                UrlInterface::URL_TYPE_STATIC => $staticUrl,
                UrlInterface::URL_TYPE_MEDIA => $mediaUrl,
                default => $webUrl,
            }
        );

        return new CdnOriginCollector($detector, $urlBuilder);
    }
}
