<?php
/**
 * This file is part of the MageObsidian - ModernFrontend project.
 *
 * SPDX-FileCopyrightText: 2024 Jeanmarcos Juarez
 * SPDX-License-Identifier: MIT
 */
declare(strict_types=1);

namespace MageObsidian\ModernFrontend\Test\Unit\Model\Image;

use Magento\Framework\App\Cache\StateInterface;
use Magento\Framework\App\Cache\Type\Block as BlockCache;
use Magento\Framework\App\Cache\Type\Config as ConfigCache;
use Magento\Framework\App\CacheInterface;
use MageObsidian\ModernFrontend\Model\Image\ImageDimensions;
use PHPUnit\Framework\TestCase;

class ImageDimensionsTest extends TestCase
{
    private ImageDimensions $dimensions;

    private string $tmpFile = '';

    protected function setUp(): void
    {
        $this->dimensions = new ImageDimensions();
    }

    protected function tearDown(): void
    {
        if ($this->tmpFile !== '' && is_file($this->tmpFile)) {
            unlink($this->tmpFile);
        }
    }

    public function testReadsIntrinsicDimensionsOfRealImage(): void
    {
        if (!function_exists('imagecreatetruecolor')) {
            $this->markTestSkipped('GD extension is required to generate the fixture image.');
        }

        $this->tmpFile = $this->scratchPath('img_', '.png');
        $gd = imagecreatetruecolor(3, 2);
        imagepng($gd, $this->tmpFile);

        $this->assertSame([3, 2], $this->dimensions->read($this->tmpFile));
    }

    public function testCachesDimensionsInMagentoCacheWithTagsAndRestoresAcrossRequestReset(): void
    {
        if (!function_exists('imagecreatetruecolor')) {
            $this->markTestSkipped('GD extension is required to generate the fixture image.');
        }

        $this->tmpFile = $this->scratchPath('cached_img_', '.png');
        $gd = imagecreatetruecolor(11, 7);
        imagepng($gd, $this->tmpFile);

        $storage = [];
        $savedTags = [];
        $loads = 0;
        $saves = 0;

        $cache = $this->createStub(CacheInterface::class);
        $cache->method('load')->willReturnCallback(
            static function (string $key) use (&$storage, &$loads) {
                $loads++;
                return $storage[$key] ?? false;
            }
        );
        $cache->method('save')->willReturnCallback(
            static function ($data, string $key, array $tags = []) use (&$storage, &$savedTags, &$saves): bool {
                $saves++;
                $storage[$key] = $data;
                $savedTags = $tags;
                return true;
            }
        );

        $cacheState = $this->createStub(StateInterface::class);
        $cacheState->method('isEnabled')
            ->willReturnCallback(static fn (string $type): bool => $type === BlockCache::TYPE_IDENTIFIER);

        $service = new ImageDimensions($cache, $cacheState);
        $this->assertSame([11, 7], $service->read($this->tmpFile));
        $this->assertSame(1, $loads);
        $this->assertSame(1, $saves);
        $this->assertSame(
            [ConfigCache::CACHE_TAG, BlockCache::CACHE_TAG, ImageDimensions::CACHE_TAG],
            $savedTags
        );

        $this->assertSame([11, 7], $service->read($this->tmpFile));
        $this->assertSame(1, $loads);

        $service->_resetState();
        $this->assertSame([11, 7], $service->read($this->tmpFile));
        $this->assertSame(2, $loads);
        $this->assertSame(1, $saves);
    }

    public function testReturnsNullForMissingFile(): void
    {
        $this->assertNull($this->dimensions->read('/no/such/file.png'));
    }

    public function testReturnsNullForEmptyPath(): void
    {
        $this->assertNull($this->dimensions->read(''));
    }

    public function testReturnsNullForNonImageFile(): void
    {
        $this->tmpFile = $this->scratchPath('txt_', '.txt');
        file_put_contents($this->tmpFile, 'not an image');

        $this->assertNull($this->dimensions->read($this->tmpFile));
    }

    private function scratchPath(string $prefix, string $suffix): string
    {
        $dir = dirname(__DIR__, 6) . '/.claude-tmp';
        if (!is_dir($dir)) {
            mkdir($dir, 0775, true);
        }

        return $dir . '/' . $prefix . uniqid('', true) . $suffix;
    }
}
