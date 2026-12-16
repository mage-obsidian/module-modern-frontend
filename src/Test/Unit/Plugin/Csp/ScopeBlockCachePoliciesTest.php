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
use Magento\Csp\Model\BlockCache;
use Magento\Csp\Model\Collector\DynamicCollector;
use Magento\Csp\Model\Collector\FetchPolicyMerger;
use Magento\Csp\Model\Policy\FetchPolicy;
use Magento\Framework\App\CacheInterface;
use Magento\Framework\Cache\LockGuardedCacheLoader;
use Magento\Framework\Serialize\Serializer\Serialize;
use Magento\Framework\View\Layout;
use MageObsidian\ModernFrontend\Model\Csp\BlockPolicyFrames;
use MageObsidian\ModernFrontend\Plugin\Csp\RecordBlockPolicies;
use MageObsidian\ModernFrontend\Plugin\Csp\ScopeBlockCachePolicies;
use MageObsidian\ModernFrontend\Service\Theme\ObsidianThemeDetector;
use PHPUnit\Framework\TestCase;
use RuntimeException;

class ScopeBlockCachePoliciesTest extends TestCase
{
    private array $storage = [];

    private array $downstreamSaves = [];

    protected function setUp(): void
    {
        $this->storage = [];
        $this->downstreamSaves = [];
    }

    public function testABlockStoresOnlyTheHashesAddedWhileItRendered(): void
    {
        [$cache, $collector] = $this->request();
        $collector->add($this->styleHash('page-wide'));

        $this->render($cache, $collector, 'block', 'own');

        $this->assertSame(['own'], $this->storedHashes('block'));
        $this->assertEqualsCanonicalizing(['page-wide', 'own'], $this->collectedHashes($collector));
    }

    public function testDelegatesSavingThroughProceedSoDownstreamPluginsRun(): void
    {
        [$cache, $collector] = $this->request();

        $cache->load('block');
        $collector->add($this->styleHash('own'));
        $cache->save('<block/>', 'block', ['BLOCK_HTML'], 3600);

        $this->assertSame(
            [['data' => '<block/>', 'id' => 'block', 'tags' => ['BLOCK_HTML'], 'lifeTime' => 3600]],
            $this->downstreamSaves
        );
        $this->assertSame(['own'], $this->storedHashes('block'));
    }

    public function testAParentKeepsTheHashesOfAChildRenderedInsideIt(): void
    {
        [$cache, $collector] = $this->request();

        $cache->load('parent');
        $collector->add($this->styleHash('parent-own'));
        $this->render($cache, $collector, 'child', 'child-own');
        $cache->save('<parent/>', 'parent');

        $this->assertEqualsCanonicalizing(['parent-own', 'child-own'], $this->storedHashes('parent'));
        $this->assertSame(['child-own'], $this->storedHashes('child'));
    }

    public function testAParentUnwindsLeakedChildFramesThatMissedCacheWithoutCallingSave(): void
    {
        $frames = new BlockPolicyFrames();
        [$cache, $collector] = $this->request(frames: $frames);

        $cache->load('parent');
        $collector->add($this->styleHash('parent-own'));

        $cache->load('leaky-child');
        $collector->add($this->styleHash('child-own'));
        $this->assertTrue($frames->isOpen('leaky-child'));

        $cache->save('<parent/>', 'parent');

        $this->assertFalse($frames->hasOpen());
        $this->assertFalse($frames->isOpen('leaky-child'));
        $this->assertEqualsCanonicalizing(['parent-own', 'child-own'], $this->storedHashes('parent'));

        $this->render($cache, $collector, 'sibling', 'sibling-own');
        $this->assertSame(['sibling-own'], $this->storedHashes('sibling'));
    }

