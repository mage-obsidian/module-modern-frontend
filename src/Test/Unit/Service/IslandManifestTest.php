<?php
/**
 * This file is part of the MageObsidian - ModernFrontend project.
 *
 * SPDX-FileCopyrightText: 2024 Jeanmarcos Juarez
 * SPDX-License-Identifier: MIT
 */
declare(strict_types=1);

namespace MageObsidian\ModernFrontend\Test\Unit\Service;

use Magento\Framework\App\Cache\StateInterface;
use Magento\Framework\App\Cache\Type\Config as ConfigCache;
use Magento\Framework\App\Cache\Type\Layout as LayoutCache;
use Magento\Framework\App\CacheInterface;
use Magento\Framework\Filesystem\Driver\File;
use Magento\Framework\View\Asset\File as AssetFile;
use Magento\Framework\View\Asset\Repository;
use MageObsidian\ModernFrontend\Model\Config\ConfigProvider;
use MageObsidian\ModernFrontend\Service\IslandManifest;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Exercises the pure transitive-closure logic of {@see IslandManifest::collectPreloadFiles()}.
 * The static method touches no Magento types, so it runs on the standalone
 * bootstrap (loading the class never loads its constructor's type-hints).
 */
class IslandManifestTest extends TestCase
{
    /**
     * A manifest shaped like the real island chain: a component entry whose
     * static imports fan out to customer-data → section-store → store → pinia,
     * with vue reachable through two paths (so dedup is observable).
     *
     * @return array<string, mixed>
     */
    private function manifest(): array
    {
        return [
            'WishlistCount.vue' => [
                'file' => 'MageObsidian_Storefront/components/wishlist/WishlistCount.js',
                'isEntry' => true,
                'imports' => ['_customer-data.js', '_vue.js'],
            ],
            'CartCount.vue' => [
                'file' => 'MageObsidian_Storefront/components/cart/CartCount.js',
                'isEntry' => true,
                'imports' => ['_customer-data.js'],
            ],
            'Toast.vue' => [
                'file' => 'MageObsidian_Storefront/components/feedback/Toast.js',
                'isEntry' => true,
                'imports' => ['_vue.js'],
            ],
            '_customer-data.js' => [
                'file' => 'MageObsidian_ModernFrontend/js/customer-data.js',
                'imports' => ['_section-store.js'],
            ],
            '_section-store.js' => [
                'file' => 'assets/section-store-D-Nj1XEV.js',
                'imports' => ['_store.js', '_pinia.js', '_vue.js'],
            ],
            '_store.js' => [
                'file' => 'MageObsidian_ModernFrontend/js/store.js',
                'imports' => ['_pinia.js'],
            ],
            '_pinia.js' => [
                'file' => 'lib/pinia.js',
                'imports' => [],
            ],
            '_vue.js' => [
                'file' => 'assets/vue.esm-browser.prod-C2mwSwPj.js',
                'imports' => [],
            ],
        ];
    }

    public function testCollectsTheWholeTransitiveChainDeduplicated(): void
    {
        $files = IslandManifest::collectPreloadFiles(
            $this->manifest(),
            ['MageObsidian_Storefront/components/wishlist/WishlistCount.js']
        );

        sort($files);
        $this->assertSame(
            [
                'MageObsidian_ModernFrontend/js/customer-data.js',
                'MageObsidian_ModernFrontend/js/store.js',
                'MageObsidian_Storefront/components/wishlist/WishlistCount.js',
                'assets/section-store-D-Nj1XEV.js',
                'assets/vue.esm-browser.prod-C2mwSwPj.js',
                'lib/pinia.js',
            ],
            $files
        );
    }

    public function testDeduplicatesSharedDepsAcrossMultipleStartChunks(): void
    {
        $files = IslandManifest::collectPreloadFiles(
            $this->manifest(),
            [
                'MageObsidian_Storefront/components/wishlist/WishlistCount.js',
                'MageObsidian_Storefront/components/cart/CartCount.js',
                'MageObsidian_Storefront/components/feedback/Toast.js',
            ]
        );

        // pinia/vue/section-store/customer-data appear once despite being reached
        // through several components.
        $this->assertSame(count($files), count(array_unique($files)));
        $this->assertContains('lib/pinia.js', $files);
        $this->assertContains('assets/vue.esm-browser.prod-C2mwSwPj.js', $files);
        $this->assertContains('MageObsidian_Storefront/components/feedback/Toast.js', $files);
    }

    public function testNormalizesMissingJsExtensionOnStartChunk(): void
    {
        $files = IslandManifest::collectPreloadFiles(
            $this->manifest(),
            ['MageObsidian_Storefront/components/feedback/Toast']
        );

        sort($files);
        $this->assertSame(
            [
                'MageObsidian_Storefront/components/feedback/Toast.js',
                'assets/vue.esm-browser.prod-C2mwSwPj.js',
            ],
            $files
        );
    }

    public function testUnknownStartChunkYieldsEmptySet(): void
    {
        $this->assertSame(
            [],
            IslandManifest::collectPreloadFiles($this->manifest(), ['Vendor/components/Nope.js'])
        );
    }

    public function testEmptyInputsYieldEmptySet(): void
    {
        $this->assertSame([], IslandManifest::collectPreloadFiles([], ['whatever.js']));
        $this->assertSame([], IslandManifest::collectPreloadFiles($this->manifest(), []));
    }

    public function testNamesEveryComponentChunkAsAnIslandName(): void
    {
        $this->assertSame(
            [
                'MageObsidian_Storefront::cart/CartCount',
                'MageObsidian_Storefront::feedback/Toast',
                'MageObsidian_Storefront::wishlist/WishlistCount',
            ],
            IslandManifest::collectComponentNames($this->manifest())
        );
    }

    public function testAThemeOwnedComponentHasNoVendorPrefix(): void
    {
        $names = IslandManifest::collectComponentNames([
            'Hero.vue' => ['file' => 'Theme/components/home/Hero.js'],
        ]);

        $this->assertSame(['home/Hero'], $names);
    }

    public function testIgnoresChunksThatAreNotComponents(): void
    {
        $names = IslandManifest::collectComponentNames([
            'js' => ['file' => 'MageObsidian_ModernFrontend/js/customer-data.js'],
            'shared' => ['file' => 'assets/section-store-D-Nj1XEV.js'],
            'css' => ['file' => 'MageObsidian_Storefront/components/cart/CartCount.css'],
            'malformed' => ['file' => ['not a string']],
            'not an entry' => 'MageObsidian_Storefront/components/cart/CartCount.js',
        ]);

        $this->assertSame([], $names);
    }

    public function testCollectsTheHashOfEveryScriptThatCarriesOne(): void
    {
        $map = IslandManifest::collectIntegrity([
            'Hero.vue' => ['file' => 'Theme/components/home/Hero.js', 'integrity' => 'sha384-hero'],
            '_pinia.js' => ['file' => 'lib/pinia.js', 'integrity' => 'sha384-pinia'],
            'unhashed' => ['file' => 'lib/other.js'],
            'style' => ['file' => 'css/style.css', 'integrity' => 'sha384-css'],
            'malformed' => ['file' => 'lib/bad.js', 'integrity' => ['nope']],
            'not an entry' => 'lib/none.js',
        ]);

        $this->assertSame(
            ['Theme/components/home/Hero.js' => 'sha384-hero', 'lib/pinia.js' => 'sha384-pinia'],
            $map
        );
    }

    public function testCachesDecodedManifestWithMagentoCacheTagsAndServesFromCacheAfterReset(): void
    {
        $sourcePath = '/magento/app/design/frontend/Vendor/theme/web/generated/.vite/manifest.json';
        $manifestPayload = json_encode([
            'Hero.vue' => [
                'file' => 'Theme/components/home/Hero.js',
                'integrity' => 'sha384-hero',
                'imports' => [],
            ],
        ], JSON_THROW_ON_ERROR);

        $asset = $this->createStub(AssetFile::class);
        $asset->method('getSourceFile')->willReturn($sourcePath);
        $repository = $this->createStub(Repository::class);
        $repository->method('createAsset')->willReturn($asset);

        $configProvider = $this->createStub(ConfigProvider::class);
        $configProvider->method('isHmrEnabled')->willReturn(false);
        $configProvider->method('getViteGeneratedPath')->willReturn('generated');

        $driver = $this->createMock(File::class);
        $driver->method('isExists')->with($sourcePath)->willReturn(true);
        $driver->method('stat')->with($sourcePath)->willReturn(['mtime' => 1700000000]);
        $driver->expects($this->once())->method('fileGetContents')->with($sourcePath)->willReturn($manifestPayload);

        $storage = [];
        $savedTags = [];
        $cache = $this->createStub(CacheInterface::class);
        $cache->method('load')->willReturnCallback(
            static function (string $key) use (&$storage) {
                return $storage[$key] ?? false;
            }
        );
        $cache->method('save')->willReturnCallback(
            static function ($data, string $key, array $tags = []) use (&$storage, &$savedTags): bool {
                $storage[$key] = $data;
                $savedTags = $tags;
                return true;
            }
        );

        $cacheState = $this->createStub(StateInterface::class);
        $cacheState->method('isEnabled')
            ->willReturnCallback(static fn (string $type): bool => $type === ConfigCache::TYPE_IDENTIFIER);

        $service = new IslandManifest(
            $repository,
            $configProvider,
            $driver,
            $this->createStub(LoggerInterface::class),
            $cache,
            $cacheState
        );

        $this->assertSame(['home/Hero'], $service->getBuiltComponents());
        $this->assertSame(
            [ConfigCache::CACHE_TAG, LayoutCache::CACHE_TAG, IslandManifest::CACHE_TAG],
            $savedTags
        );

        $service->_resetState();
        $this->assertSame(['Theme/components/home/Hero.js' => 'sha384-hero'], $service->getIntegrityMap());
    }
}