    public function testLockedLoadDataUnwindsLeakedFrameWhenCacheMissDoesNotSaveOrThrows(): void
    {
        $frames = new BlockPolicyFrames();
        [$cache, $collector, $scope] = $this->request(frames: $frames);
        $loader = $this->createStub(LockGuardedCacheLoader::class);

        $html = $scope->aroundLockedLoadData(
            $loader,
            function (string $lockName, callable $load, callable $collect): string {
                $this->assertFalse($load());
                return $collect();
            },
            'zero-ttl-block',
            fn () => $cache->load('zero-ttl-block'),
            function () use ($collector): string {
                $collector->add($this->styleHash('transient-hash'));
                return '<transient/>';
            },
            static function (): void {
            }
        );

        $this->assertSame('<transient/>', $html);
        $this->assertFalse($frames->hasOpen());

        try {
            $scope->aroundLockedLoadData(
                $loader,
                function (string $lockName, callable $load, callable $collect): string {
                    $load();
                    return $collect();
                },
                'throwing-block',
                fn () => $cache->load('throwing-block'),
                static function (): never {
                    throw new RuntimeException('render failed');
                },
                static function (): void {
                }
            );
            $this->fail('Expected RuntimeException');
        } catch (RuntimeException) {
        }

        $this->assertFalse($frames->hasOpen());

        $this->render($cache, $collector, 'clean-sibling', 'clean-own');
        $this->assertSame(['clean-own'], $this->storedHashes('clean-sibling'));
    }

    public function testLayoutGetOutputAndResetClearAnyOrphanedFrames(): void
    {
        $frames = new BlockPolicyFrames();
        [$cache, , $scope] = $this->request(frames: $frames);

        $cache->load('orphan');
        $this->assertTrue($frames->hasOpen());

        $this->assertSame('<page/>', $scope->afterGetOutput($this->createStub(Layout::class), '<page/>'));
        $this->assertFalse($frames->hasOpen());

        $cache->load('orphan-2');
        $frames->_resetState();
        $this->assertFalse($frames->hasOpen());
    }

    public function testAParentKeepsTheHashesOfAChildLoadedFromCache(): void
    {
        [$cache, $collector] = $this->request();
        $this->render($cache, $collector, 'child', 'child-own');

        [$cache, $collector] = $this->request();
        $cache->load('parent');
        $cache->load('child');
        $cache->save('<parent/>', 'parent');

        $this->assertSame(['child-own'], $this->storedHashes('parent'));
    }

    public function testCachedHashesDoNotSnowballAcrossRequests(): void
    {
        for ($variant = 1; $variant <= 20; $variant++) {
            [$cache, $collector] = $this->request();
            $this->render($cache, $collector, 'listing-' . $variant, 'listing-' . $variant);
            $this->render($cache, $collector, 'navigation', 'navigation');
        }

        [$cache, $collector] = $this->request();
        $this->render($cache, $collector, 'listing-21', 'listing-21');
        $this->render($cache, $collector, 'navigation', 'navigation');

        $this->assertSame(['navigation'], $this->storedHashes('navigation'));
        $this->assertEqualsCanonicalizing(['listing-21', 'navigation'], $this->collectedHashes($collector));
    }

    public function testABlockLoadedFromCacheRestoresItsHashes(): void
    {
        [$cache, $collector] = $this->request();
        $this->render($cache, $collector, 'block', 'own');

        [$cache, $collector] = $this->request();

        $this->assertSame('<block/>', $cache->load('block'));
        $this->assertSame(['own'], $this->collectedHashes($collector));
    }

    public function testABlockThatAddedNothingIsStoredAsPlainHtml(): void
    {
        [$cache, $collector] = $this->request();
        $collector->add($this->styleHash('page-wide'));

        $cache->load('block');
        $cache->save('<block/>', 'block');

        $this->assertSame('<block/>', $this->storage['block']);
    }

    public function testDataSavedWithoutALoadKeepsThePlatformBehaviour(): void
    {
        [$cache, $collector] = $this->request();
        $collector->add($this->styleHash('page-wide'));

        $cache->save('payload', 'direct');

        $this->assertSame(['page-wide'], $this->storedHashes('direct'));
    }

    public function testANonObsidianThemeKeepsThePlatformBehaviour(): void
    {
        [$cache, $collector] = $this->request(obsidian: false);
        $collector->add($this->styleHash('page-wide'));

        $this->render($cache, $collector, 'block', 'own');

        $this->assertEqualsCanonicalizing(['page-wide', 'own'], $this->storedHashes('block'));
    }

    public function testANonObsidianThemeOpensNoFrameForTheBlock(): void
    {
        $frames = new BlockPolicyFrames();
        [$cache] = $this->request(obsidian: false, frames: $frames);

        $cache->load('block');

        $this->assertFalse($frames->hasOpen());
    }

    private function request(bool $obsidian = true, ?BlockPolicyFrames $frames = null): array
    {
        $frames ??= new BlockPolicyFrames();
        $plugin = new RecordBlockPolicies($frames);
        $recording = new class (new DynamicCollector(new FetchPolicyMerger()), $plugin) extends DynamicCollector {
            public function __construct(
                private readonly DynamicCollector $inner,
                private readonly RecordBlockPolicies $plugin
            ) {
            }

            public function add(PolicyInterface $policy): void
            {
                $this->inner->add($policy);
                $this->plugin->afterAdd($this->inner, null, $policy);
            }

            public function collect(array $defaultPolicies = []): array
            {
                return $this->plugin->afterCollect($this->inner, $this->inner->collect($defaultPolicies));
            }
        };

        $backend = $this->createStub(CacheInterface::class);
        $backend->method('load')->willReturnCallback(fn (string $id) => $this->storage[$id] ?? false);
        $backend->method('save')->willReturnCallback(function ($data, string $id): bool {
            $this->storage[$id] = $data;

            return true;
        });

        $detector = $this->createStub(ObsidianThemeDetector::class);
        $detector->method('isActive')->willReturn($obsidian);
        $scope = new ScopeBlockCachePolicies($frames, $detector);
        $blockCache = new BlockCache($backend, $recording, new Serialize());

        $downstreamSave = function ($data, string $id, array $tags = [], $lifeTime = null) use ($blockCache): bool {
            $this->downstreamSaves[] = ['data' => $data, 'id' => $id, 'tags' => $tags, 'lifeTime' => $lifeTime];

            return $blockCache->save($data, $id, $tags, $lifeTime);
        };

        $cache = new class ($blockCache, $scope, $downstreamSave) {
            private $downstreamSave;

            public function __construct(
                private readonly BlockCache $subject,
                private readonly ScopeBlockCachePolicies $plugin,
                callable $downstreamSave
            ) {
                $this->downstreamSave = $downstreamSave;
            }

            public function load(string $identifier): string|false
            {
                return $this->plugin->aroundLoad($this->subject, $this->subject->load(...), $identifier);
            }

            public function save(string $data, string $identifier, array $tags = [], ?int $lifeTime = null): bool
            {
                return $this->plugin->aroundSave(
                    $this->subject,
                    $this->downstreamSave,
                    $data,
                    $identifier,
                    $tags,
                    $lifeTime
                );
            }
        };

        return [$cache, $recording, $scope];
    }

    private function render(object $cache, DynamicCollector $collector, string $id, string $hash): void
    {
        if ($cache->load($id) !== false) {
            return;
        }
        $collector->add($this->styleHash($hash));
        $cache->save('<' . explode('-', $id)[0] . '/>', $id);
    }

    private function styleHash(string $content): FetchPolicy
    {
        return new FetchPolicy('style-src', false, [], [], false, false, false, [], [$content => 'sha256']);
    }

    private function storedHashes(string $id): array
    {
        $data = (new Serialize())->unserialize($this->storage[$id]);
        $hashes = [];
        foreach ($data['policies'] as $policy) {
            $hashes = [...$hashes, ...array_keys($policy['hashes'])];
        }

        return $hashes;
    }

    private function collectedHashes(DynamicCollector $collector): array
    {
        $hashes = [];
        foreach ($collector->collect() as $policy) {
            $hashes = [...$hashes, ...array_keys($policy->getHashes())];
        }

        return $hashes;
    }
}
